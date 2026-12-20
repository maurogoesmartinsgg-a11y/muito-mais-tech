<?php
declare(strict_types=1);
// Shared data helpers; no output, no credentials in the repository.
function tf_manual_pdo(): PDO {
    $path=dirname(__DIR__,2).'/techfinder-private.php';
    if(!is_readable($path)) throw new RuntimeException('Database unavailable');
    $cfg=require $path;
    return new PDO('mysql:host='.$cfg['host'].';dbname='.$cfg['database'].';charset=utf8mb4',$cfg['user'],$cfg['password'],[
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_TIMEOUT=>4
    ]);
}
function tf_manual_schema(PDO $db):void {
    $db->exec("CREATE TABLE IF NOT EXISTS tf_manual_products (
      id VARCHAR(140) PRIMARY KEY, payload LONGTEXT NOT NULL, active TINYINT(1) NOT NULL DEFAULT 1,
      updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS tf_manual_offers (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, product_id VARCHAR(140) NOT NULL,
      store VARCHAR(100) NOT NULL, url VARCHAR(1500) NOT NULL, price DECIMAL(12,2) NULL,
      price_date DATE NULL, condition_label VARCHAR(255) NOT NULL DEFAULT '', affiliate TINYINT(1) NOT NULL DEFAULT 1,
      active TINYINT(1) NOT NULL DEFAULT 1, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      INDEX idx_product(product_id,active)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS tf_manual_media (
      id CHAR(32) PRIMARY KEY, mime VARCHAR(32) NOT NULL, content MEDIUMBLOB NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS tf_admin_auth (
      id TINYINT PRIMARY KEY, password_hash VARCHAR(255) NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS tf_admin_attempts (
      ip_key CHAR(64) PRIMARY KEY, attempts INT NOT NULL, window_start BIGINT NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
function tf_manual_read_products(PDO $db):array {
    try {return $db->query('SELECT id,payload,active FROM tf_manual_products')->fetchAll();}
    catch(PDOException $e){if($e->getCode()==='42S02')return [];throw $e;}
}
function tf_manual_read_offers(PDO $db):array {
    try {return $db->query('SELECT id,product_id,store,url,price,price_date,condition_label,affiliate,active FROM tf_manual_offers ORDER BY id')->fetchAll();}
    catch(PDOException $e){if($e->getCode()==='42S02')return [];throw $e;}
}
function tf_manual_base(PDO $db):array {
    $data=json_decode(file_get_contents(__DIR__.'/catalog.json'),true,512,JSON_THROW_ON_ERROR);
    $result=[];foreach($data['products'] as $p)$result[$p['id']]=$p;
    try{$rows=$db->query('SELECT * FROM techfinder_products WHERE active=1 ORDER BY sort_order,id')->fetchAll();}
    catch(PDOException $e){if($e->getCode()!=='42S02')throw $e;$rows=[];}
    if($rows){
      $result=[];
      foreach($rows as $r){
        $p=['id'=>$r['id'],'category'=>$r['category'],'name'=>$r['name'],'brand'=>$r['brand'],'image'=>$r['image'],
          'imageKind'=>$r['image_kind'],'uses'=>json_decode($r['uses_json'],true)?:[],'specs'=>json_decode($r['specs_json'],true)?:[],
          'note'=>$r['note'],'source'=>$r['source_url'],'offer'=>$r['offer_url'],'affiliate'=>(bool)$r['affiliate'],
          'price'=>$r['price']===null?null:(float)$r['price'],'priceSource'=>$r['price_source'],'priceDate'=>$r['price_date']??'','condition'=>$r['condition_label']];
        if($r['estimate_min']!==null&&$r['estimate_max']!==null)$p['estimate']=['min'=>(float)$r['estimate_min'],'max'=>(float)$r['estimate_max'],'label'=>$r['estimate_label']];
        $result[$p['id']]=$p;
      }
    }
    return $result;
}
function tf_manual_apply(PDO $db,array $data):array {
    $manual=tf_manual_read_products($db);$offers=tf_manual_read_offers($db);
    if(!$manual&&!$offers)return $data;
    $products=[];foreach($data['products'] as $p)$products[$p['id']]=$p;
    foreach($manual as $row){
      $id=$row['id'];if(!(int)$row['active']){unset($products[$id]);continue;}
      $payload=json_decode($row['payload'],true);
      if(!is_array($payload)||empty($payload['name'])||empty($payload['category']))continue;
      $products[$id]=array_merge(['id'=>$id,'offer'=>'','affiliate'=>false,'price'=>null,'priceSource'=>'','priceDate'=>'','condition'=>'','note'=>'','source'=>'','image'=>'','imageKind'=>'Imagem ilustrativa','brand'=>'','uses'=>[],'specs'=>[]],$products[$id]??[],$payload,['id'=>$id]);
    }
    $group=[];foreach($offers as $o)$group[$o['product_id']][]=$o;
    $now=new DateTimeImmutable('today',new DateTimeZone('America/Campo_Grande'));
    $min=$now->modify('-7 days')->format('Y-m-d');$today=$now->format('Y-m-d');
    foreach($group as $id=>$items){
      if(!isset($products[$id]))continue;
      $p=&$products[$id];
      // Manual offers are the source of truth for managed products. Older catalog links remain in seed.
      $p['offers']=[];$p['price']=null;$p['priceDate']='';$p['priceSource']='';$p['condition']='';$p['offer']='';$p['affiliate']=false;unset($p['estimate']);
      foreach($items as $o){
        if(!(int)$o['active'])continue;
        $fresh=$o['price']!==null&&$o['price_date']!==null&&$o['price_date']>=$min&&$o['price_date']<=$today;
        $price=$fresh?(float)$o['price']:null;
        $p['offers'][]=['store'=>$o['store'],'url'=>$o['url'],'price'=>$price,'priceDate'=>$o['price_date']??'',
          'condition'=>$o['condition_label'],'affiliate'=>(bool)$o['affiliate'],'stale'=>$o['price']!==null&&!$fresh];
        if($price!==null&&($p['price']===null||$price<$p['price'])){
          $p['price']=$price;$p['priceDate']=$o['price_date'];$p['priceSource']=$o['url'];
          $p['condition']=$o['store'].($o['condition_label']?' · '.$o['condition_label']:'').' · preço conferido manualmente';
        }
      }
      usort($p['offers'],static function($a,$b){return ($a['price']??INF)<=>($b['price']??INF);});
      unset($p);
    }
    $data['products']=array_values($products);
    $data['categories']=array_values(array_unique(array_column($data['products'],'category')));
    return $data;
}
