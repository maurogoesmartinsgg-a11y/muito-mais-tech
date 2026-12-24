<?php
declare(strict_types=1);
// CLI only. Never call through the public website.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
const SHOPEE_ENDPOINT = 'https://open-api.affiliate.shopee.com.br/graphql';
const SHOPEE_LIMIT = 20;
umask(0077);

function shopee_header(string $id, string $secret, int $ts, string $payload): string {
    return 'Authorization: SHA256 Credential='.$id.', Timestamp='.$ts.', Signature='.hash('sha256',$id.$ts.$payload.$secret);
}
function shopee_json(array $v): string {
    return json_encode($v, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
}
function shopee_private_read(string $path): array {
    if (!is_file($path) || is_link($path) || (fileperms($path)&0077)!==0)
        throw new RuntimeException('Arquivo privado ausente ou permissões incorretas (use 600).');
    $v=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR|JSON_BIGINT_AS_STRING);
    if (!is_array($v)) throw new RuntimeException('JSON privado inválido.');
    return $v;
}
function shopee_call(array $cfg,string $query): array {
    $id=$cfg['app_id']??null;$secret=$cfg['secret']??null;
    if(!is_string($id)||!preg_match('/^[0-9]+$/D',$id)||!is_string($secret)||$secret===''||strlen($secret)>256||preg_match('/[\r\n]/',$secret))
        throw new RuntimeException('Credenciais privadas inválidas.');
    if(!function_exists('curl_init')) throw new RuntimeException('PHP cURL indisponível.');
    $payload=shopee_json(['query'=>$query]);
    $ch=curl_init(SHOPEE_ENDPOINT);$raw='';$oversize=false;
    curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$payload,
        CURLOPT_HTTPHEADER=>[shopee_header($id,$secret,time(),$payload),'Content-Type: application/json','Accept: application/json'],
        CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>40,CURLOPT_FOLLOWLOCATION=>false,
        CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_SSL_VERIFYPEER=>true,
        CURLOPT_WRITEFUNCTION=>static function($ch,string $chunk)use(&$raw,&$oversize):int{
            if(strlen($raw)+strlen($chunk)>2*1024*1024){$oversize=true;return 0;}
            $raw.=$chunk;return strlen($chunk);
        }]);
    $ok=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
    if($oversize||$ok===false||$status!==200)throw new RuntimeException('Falha de comunicação Shopee (HTTP '.$status.').');
    $response=json_decode($raw,true,512,JSON_THROW_ON_ERROR|JSON_BIGINT_AS_STRING);
    if(!is_array($response)||!empty($response['errors'])){
        $code=$response['errors'][0]['extensions']['code']??0;
        throw new RuntimeException('Shopee rejeitou a solicitação (código '.(int)$code.'). Nenhum produto será gravado.');
    }
    if(!is_array($response['data']??null))throw new RuntimeException('Resposta sem dados.');
    return $response['data'];
}
function shopee_url($v,bool $affiliate=false): bool {
    if(!is_string($v)||strlen($v)>1500||preg_match('/[\x00-\x20\x7f]/',$v)||!filter_var($v,FILTER_VALIDATE_URL))return false;
    $p=parse_url($v); if(!is_array($p)||($p['scheme']??'')!=='https'||isset($p['user'])||isset($p['pass'])||isset($p['port']))return false;
    $h=strtolower($p['host']??'');
    return $h==='shopee.com.br'||$h==='www.shopee.com.br'||($affiliate&&in_array($h,['s.shopee.com.br','shope.ee','www.shopee.ee'],true));
}
function shopee_identity($url): string {
    if(!shopee_url($url))return '';
    $path=parse_url($url,PHP_URL_PATH)??'';
    if(preg_match('~^/product/([0-9]+)/([0-9]+)(?:/|$)~',$path,$m)||preg_match('~-i\.([0-9]+)\.([0-9]+)(?:/|$)~',$path,$m))return $m[1].':'.$m[2];
    return '';
}
function shopee_id($v): string {
    if(!is_int($v)&&!is_string($v))return '';
    $v=(string)$v;return preg_match('/^[1-9][0-9]{0,19}$/D',$v)?$v:'';
}
function shopee_price($v): ?string {
    return (is_string($v)||is_int($v))&&preg_match('/^[0-9]{1,10}(?:\.[0-9]{1,2})?$/D',(string)$v)?(string)$v:null;
}
function shopee_normalize(array $n,string $keyword): ?array {
    $shop=shopee_id($n['shopId']??null);$item=shopee_id($n['itemId']??null);
    $name=$n['productName']??null;$origin=$n['productLink']??null;$offer=$n['offerLink']??null;
    if(!$shop||!$item||!is_string($name)||trim($name)===''||strlen($name)>1020||
        !shopee_url($origin)||!shopee_url($offer,true)||$origin===$offer)return null;
    if(function_exists('mb_strlen')?mb_strlen($name,'UTF-8')>255:strlen($name)>255)return null;
    $originId=shopee_identity($origin);if($originId!==''&&$originId!==$shop.':'.$item)return null;
    $end=$n['periodEndTime']??null;$start=$n['periodStartTime']??null;
    if(is_numeric($end)&&(int)$end>0&&(int)$end<=time())return null;
    if(is_numeric($start)&&(int)$start>time())return null;
    $min=shopee_price($n['priceMin']??null);$max=shopee_price($n['priceMax']??null);
    if($min!==null&&$max!==null&&(float)$min>(float)$max){$min=null;$max=null;}
    return ['shop_id'=>$shop,'item_id'=>$item,'name'=>$name,'source'=>$origin,'url'=>$offer,
        'price_min'=>$min,'price_max'=>$max,'keyword'=>$keyword,
        'image'=>is_string($n['imageUrl']??null)&&filter_var($n['imageUrl'],FILTER_VALIDATE_URL)&&parse_url($n['imageUrl'],PHP_URL_SCHEME)==='https'?$n['imageUrl']:null,
        'seller'=>is_string($n['shopName']??null)?$n['shopName']:null,
        'rating'=>is_string($n['ratingStar']??null)?$n['ratingStar']:null,'sales'=>is_int($n['sales']??null)?$n['sales']:null,
        'commission_rate'=>is_string($n['commissionRate']??null)?$n['commissionRate']:null,
        'category_ids'=>is_array($n['productCatIds']??null)?$n['productCatIds']:[],
        'period_start'=>is_numeric($start)?(int)$start:null,'period_end'=>is_numeric($end)?(int)$end:null,
        'availability'=>'unknown','technical_specs'=>null,'review_required'=>true];
}
function shopee_query(string $keyword): string {
    return '{productOfferV2(keyword:'.json_encode($keyword,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).',sortType:1,page:1,limit:20){nodes{shopId itemId productName productLink offerLink imageUrl priceMin priceMax productCatIds shopName ratingStar sales commissionRate periodStartTime periodEndTime} pageInfo{hasNextPage}}}';
}
function shopee_preview(array $cfg): array {
    $groups=[];
    foreach(['processador ryzen','placa mãe','memória ram','ssd nvme'] as $keyword){
        $data=shopee_call($cfg,shopee_query($keyword));
        $nodes=$data['productOfferV2']['nodes']??null;
        if(!is_array($nodes))throw new RuntimeException('Lista de produtos ausente.');
        $group=[];foreach($nodes as $n){if(is_array($n)&&($p=shopee_normalize($n,$keyword)))$group[]=$p;}
        $groups[]=$group;
    }
    $seen=[];$urls=[];$all=[];
    for($i=0;$i<20&&count($all)<SHOPEE_LIMIT;$i++)foreach($groups as $g){
        if(!isset($g[$i])||count($all)>=SHOPEE_LIMIT)continue;
        $p=$g[$i];$key=$p['shop_id'].':'.$p['item_id'];
        if(isset($seen[$key])||isset($urls[$p['url']]))continue;
        $seen[$key]=true;$urls[$p['url']]=true;$all[]=$p;
    }
    if(!$all)throw new RuntimeException('Nenhuma oferta elegível retornou. Nada será gravado.');
    return ['source'=>'shopee','generated_at'=>gmdate('c'),'review_required'=>true,'products'=>$all];
}
function shopee_write(string $path,array $data): void {
    if(file_exists($path)||is_link($path))throw new RuntimeException('Já existe uma prévia; arquive-a antes de gerar outra.');
    $tmp=tempnam(dirname($path),'mmt-shopee-');if($tmp===false)throw new RuntimeException('Não foi possível criar arquivo privado.');
    try{
        chmod($tmp,0600);$json=shopee_json($data)."\n";
        if(file_put_contents($tmp,$json)!==strlen($json)||!link($tmp,$path))throw new RuntimeException('Não foi possível salvar a prévia.');
    }finally{unlink($tmp);}
}
function shopee_queue(PDO $db,array $preview): array {
    $products=$preview['products']??null;
    $created=strtotime((string)($preview['generated_at']??''));
    if(($preview['source']??null)!=='shopee'||!is_array($products)||!$products||count($products)>SHOPEE_LIMIT||!$created||$created>time()||time()-$created>86400)
        throw new RuntimeException('Prévia inválida ou vencida. Gere outra.');
    // Requires explicit backup confirmation. No writes to public product tables.
    $db->exec("CREATE TABLE IF NOT EXISTS tf_shopee_pilot (shop_id VARCHAR(20) NOT NULL,item_id VARCHAR(20) NOT NULL,inbox_id BIGINT UNSIGNED NOT NULL,payload LONGTEXT NOT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(shop_id,item_id),UNIQUE KEY(inbox_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    if((int)$db->query("SELECT GET_LOCK('mmt_tf_link_inbox_add',5)")->fetchColumn()!==1)throw new RuntimeException('Fila ocupada.');
    $added=0;$skipped=0;
    try{
        $db->beginTransaction();
        $old=$db->query('SELECT shop_id,item_id FROM tf_shopee_pilot FOR UPDATE')->fetchAll();
        $known=[];$urls=[];foreach($old as $x)$known[$x['shop_id'].':'.$x['item_id']]=true;
        $remember=static function($url)use(&$known,&$urls):void{
            if(!is_string($url)||$url==='')return;
            $urls[$url]=true;$key=shopee_identity($url);if($key!=='')$known[$key]=true;
        };
        foreach(['tf_link_inbox','tf_manual_offers'] as $table)foreach($db->query('SELECT url FROM '.$table) as $row)$remember($row['url']);
        foreach(tf_manual_base($db) as $p){$remember($p['offer']??null);$remember($p['source']??null);}
        $ins=$db->prepare("INSERT INTO tf_link_inbox(store,product_name,url,url_hash,price,price_date,status) VALUES(?,?,?,?,NULL,NULL,'pending')");
        $meta=$db->prepare('INSERT INTO tf_shopee_pilot(shop_id,item_id,inbox_id,payload) VALUES(?,?,?,?)');
        foreach($products as $p){
            if(!is_array($p))throw new RuntimeException('Registro inválido.');
            $shop=shopee_id($p['shop_id']??null);$item=shopee_id($p['item_id']??null);$key=$shop.':'.$item;
            $name=$p['name']??null;$url=$p['url']??null;$source=$p['source']??null;
            if(!$shop||!$item||!is_string($name)||trim($name)===''||strlen($name)>1020||
                (function_exists('mb_strlen')?mb_strlen($name,'UTF-8')>255:strlen($name)>255)||
                !shopee_url($source)||!shopee_url($url,true)||$source===$url)
                throw new RuntimeException('Registro inválido na prévia.');
            $originId=shopee_identity($source);if($originId!==''&&$originId!==$key)throw new RuntimeException('Identidade do produto divergente.');
            if((is_int($p['period_end']??null)&&$p['period_end']>0&&$p['period_end']<=time())||
                (is_int($p['period_start']??null)&&$p['period_start']>time())||
                count($old)+$added>=SHOPEE_LIMIT||isset($known[$key])||isset($urls[$url])||isset($urls[$source])){$skipped++;continue;}
            $ins->execute(['Shopee',$name,$url,hash('sha256',$url)]);
            $meta->execute([$shop,$item,(string)$db->lastInsertId(),shopee_json($p)]);
            $known[$key]=true;$remember($url);$remember($source);$added++;
        }
        $db->commit();return ['added'=>$added,'skipped'=>$skipped,'published'=>0];
    }finally{if($db->inTransaction())$db->rollBack();$db->query("SELECT RELEASE_LOCK('mmt_tf_link_inbox_add')");}
}
function shopee_selftest(): void {
    $payload='{"query":"{\nbrandOffer{\n    nodes{\n        commissionRate\n        offerName\n    }\n}\n}"}';
    $expected='dc88d72feea70c80c52c3399751a7d34966763f51a7f056aa070a5e9df645412';
    if(strpos(shopee_header('123456','demo',1577836800,$payload),$expected)===false)throw new RuntimeException('Assinatura divergente.');
    if(shopee_identity('https://shopee.com.br/teste-i.123.456')!=='123:456'||shopee_url('https://shopee.com.br.evil.invalid/x',true))throw new RuntimeException('Validação URL falhou.');
    $n=['shopId'=>123,'itemId'=>456,'productName'=>'Teste sintético','productLink'=>'https://shopee.com.br/product/123/456','offerLink'=>'https://shope.ee/teste-sintetico','priceMin'=>'10.00','priceMax'=>'20.00'];
    $p=shopee_normalize($n,'teste');
    if(!$p||$p['url']!==$n['offerLink']||$p['availability']!=='unknown'||$p['price_min']!=='10.00')throw new RuntimeException('Normalização falhou.');
    $n['periodEndTime']=time()-1;if(shopee_normalize($n,'teste')!==null)throw new RuntimeException('Oferta expirada aceita.');
    echo "Autoteste local concluído (sem rede e sem banco).\n";
}
try{
    $root=dirname(__DIR__,3);
    $previewPath=$root.'/shopee-pilot-review.json';
    $mode=$argv[1]??'';
    if($mode==='self-test'){shopee_selftest();exit(0);}
    if($mode==='preview'){
        $config=shopee_private_read($root.'/shopee-private.json');
        $preview=shopee_preview($config);
        shopee_write($previewPath,$preview);
        echo count($preview['products'])." oferta(s) em prévia privada. Nenhuma alteração no banco.\n";
    }elseif($mode==='queue'&&($argv[2]??'')==='--confirm-backup-and-review'){
        $preview=shopee_private_read($previewPath);
        require_once dirname(__DIR__).'/manual.php';
        echo shopee_json(shopee_queue(tf_manual_pdo(),$preview))."\n";
    }else{echo "Uso: php shopee-pilot.php self-test | preview | queue --confirm-backup-and-review\n";exit(2);}
}catch(Throwable $e){
    // Never echo raw upstream responses, exception traces, SQL, or credentials.
    fwrite(STDERR,($e instanceof RuntimeException && !($e instanceof PDOException)?$e->getMessage():'Falha no piloto; consulte o administrador.')."\n");
    exit(1);
}
