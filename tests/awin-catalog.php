<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../tech-finder/awin-catalog.php';
function valid(bool $result,string $label):void {if(!$result)throw new RuntimeException($label);}
$header=['aw_deep_link','product_name','aw_product_id','merchant_product_id','merchant_category','search_price','merchant_id','currency','merchant_deep_link','data_feed_id','in_stock','is_for_sale','brand_name','aw_image_url','description','ean','mpn'];
$rows=[];
for($i=1;$i<=120;$i++){
  $id=(string)(40000+$i);$aw='7'.$id;
  $category=$i<=60?'Hardware > Placa de vídeo (VGA) > Nvidia':'Games > Playstation > PS5';
  $rows[]=["https://www.awin1.com/pclick.php?p=$aw&a=".TF_AWIN_PUBLISHER.'&m='.TF_AWIN_MERCHANT.'&x=1%2B2',
  'Teste '.$i,$aw,$id,$category,'129.90',TF_AWIN_MERCHANT,'BRL',"https://www.kabum.com.br/produto/$id/teste",TF_AWIN_FEED,'1','1','Marca','https://images2.productserve.com/?url=test','Descrição','0012345','MPN'];
}
$rows[]=$rows[0];$unavailable=$rows[1];$unavailable[2]='999';$unavailable[3]='999';$unavailable[10]='0';$rows[]=$unavailable;
$tmp=tempnam(sys_get_temp_dir(),'mmt-full');$gz=$tmp.'.gz';
try{
  $f=fopen($tmp,'wb');fputcsv($f,$header,',','"','');foreach($rows as $r)fputcsv($f,$r,',','"','');fclose($f);
  file_put_contents($gz,gzencode(file_get_contents($tmp)));
  $p=tf_awin_parse($gz,true);valid(count($p)===120,'All groups, exclude duplicate and unavailable');
  valid(count(tf_awin_parse($gz))===5,'Pilot unchanged');
  valid(tf_awin_catalog_category($p[0]['category'])==='Placas de vídeo','Category mapping');
  valid(tf_awin_catalog_product($p[0])['offer']===$rows[0][0],'Exact original affiliate link');
  if(getenv('MMT_TEST_DB')==='1'){
    $db=new PDO('mysql:host=127.0.0.1;dbname=mmt_awin_test;charset=utf8mb4','root','root',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
    tf_manual_schema($db);tf_awin_catalog_schema($db);
    $before=(int)$db->query('SELECT COUNT(*) FROM tf_awin_pilot')->fetchColumn();
    valid(tf_awin_catalog_store($db,$p)['active']===120,'Initial snapshot');
    valid(tf_awin_catalog_store($db,$p)['active']===120,'Idempotent repeat');
    $p[0]['price']='111.00';$updated=array_slice($p,0,119);
    valid(tf_awin_catalog_store($db,$updated)['active']===119,'Price changes and unavailable hidden');
    valid(tf_awin_catalog_status($db)['total']===120,'No delete');
    try{tf_awin_catalog_store($db,array_slice($p,0,80));throw new RuntimeException('Partial feed accepted');}catch(InvalidArgumentException $e){}
    valid(tf_awin_catalog_status($db)['active']===119,'Partial snapshot preserved');
    $seed=['products'=>[['id'=>'manual-test','category'=>'Placas de vídeo','name'=>'Manual','offer'=>$p[1]['source']]],'categories'=>['Placas de vídeo']];
    $data=tf_awin_catalog_apply($db,$seed);
    valid(count($data['products'])===119,'Exact existing manual offer suppresses duplicate');
    $auto=array_values(array_filter($data['products'],static function($x){return $x['id']==='awin-kabum-40001';}))[0];
    valid($auto['price']===111.0 && $auto['offers'][0]['url']===$rows[0][0],'Live price and affiliate link');
    $db->exec("UPDATE tf_awin_catalog SET synced_at='2000-01-01 00:00:00'");
    $data=tf_awin_catalog_apply($db,$seed);
    valid($data['products'][1]['price']===null,'Stale price not displayed');
    valid((int)$db->query('SELECT COUNT(*) FROM tf_awin_pilot')->fetchColumn()===$before,'Pilot untouched');
    valid((int)$db->query('SELECT COUNT(*) FROM tf_manual_products')->fetchColumn()===0,'Manual products untouched');
  }
  echo "Complete catalog checks passed.\n";
}finally{@unlink($tmp);@unlink($gz);}
