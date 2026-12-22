<?php
declare(strict_types=1);
require dirname(__DIR__).'/manual.php';
require __DIR__.'/inbox.php';
require_once __DIR__.'/awin.php';
require_once dirname(__DIR__).'/awin-catalog.php';
ini_set('display_errors','0');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; img-src 'self' https:; style-src 'self'; script-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
ini_set('session.use_strict_mode','1');
ini_set('session.use_only_cookies','1');
session_name('MMTAdmin');
session_set_cookie_params(['lifetime'=>0,'path'=>'/tech-finder/admin/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
session_start();
if(!isset($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(32));
if(isset($_SESSION['seen'])&&time()-(int)$_SESSION['seen']>3600){unset($_SESSION['authorized'],$_SESSION['seen']);}
if(!empty($_SESSION['authorized']))$_SESSION['seen']=time();
function h($v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function field(string $key,int $max=255):string{
  $v=$_POST[$key]??'';if(!is_string($v))throw new InvalidArgumentException('Campo inválido.');
  $v=trim($v);if(strlen($v)>$max*4||(function_exists('mb_strlen')?mb_strlen($v,'UTF-8'):strlen($v))>$max)throw new InvalidArgumentException('Um campo excedeu o tamanho permitido.');return $v;
}
function weburl(string $v,bool $local=false):string{
  if($v==='')return '';
  if($local&&preg_match('~^/(?!/)[a-zA-Z0-9_./?=&%-]+$~',$v)&&strpos($v,'..')===false)return $v;
  if(!filter_var($v,FILTER_VALIDATE_URL)||strtolower((string)parse_url($v,PHP_URL_SCHEME))!=='https'||parse_url($v,PHP_URL_USER)!==null||parse_url($v,PHP_URL_PASS)!==null)
    throw new InvalidArgumentException('Use um endereço HTTPS válido.');
  return $v;
}
function go(string $id='',string $message=''):void{
  $_SESSION['flash']=$message;header('Location: /tech-finder/admin/'.($id!==''?'?edit='.rawurlencode($id):''),true,303);exit;
}
function token():void{echo '<input type="hidden" name="csrf" value="'.h($_SESSION['csrf']).'">';}
function validate_token():void{
  if(!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['csrf'],$_POST['csrf']))throw new InvalidArgumentException('Sessão expirada. Atualize a página e tente novamente.');
}
function save_override(PDO $db,string $id,array $p,bool $active):void{
  $q=$db->prepare('INSERT INTO tf_manual_products(id,payload,active) VALUES(?,?,?) ON DUPLICATE KEY UPDATE payload=VALUES(payload),active=VALUES(active)');
  $q->execute([$id,json_encode($p,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),(int)$active]);
}
function product_data(PDO $db,array $old):array{
  $name=field('name',255);$cat=field('category',80);
  if($name===''||$cat==='')throw new InvalidArgumentException('Preencha o nome e a categoria.');
  $specs=[];foreach(preg_split('/\R/u',field('specs',12000)) as $line){
    if(trim($line)==='')continue;$bits=explode(':',$line,2);
    if(count($bits)!==2||trim($bits[0])===''||trim($bits[1])==='')throw new InvalidArgumentException('Use uma especificação por linha: nome: valor.');
    $key=trim($bits[0]);$val=trim($bits[1]);if((function_exists('mb_strlen')?mb_strlen($key):strlen($key))>100||(function_exists('mb_strlen')?mb_strlen($val):strlen($val))>500||count($specs)>=80)throw new InvalidArgumentException('Especificações muito extensas.');
    $specs[$key]=$val;
  }
  $img=weburl(field('image',512),true);
  $f=$_FILES['photo']??null;
  if(is_array($f)&&($f['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
    if($f['error']!==UPLOAD_ERR_OK||$f['size']>2*1024*1024||!is_uploaded_file($f['tmp_name']))throw new InvalidArgumentException('Envie uma imagem de até 2 MB.');
    $raw=file_get_contents($f['tmp_name']);$info=@getimagesizefromstring($raw);
    if(!$info||!in_array($info['mime'],['image/jpeg','image/png','image/webp'],true)||$info[0]>4096||$info[1]>4096)throw new InvalidArgumentException('Envie JPG, PNG ou WebP, até 4096 pixels por lado.');
    $media=bin2hex(random_bytes(16));$q=$db->prepare('INSERT INTO tf_manual_media(id,mime,content) VALUES(?,?,?)');
    $q->bindValue(1,$media);$q->bindValue(2,$info['mime']);$q->bindValue(3,$raw,PDO::PARAM_LOB);$q->execute();$img='/tech-finder/media.php?id='.$media;
  }
  $uses=array_values(array_unique(array_filter(array_map('trim',explode(',',field('uses',500))),static function($v){return $v!=='';})));
  return ['name'=>$name,'category'=>$cat,'brand'=>field('brand',100),'image'=>$img,'imageKind'=>field('image_kind',100)?:'Imagem ilustrativa','specs'=>$specs?:new stdClass(),'uses'=>$uses,'note'=>field('note',2000),'source'=>weburl(field('source',1500)),'articles'=>$old['articles']??[]];
}
function save_offer(PDO $db,string $id,int $offerId=0):void{
  $store=field('store',100);$url=weburl(field('url',1500));
  if($store===''||$url==='')throw new InvalidArgumentException('Informe a loja e o link de afiliado.');
  $raw=field('price',20);$price=null;$date=null;
  if($raw!==''){
    if(!preg_match('/^\d{1,7}(?:[.,]\d{1,2})?$/',$raw)||($price=(float)str_replace(',','.',$raw))<=0)throw new InvalidArgumentException('Informe o preço em reais, por exemplo 1299,90.');
    $date=field('price_date',10);$dt=DateTimeImmutable::createFromFormat('!Y-m-d',$date,new DateTimeZone('America/Campo_Grande'));
    if(!$dt||$dt->format('Y-m-d')!==$date||$date>(new DateTimeImmutable('today',new DateTimeZone('America/Campo_Grande')))->format('Y-m-d'))throw new InvalidArgumentException('Informe a data real em que conferiu o preço.');
  }
  $values=[$store,$url,$price,$date,field('condition',255),isset($_POST['affiliate'])?1:0,isset($_POST['offer_active'])?1:0];
  if($offerId){
    $q=$db->prepare('UPDATE tf_manual_offers SET store=?,url=?,price=?,price_date=?,condition_label=?,affiliate=?,active=? WHERE id=? AND product_id=?');$q->execute([...$values,$offerId,$id]);
  }else{
    $q=$db->prepare('INSERT INTO tf_manual_offers(store,url,price,price_date,condition_label,affiliate,active,product_id) VALUES(?,?,?,?,?,?,?,?)');$q->execute([...$values,$id]);
  }
}
$view=isset($_GET['edit'])||($_GET['view']??'')==='products'?'products':(($_GET['view']??'')==='awin'?'awin':'inbox');
$awinRows=[];$awinStatus=['total'=>0,'active'=>0,'last_sync'=>null];
$inboxRows=[];$inboxCounts=['pending'=>0,'ready'=>0,'published'=>0,'archived'=>0];
$err='';$ready=false;$authorized=false;$base=[];$all=[];$overrides=[];$offers=[];
$setup=dirname(__DIR__,3).'/techfinder-admin-setup.txt';
try{
  $db=tf_manual_pdo();
  // No public registration: a private setup file or an existing password is required.
  try{$hash=$db->query('SELECT password_hash FROM tf_admin_auth WHERE id=1')->fetchColumn();}
  catch(PDOException $e){if($e->getCode()!=='42S02')throw $e;$hash=false;}
  if($hash||is_readable($setup)){
    tf_manual_schema($db);$ready=true;
    $hash=$db->query('SELECT password_hash FROM tf_admin_auth WHERE id=1')->fetchColumn();
  }
  if($_SERVER['REQUEST_METHOD']==='POST'){
    validate_token();
    $action=field('action',30);
    if($action==='login'&&$ready){
      $password=field('password',72);$ip=hash('sha256',$_SERVER['REMOTE_ADDR']??'unknown');$now=time();
      $db->prepare('DELETE FROM tf_admin_attempts WHERE window_start<?')->execute([$now-900]);
      $db->beginTransaction();
      $q=$db->prepare('INSERT IGNORE INTO tf_admin_attempts(ip_key,attempts,window_start) VALUES(?,0,?)');$q->execute([$ip,$now]);
      $q=$db->prepare('SELECT attempts FROM tf_admin_attempts WHERE ip_key=? FOR UPDATE');$q->execute([$ip]);$attempts=(int)$q->fetchColumn();
      if($attempts>=8){$db->commit();throw new InvalidArgumentException('Muitas tentativas. Aguarde 15 minutos.');}
      $db->prepare('UPDATE tf_admin_attempts SET attempts=attempts+1 WHERE ip_key=?')->execute([$ip]);$db->commit();
      $ok=$hash?password_verify($password,$hash):false;
      if(!$hash&&is_readable($setup)){
        $secret=rtrim((string)file_get_contents($setup),"\r\n");
        if(strlen($secret)>=18&&strlen($secret)<=72&&hash_equals($secret,$password)){
          $q=$db->prepare('INSERT IGNORE INTO tf_admin_auth(id,password_hash) VALUES(1,?)');
          $q->execute([password_hash($password,PASSWORD_DEFAULT)]);
          $stored=$db->query('SELECT password_hash FROM tf_admin_auth WHERE id=1')->fetchColumn();
          $ok=$stored&&password_verify($password,$stored);if($ok)@unlink($setup);
        }
        unset($secret);
      }
      unset($password);
      if(!$ok)throw new InvalidArgumentException('Senha incorreta ou painel ainda não ativado.');
      $db->prepare('DELETE FROM tf_admin_attempts WHERE ip_key=?')->execute([$ip]);
      session_regenerate_id(true);$_SESSION['csrf']=bin2hex(random_bytes(32));$_SESSION['authorized']=true;$_SESSION['seen']=time();go('','Acesso autorizado.');
    }
    if(!$ready||!$hash||empty($_SESSION['authorized']))throw new InvalidArgumentException('Faça login para continuar.');
    if($action==='logout'){$_SESSION=[];session_destroy();header('Location: /tech-finder/admin/',true,303);exit;}
  }
  $authorized=$ready&&$hash&&!empty($_SESSION['authorized']);
  if($authorized){
    $base=tf_manual_base($db);$all=$base;
    foreach(tf_manual_read_products($db) as $row){
      $p=json_decode($row['payload'],true);if(!is_array($p))continue;$overrides[$row['id']]=$row;
      $all[$row['id']]=array_merge($all[$row['id']]??[],$p,['id'=>$row['id']]);
    }
    $offers=tf_manual_read_offers($db);
    $inboxCategories=array_values(array_unique(array_merge(array_column($all,'category'),['Computadores','Gabinetes','HDs','Headsets','Acessórios'])));
    if($view==='awin'||($_SERVER['REQUEST_METHOD']==='POST'&&strpos($action,'awin_')===0)){
      tf_inbox_schema($db);
      tf_awin_schema($db);
      if($_SERVER['REQUEST_METHOD']==='POST'&&$action==='awin_sync_full'){
        $sync=tf_awin_catalog_sync($db);tf_awin_redirect('Catálogo remoto atualizado: '.$sync['active'].' produtos elegíveis.');
      }
      if($_SERVER['REQUEST_METHOD']==='POST'&&strpos($action,'awin_')===0)tf_awin_action($db,$action,$all);
      $awinStatus=tf_awin_catalog_status($db);
      $awinRows=$db->query('SELECT inbox_id,payload,imported_at FROM tf_awin_pilot ORDER BY imported_at DESC,inbox_id DESC LIMIT 20')->fetchAll();
    }
    if($view==='inbox'||($_SERVER['REQUEST_METHOD']==='POST'&&strpos($action,'inbox_')===0)){
      tf_inbox_schema($db);
      if($_SERVER['REQUEST_METHOD']==='POST'&&strpos($action,'inbox_')===0)tf_inbox_action($db,$action,$all,$overrides,$inboxCategories);
      if(($_GET['export']??'')==='1'&&$_SERVER['REQUEST_METHOD']==='GET')tf_inbox_export($db,$all,$overrides,$inboxCategories);
      $inboxRows=tf_inbox_rows($db);$inboxCounts=tf_inbox_counts($db);
    }
    if($_SERVER['REQUEST_METHOD']==='POST'){
      $id=field('id',140);if($id!==''&&!isset($all[$id]))throw new InvalidArgumentException('Produto não encontrado.');
      if($action==='product'){
        $new=$id==='';if($new)$id='manual-'.bin2hex(random_bytes(12));
        $db->beginTransaction();
        $p=product_data($db,$all[$id]??[]);
        save_override($db,$id,$p,isset($_POST['product_active']));
        if($new&&(field('url',1500)!==''||field('store',100)!==''))save_offer($db,$id);
        $db->commit();go($id,'Produto salvo. As alterações já estarão disponíveis no catálogo público.');
      }
      if($id==='')throw new InvalidArgumentException('Selecione um produto.');
      if($action==='offer'){save_offer($db,$id,(int)field('offer_id',20));go($id,'Oferta salva. Confira os resultados do comparador.');}
      if($action==='visibility'){
        $payload=$overrides[$id]??null;
        $p=$payload?json_decode($payload['payload'],true):[];
        if(!$p){$p=array_intersect_key($all[$id],array_flip(['name','category','brand','image','imageKind','specs','uses','note','source']));}
        save_override($db,$id,$p,field('active',1)==='1');go($id,'Visibilidade atualizada.');
      }
      throw new InvalidArgumentException('Operação inválida.');
    }
  }
}catch(InvalidArgumentException $e){if(isset($db)&&$db->inTransaction())$db->rollBack();$err=$e->getMessage();}
catch(Throwable $e){if(isset($db)&&$db->inTransaction())$db->rollBack();error_log('Tech Finder admin: operation failed');$err='Não foi possível concluir. Confira a conexão do banco de dados e tente novamente.';}
if($authorized&&$view==='inbox'&&$err){try{$inboxRows=tf_inbox_rows($db);$inboxCounts=tf_inbox_counts($db);}catch(Throwable $e){}}
$flash=$_SESSION['flash']??'';unset($_SESSION['flash']);
$edit=$_GET['edit']??'';if(!is_string($edit)||!isset($all[$edit]))$edit='';
$p=$edit!==''?$all[$edit]:[];
$active=$edit===''||!isset($overrides[$edit])||(bool)$overrides[$edit]['active'];
$categories=array_values(array_unique(array_merge(array_column($all,'category'),['Computadores','Gabinetes','HDs','Headsets','Acessórios'])));
sort($categories,SORT_NATURAL|SORT_FLAG_CASE);
$specLines=[];foreach($p['specs']??[] as $k=>$v){if(is_scalar($v))$specLines[]=$k.': '.$v;}
$today=(new DateTimeImmutable('today',new DateTimeZone('America/Campo_Grande')))->format('Y-m-d');
function offer_fields(array $o,string $today):void{?>
  <div class="fields">
  <label>Loja / marketplace <input name="store" maxlength="100" list="stores" placeholder="Mercado Livre" value="<?=h($o['store']??'')?>"></label>
  <label>Link de compra / afiliado <input name="url" type="url" maxlength="1500" placeholder="https://..." value="<?=h($o['url']??'')?>"></label>
  <label>Preço em R$ (opcional) <input name="price" inputmode="decimal" placeholder="1299,90" value="<?=h($o['price']??'')?>"></label>
  <label>Data da conferência <input type="date" name="price_date" max="<?=h($today)?>" value="<?=h($o['price_date']??$today)?>"></label>
  <label class="wide">Condição / pagamento / variante <input name="condition" maxlength="255" placeholder="Novo · Pix · 16 GB" value="<?=h($o['condition_label']??'')?>"></label>
  </div>
  <div class="checks"><label><input name="affiliate" type="checkbox" <?=!isset($o['affiliate'])||$o['affiliate']?'checked':''?>> Link de afiliado</label><label><input name="offer_active" type="checkbox" <?=!isset($o['active'])||$o['active']?'checked':''?>> Oferta publicada</label></div>
<?php }
?>
<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow,noarchive"><title>Painel Tech Finder | Muito Mais Tech</title><link rel="icon" href="/favicon.svg"><link rel="stylesheet" href="admin.css?v=2"><script src="admin.js?v=3" defer></script></head>
<body><header><a href="/"><img src="/imagens/logo-muito-mais-tech.svg" width="190" height="43" alt="Muito Mais Tech"></a><span>Painel de produtos</span><?php if($authorized):?><form method="post"><?php token();?><input type="hidden" name="action" value="logout"><button class="secondary">Sair</button></form><?php endif;?></header>
<main>
<?php if($err):?><div class="alert error" role="alert"><?=h($err)?></div><?php endif;?>
<?php if($flash):?><div class="alert success" role="status"><?=h($flash)?></div><?php endif;?>
<?php if(!$authorized):?>
<section class="login panel"><h1>Administração do Tech Finder</h1>
<?php if($ready):?><p>Acesso exclusivo do administrador.</p><form method="post"><?php token();?><input type="hidden" name="action" value="login"><label>Senha de acesso<input type="password" name="password" required maxlength="72" autocomplete="current-password"></label><button>Entrar</button></form>
<?php else:?><p>O painel está protegido e ainda não foi ativado. Configure o acesso privado na hospedagem.</p><?php endif;?>
<a href="/">Voltar ao portal</a></section>
<?php else:?>
<nav class="admin-tabs" aria-label="Seções"><a href="?view=inbox" <?= $view==='inbox'?'aria-current="page"':''?>>Caixa de entrada de links</a><a href="?view=products" <?= $view==='products'?'aria-current="page"':''?>>Produtos e ofertas</a><a href="?view=awin" <?= $view==='awin'?'aria-current="page"':''?>>Integrações</a></nav>
<?php if($view==='inbox'){require __DIR__.'/inbox-view.php';}elseif($view==='awin'){require __DIR__.'/awin-view.php';}else{?>
<div class="top"><div><h1>Produtos e ofertas</h1><p>Cadastre um produto uma vez e adicione links de diferentes lojas.</p></div><a class="button secondary" href="/#tech-finder" target="_blank" rel="noopener">Ver comparador ↗</a></div>
<div class="stats"><div><strong><?=count($all)?></strong><span>Produtos</span></div><div><strong><?=count($offers)?></strong><span>Ofertas cadastradas</span></div><div><strong><?=count(array_filter($offers,static function($o){return (bool)$o['active'];}))?></strong><span>Ofertas ativas</span></div></div>
<div class="layout"><aside class="panel"><div class="asidehead"><h2>Catálogo</h2><a class="button" href="?view=products">+ Novo</a></div><input id="filter" type="search" placeholder="Pesquisar produto ou categoria" aria-label="Pesquisar produtos"><div class="product-list" id="product-list">
<?php foreach($all as $item):$hidden=isset($overrides[$item['id']])&&!(int)$overrides[$item['id']]['active'];?>
<a href="?edit=<?=h(rawurlencode($item['id']))?>" class="item <?=$edit===$item['id']?'selected':''?>" data-search="<?=h($item['name'].' '.$item['category'].' '.($item['brand']??''))?>"><strong><?=h($item['name'])?></strong><span><?=h($item['category'])?><?= $hidden?' · Arquivado':''?></span></a>
<?php endforeach;?></div></aside>
<div class="editor">
<section class="panel"><h2><?=$edit?'Editar produto':'Cadastrar produto'?></h2><form method="post" enctype="multipart/form-data"><?php token();?><input type="hidden" name="action" value="product"><input type="hidden" name="id" value="<?=h($edit)?>">
<div class="fields"><label class="wide">Nome completo / modelo<input name="name" required maxlength="255" placeholder="Ex.: Kingston Fury Beast DDR4 16 GB" value="<?=h($p['name']??'')?>"></label>
<label>Categoria<input name="category" list="categories" required maxlength="80" placeholder="Memórias RAM" value="<?=h($p['category']??'')?>"></label>
<label>Marca (opcional)<input name="brand" maxlength="100" value="<?=h($p['brand']??'')?>"></label>
<label class="wide">URL da imagem (opcional)<input name="image" maxlength="512" placeholder="https://... ou /imagens/..." value="<?=h($p['image']??'')?>"></label>
<label>Ou envie uma imagem (JPG/PNG/WebP, até 2 MB)<input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label>
<label>Identificação da imagem<select name="image_kind"><?php foreach(['Imagem ilustrativa','Foto do produto','Imagem de categoria','Ilustração do modelo'] as $kind):?><option <?=($p['imageKind']??'')===$kind?'selected':''?>><?=h($kind)?></option><?php endforeach;?></select></label>
<?php if(!empty($p['image'])):?><div class="wide preview"><img src="<?=h($p['image'])?>" alt="Imagem cadastrada" loading="lazy"></div><?php endif;?>
<label class="wide">Especificações (uma por linha: característica: valor)<textarea name="specs" rows="7" placeholder="Capacidade: 16 GB&#10;Tipo: DDR4&#10;Frequência: 3200 MHz"><?=h(implode("\n",$specLines))?></textarea></label>
<div class="wide research"><button type="button" class="secondary" id="copy-research">Copiar pedido de pesquisa para o ChatGPT</button><small id="copy-status" role="status">Opcional: peça as especificações verificadas, copie a resposta e cole acima.</small></div>
<label class="wide">Perfis de uso (separe por vírgula)<input name="uses" maxlength="500" placeholder="Jogos, Estudo e trabalho" value="<?=h(implode(', ',$p['uses']??[]))?>"></label>
<label class="wide">Observação / recomendação (opcional)<textarea name="note" rows="3"><?=h($p['note']??'')?></textarea></label>
<label class="wide">Fonte técnica (opcional)<input type="url" name="source" placeholder="https://fabricante..." maxlength="1500" value="<?=h($p['source']??'')?>"></label></div>
<?php if(!$edit):?><h3>Primeira oferta (opcional)</h3><p>Preencha o preço somente se conferiu na loja. Sem preço, o visitante poderá consultar a oferta pelo link.</p><?php offer_fields([],$today);?><?php endif;?>
<label class="check"><input type="checkbox" name="product_active" <?=$active?'checked':''?>> Produto publicado no comparador</label>
<button type="submit">Salvar produto<?=$edit?'':' e oferta'?></button>
</form></section>
<?php if($edit):?>
<section class="panel"><h2>Ofertas por loja</h2><p>Ao cadastrar ofertas aqui, elas passam a substituir o link e o preço antigos deste produto no comparador. Valores conferidos há mais de 7 dias não entram no filtro por orçamento.</p>
<?php $current=array_values(array_filter($offers,static function($o)use($edit){return $o['product_id']===$edit;})); foreach($current as $o):?>
<details class="offer"><summary><?=h($o['store'])?><?=$o['price']!==null?' · R$ '.h(number_format((float)$o['price'],2,',','.')):''?><?=!(int)$o['active']?' · Arquivada':''?></summary><form method="post"><?php token();?><input type="hidden" name="action" value="offer"><input type="hidden" name="id" value="<?=h($edit)?>"><input type="hidden" name="offer_id" value="<?=h($o['id'])?>"><?php offer_fields($o,$today);?><button>Salvar alterações</button></form></details>
<?php endforeach;?>
<h3>Adicionar oferta</h3><form method="post"><?php token();?><input type="hidden" name="action" value="offer"><input type="hidden" name="id" value="<?=h($edit)?>"><?php offer_fields([],$today);?><button>Adicionar oferta</button></form></section>
<?php endif;?>
</div></div><datalist id="categories"><?php foreach($categories as $c):?><option value="<?=h($c)?>"><?php endforeach;?></datalist><datalist id="stores"><?php foreach(['Mercado Livre','KaBuM!','AliExpress','Shopee','Amazon','Magalu','Pichau','TerabyteShop','Samsung'] as $s):?><option value="<?=h($s)?>"><?php endforeach;?></datalist>
<?php }?>
<?php endif;?>
</main></body></html>

