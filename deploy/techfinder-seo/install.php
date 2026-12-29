<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
$target='tech-finder/admin/index.php';$dest='tech-finder/admin/demand-view.php';$old=file_get_contents($target);if($old===false||file_exists($dest))throw new RuntimeException('Arquivo ausente ou já instalado.');
function replaceOnce(string $s,string $a,string $b):string{if(substr_count($s,$a)!==1)throw new RuntimeException('Marcador não encontrado: '.substr($a,0,80));return str_replace($a,$b,$s);}
$routeA='$view=isset($_GET[\'edit\'])||($_GET[\'view\']??\'\')===\'products\'?\'products\':\'inbox\';';
$routeB='$view=isset($_GET[\'edit\'])||($_GET[\'view\']??\'\')===\'products\'?\'products\':(($_GET[\'view\']??\'\')===\'awin\'?\'awin\':\'inbox\');';
$route=str_contains($old,$routeB)?$routeB:$routeA;
$s=replaceOnce($old,$route,$route.'if(!isset($_GET[\'edit\'])&&($_GET[\'view\']??\'\')===\'demand\')$view=\'demand\';');
$start=strpos($s,'<nav class="admin-tabs"');$end=strpos($s,'</nav>',$start);if($start===false||$end===false)throw new RuntimeException('Nav ausente');
$link='<a href="?view=demand" <?= $view===\'demand\'?\'aria-current="page"\':\'\'?>>Oportunidades SEO</a>';
$s=substr($s,0,$end).$link.substr($s,$end);
$s=replaceOnce($s,'<?php if($view===\'inbox\'){require __DIR__.\'/inbox-view.php\';}', '<?php if($view===\'demand\'){require __DIR__.\'/demand-view.php\';}elseif($view===\'inbox\'){require __DIR__.\'/inbox-view.php\';}');
$asset=__DIR__.'/demand-view.php';if(!is_readable($asset))throw new RuntimeException('View ausente');
$candidate=__DIR__.'/candidate.php';
if(in_array('--check',$argv,true)){if(file_put_contents($candidate,$s)!==strlen($s))throw new RuntimeException('Falha no candidato');echo "OK: autenticação original preservada, candidato preparado para php -l.\n";exit;}
if(!is_file($candidate)||file_get_contents($candidate)!==$s)throw new RuntimeException('Candidato não corresponde ao arquivo ativo. Rode --check e php -l primeiro.');
$backup=dirname(getcwd()).'/mtt-seo-backup-'.date('Ymd-His');if(!mkdir($backup,0700)||file_put_contents($backup.'/index.php',$old)!==strlen($old))throw new RuntimeException('Backup falhou');
if(!copy($asset,$dest))throw new RuntimeException('View falhou');$temp=$target.'.seo-tmp';if(file_put_contents($temp,$s)!==strlen($s)||!rename($temp,$target)){unlink($dest);throw new RuntimeException('Publicação falhou');}
echo "OK: aba SEO publicada; backup em ".$backup."\n";
