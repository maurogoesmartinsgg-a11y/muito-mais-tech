<?php
declare(strict_types=1);
require_once __DIR__.'/manual.php';
require_once __DIR__.'/awin-catalog.php';
// Public, read-only product catalog. Database credentials live outside public_html.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, max-age=0, must-revalidate');
header('X-Content-Type-Options: nosniff');
if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET','HEAD'], true)) {
    http_response_code(405); header('Allow: GET, HEAD'); exit;
}
$raw = file_get_contents(__DIR__.'/catalog.json');
$seed = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
$seed['storage'] = 'catalog';
$configPath = dirname(__DIR__, 2).'/techfinder-private.php';
if (is_readable($configPath)) {
    try {
        $cfg = require $configPath;
        $pdo = new PDO('mysql:host='.$cfg['host'].';dbname='.$cfg['database'].';charset=utf8mb4', $cfg['user'], $cfg['password'], [
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES=>false,
            PDO::ATTR_TIMEOUT=>4,
        ]);
        unset($cfg);
        // Versioned seed: GitHub is the source for catalog releases. 
        // A version bump imports/updates seed IDs, never deletes DB-only rows.
        // Changes made in phpMyAdmin persist until the next explicit catalog release.
        try {
            $revision = (int)$pdo->query('SELECT version FROM techfinder_catalog_meta WHERE id=1')->fetchColumn();
        } catch (PDOException $e) {
            if ($e->getCode() !== '42S02') throw $e;
            $pdo->exec('CREATE TABLE IF NOT EXISTS techfinder_catalog_meta (id TINYINT PRIMARY KEY, version INT NOT NULL DEFAULT 0) ENGINE=InnoDB');
            $pdo->exec('INSERT IGNORE INTO techfinder_catalog_meta (id,version) VALUES (1,0)');
            $revision = 0;
        }
        if ($revision < (int)$seed['version']) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS techfinder_products (
                id VARCHAR(140) PRIMARY KEY, category VARCHAR(80) NOT NULL, name VARCHAR(255) NOT NULL,
                brand VARCHAR(100) NOT NULL, image VARCHAR(512) NOT NULL, image_kind VARCHAR(100) NOT NULL,
                uses_json LONGTEXT NOT NULL, specs_json LONGTEXT NOT NULL, note TEXT NOT NULL,
                source_url VARCHAR(1500) NOT NULL, offer_url VARCHAR(1500) NOT NULL,
                affiliate TINYINT(1) NOT NULL DEFAULT 0, price DECIMAL(12,2) NULL,
                price_source VARCHAR(1500) NOT NULL, price_date DATE NULL, condition_label VARCHAR(255) NOT NULL,
                estimate_min DECIMAL(12,2) NULL, estimate_max DECIMAL(12,2) NULL, estimate_label VARCHAR(255) NOT NULL,
                sort_order INT NOT NULL DEFAULT 0, active TINYINT(1) NOT NULL DEFAULT 1,
                INDEX idx_catalog(category, active, sort_order)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $pdo->beginTransaction();
            try {
                $lockedVersion=(int)$pdo->query('SELECT version FROM techfinder_catalog_meta WHERE id=1 FOR UPDATE')->fetchColumn();
                if ($lockedVersion < (int)$seed['version']) {
                $insert=$pdo->prepare("INSERT INTO techfinder_products
                    (id,category,name,brand,image,image_kind,uses_json,specs_json,note,source_url,offer_url,affiliate,price,price_source,price_date,condition_label,estimate_min,estimate_max,estimate_label,sort_order)
                    VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE category=VALUES(category),name=VALUES(name),brand=VALUES(brand),image=VALUES(image),image_kind=VALUES(image_kind),uses_json=VALUES(uses_json),specs_json=VALUES(specs_json),note=VALUES(note),source_url=VALUES(source_url),offer_url=VALUES(offer_url),affiliate=VALUES(affiliate),price=VALUES(price),price_source=VALUES(price_source),price_date=VALUES(price_date),condition_label=VALUES(condition_label),estimate_min=VALUES(estimate_min),estimate_max=VALUES(estimate_max),estimate_label=VALUES(estimate_label),sort_order=VALUES(sort_order)");
                foreach ($seed['products'] as $i=>$p) {
                    $insert->execute([
                        $p['id'],$p['category'],$p['name'],$p['brand'],$p['image'],$p['imageKind'],
                        json_encode($p['uses'],JSON_UNESCAPED_UNICODE),json_encode($p['specs'],JSON_UNESCAPED_UNICODE),
                        $p['note'],$p['source'],$p['offer'],(int)$p['affiliate'],$p['price'],$p['priceSource'],
                        $p['priceDate']?:null,$p['condition'],$p['estimate']['min']??null,$p['estimate']['max']??null,
                        $p['estimate']['label']??'', $i
                    ]);
                }
                $update=$pdo->prepare('UPDATE techfinder_catalog_meta SET version=? WHERE id=1');
                $update->execute([(int)$seed['version']]);
                }
                $pdo->commit();
            } catch(Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }
        }
        $rows=$pdo->query('SELECT * FROM techfinder_products WHERE active=1 ORDER BY sort_order,id')->fetchAll();
        if ($rows) {
            $products=[];
            foreach($rows as $r){
                $uses=json_decode($r['uses_json'],true);
                $specs=json_decode($r['specs_json'],true);
                if(!is_array($uses)||!is_array($specs))continue;
                $p=[
                    'id'=>$r['id'],'category'=>$r['category'],'name'=>$r['name'],'brand'=>$r['brand'],
                    'image'=>$r['image'],'imageKind'=>$r['image_kind'],'uses'=>$uses,'specs'=>$specs,
                    'note'=>$r['note'],'source'=>$r['source_url'],'offer'=>$r['offer_url'],'affiliate'=>(bool)$r['affiliate'],
                    'price'=>$r['price']===null?null:(float)$r['price'],'priceSource'=>$r['price_source'],
                    'priceDate'=>$r['price_date']??'','condition'=>$r['condition_label']
                ];
                if($r['estimate_min']!==null&&$r['estimate_max']!==null)
                    $p['estimate']=['min'=>(float)$r['estimate_min'],'max'=>(float)$r['estimate_max'],'label'=>$r['estimate_label']];
                $products[]=$p;
            }
            if($products){
                $seed['categories']=array_values(array_unique(array_column($products,'category')));
                $seed['products']=$products;
                $seed['storage']='database';
            }
        }
        try { $seed=tf_manual_apply($pdo,$seed); } catch(Throwable $e){error_log('Tech Finder: manual offers unavailable.');}
        if(!isset($_GET['article'])) { try { $seed=tf_awin_catalog_apply($pdo,$seed); } catch(Throwable $e){error_log('Tech Finder: Awin catalog unavailable.');} }
    } catch(Throwable $e) {
        // Fail closed to a static public catalog; never disclose credentials, paths or SQL errors.
        error_log('Tech Finder: database catalog unavailable.');
    }
}
if (isset($_GET['article'])) {
    $article=$_GET['article'];
    if (!is_string($article)||!preg_match('~^/[a-z0-9][a-z0-9-]{0,130}/$~D',$article)) {
        http_response_code(400);echo '{"products":[]}';exit;
    }
    $products=array_values(array_filter($seed['products'],static function($p)use($article){
        return in_array($article,$p['articles']??[],true)&&!empty($p['offers']);
    }));
    echo json_encode(['products'=>$products],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE);exit;
}
echo json_encode($seed, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
