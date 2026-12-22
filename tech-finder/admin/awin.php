<?php
declare(strict_types=1);
// Private pilot, invoked only after ADMIN authentication and CSRF validation.
const TF_AWIN_LIMIT = 20;
const TF_AWIN_PUBLISHER = '3194314';
const TF_AWIN_MERCHANT = '17729';
const TF_AWIN_FEED = '46967';
const TF_AWIN_FILE_MAX = 12 * 1024 * 1024;
const TF_AWIN_CSV_MAX = 48 * 1024 * 1024;
const TF_AWIN_GROUPS = ['Hardware', 'Computadores', 'Periféricos', 'Celular & Smartphone'];

function tf_awin_config_path(): string {
    return dirname(__DIR__, 3).'/techfinder-awin-feed.txt';
}
function tf_awin_https(string $url, array $hosts): bool {
    $p = parse_url($url);
    return strlen($url)<=1500 && filter_var($url,FILTER_VALIDATE_URL)!==false && is_array($p)
        && ($p['scheme']??'')==='https' && in_array(strtolower($p['host']??''),$hosts,true)
        && !isset($p['user'],$p['pass']) && !isset($p['user']) && !isset($p['pass']) && !isset($p['port']);
}
function tf_awin_identity(string $url): string {
    if (tf_awin_https($url,['kabum.com.br','www.kabum.com.br'])) {
        return preg_match('~^/produto/([0-9]+)(?:/|$)~',parse_url($url,PHP_URL_PATH)??'',$m) ? 'kabum:'.$m[1] : '';
    }
    if (tf_awin_https($url,['awin1.com','www.awin1.com']) && parse_url($url,PHP_URL_PATH)==='/pclick.php') {
        parse_str(parse_url($url,PHP_URL_QUERY)??'', $q);
        if (($q['m']??null)===TF_AWIN_MERCHANT && is_string($q['p']??null) && preg_match('/^\d+$/D',$q['p'])) return 'awin:'.$q['p'];
    }
    return '';
}
function tf_awin_feed_url(string $url): bool {
    if (!tf_awin_https($url,['productdata.awin.com']) || parse_url($url,PHP_URL_QUERY)!==null || parse_url($url,PHP_URL_FRAGMENT)!==null) return false;
    // Fixed provider, account's specific feed and expected CSV parameters. No redirect or arbitrary URL.
    return (bool)preg_match('~^/datafeed/download/apikey/[A-Za-z0-9_-]+/language/pt/fid/46967/rid/0/hasEnhancedFeeds/[01]/columns/[A-Za-z0-9_,]+/format/csv/delimiter/(?:%2[cC]|,)/compression/gzip/adultcontent/0/?$~D',parse_url($url,PHP_URL_PATH)??'');
}
function tf_awin_download() {
    $config=tf_awin_config_path();
    if (!is_readable($config)) throw new InvalidArgumentException('Configure o novo endereço do feed em arquivo privado da hospedagem.');
    $url=trim((string)file_get_contents($config,false,null,0,4096));
    if (!tf_awin_feed_url($url)) throw new InvalidArgumentException('Endereço do feed inválido. Confira o formato CSV, vírgula, GZIP e conteúdo adulto desativado.');
    if (!function_exists('curl_init')) throw new InvalidArgumentException('A extensão cURL precisa estar disponível no PHP.');
    $tmp=tmpfile();
    if (!$tmp) throw new RuntimeException('Temporary storage unavailable.');
    $ch=curl_init($url);
    $bytes=0;
    curl_setopt_array($ch,[
      CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_CONNECTTIMEOUT=>8,
      CURLOPT_TIMEOUT=>45,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
      CURLOPT_WRITEFUNCTION=>static function($ch,string $chunk)use($tmp,&$bytes):int{
        $bytes+=strlen($chunk); if($bytes>TF_AWIN_FILE_MAX)return 0;
        return (int)fwrite($tmp,$chunk);
      }
    ]);
    try {
        $ok=curl_exec($ch);
        if ($ok===false || curl_getinfo($ch,CURLINFO_HTTP_CODE)!==200 || !$bytes)
            throw new InvalidArgumentException('Não foi possível baixar o feed. Confira a chave privada, o tamanho e a disponibilidade na Awin.');
        rewind($tmp);return $tmp;
    } catch(Throwable $e){fclose($tmp);throw $e;} finally {curl_close($ch);}
}
function tf_awin_text(string $s, int $max): string {
    $s=trim(html_entity_decode(strip_tags($s),ENT_QUOTES|ENT_HTML5,'UTF-8'));
    $s=preg_replace('/\s+/u',' ',$s)??'';
    // Remove control characters, keep source wording; never interpret feed HTML.
    $s=preg_replace('/[\x00-\x1F\x7F]/u','',$s)??'';
    return mb_substr($s,0,$max,'UTF-8');
}
function tf_awin_parse(string $path, bool $complete=false): array {
    if (!is_file($path) || filesize($path)===false || filesize($path)>TF_AWIN_FILE_MAX)
        throw new InvalidArgumentException('Envie CSV ou GZIP de até 12 MB.');
    $magic=file_get_contents($path,false,null,0,2);
    $source=fopen($magic==="\x1f\x8b"?'compress.zlib://'.$path:$path,'rb');
    $csv=tmpfile();
    if (!$source || !$csv){if($source)fclose($source);if($csv)fclose($csv);throw new InvalidArgumentException('Não foi possível abrir o catálogo.');}
    try {
        $size=stream_copy_to_stream($source,$csv,TF_AWIN_CSV_MAX+1);
        if ($size===false || $size===0 || $size>TF_AWIN_CSV_MAX || !feof($source))
            throw new InvalidArgumentException('Catálogo vazio, inválido ou acima do limite descompactado de 48 MB.');
        rewind($csv);
        $header=fgetcsv($csv,0,',','"','');
        if (!$header) throw new InvalidArgumentException('Cabeçalho CSV inválido.');
        $header[0]=preg_replace('/^\xEF\xBB\xBF/','',(string)$header[0]);
        $required=['aw_deep_link','product_name','aw_product_id','merchant_product_id','merchant_category','search_price','merchant_id','currency','merchant_deep_link','data_feed_id','in_stock','is_for_sale','brand_name','aw_image_url','description'];
        if (count($header)!==count(array_unique($header)) || array_diff($required,$header))
            throw new InvalidArgumentException('CSV incompatível. Use as colunas padrão, recomendadas, marca e disponibilidade.');
        $byGroup=array_fill_keys(TF_AWIN_GROUPS,[]);
        $seen=[]; $rows=0;
        while (($cells=fgetcsv($csv,0,',','"',''))!==false) {
            if ($cells===[null]) continue;
            if (++$rows>100000 || count($cells)!==count($header)) throw new InvalidArgumentException('CSV incompleto ou formato inválido.');
            $r=array_combine($header,$cells);
            if ($r['merchant_id']!==TF_AWIN_MERCHANT || $r['data_feed_id']!==TF_AWIN_FEED)
                throw new InvalidArgumentException('O arquivo não pertence ao catálogo Kabum BR (17729 / 46967).');
            $group=explode(' > ',$r['merchant_category'],2)[0];
            if ((!$complete && (!isset($byGroup[$group]) || count($byGroup[$group])>=5)) || $r['currency']!=='BRL' || $r['in_stock']!=='1' || $r['is_for_sale']!=='1') continue;
            if (!isset($byGroup[$group])) $byGroup[$group]=[];
            $id=$r['merchant_product_id'];$aid=$r['aw_product_id'];$link=$r['aw_deep_link'];$sourceUrl=$r['merchant_deep_link'];
            if (!preg_match('/^\d{1,64}$/D',$id) || !preg_match('/^\d{1,64}$/D',$aid)
                || tf_awin_identity($link)!=='awin:'.$aid || tf_awin_identity($sourceUrl)!=='kabum:'.$id) continue;
            parse_str(parse_url($link,PHP_URL_QUERY)??'', $tracking);
            if (($tracking['a']??null)!==TF_AWIN_PUBLISHER)
                throw new InvalidArgumentException('O link de afiliado não pertence à conta de afiliado esperada.');
            if (isset($seen['k'.$id])||isset($seen['a'.$aid])) continue;
            $name=tf_awin_text($r['product_name'],255);
            $price=$r['search_price'];
            if ($name==='' || !preg_match('/^\d{1,7}\.\d{2}$/D',$price) || (float)$price<=0) continue;
            $seen['k'.$id]=true;$seen['a'.$aid]=true;
            $image=$r['aw_image_url'];
            if (!tf_awin_https($image,['images2.productserve.com','images1.productserve.com','images.productserve.com'])) $image='';
            $byGroup[$group][]=[
                'merchant_product_id'=>$id,'aw_product_id'=>$aid,'name'=>$name,'category'=>tf_awin_text($r['merchant_category'],250),
                'brand'=>tf_awin_text($r['brand_name'],100),'description'=>tf_awin_text($r['description'],2000),
                'ean'=>tf_awin_text($r['ean']??'',32),'mpn'=>tf_awin_text($r['mpn']??'',100),
                'image'=>$image,'source'=>$sourceUrl,'url'=>$link,'price'=>$price,
            ];
        }
        $products=array_merge(...array_values($byGroup));
        if (!$products) throw new InvalidArgumentException('Nenhum produto elegível foi encontrado no feed.');
        return $products;
    } finally {fclose($csv);fclose($source);}
}
function tf_awin_schema(PDO $db): void {
    // Separate metadata table; no modification of the catalog or existing offers.
    $db->exec("CREATE TABLE IF NOT EXISTS tf_awin_pilot (
        merchant_product_id VARCHAR(64) PRIMARY KEY, aw_product_id VARCHAR(64) NOT NULL UNIQUE,
        inbox_id BIGINT UNSIGNED NOT NULL UNIQUE, payload LONGTEXT NOT NULL,
        imported_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
function tf_awin_queue(PDO $db,array $products,array $all): array {
    if (!$products || count($products)>TF_AWIN_LIMIT) throw new InvalidArgumentException('Limite de 20 produtos no piloto.');
    // The same lock as manual inbox additions prevents races in this workflow.
    if ((int)$db->query("SELECT GET_LOCK('mmt_tf_link_inbox_add',5)")->fetchColumn()!==1)
        throw new InvalidArgumentException('Outro cadastro está em andamento. Tente novamente.');
    $added=0;$skipped=0;
    try {
        $db->beginTransaction();
        $known=[];$remember=static function(string $url)use(&$known):void {
            $known['url:'.$url]=true;$id=tf_awin_identity($url);if($id!=='')$known[$id]=true;
        };
        $existing=$db->query('SELECT merchant_product_id,aw_product_id FROM tf_awin_pilot FOR UPDATE')->fetchAll();
        foreach($existing as $old){$known['kabum:'.$old['merchant_product_id']]=true;$known['awin:'.$old['aw_product_id']]=true;}
        foreach(['tf_link_inbox','tf_manual_offers'] as $table)
            foreach($db->query('SELECT url FROM '.$table) as $row)$remember($row['url']);
        foreach($all as $p) if(is_string($p['offer']??null)&&$p['offer']!=='')$remember($p['offer']);

        $ins=$db->prepare("INSERT INTO tf_link_inbox(store,product_name,url,url_hash,price,price_date,status) VALUES(?,?,?,?,NULL,NULL,'pending')");
        $meta=$db->prepare('INSERT INTO tf_awin_pilot(merchant_product_id,aw_product_id,inbox_id,payload) VALUES(?,?,?,?)');
        foreach($products as $p){
            if(count($existing)+$added>=TF_AWIN_LIMIT || isset($known['url:'.$p['url']]) ||
                isset($known['kabum:'.$p['merchant_product_id']]) || isset($known['awin:'.$p['aw_product_id']])){$skipped++;continue;}
            // The feed has no trustworthy last_updated; keep price in preview only until review.
            $ins->execute(['KaBuM!',$p['name'],$p['url'],hash('sha256',$p['url'])]);
            $inboxId=(int)$db->lastInsertId();
            $meta->execute([$p['merchant_product_id'],$p['aw_product_id'],$inboxId,json_encode($p,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)]);
            $remember($p['url']);$remember($p['source']);$added++;
        }
        $db->commit();return ['added'=>$added,'skipped'=>$skipped];
    } finally {
        if ($db->inTransaction())$db->rollBack();
        $db->query("SELECT RELEASE_LOCK('mmt_tf_link_inbox_add')");
    }
}
function tf_awin_redirect(string $message): void {
    $_SESSION['flash']=$message;
    header('Location: /tech-finder/admin/?view=awin',true,303);exit;
}
function tf_awin_action(PDO $db,string $action,array $all): void {
    if ($action==='awin_preview') {
        unset($_SESSION['awin_preview']);
        $file=$_FILES['awin_file']??null;
        if (!is_array($file) || ($file['error']??null)!==UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']))
            throw new InvalidArgumentException('Envie um arquivo CSV/GZIP válido. Confira também o limite de upload da hospedagem.');
        $products=tf_awin_parse($file['tmp_name']);
    } elseif ($action==='awin_download') {
        unset($_SESSION['awin_preview']);
        $tmp=tf_awin_download();
        try{$products=tf_awin_parse(stream_get_meta_data($tmp)['uri']);}finally{fclose($tmp);}
    } elseif ($action==='awin_queue') {
        $preview=$_SESSION['awin_preview']??null;
        if (!is_array($preview) || time()-($preview['time']??0)>1800)
            throw new InvalidArgumentException('Gere uma nova prévia antes de importar.');
        $result=tf_awin_queue($db,$preview['products'],$all);
        unset($_SESSION['awin_preview']);
        tf_awin_redirect($result['added'].' pendência(s) incluída(s); '.$result['skipped'].' ignorada(s) por duplicidade ou limite. Nenhuma publicação foi realizada.');
        return;
    } else {throw new InvalidArgumentException('Operação Awin inválida.');}
    $_SESSION['awin_preview']=['time'=>time(),'products'=>$products];
    tf_awin_redirect(count($products).' produto(s) na prévia. Revise os itens antes de enviar à fila.');
}
