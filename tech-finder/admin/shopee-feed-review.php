<?php
declare(strict_types=1);
// CLI imports the approved private feed batch; authenticated index.php only renders its history.
function mmt_shopee_origin($url): ?array {
    if (!is_string($url) || strlen($url)>1500 || !filter_var($url,FILTER_VALIDATE_URL)) return null;
    $p=parse_url($url);
    if (($p['scheme']??'')!=='https'||!in_array($p['host']??'',['shopee.com.br','www.shopee.com.br'],true)||isset($p['user'])||isset($p['port'])) return null;
    $path=$p['path']??'';
    if (!preg_match('~^/product/([1-9][0-9]{0,19})/([1-9][0-9]{0,19})(?:/|$)~',$path,$m)&&!preg_match('~-i\\.([1-9][0-9]{0,19})\\.([1-9][0-9]{0,19})(?:/|$)~',$path,$m)) return null;
    return [$m[1],$m[2]];
}
function mmt_shopee_link($url): bool {
    return is_string($url)&&strlen($url)<=1500&&filter_var($url,FILTER_VALIDATE_URL)&&parse_url($url,PHP_URL_SCHEME)==='https'&&parse_url($url,PHP_URL_HOST)==='s.shopee.com.br'&&parse_url($url,PHP_URL_USER)===null&&parse_url($url,PHP_URL_PORT)===null;
}
function\x20mmt_shopee_image($url):\x20?string\x20{
\x20\x20\x20\x20if(!is_string($url)||strlen($url)>2000||preg_match('/[\x00-\x20\x7f]/',$url)||!filter_var($url,FILTER_VALIDATE_URL))return\x20null;
\x20\x20\x20\x20$p=parse_url($url);
\x20\x20\x20\x20if(!is_array($p)||($p['scheme']??'')!=='https'||isset($p['user'])||isset($p['pass'])||isset($p['port']))return\x20null;
\x20\x20\x20\x20$host=strtolower($p['host']??'');
\x20\x20\x20\x20foreach(['susercontent.com','shopeemobile.com','shopee.com.br']\x20as\x20$domain){
\x20\x20\x20\x20\x20\x20\x20\x20if($host===$domain||substr($host,-strlen('.'.$domain))==='.'\x20.\x20$domain)return\x20$url;
\x20\x20\x20\x20}
\x20\x20\x20\x20return\x20null;
}
function mmt_shopee_feed_import(): void {
    $root=dirname(__DIR__,3);$path=$root.'/shopee-review-affiliate-20261223.json';
    if(!is_file($path)||is_link($path)||(fileperms($path)&0077)!==0)throw new RuntimeException('Arquivo privado indisponível.');
    $rows=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR|JSON_BIGINT_AS_STRING);
    if(!is_array($rows)||count($rows)!==20)throw new RuntimeException('Lote deve conter exatamente 20 itens.');
    $items=[];$links=[];
    foreach($rows as $r){
        $origin=$r['product_link']??null;$id=mmt_shopee_origin($origin);$url=$r['affiliate_link']??null;$name=trim((string)($r['title']??''));
        $raw=$r['price']??null;
        if(!$id||$id[1]!==(string)($r['itemid']??'')||!mmt_shopee_link($url)||$name===''||mb_strlen($name)>255||($r['global_category1']??'')!=='Computers & Accessories'||!is_numeric($raw)||!is_finite((float)$raw)||(float)$raw<=0||(float)$raw>9999999999)throw new RuntimeException('Registro inválido; nada importado.');
        $key=implode(':',$id);if(isset($items[$key])||isset($links[$url]))throw new RuntimeException('Duplicidade interna; nada importado.');
        $links[$url]=true;$items[$key]=['shop_id'=>$id[0],'item_id'=>$id[1],'name'=>$name,'source'=>$origin,'url'=>$url,'price'=>number_format((float)$raw,2,'.',''),'price_date'=>'2026-12-23','category'=>'Computers & Accessories','seller'=>(string)($r['shop_name']??''),'image'=>(string)($r['image_link']??''),'review_required'=>true];
    }
    require_once dirname(__DIR__).'/manual.php';
    $db=tf_manual_pdo();
    $db->exec("CREATE TABLE IF NOT EXISTS tf_shopee_pilot (shop_id VARCHAR(20) NOT NULL,item_id VARCHAR(20) NOT NULL,inbox_id BIGINT UNSIGNED NOT NULL,payload LONGTEXT NOT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(shop_id,item_id),UNIQUE KEY(inbox_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    if((int)$db->query("SELECT GET_LOCK('mmt_tf_link_inbox_add',5)")->fetchColumn()!==1)throw new RuntimeException('Fila ocupada.');
    try{
        $db->beginTransaction();$old=$db->query('SELECT shop_id,item_id FROM tf_shopee_pilot FOR UPDATE')->fetchAll();$known=[];$seen=[];
        foreach($old as $x)$known[$x['shop_id'].':'.$x['item_id']]=true;
        $remember=static function($url)use(&$known,&$seen):void{if(!is_string($url)||$url==='')return;$seen[$url]=true;$id=mmt_shopee_origin($url);if($id)$known[implode(':',$id)]=true;};
        foreach(['tf_link_inbox','tf_manual_offers'] as $table)foreach($db->query('SELECT url FROM '.$table) as $row)$remember($row['url']);
        foreach(tf_manual_base($db) as $p){$remember($p['offer']??null);$remember($p['source']??null);}
        $ins=$db->prepare("INSERT INTO tf_link_inbox(store,product_name,url,url_hash,price,price_date,status) VALUES(?,?,?,?,?,?,'pending')");
        $meta=$db->prepare('INSERT INTO tf_shopee_pilot(shop_id,item_id,inbox_id,payload) VALUES(?,?,?,?)');
        $added=0;$skipped=0;
        foreach($items as $key=>$p){
            if(count($old)+$added>=20||isset($known[$key])||isset($seen[$p['url']])||isset($seen[$p['source']])){$skipped++;continue;}
            $ins->execute(['Shopee',$p['name'],$p['url'],hash('sha256',$p['url']),$p['price'],$p['price_date']]);
            $meta->execute([$p['shop_id'],$p['item_id'],(string)$db->lastInsertId(),json_encode($p,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)]);
            $added++;$known[$key]=true;$remember($p['url']);$remember($p['source']);
        }
        $db->commit();echo "ADDED=$added SKIPPED=$skipped PUBLISHED=0\n";
    }finally{if($db->inTransaction())$db->rollBack();$db->query("SELECT RELEASE_LOCK('mmt_tf_link_inbox_add')");}
}
if(PHP_SAPI==='cli'){
    if(($argv[1]??'')!=='import-reviewed-feed'){echo "Use import-reviewed-feed.\n";exit(2);}
    try{mmt_shopee_feed_import();}catch(Throwable $e){fwrite(STDERR,"Importação interrompida: ".($e instanceof RuntimeException&&!($e instanceof PDOException)?$e->getMessage():'consulte administrador')."\n");exit(1);}return;
}
if(($authorized??false)!==true||realpath($_SERVER['SCRIPT_FILENAME']??'')!==realpath(__DIR__.'/index.php')){http_response_code(404);exit;}
try{$shopeeRows=$db->query("SELECT p.payload,p.inbox_id,i.status,i.price,i.price_date FROM tf_shopee_pilot p JOIN tf_link_inbox i ON i.id=p.inbox_id ORDER BY i.id DESC")->fetchAll();}catch(Throwable $e){$shopeeRows=[];}
?>
<section class="panel" id="shopee-piloto">
<h2>Shopee — piloto de revisão (<?=count($shopeeRows)?> / 20)</h2>
<p>Catálogo oficial consultado em 23/12/2026. Os produtos são pendências da caixa de entrada, sem publicação automática. Preços do feed, sujeitos a alteração. Comissão efetiva e estoque não confirmados.</p>
<?php if(!$shopeeRows):?><p>Nenhum produto na fila.</p><?php endif;?>
<?php foreach($shopeeRows as $row): $p=json_decode($row['payload'],true);if(!is_array($p))continue;?>
<details class="offer"><summary><?=h($p['name']??'')?> · #<?=h($row['inbox_id'])?> · <?=h($row['status'])?></summary>
<p>Preço do feed: R$ <?=h(number_format((float)($row['price']??0),2,',','.'))?> · <?=h($row['price_date']??'')?></p>
<p>Loja: <?=h($p['seller']??'')?> · ID: <?=h($p['item_id']??'')?></p>
<?php $image=mmt_shopee_image($p['image']??null); $source=$p['source']??null; $validOrigin=mmt_shopee_origin($source); ?>
<?php if($image!==null):?><p><img src="<?=h($image)?>" alt="<?=h($p['name']??'Produto Shopee')?>" width="180" height="180" loading="lazy" decoding="async" referrerpolicy="no-referrer"></p><?php else:?><p>Imagem ausente ou endereço não reconhecido — revisar antes de publicar.</p><?php endif;?>
<?php if($validOrigin):?><p><a href="<?=h($source)?>" target="_blank" rel="noopener noreferrer">Conferir anúncio original</a></p><?php endif;?>
<?php if(mmt_shopee_link($p['url']??null)):?><p><a href="<?=h($p['url'])?>" target="_blank" rel="noopener noreferrer sponsored">Link de afiliado Shopee</a></p><p>Link no formato esperado; confira se leva ao mesmo produto. A atribuição da comissão depende da Shopee.</p><?php else:?><p>Link de afiliado ausente ou inválido — não publicar.</p><?php endif;?>
</details>
<?php endforeach;?>
<a class="button secondary" href="?view=inbox&amp;status=pending">Revisar na caixa de entrada</a>
</section>
