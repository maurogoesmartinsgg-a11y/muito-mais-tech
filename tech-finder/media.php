<?php
declare(strict_types=1);
require __DIR__.'/manual.php';
header('X-Content-Type-Options: nosniff');
$id=$_GET['id']??'';
if(!is_string($id)||!preg_match('/\A[a-f0-9]{32}\z/',$id)||!in_array($_SERVER['REQUEST_METHOD']??'',['GET','HEAD'],true)){http_response_code(404);exit;}
try{
  $q=tf_manual_pdo()->prepare('SELECT mime,content FROM tf_manual_media WHERE id=?');
  $q->execute([$id]);$row=$q->fetch();
  if(!$row||!in_array($row['mime'],['image/jpeg','image/png','image/webp'],true)){http_response_code(404);exit;}
  header('Content-Type: '.$row['mime']);header('Cache-Control: public, max-age=86400, immutable');
  header('Content-Security-Policy: default-src \'none\'; sandbox');
  if($_SERVER['REQUEST_METHOD']==='GET')echo $row['content'];
}catch(Throwable $e){http_response_code(404);}
