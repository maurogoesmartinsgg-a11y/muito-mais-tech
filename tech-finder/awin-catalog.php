<?php
declare(strict_types=1);
// Catalog synchronization is callable only from an authenticated admin or a CLI job.
require_once __DIR__.'/admin/awin.php';
require_once __DIR__.'/manual.php';

function tf_awin_catalog_schema(PDO $db):void {
    $db->exec("CREATE TABLE IF NOT EXISTS tf_awin_catalog (
      merchant_product_id VARCHAR(64) PRIMARY KEY,
      aw_product_id VARCHAR(64) NOT NULL UNIQUE,
      payload LONGTEXT NOT NULL,
      price DECIMAL(12,2) NOT NULL,
      active TINYINT(1) NOT NULL DEFAULT 1,
      synced_at DATETIME NOT NULL,
      INDEX idx_awin_active (active, merchant_product_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
function tf_awin_catalog_status(PDO $db):array {
    try {
        $row=$db->query('SELECT COUNT(*) AS total, COALESCE(SUM(active=1),0) AS active, MAX(synced_at) AS last_sync FROM tf_awin_catalog')->fetch();
        return ['total'=>(int)$row['total'],'active'=>(int)$row['active'],'last_sync'=>$row['last_sync']];
    } catch(PDOException $e) {if($e->getCode()==='42S02') return ['total'=>0,'active'=>0,'last_sync'=>null];throw $e;}
}
function tf_awin_catalog_category(string $category):string {
    $parts=explode(' > ',$category);
    $group=$parts[0]??'';$section=$parts[1]??'';
    $map=[
      'Placa de vídeo (VGA)'=>'Placas de vídeo','Placas-mãe'=>'Placas-mãe','Memória RAM'=>'Memórias RAM',
      'Processadores'=>'Processadores','SSD'=>'SSDs','Fontes'=>'Fontes','Monitores'=>'Monitores',
      'Smartphones'=>'Celulares','Notebook'=>'Notebooks','Notebooks'=>'Notebooks',
      'Mouse Gamer'=>'Mouses','Teclado Gamer'=>'Teclados','Televisores'=>'Smart TVs',
      'Gabinetes'=>'Gabinetes','Headset Gamer'=>'Headsets','Coolers'=>'Refrigeração',
      'Mouse Pad'=>'Mouse Pads','HD'=>'HDs','HDs'=>'HDs',
    ];
    if($section==='Teclado e Mouse'){
        $leaf=$parts[2]??'';
        if(stripos($leaf,'Kit')===false && stripos($leaf,'Mouse')!==false)return 'Mouses';
        if(stripos($leaf,'Kit')===false && stripos($leaf,'Teclado')!==false)return 'Teclados';
    }
    return $map[$section]??tf_awin_text($section?:($group?:'Outros'),80);
}
function tf_awin_catalog_product(array $p):array {
    $specs=['Categoria na loja'=>$p['category']];
    if($p['ean']!=='')$specs['EAN']=$p['ean'];
    if($p['mpn']!=='')$specs['MPN']=$p['mpn'];
    return ['id'=>'awin-kabum-'.$p['merchant_product_id'],'name'=>$p['name'],'category'=>tf_awin_catalog_category($p['category']),
      'brand'=>$p['brand'],'image'=>$p['image'],'imageKind'=>'Foto fornecida pela Awin','specs'=>$specs,'uses'=>[],
      'note'=>'Dados do catálogo KaBuM!. Confira as características e condições da oferta na loja.',
      'source'=>$p['source'],'offer'=>$p['url'],'affiliate'=>true];
}
// A full, validated snapshot is required. Do not replace a healthy catalog with a partial or empty download.
function tf_awin_catalog_store(PDO $db,array $products,?string $now=null):array {
    if(count($products)<100)throw new InvalidArgumentException('Feed completo insuficiente; catálogo anterior preservado.');
    $now=$now??gmdate('Y-m-d H:i:s');
    $old=tf_awin_catalog_status($db);
    if($old['active']>=100 && count($products)<ceil($old['active']*0.70))
        throw new InvalidArgumentException('Queda anormal no catálogo; sincronização cancelada.');
    $db->beginTransaction();
    try {
        $db->exec('UPDATE tf_awin_catalog SET active=0 WHERE active=1');
        $q=$db->prepare('INSERT INTO tf_awin_catalog (merchant_product_id,aw_product_id,payload,price,active,synced_at) VALUES(?,?,?,?,1,?) ON DUPLICATE KEY UPDATE aw_product_id=VALUES(aw_product_id),payload=VALUES(payload),price=VALUES(price),active=1,synced_at=VALUES(synced_at)');
        foreach($products as $p){
            if(tf_awin_identity($p['url'])!=='awin:'.$p['aw_product_id'] || tf_awin_identity($p['source'])!=='kabum:'.$p['merchant_product_id'])
                throw new InvalidArgumentException('Identificador de produto inválido.');
            $q->execute([$p['merchant_product_id'],$p['aw_product_id'],json_encode(tf_awin_catalog_product($p),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),$p['price'],$now]);
        }
        $actual=(int)$db->query('SELECT COUNT(*) FROM tf_awin_catalog WHERE active=1')->fetchColumn();
        if($actual!==count($products))throw new RuntimeException('Contagem inconsistente; catálogo anterior preservado.');
        $db->commit();return ['active'=>$actual,'last_sync'=>$now];
    } catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function tf_awin_catalog_sync(PDO $db):array {
    tf_awin_catalog_schema($db);
    if((int)$db->query("SELECT GET_LOCK('mmt_awin_full_sync',1)")->fetchColumn()!==1)
        throw new InvalidArgumentException('Já existe uma sincronização em andamento.');
    try {
        $tmp=tf_awin_download();
        try {$products=tf_awin_parse(stream_get_meta_data($tmp)['uri'],true);}
        finally {fclose($tmp);}
        return tf_awin_catalog_store($db,$products);
    } finally {$db->query("SELECT RELEASE_LOCK('mmt_awin_full_sync')");}
}
function tf_awin_catalog_apply(PDO $db,array $data):array {
    // The manual catalog remains authoritative; exact IDs/links suppress duplicate auto listings.
    try {$rows=$db->query('SELECT merchant_product_id,aw_product_id,payload,price,synced_at FROM tf_awin_catalog WHERE active=1 ORDER BY merchant_product_id')->fetchAll();}
    catch(PDOException $e){if($e->getCode()==='42S02')return $data;throw $e;}
    if(!$rows)return $data;
    $known=[];$ids=[];
    $remember=static function(string $url)use(&$known):void{
        if($url==='')return;$known['url:'.$url]=true;$id=tf_awin_identity($url);if($id!=='')$known[$id]=true;
    };
    foreach($data['products'] as $p){
        $ids[$p['id']]=true;
        foreach(['offer','source','priceSource'] as $key)if(is_string($p[$key]??null))$remember($p[$key]);
        foreach($p['offers']??[] as $o)if(is_string($o['url']??null))$remember($o['url']);
    }
    foreach(tf_manual_read_offers($db) as $o)$remember($o['url']);
    $cutoff=time()-48*3600;
    foreach($rows as $row){
        if(isset($known['kabum:'.$row['merchant_product_id']])||isset($known['awin:'.$row['aw_product_id']]))continue;
        $p=json_decode($row['payload'],true);
        if(!is_array($p)||empty($p['id'])||isset($ids[$p['id']])||empty($p['offer'])||isset($known['url:'.$p['offer']]))continue;
        $when=strtotime($row['synced_at'].' UTC');
        $fresh=$when!==false && $when>=$cutoff && $when<=time()+60;
        $p['price']=$fresh?(float)$row['price']:null;
        $p['priceDate']=$fresh?(new DateTimeImmutable('@'.$when))->setTimezone(new DateTimeZone('America/Campo_Grande'))->format('Y-m-d'):'';
        $p['priceSource']=$p['source'];$p['condition']='Preço informado pela Awin; confirme na loja';
        $p['offers']=[['store'=>'KaBuM!','url'=>$p['offer'],'price'=>$p['price'],'priceDate'=>$p['priceDate'],
          'condition'=>$fresh?'Valor do feed Awin (não verificado na loja)':'Feed desatualizado; confira preço e estoque',
          'affiliate'=>true,'stale'=>!$fresh,'sourceType'=>'awin-feed']];
        $data['products'][]=$p;$ids[$p['id']]=true;
    }
    $data['categories']=array_values(array_unique(array_column($data['products'],'category')));
    return $data;
}
