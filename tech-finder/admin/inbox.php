<?php
declare(strict_types=1);
// Only index.php calls these helpers, after authenticating the administrator.
function tf_inbox_schema(PDO $db):void {
    $db->exec("CREATE TABLE IF NOT EXISTS tf_link_inbox (
      id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, store VARCHAR(100) NOT NULL, product_name VARCHAR(255) NOT NULL DEFAULT '',
      url VARCHAR(1500) NOT NULL, url_hash CHAR(64) NOT NULL UNIQUE, price DECIMAL(12,2) NULL,
      price_date DATE NULL, status VARCHAR(20) NOT NULL DEFAULT 'pending', draft LONGTEXT NULL,
      product_id VARCHAR(140) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      INDEX idx_status(status,id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $columns=$db->query("SHOW COLUMNS FROM tf_link_inbox LIKE 'product_name'")->fetchAll();
    if(!$columns)$db->exec("ALTER TABLE tf_link_inbox ADD COLUMN product_name VARCHAR(255) NOT NULL DEFAULT '' AFTER store");
}
function tf_inbox_redirect(string $message):void {
    $_SESSION['flash']=$message;header('Location: /tech-finder/admin/?view=inbox',true,303);exit;
}
function tf_inbox_articles():array {
    $root=dirname(__DIR__,2);$paths=[];
    // Only actual article folders with the related-offers widget; exclude utility pages.
    $files=glob($root.'/*/index.html')?:[];
    $excluded=['ebooks','celulares','termos','sobre','contato','privacidade','tech-finder','tutoriais','novidades'];
    foreach($files as $file){
      $slug=basename(dirname($file));
      if(!in_array($slug,$excluded,true)&&preg_match('/^[a-z0-9][a-z0-9-]{0,130}$/D',$slug)){
        $html=file_get_contents($file);
        if(strpos($html,'/tech-finder/article-offers.js')!==false)$paths[]='/'.$slug.'/';
      }
    }
    sort($paths);return $paths;
}
function tf_inbox_text($value,int $max,bool $required=true):string {
    if(!is_string($value))throw new InvalidArgumentException('Campo de texto inválido na ficha.');
    $value=trim($value);
    if(($required&&$value==='')||strlen($value)>$max*4||(function_exists('mb_strlen')?mb_strlen($value,'UTF-8'):strlen($value))>$max)
      throw new InvalidArgumentException('Campo obrigatório vazio ou muito longo na ficha.');
    return $value;
}
function tf_inbox_draft(array $d,array $all,array $overrides,array $articles,array $categories):array {
    $p=[];
    foreach(['name'=>255,'category'=>80,'brand'=>100,'note'=>2000,'imageKind'=>100] as $key=>$max)
      $p[$key]=tf_inbox_text($d[$key]??'',$max,$key!=='brand');
    if(!in_array($p['category'],$categories,true))throw new InvalidArgumentException('Use uma categoria disponível no arquivo exportado.');
    $p['image']=weburl(tf_inbox_text($d['image']??'',512),true);
    if($p['image'][0]==='/'&&!preg_match('~^/(?:imagens/|tech-finder/)(?!.*\.\.)[a-zA-Z0-9_./%?=&-]+$~D',$p['image']))throw new InvalidArgumentException('Use uma imagem pública válida ou HTTPS.');
    $p['source']=weburl(tf_inbox_text($d['source']??'',1500));
    if(!in_array($p['imageKind'],['Foto do produto','Imagem ilustrativa','Imagem de categoria','Ilustração do modelo'],true))throw new InvalidArgumentException('Identifique corretamente o tipo de imagem.');
    if(!is_array($d['specs']??null)||!count($d['specs'])||count($d['specs'])>80)throw new InvalidArgumentException('Inclua especificações técnicas verificadas.');
    $p['specs']=[];
    foreach($d['specs'] as $k=>$v){
      $key=tf_inbox_text($k,100);$value=tf_inbox_text($v,500);
      $p['specs'][$key]=$value;
    }
    $p['uses']=[];$uses=$d['uses']??[];
    if(!is_array($uses)||count($uses)>15)throw new InvalidArgumentException('Perfis de uso inválidos.');
    foreach($uses as $v)$p['uses'][]=tf_inbox_text($v,100);
    $p['uses']=array_values(array_unique($p['uses']));
    $p['articles']=[];$related=$d['articles']??[];
    if(!is_array($related)||count($related)>30)throw new InvalidArgumentException('Lista de artigos inválida.');
    foreach($related as $v){
      $path=tf_inbox_text($v,140);
      if(!in_array($path,$articles,true))throw new InvalidArgumentException('Artigo não encontrado entre as opções exportadas: '.$path);
      $p['articles'][]=$path;
    }
    $p['articles']=array_values(array_unique($p['articles']));
    $existing=tf_inbox_text($d['existing_product_id']??'',140,false);
    if($existing!==''&&(!isset($all[$existing])||(isset($overrides[$existing])&&!(int)$overrides[$existing]['active'])))
      throw new InvalidArgumentException('Produto existente indisponível ou arquivado.');
    if($existing!==''&&$all[$existing]['category']!==$p['category'])throw new InvalidArgumentException('Confira a categoria do produto existente.');
    return ['product'=>$p,'existing_product_id'=>$existing,'condition'=>tf_inbox_text($d['condition']??'',255,false)];
}
function tf_inbox_filter():string {
    $status=$_GET['status']??'all';return in_array($status,['all','pending','ready','published','archived'],true)?$status:'all';
}
function tf_inbox_counts(PDO $db):array {
    $counts=['pending'=>0,'ready'=>0,'published'=>0,'archived'=>0];
    foreach($db->query('SELECT status,COUNT(*) AS n FROM tf_link_inbox GROUP BY status') as $row)$counts[$row['status']]=(int)$row['n'];
    return $counts;
}
function tf_inbox_page():int {
    return max(1,min(100000,(int)($_GET['page']??1)));
}
function tf_inbox_rows(PDO $db):array {
    $status=tf_inbox_filter();$offset=(tf_inbox_page()-1)*100;
    $sql="SELECT * FROM tf_link_inbox ".($status==='all'?"WHERE status IN ('ready','pending')":"WHERE status=".$db->quote($status))." ORDER BY CASE status WHEN 'ready' THEN 0 WHEN 'pending' THEN 1 ELSE 2 END,id DESC LIMIT 100 OFFSET ".$offset;
    return $db->query($sql)->fetchAll();
}
function tf_inbox_export(PDO $db,array $all,array $overrides,array $categories):void {
    $rows=$db->query("SELECT id,store,product_name,url,price,price_date,status FROM tf_link_inbox WHERE status IN ('pending','ready') ORDER BY id")->fetchAll();
    $existing=[];
    foreach($all as $id=>$p)if(!isset($overrides[$id])||(int)$overrides[$id]['active'])
      $existing[]=['id'=>$id,'name'=>$p['name'],'category'=>$p['category'],'brand'=>$p['brand']??''];
    $data=['schema'=>'mmt-inbox-v1','instruction'=>'Pesquise cada link e confirme a variante exata. Retorne um JSON com a chave drafts e até 100 fichas por arquivo; omita links não verificáveis. Use apenas dados comprovados, imagem autorizada (ou ilustração identificada) e fonte técnica HTTPS. Preserve o ID e o link original. Se o produto já existir, informe existing_product_id apenas quando for a mesma variante; caso contrário, crie uma ficha separada. Não invente preço, compatibilidade ou especificações. Associe artigos somente se o produto for pertinente. Preços e links originais são mantidos na fila.',
      'categories'=>$categories,'existing_products'=>$existing,'available_articles'=>tf_inbox_articles(),'links'=>$rows,
      'return_format'=>['drafts'=>[['inbox_id'=>123,'name'=>'Nome do modelo exato','category'=>'Categoria da lista','brand'=>'Marca','note'=>'Descrição e recomendação verificadas','image'=>'https://imagem-autorizada','imageKind'=>'Foto do produto','source'=>'https://fonte-tecnica','specs'=>['Característica'=>'Valor verificado'],'uses'=>['Perfil de uso'],'articles'=>[],'existing_product_id'=>'','condition'=>'Variante ou condição confirmada']]]];
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="tech-finder-pendencias.json"');
    echo json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);exit;
}
function tf_inbox_row(PDO $db,int $id):array {
    $q=$db->prepare('SELECT * FROM tf_link_inbox WHERE id=? FOR UPDATE');$q->execute([$id]);
    $row=$q->fetch();if(!$row)throw new InvalidArgumentException('Link não encontrado.');return $row;
}
// Accept common price formats without silently joining separate numbers.
function tf_inbox_price(string $raw):string {
    $value=preg_replace('/^\h+|\h+$/u','',$raw);
    $value=is_string($value)?preg_replace('/^R\$\h*/iu','',$value):null;
    if(is_string($value)&&preg_match('/^\d{1,3}(?:\.\d{3})+(?:,\d{1,2})?$/D',$value)){
      $value=str_replace('.','',$value);
    }elseif(is_string($value)&&preg_match('/^\d{1,3}(?:,\d{3})+\.\d{1,2}$/D',$value)){
      $value=str_replace(',','',$value);
    }
    if(!is_string($value)||!preg_match('/^\d{1,7}(?:[.,]\d{1,2})?$/D',$value))
      throw new InvalidArgumentException('Preço inválido. Use 1299,90 ou R$ 1.299,90.');
    $parts=explode('.',str_replace(',','.',$value),2);
    $whole=ltrim($parts[0],'0');$cents=str_pad($parts[1]??'',2,'0');
    if($whole===''&&$cents==='00')throw new InvalidArgumentException('Informe um preço maior que zero.');
    return ($whole===''?'0':$whole).'.'.$cents;
}
// Identify direct Amazon product URLs without rewriting affiliate URLs.
function tf_inbox_amazon_asin(string $url):string {
    $parts=parse_url($url);
    if(!is_array($parts)||!in_array(strtolower($parts['host']??''),['amazon.com.br','www.amazon.com.br','m.amazon.com.br'],true))return '';
    return preg_match('~/(?:dp|gp/product|gp/aw/d)/([A-Z0-9]{10})(?:/|$)~i',$parts['path']??'',$m)?strtoupper($m[1]):'';
}
// Compare direct listing identifiers, never modify the affiliate URL.
function tf_inbox_listing_key(string $url):string {
    $asin=tf_inbox_amazon_asin($url);
    if($asin!=='')return 'amazon:'.$asin;
    $parts=parse_url($url);
    if(!is_array($parts))return '';
    $host=strtolower($parts['host']??'');$path=$parts['path']??'';
    if($host==='shopee.com.br'||substr($host,-14)==='.shopee.com.br'){
      if(preg_match('~(?:-i\.|/product/)(\d{1,20})[./](\d{1,20})(?:/|$)~',$path,$m))return 'shopee:'.$m[1].':'.$m[2];
    }
    if(in_array($host,['aliexpress.com','www.aliexpress.com','pt.aliexpress.com','m.aliexpress.com','aliexpress.com.br','www.aliexpress.com.br'],true)){
      if(preg_match('~/item/(\d{1,20})\.html(?:/|$)~',$path,$m))return 'aliexpress:'.$m[1];
    }
    if($host==='mercadolivre.com.br'||substr($host,-20)==='.mercadolivre.com.br'){
      // Keep listing IDs and catalogue IDs distinct: different offers can share a catalogue.
      if(preg_match('~/(MLB)-(\d{1,20})(?:[-/]|$)~i',$path,$m))return 'mercadolivre:listing:'.strtoupper($m[1]).$m[2];
    }
    return '';
}
function tf_inbox_action(PDO $db,string $action,array $all,array $overrides,array $categories):void {
    if($action==='inbox_add'){
      $store=field('store',100);$productName=field('product_name',255);if($store==='')throw new InvalidArgumentException('Informe a loja.');
      $links=array_values(array_unique(array_filter(array_map('trim',preg_split('/\R/u',field('links',75000))?:[]))));
      if(!count($links)||count($links)>50)throw new InvalidArgumentException('Cole de 1 a 50 links, um por linha, da mesma loja.');
      if(count($links)>1&&$productName!=='')throw new InvalidArgumentException('Para vários links, deixe o nome em branco e cadastre os nomes individualmente.');
      $raw=field('price',20);$price=null;$date=null;
      if($raw!==''){
        if(count($links)!==1)throw new InvalidArgumentException('Informe o preço apenas ao cadastrar um link por vez.');
        $price=tf_inbox_price($raw);
        $zone=new DateTimeZone('America/Campo_Grande');
        $today=(new DateTimeImmutable('today',$zone))->format('Y-m-d');
        $date=field('price_date',10)?:$today;
        $dt=DateTimeImmutable::createFromFormat('!Y-m-d',$date,$zone);
        if(!$dt||$dt->format('Y-m-d')!==$date||$date>$today)throw new InvalidArgumentException('Informe uma data de conferência válida.');
      }
      foreach($links as $url)weburl(tf_inbox_text($url,1500));
      // Serialize inbox additions so different direct URLs for one listing cannot race.
      if((int)$db->query("SELECT GET_LOCK('mmt_tf_link_inbox_add',5)")->fetchColumn()!==1)
        throw new InvalidArgumentException('Outro cadastro está em andamento. Tente novamente.');
      $new=0;$duplicates=0;
      try{
        $db->beginTransaction();
        $knownUrls=[];$knownListings=[];
        $remember=static function(string $url)use(&$knownUrls,&$knownListings){
          $knownUrls[hash('sha256',$url)]=true;
          $listing=tf_inbox_listing_key($url);if($listing!=='')$knownListings[$listing]=true;
        };
        foreach($db->query('SELECT url FROM tf_link_inbox') as $row)$remember($row['url']);
        foreach($db->query('SELECT url FROM tf_manual_offers') as $row)$remember($row['url']);
        foreach($all as $p)if(!empty($p['offer'])&&is_string($p['offer']))$remember($p['offer']);
        $q=$db->prepare('INSERT IGNORE INTO tf_link_inbox(store,product_name,url,url_hash,price,price_date) VALUES(?,?,?,?,?,?)');
        foreach($links as $url){
          $listing=tf_inbox_listing_key($url);
          if(isset($knownUrls[hash('sha256',$url)])||($listing!==''&&isset($knownListings[$listing]))){$duplicates++;continue;}
          // Save the exact submitted URL; the ASIN is used only for comparison.
          $q->execute([$store,$productName,$url,hash('sha256',$url),$price,$date]);
          if($q->rowCount()===1){$new++;$remember($url);}else{$duplicates++;}
        }
        $db->commit();
      }finally{
        if($db->inTransaction())$db->rollBack();
        $db->query("SELECT RELEASE_LOCK('mmt_tf_link_inbox_add')");
      }
      if(count($links)===1&&$duplicates===1)tf_inbox_redirect('Este link ou anúncio já existe. O cadastro original não foi alterado.');
      tf_inbox_redirect($new.' link(s) adicionado(s). '.$duplicates.' repetido(s) ignorado(s), sem alterar os registros existentes.');
    }
    if($action==='inbox_import'){
      $raw=field('draft_json',1000000);$file=$_FILES['draft_file']??null;
      if(is_array($file)&&($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
        if($file['error']!==UPLOAD_ERR_OK||$file['size']>1000000||!is_uploaded_file($file['tmp_name']))throw new InvalidArgumentException('Envie um arquivo JSON de até 1 MB.');
        $raw=file_get_contents($file['tmp_name']);
      }
      try{$data=json_decode($raw,true,64,JSON_THROW_ON_ERROR);}catch(JsonException $e){throw new InvalidArgumentException('O arquivo não contém JSON válido.');}
      $drafts=is_array($data)?($data['drafts']??null):null;
      if(!is_array($drafts)||!count($drafts)||count($drafts)>100)throw new InvalidArgumentException('Envie entre 1 e 100 fichas na chave drafts.');
      $articles=tf_inbox_articles();$seen=[];$db->beginTransaction();
      $q=$db->prepare("UPDATE tf_link_inbox SET draft=?,status='ready' WHERE id=?");
      foreach($drafts as $d){
        $id=is_array($d)?filter_var($d['inbox_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]):false;
        if(!$id||isset($seen[$id]))throw new InvalidArgumentException('ID de pendência inválido ou duplicado.');
        $seen[$id]=true;$row=tf_inbox_row($db,$id);
        if(!in_array($row['status'],['pending','ready'],true))throw new InvalidArgumentException('Este link já foi publicado ou arquivado: '.$id);
        $draft=tf_inbox_draft($d,$all,$overrides,$articles,$categories);
        $q->execute([json_encode($draft,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),$id]);
      }
      $db->commit();tf_inbox_redirect(count($seen).' ficha(s) pronta(s) para sua revisão. Nada foi publicado.');
    }
    if($action==='inbox_publish_batch'){
      $ids=$_POST['publish_ids']??[];
      if(!is_array($ids)||!count($ids)||count($ids)>100)throw new InvalidArgumentException('Selecione de 1 a 100 fichas prontas.');
      $ids=array_values(array_unique($ids));$db->beginTransaction();
      foreach($ids as $value){
        $id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if(!$id)throw new InvalidArgumentException('ID de pendência inválido.');
        $row=tf_inbox_row($db,$id);
        $product=tf_inbox_publish($db,$row,$all,$overrides);
        $all[$product['id']]=$product;
      }
      $db->commit();tf_inbox_redirect(count($ids).' ficha(s) publicada(s) no catálogo e nos artigos relacionados.');
    }
    $id=(int)field('inbox_id',20);
    if($id<1)throw new InvalidArgumentException('Selecione um link.');
    $db->beginTransaction();$row=tf_inbox_row($db,$id);
    if($action==='inbox_archive'||$action==='inbox_restore'){
      if($action==='inbox_archive'&&!in_array($row['status'],['pending','ready'],true))throw new InvalidArgumentException('Apenas pendências podem ser arquivadas.');
      if($action==='inbox_restore'&&$row['status']!=='archived')throw new InvalidArgumentException('Apenas links arquivados podem voltar à fila.');
      $db->prepare("UPDATE tf_link_inbox SET status=? WHERE id=?")->execute([$action==='inbox_archive'?'archived':($row['draft']?'ready':'pending'),$id]);
      $db->commit();tf_inbox_redirect('Fila atualizada.');
    }
    if($action!=='inbox_publish')throw new InvalidArgumentException('Operação inválida.');
    tf_inbox_publish($db,$row,$all,$overrides);
    $db->commit();tf_inbox_redirect('Ficha publicada no catálogo e nos artigos relacionados.');
}
function tf_inbox_publish(PDO $db,array $row,array $all,array $overrides):array {
    if($row['status']!=='ready')throw new InvalidArgumentException('A ficha precisa estar pronta para publicação.');
    $id=(int)$row['id'];
    $draft=json_decode($row['draft'],true,64,JSON_THROW_ON_ERROR);
    $p=$draft['product'];$existing=$draft['existing_product_id'];
    if($existing===''){
      $matches=[];
      foreach($all as $pid=>$old)if(strcasecmp(trim($old['name']),trim($p['name']))===0&&$old['category']===$p['category'])$matches[]=$pid;
      if(count($matches)>1)throw new InvalidArgumentException('Há mais de um produto com este nome. Importe novamente indicando o ID correto.');
      if($matches)$existing=$matches[0];
    }
    if($existing!==''&&(!isset($all[$existing])||(isset($overrides[$existing])&&!(int)$overrides[$existing]['active'])))throw new InvalidArgumentException('Produto existente indisponível ou arquivado.');
    $pid=$existing?:'manual-inbox-'.$id;
    $old=$all[$pid]??[];
    if($old){
      $p['articles']=array_values(array_unique(array_merge($old['articles']??[],$p['articles'])));
      $p['specs']=array_merge($old['specs']??[],$p['specs']);
    }
    // Keep the old catalog offer when switching an existing product to manual offers.
    $q=$db->prepare('SELECT id,url FROM tf_manual_offers WHERE product_id=? FOR UPDATE');$q->execute([$pid]);$offers=$q->fetchAll();
    $insert=$db->prepare('INSERT INTO tf_manual_offers(product_id,store,url,price,price_date,condition_label,affiliate,active) VALUES(?,?,?,?,?,?,?,1)');
    if(!$offers&&!empty($old['offer'])&&$old['offer']!==$row['url']){
      $legacy=$old['offer'];
      if(filter_var($legacy,FILTER_VALIDATE_URL)&&strtolower((string)parse_url($legacy,PHP_URL_SCHEME))==='https'){
        $insert->execute([$pid,'Oferta anterior',$legacy,null,null,'Consulte preço e disponibilidade na loja',(int)($old['affiliate']??false)]);
      }
    }
    $q=$db->prepare('SELECT product_id FROM tf_manual_offers WHERE url=? AND product_id<>? LIMIT 1');
    $q->execute([$row['url'],$pid]);
    if($q->fetchColumn())throw new InvalidArgumentException('Este link já pertence a outro produto. Confira a variante.');
    $duplicate=false;foreach($offers as $offer)if($offer['url']===$row['url']){$duplicate=true;break;}
    if(!$duplicate){
      // Amazon: retain its affiliate link, but show only the price supplied by the store itself.
      $amazon=stripos($row['store'],'amazon')!==false||preg_match('~(^|\.)(amazon\.[a-z.]+|amzn\.to|amzn\.eu)$~i',(string)parse_url($row['url'],PHP_URL_HOST));
      $insert->execute([$pid,$row['store'],$row['url'],$amazon?null:$row['price'],$amazon?null:$row['price_date'],$draft['condition'],1]);
    }
    save_override($db,$pid,$p,true);
    $db->prepare("UPDATE tf_link_inbox SET status='published',product_id=? WHERE id=?")->execute([$pid,$id]);
    return array_merge($old,$p,['id'=>$pid]);
}
