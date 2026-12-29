<?php
declare(strict_types=1);
// No cookies, IP addresses, user agents or visitor identifiers are stored.
function demandPath(): string { return dirname(__DIR__,2).'/techfinder-demand-v4.json'; }
function demandRead($f): array {
    rewind($f);$raw=stream_get_contents($f, 4000000);
    if($raw===false||$raw==='')return [];
    $v=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
    if(!is_array($v))throw new RuntimeException('Invalid data');
    return $v;
}
if(PHP_SAPI==='cli'){
    $path=demandPath();if(!is_file($path)){echo "Sem comparações registradas.\n";exit;}
    $f=fopen($path,'r');if(!$f||!flock($f,LOCK_SH))exit(1);
    $data=demandRead($f);flock($f,LOCK_UN);fclose($f);
    uasort($data,fn($a,$b)=>($b['count']??0)<=>($a['count']??0));
    echo "Solicitações (não visitantes únicos) | Categoria | Modelos | Artigo | Última solicitação\n";
    foreach(array_slice($data,0,100) as $v)printf("%d | %s | %s | %s | %s\n",$v['count'],$v['category'],implode(' vs ',$v['ids']),$v['editorial']?'sim':'não',$v['last']);
    exit;
}
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');
function fail(int $code): never {http_response_code($code);echo '{"ok":false}';exit;}
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){header('Allow: POST');fail(405);}
if(($_SERVER['HTTP_ORIGIN']??'')!=='https://muitomaistech.com')fail(403);
if((int)($_SERVER['CONTENT_LENGTH']??0)>2048)fail(413);
try{$x=json_decode(file_get_contents('php://input',false,null,0,2049),true,16,JSON_THROW_ON_ERROR);}catch(Throwable $e){fail(400);}
$ids=$x['ids']??null;$cat=$x['category']??null;
if(!is_array($ids)||count($ids)!==2||array_keys($ids)!==[0,1]||!is_string($cat)||!in_array($cat,['Celulares','Placas de vídeo','Processadores','Notebooks'],true))fail(400);
foreach($ids as $id)if(!is_string($id)||!preg_match('/^[a-zA-Z0-9_-]{1,140}$/D',$id))fail(400);
if($ids[0]===$ids[1])fail(400);sort($ids,SORT_STRING);
$key=hash('sha256',implode('|',$ids));$path=demandPath();$lock=null;
try{
    $lock=fopen($path.'.lock','c');if(!$lock||!flock($lock,LOCK_EX))throw new RuntimeException('lock');
    chmod($path.'.lock',0600);
    $data=[];if(is_file($path)){$f=fopen($path,'r');if(!$f)throw new RuntimeException('read');try{$data=demandRead($f);}finally{fclose($f);}}
    if(!isset($data[$key])&&count($data)>=5000)fail(429);
    $today=gmdate('Y-m-d');$old=$data[$key]??[];
    // Bound automated traffic's contribution; report remains indicative.
    $daily=($old['last']??'')===$today?(int)($old['daily']??0):0;
    if($daily>=1000)fail(429);
    $data[$key]=['ids'=>$ids,'category'=>$cat,'editorial'=>($x['editorial']??false)===true,'count'=>(int)($old['count']??0)+1,'daily'=>$daily+1,'last'=>$today];
    $json=json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
    $tmp=tempnam(dirname($path),'tfd-');if($tmp===false)throw new RuntimeException('temp');chmod($tmp,0600);
    if(file_put_contents($tmp,$json)!==strlen($json)||!rename($tmp,$path)){@unlink($tmp);throw new RuntimeException('write');}
    echo '{"ok":true}';
}catch(Throwable $e){error_log('Tech Finder: demand storage unavailable.');fail(503);}
finally{if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
