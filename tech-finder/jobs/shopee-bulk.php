<?php
declare(strict_types=1);
// Install outside public_html. Read-only preview until an explicit apply command.
// Credentials are read only from the existing protected file, never logged.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
umask(0077);
set_time_limit(0);
const LIMIT_NEW = 500;
const PAGE_SIZE = 500;
const MAX_PAGES = 120;
const API = 'https://open-api.affiliate.shopee.com.br/graphql';
const PREVIEW = 'shopee-bulk-preview-20261226.json';
const RUN = 'shopee-bulk-status-20261226.json';
function fail(string $m): void { throw new RuntimeException($m); }
function privateWrite(string $file,array $data): void {
    $tmp=tempnam(__DIR__,'.mmt-shopee-');
    $json=json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    if(file_put_contents($tmp,$json,LOCK_EX)!==strlen($json)||!chmod($tmp,0600)||!rename($tmp,__DIR__.'/'.$file))fail('Falha gravando arquivo privado');
}
function config():array {
    $f=__DIR__.'/shopee-private.json';
    if(!is_file($f)||is_link($f)||(fileperms($f)&0077)!==0)fail('Configuração privada ausente ou permissões inválidas');
    $c=json_decode(file_get_contents($f),true,512,JSON_THROW_ON_ERROR);
    if(!preg_match('/^[0-9]+$/',(string)($c['app_id']??''))||!is_string($c['secret']??null)||$c['secret']==='')fail('Configuração Shopee inválida');
    return $c;
}
function gqlHandle(array $cfg,string $query) {
    $payload=json_encode(['query'=>$query],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
    $ts=time();$id=(string)$cfg['app_id'];$sig=hash('sha256',$id.$ts.$payload.$cfg['secret']);
    $h=curl_init(API);
    curl_setopt_array($h,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$payload,CURLOPT_HTTPHEADER=>['Content-Type: application/json',"Authorization: SHA256 Credential=$id, Timestamp=$ts, Signature=$sig"],CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>40,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true]);
    return $h;
}
function gqlMany(array $cfg,array $queries):array {
    $m=curl_multi_init();$hs=[];
    foreach($queries as $k=>$query){$h=gqlHandle($cfg,$query);$hs[$k]=$h;curl_multi_add_handle($m,$h);}
    try{
        do{$rc=curl_multi_exec($m,$running);if($rc!==CURLM_OK)fail('Falha conexão API');if($running){$n=curl_multi_select($m,1.0);if($n===-1)usleep(100000);}}while($running);
        $out=[];
        foreach($hs as $k=>$h){$raw=curl_multi_getcontent($h);$http=curl_getinfo($h,CURLINFO_HTTP_CODE);if(curl_errno($h)||$http!==200)fail('Falha HTTP Shopee: '.$http);$v=json_decode($raw,true,512,JSON_THROW_ON_ERROR|JSON_BIGINT_AS_STRING);if(!empty($v['errors']))fail('Erro API Shopee '.$v['errors'][0]['extensions']['code']);if(!is_array($v['data']??null))fail('Resposta API sem dados');$out[$k]=$v['data'];}
        return $out;
    }finally{foreach($hs as $h){curl_multi_remove_handle($m,$h);curl_close($h);}curl_multi_close($m);}
}
function gql(array $c,string $q):array {return gqlMany($c,[$q])[0];}
function httpsHost($url,array $hosts):bool {
    if(!is_string($url)||strlen($url)>1500||!filter_var($url,FILTER_VALIDATE_URL)||preg_match('/[\x00-\x20\x7f]/',$url))return false;
    $p=parse_url($url);return ($p['scheme']??'')==='https'&&in_array(strtolower($p['host']??''),$hosts,true)&&!isset($p['user'])&&!isset($p['pass'])&&!isset($p['port']);
}
function identity($url):?array {
    if(!httpsHost($url,['shopee.com.br','www.shopee.com.br']))return null;
    $p=parse_url($url,PHP_URL_PATH)??'';
    if(!preg_match('~^/product/([1-9][0-9]{0,19})/([1-9][0-9]{0,19})(?:/|$)~',$p,$m)&&!preg_match('~-i\.([1-9][0-9]{0,19})\.([1-9][0-9]{0,19})(?:/|$)~',$p,$m))return null;
    return [$m[1],$m[2]];
}
function category(array $r):?string {
    $a=$r['global_category1']??'';$b=$r['global_category2']??'';$c=$r['global_category3']??'';$t=mb_strtolower((string)($r['title']??''));
    if($a==='Computers & Accessories'){
        if($b==='Monitors'&&preg_match('/monitor/u',$t))return 'Monitores';
        if($b==='Laptops'&&preg_match('/notebook|laptop/u',$t))return 'Notebooks';
        if($b==='Desktop Computers')return 'Computadores';
        if($b==='Keyboards & Mice'){if($c==='Keyboards'||preg_match('/^teclado/u',$t))return 'Teclados';if($c==='Mice'||preg_match('/^mouse\b/u',$t))return 'Mouses';}
        if($b==='Desktop & Laptop Components'){
            $map=['Motherboards'=>'Placas-mãe','Processors'=>'Processadores','CPU'=>'Processadores','Graphics Cards'=>'Placas de vídeo','Memory RAM'=>'Memórias RAM','RAM'=>'Memórias RAM','SSD'=>'SSDs','PC Cases'=>'Gabinetes','Hard Drives'=>'HDs'];
            if(isset($map[$c]))return $map[$c];
            if(preg_match('/\bssd\b|solid state/u',$t)&&!preg_match('/adaptador|case|gaveta|cabo/u',$t))return 'SSDs';
            if(preg_match('/^fonte\b.*\b(atx|sfx|[3456789][0-9]{2}w)\b/u',$t)&&!preg_match('/notebook|carregador/u',$t))return 'Fontes';
        }
        if(preg_match('/^mouse\b/u',$t)&&!preg_match('/^mouse\s*pad/u',$t))return 'Mouses';
        if(preg_match('/^teclado\b/u',$t))return 'Teclados';
        if(preg_match('/headset|fone de ouvido/u',$t))return 'Headsets';
        if(preg_match('/^mouse\s*pad/u',$t))return 'Mouse Pads';
        if(preg_match('/^pen\s*drive|^pendrive/u',$t))return 'Pen Drive';
        if(preg_match('/^roteador|^switch de rede|^repetidor wi-fi/u',$t))return 'Dispositivo de Rede';
        return null;
    }
    if($a==='Mobile & Gadgets'){
        if(preg_match('/^(smartphone|celular|telefone celular)\b/u',$t)&&!preg_match('/capa|película|carregador|suporte|cabo|display|tela para/u',$t))return 'Celulares';
        if(preg_match('/^(tablet|ipad)\b/u',$t)&&!preg_match('/capa|película|teclado|suporte/u',$t))return 'Tablets';
        if(preg_match('/^(carregador|cabo usb|película|capa|power bank)\b/u',$t))return 'Acessórios para Smartphones';
        if(preg_match('/^(smartwatch|relógio inteligente)\b/u',$t))return 'Wearables';
    }
    if($a==='Audio'&&preg_match('/^(headset|fone de ouvido|fone bluetooth)\b/u',$t))return 'Headsets';
    if($a==='Home Appliances'&&preg_match('/^(smart tv|televisor|tv smart)\b/u',$t))return 'Smart TVs';
    if($a==='Gaming & Consoles'&&preg_match('/^(console|playstation|xbox|nintendo switch)\b/u',$t)&&!preg_match('/capa|controle|jogo|suporte/u',$t))return 'Consoles';
    return null;
}
function money($v):?string {if(!is_numeric($v)||!is_finite((float)$v)||(float)$v<=0||(float)$v>9999999)return null;return number_format((float)$v,2,'.','');}
function normalizeRow(array $r,string $date):?array {
    $cat=category($r);if(!$cat||($r['condition']??'')!=='New')return null;
    $origin=$r['product_link']??'';$id=identity($origin);if(!$id||$id[1]!==((string)($r['itemid']??'')))return null;
    $title=trim((string)($r['title']??''));if($title===''||mb_strlen($title)>255)return null;
    $models=(string)($r['model_ids']??'');$modelName=trim((string)($r['model_names']??''));
    if(str_contains($models,'|')||str_contains($modelName,'|'))return null;
    $price=money($r['price']??null);$sale=money($r['sale_price']??null);
    if($price===null)return null;if($sale!==null&&(float)$sale<=(float)$price)$price=$sale;
    $img=$r['image_link']??'';if(!httpsHost($img,['cf.shopee.com.br','down-br.img.susercontent.com','cf.shopee.com.br']))return null;
    $spec=['Categoria do anúncio'=>$cat];if($modelName!==''&&mb_strlen($modelName)<=500)$spec['Modelo anunciado']=$modelName;
    if(preg_match('/\b(\d+(?:[.,]\d+)?)\s*Hz\b/iu',$title,$m))$spec['Frequência anunciada']=$m[1].' Hz';
    if(preg_match('/\b(\d+(?:[.,]\d+)?)\s*(GB|TB)\b/iu',$title,$m))$spec['Capacidade citada no título']=$m[1].' '.strtoupper($m[2]);
    $brand='';if(preg_match('/\b(Samsung|Motorola|Xiaomi|Lenovo|ASUS|Acer|Dell|Kingston|Logitech|Corsair|MSI|ASRock|AOC|Intel|AMD|Redragon|HyperX|HP)\b/iu',$title,$m))$brand=$m[1];
    $uses=[];if(preg_match('/\bgamer\b|\bgaming\b/iu',$title))$uses[]='Jogos';
    return ['shop_id'=>$id[0],'item_id'=>$id[1],'name'=>$title,'category'=>$cat,'brand'=>$brand,'image'=>$img,'imageKind'=>'Foto do produto','source'=>$origin,'specs'=>$spec,'uses'=>$uses,'note'=>'Oferta oficial do catálogo de afiliados Shopee. Confira a variante, condição, compatibilidade, preço e disponibilidade na loja.','articles'=>[],'price'=>$price,'price_date'=>$date,'seller'=>mb_substr((string)($r['shop_name']??''),0,100)];
}
function existing(PDO $db):array {
    $known=[];$links=[];
    foreach($db->query('SELECT shop_id,item_id FROM tf_shopee_pilot') as $x)$known[$x['shop_id'].':'.$x['item_id']]=true;
    foreach($db->query("SELECT product_id,url FROM tf_manual_offers WHERE LOWER(store)='shopee'") as $x){$links[$x['url']]=true;if(preg_match('/^shopee-(\d+)-(\d+)$/',$x['product_id'],$m))$known[$m[1].':'.$m[2]]=true;}
    foreach($db->query("SELECT url FROM tf_link_inbox WHERE LOWER(store)='shopee'") as $x){$links[$x['url']]=true;$id=identity($x['url']);if($id)$known[implode(':',$id)]=true;}
    return [$known,$links];
}
function progress(array $stats,string $phase):void {$stats['status']=$phase;$stats['updated_at']=gmdate('c');privateWrite(RUN,$stats);echo json_encode($stats,JSON_UNESCAPED_UNICODE).PHP_EOL;flush();}
function preview(array $cfg,PDO $db):void {
    if(is_file(__DIR__.'/'.PREVIEW))fail('Prévia já existe; não sobrescrever automaticamente');
    [$known,$links]=existing($db);$all=gql($cfg,'{listItemFeeds(feedMode:FULL){feeds{datafeedId datafeedName referenceId totalCount date feedMode}}}')['listItemFeeds']['feeds']??[];
    $f=array_values(array_filter($all,fn($x)=>in_array($x['datafeedName']??'',['Shopee Brasil - 2022','Shopee Oficial BR - 2022'],true)&&($x['feedMode']??'')==='FULL'&&preg_match('/^\d{4}-\d{2}-\d{2}$/',$x['date']??'')));
    if(!$f)fail('Nenhum feed permitido');
    usort($f,fn($a,$b)=>(int)$a['totalCount']<=>(int)$b['totalCount']);
    $items=[];$pages=0;$scanned=0;$stats=['target'=>LIMIT_NEW,'pages'=>0,'scanned'=>0,'eligible'=>0,'links'=>0];
    progress($stats,'collecting');
    foreach($f as $feed){
        $id=json_encode($feed['datafeedId'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);$total=(int)$feed['totalCount'];
        for($offset=0;$offset<$total&&$pages<MAX_PAGES&&count($items)<LIMIT_NEW;$offset+=4*PAGE_SIZE){
            $queries=[];for($k=0;$k<4&&$offset+$k*PAGE_SIZE<$total&&$pages+count($queries)<MAX_PAGES;$k++){$o=$offset+$k*PAGE_SIZE;$queries[$o]='{getItemFeedData(datafeedId:'.$id.',offset:'.$o.',limit:'.PAGE_SIZE.'){rows{columns}}}';}
            $res=gqlMany($cfg,$queries);$pages+=count($res);
            foreach($res as $page){$rows=$page['getItemFeedData']['rows']??null;if(!is_array($rows))fail('Página sem lista');$scanned+=count($rows);foreach($rows as $x){$r=json_decode((string)($x['columns']??''),true,512,JSON_THROW_ON_ERROR|JSON_BIGINT_AS_STRING);if(!is_array($r))continue;$p=normalizeRow($r,$feed['date']);if(!$p)continue;$key=$p['shop_id'].':'.$p['item_id'];if(isset($known[$key])||isset($items[$key]))continue;$items[$key]=$p;if(count($items)>=LIMIT_NEW)break 2;}}
            $stats=['target'=>LIMIT_NEW,'pages'=>$pages,'scanned'=>$scanned,'eligible'=>count($items),'links'=>0];progress($stats,'collecting');
        }
        if(count($items)>=LIMIT_NEW||$pages>=MAX_PAGES)break;
    }
    if(!$items)fail('Nenhuma oferta elegível encontrada');
    $items=array_values($items);$out=[];$stats['eligible']=count($items);
    for($i=0;$i<count($items);$i+=8){
        $chunk=array_slice($items,$i,8);$q=[];foreach($chunk as $k=>$p)$q[]='p'.$k.':generateShortLink(input:{originUrl:'.json_encode($p['source'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES).',subIds:["mmt","techfinder"]}){shortLink}';
        $data=gql($cfg,'mutation{'.implode(' ',$q).'}');
        foreach($chunk as $k=>$p){$u=$data['p'.$k]['shortLink']??null;if(!httpsHost($u,['s.shopee.com.br'])||isset($links[$u]))continue;$p['url']=$u;$links[$u]=true;$out[]=$p;}
        $stats['links']=count($out);if($i%40===0||$i+8>=count($items))progress($stats,'generating_links');
    }
    if(!$out)fail('Nenhum link de afiliado gerado e validado');
    privateWrite(PREVIEW,['schema'=>1,'generated_at'=>gmdate('c'),'target'=>LIMIT_NEW,'stats'=>$stats,'items'=>$out]);
    $stats['preview_sha256']=hash_file('sha256',__DIR__.'/'.PREVIEW);$cats=[];foreach($out as $p)$cats[$p['category']]=($cats[$p['category']]??0)+1;$stats['categories']=$cats;
    progress($stats,'ready_for_review');
}
function applyPreview(PDO $db,string $expected):void {
    $file=__DIR__.'/'.PREVIEW;if(!is_file($file)||is_link($file)||(fileperms($file)&0077)!==0||!preg_match('/^[a-f0-9]{64}$/',$expected)||!hash_equals($expected,hash_file('sha256',$file)))fail('Prévia não validada');
    $preview=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR|JSON_BIGINT_AS_STRING);$items=$preview['items']??[];
    if(!is_array($items)||!count($items)||count($items)>LIMIT_NEW||time()-strtotime($preview['generated_at']??'')>3*86400)fail('Prévia inválida ou vencida');
    if((int)$db->query("SELECT GET_LOCK('mmt_tf_link_inbox_add',5)")->fetchColumn()!==1)fail('Fila ocupada');
    try{
        $db->beginTransaction();[$known,$links]=existing($db);
        $product=$db->prepare('INSERT INTO tf_manual_products(id,payload,active) VALUES(?,?,1)');
        $offer=$db->prepare('INSERT INTO tf_manual_offers(product_id,store,url,price,price_date,condition_label,affiliate,active) VALUES(?,?,?,?,?,?,1,1)');
        $exists=$db->prepare('SELECT COUNT(*) FROM tf_manual_products WHERE id=?');$urlExists=$db->prepare('SELECT COUNT(*) FROM tf_manual_offers WHERE url=?');$added=[];$skip=0;
        foreach($items as $p){$key=$p['shop_id'].':'.$p['item_id'];$id='shopee-'.$p['shop_id'].'-'.$p['item_id'];$source=identity($p['source']);if(!$source||implode(':',$source)!==$key||!httpsHost($p['url'],['s.shopee.com.br'])||!httpsHost($p['image'],['cf.shopee.com.br','down-br.img.susercontent.com']))fail('Prévia alterada');
            $exists->execute([$id]);$urlExists->execute([$p['url']]);if(isset($known[$key])||isset($links[$p['url']])||$exists->fetchColumn()||$urlExists->fetchColumn()){$skip++;continue;}
            $payload=array_intersect_key($p,array_flip(['name','category','brand','image','imageKind','source','specs','uses','note','articles']));
            $product->execute([$id,json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);
            $offer->execute([$id,'Shopee',$p['url'],$p['price'],$p['price_date'],'Novo — preço do feed; confirme estoque e variante na loja']);
            $added[]=$id;$known[$key]=true;$links[$p['url']]=true;
        }
        // Journal and immutable preview allow a narrowly scoped rollback, without touching the pilot or Awin.
        privateWrite('shopee-bulk-apply-journal-20261226.json',['preview_sha256'=>$expected,'planned_ids'=>$added,'status'=>'before_commit','timestamp'=>gmdate('c')]);
        $db->commit();privateWrite('shopee-bulk-apply-result-20261226.json',['added'=>count($added),'skipped'=>$skip,'ids'=>$added,'timestamp'=>gmdate('c')]);echo 'PUBLISHED='.count($added).' SKIPPED='.$skip.PHP_EOL;
    }finally{if($db->inTransaction())$db->rollBack();$db->query("SELECT RELEASE_LOCK('mmt_tf_link_inbox_add')");}
}
try{
    chdir(__DIR__);require_once __DIR__.'/public_html/tech-finder/manual.php';$db=tf_manual_pdo();
    $lock=fopen(__DIR__.'/shopee-bulk-20261226.lock','c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))fail('Processo já em execução');
    $action=$argv[1]??'';
    if($action==='preview')preview(config(),$db);
    elseif($action==='apply')applyPreview($db,$argv[2]??'');
    else fail('Use preview ou apply com hash da prévia');
}catch(Throwable $e){
    // Generic errors; never emit SQL details, signature, secret, or raw API response.
    $msg=$e instanceof PDOException?'Erro de banco de dados':($e instanceof RuntimeException?$e->getMessage():'Falha de execução');
    if(($argv[1]??'')==='preview')privateWrite(RUN,['status'=>'failed','error'=>$msg,'updated_at'=>gmdate('c')]);
    fwrite(STDERR,$msg.PHP_EOL);exit(1);
}
