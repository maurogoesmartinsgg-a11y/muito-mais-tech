<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
require __DIR__.'/../tech-finder/admin/awin.php';
require __DIR__.'/../tech-finder/admin/inbox.php';
require __DIR__.'/../tech-finder/manual.php';
function check(bool $ok,string $message):void{
    if(!$ok)throw new RuntimeException($message);
}
$actual=$argv[1]??null;
if($actual!==null){
    $sample=tf_awin_parse($actual);
    check(count($sample)===20,'Expected 20 eligible items in the supplied catalog');
    echo "Real feed parser: 20 eligible products; no database write.\n";
    exit;
}
$rows=[];
$header=['aw_deep_link','product_name','aw_product_id','merchant_product_id','merchant_category','search_price','merchant_id','currency','merchant_deep_link','data_feed_id','in_stock','is_for_sale','brand_name','aw_image_url','description','ean','mpn'];
foreach(TF_AWIN_GROUPS as $i=>$group){
    for($j=1;$j<=7;$j++){
        $id=(string)(10000+$i*100+$j);$aid='9'.$id;
        $rows[]=["https://www.awin1.com/pclick.php?p=$aid&a=".TF_AWIN_PUBLISHER.'&m='.TF_AWIN_MERCHANT,
          "Produto teste $id",$aid,$id,$group.' > Teste','1299.90',TF_AWIN_MERCHANT,'BRL',
          "https://www.kabum.com.br/produto/$id/teste",TF_AWIN_FEED,'1','1','Marca teste',
          'https://images2.productserve.com/?url=example','<p>Descrição, com vírgula</p>'."\n".'linha dois','0012345','MPN'];
    }
}
$tmp=tempnam(sys_get_temp_dir(),'mmt-csv');$gz=$tmp.'.gz';
try {
    $f=fopen($tmp,'wb');fputcsv($f,$header,',','"','');
    foreach($rows as $r)fputcsv($f,$r,',','"','');
    fclose($f);file_put_contents($gz,gzencode(file_get_contents($tmp)));
    $sample=tf_awin_parse($tmp);
    check(count($sample)===20,'Pilot limit');
    check($sample===tf_awin_parse($gz),'CSV/GZIP equivalence');
    check(count(array_unique(array_column($sample,'merchant_product_id')))===20,'Unique IDs');
    check($sample[0]['ean']==='0012345','EAN leading zeros');
    check($sample[0]['description']==='Descrição, com vírgula linha dois','Plain description');
    check($sample[0]['price']==='1299.90','Decimal preserved');
    check(tf_awin_identity($sample[0]['source'])==='kabum:'.$sample[0]['merchant_product_id'],'KaBuM link identification');
    check(tf_awin_identity($sample[0]['url'])==='awin:'.$sample[0]['aw_product_id'],'Awin link identification');
    $path='/datafeed/download/apikey/TEST_KEY/language/pt/fid/46967/rid/0/hasEnhancedFeeds/0/columns/aw_deep_link,product_name/format/csv/delimiter/%2C/compression/gzip/adultcontent/0/';
    check(tf_awin_feed_url('https://productdata.awin.com'.$path),'Expected feed URL');
    check(!tf_awin_feed_url('http://productdata.awin.com'.$path),'HTTP rejected');
    check(!tf_awin_feed_url('https://evil.example'.$path),'Unexpected host rejected');
    check(!tf_awin_feed_url('https://productdata.awin.com'.str_replace('46967','1',$path)),'Wrong feed rejected');
    // Foreign publisher must not queue a link.
    file_put_contents($tmp,str_replace('a='.TF_AWIN_PUBLISHER,'a=123',file_get_contents($tmp)));
    try{tf_awin_parse($tmp);throw new RuntimeException('Foreign publisher accepted');}catch(InvalidArgumentException $e){}
    echo "Parser: CSV, GZIP, tracking, sample limit and invalid inputs passed.\n";
    if(getenv('MMT_TEST_DB')==='1'){
        // Test-only database, never reads production configuration.
        $db=new PDO('mysql:host=127.0.0.1;dbname=mmt_awin_test;charset=utf8mb4','root','root',[
          PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
        tf_manual_schema($db);tf_inbox_schema($db);tf_awin_schema($db);
        $q=$db->prepare("INSERT INTO tf_link_inbox(store,product_name,url,url_hash,price,price_date,status) VALUES(?,?,?,?,NULL,NULL,'pending')");
        $q->execute(['KaBuM!','Existing direct link',$sample[0]['source'],hash('sha256',$sample[0]['source'])]);
        $r=tf_awin_queue($db,$sample,[]);
        check($r===['added'=>19,'skipped'=>1],'Existing direct link must be preserved');
        check(tf_awin_queue($db,$sample,[])===['added'=>0,'skipped'=>20],'Repeat should be idempotent');
        check((int)$db->query("SELECT COUNT(*) FROM tf_link_inbox WHERE status='pending' AND price IS NULL")->fetchColumn()===20,'Only pending records, no stale quote');
        check((int)$db->query("SELECT COUNT(*) FROM tf_manual_products")->fetchColumn()===0,'Never publish products');
        check((int)$db->query("SELECT COUNT(*) FROM tf_manual_offers")->fetchColumn()===0,'Never publish offers');
        $p=$sample[0];$p['merchant_product_id']='777';$p['aw_product_id']='9777';
        $p['source']='https://www.kabum.com.br/produto/777/teste';
        $p['url']='https://www.awin1.com/pclick.php?p=9777&a='.TF_AWIN_PUBLISHER.'&m='.TF_AWIN_MERCHANT;
        check(tf_awin_queue($db,[$p],[])===['added'=>1,'skipped'=>0],'Fill remaining pilot slot');
        $p['merchant_product_id']='778';$p['aw_product_id']='9778';
        $p['source']='https://www.kabum.com.br/produto/778/teste';
        $p['url']='https://www.awin1.com/pclick.php?p=9778&a='.TF_AWIN_PUBLISHER.'&m='.TF_AWIN_MERCHANT;
        check(tf_awin_queue($db,[$p],[])===['added'=>0,'skipped'=>1],'Global pilot cap');
        check((int)$db->query('SELECT COUNT(*) FROM tf_awin_pilot')->fetchColumn()===20,'20 pilot metadata records');
        echo "Database: 20 staged, duplicate protection, no publication, global limit passed.\n";
    }
} finally {@unlink($tmp);@unlink($gz);}
