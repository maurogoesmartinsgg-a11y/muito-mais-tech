<?php
// Run from public_html: php /private/staging/patch-live.php [--check]
$base=__DIR__;
function once($s,$from,$to){if(substr_count($s,$from)!==1)throw new Exception("Marcador ausente ou duplicado: ".substr($from,0,70));return str_replace($from,$to,$s);}
function region($s,$start,$end,$replacement){$a=strpos($s,$start);if($a===false||strpos($s,$start,$a+strlen($start))!==false)throw new Exception("Inicio ambiguo: ".$start);$b=strpos($s,$end,$a);if($b===false)throw new Exception("Fim ausente: ".$end);return substr($s,0,$a).$replacement.substr($s,$b);}
function endSection($s,$start,$replacement){$a=strpos($s,$start);if($a===false||strpos($s,$start,$a+strlen($start))!==false)throw new Exception("Inicio de secao ambiguo: ".$start);$b=strpos($s,'</section>',$a);if($b===false)throw new Exception("Fim de secao ausente");return substr($s,0,$a).$replacement.substr($s,$b+strlen('</section>'));}
function assets($s){if(strpos($s,'/tech-finder/quick.css?v=2')!==false)throw new Exception("Versao ja instalada");return once($s,'</head>','<link rel="stylesheet" href="/tech-finder/quick.css?v=2"><script defer src="/tech-finder/quick.js?v=2"></script></head>');}
$files=['index.html','comparativos/index.html','poco-x7-pro-vs-poco-x8-pro/index.html'];$old=[];foreach($files as $f){$old[$f]=file_get_contents($f);if(!$old[$f])throw new Exception("Arquivo ausente ".$f);}
$h=region($old[$files[0]],'<h2 id="tf-title">','<details id="tfa-legacy-search">','<h2 id="tf-title">Antes de comprar, descubra se vale a pena.</h2><p>Compare produtos e encontre a melhor escolha para suas necessidades.</p>'.file_get_contents($base.'/home-fragment.html'));
$c=endSection($old[$files[1]],'<section class="tfa" id="assistente" data-tfa-advisor>',file_get_contents($base.'/category-fragment.html'));
$a=endSection($old[$files[2]],'<section class="tfa" id="assistente" data-tfa-advisor data-context="poco">',file_get_contents($base.'/poco-fragment.html'));
$a=region($a,'<p><strong>Resposta rápida:</strong>','<section class="tfa tfq" id="assistente"','');
$a=str_replace('Use a opção de upgrade acima para calcular o investimento líquido com uma possível revenda.','Use a opção “Já tenho o X7 Pro” acima para calcular o investimento líquido com uma possível revenda.',$a);
$new=[$files[0]=>assets($h),$files[1]=>assets($c),$files[2]=>assets($a)];
if(!str_contains($new[$files[0]],'id="tf-form"')||!str_contains($new[$files[2]],'Fontes técnicas')||!str_contains($new[$files[1]],'Comparações para sua próxima compra'))throw new Exception("Conteudo essencial ausente");
if(in_array('--check',$argv,true)){echo "OK: 3 paginas, marcadores e conteudo preservados.\n";exit;}
$backup='../mtt-techfinder-v3-backup-'.date('Ymd-His');if(!mkdir($backup,0700))throw new Exception("Backup falhou");
foreach($old as $f=>$v){if(file_put_contents($backup.'/'.str_replace('/','_',$f),$v)!==strlen($v))throw new Exception('Falha backup');}$assets=['quick.css','quick.js'];foreach($assets as $f){if(!is_readable($base.'/'.$f))throw new Exception('Asset ausente: '.$f);if(file_exists('tech-finder/'.$f))throw new Exception('Asset ja existe: '.$f);}
foreach($assets as $f){if(!copy($base.'/'.$f,'tech-finder/'.$f))throw new Exception('Falha asset '.$f);}
foreach($new as $f=>$v){if(file_put_contents($f.'.tfq.tmp',$v)!==strlen($v))throw new Exception('Falha temporario '.$f);}
$done=[];try{foreach($new as $f=>$v){if(!rename($f.'.tfq.tmp',$f))throw new Exception('Falha publicacao '.$f);$done[]=$f;}}catch(Throwable $e){foreach($done as $f)file_put_contents($f,$old[$f]);throw $e;}
echo "OK: 3 paginas publicadas. Backup em ".$backup."\n";
