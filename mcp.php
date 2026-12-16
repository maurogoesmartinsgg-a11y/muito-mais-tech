<?php
header('Cache-Control: no-store');
header('Content-Type: application/json; charset=utf-8');
if (isset($_SERVER['HTTP_ORIGIN']) && $_SERVER['HTTP_ORIGIN'] !== 'https://muitomaistech.com') {
    http_response_code(403);exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');http_response_code(405);exit;
}
$req = json_decode(file_get_contents('php://input',false,null,0,65537),false,32);
$id = null;
function reply($data, $code=0) {
    global $id;
    $message = ['jsonrpc'=>'2.0','id'=>$id];
    if ($code) $message['error']=['code'=>$code,'message'=>$data];
    else $message['result']=$data;
    echo json_encode($message,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    exit;
}
if (json_last_error() !== JSON_ERROR_NONE) reply('Parse error',-32700);
if (!is_object($req) || ($req->jsonrpc ?? '') !== '2.0' || !is_string($req->method ?? null)) reply('Invalid Request',-32600);
if (!property_exists($req,'id')) {http_response_code(202);exit;}
if (!is_int($req->id) && !is_string($req->id)) reply('Invalid Request',-32600);
$id = $req->id;
$card=json_decode(file_get_contents(__DIR__.'/.well-known/mcp/server-card.json'));
$resources=[
 ['uri'=>'https://muitomaistech.com/index.md','name'=>'Guias e contato','mimeType'=>'text/markdown'],
 ['uri'=>'https://muitomaistech.com/llms.txt','name'=>'Catálogo do site','mimeType'=>'text/plain']
];
switch ($req->method) {
 case 'initialize':
    reply(['protocolVersion'=>$card->protocolVersion,'serverInfo'=>$card->serverInfo,'capabilities'=>$card->capabilities]);
 case 'ping': reply((object)[]);
 case 'resources/list': reply(['resources'=>$resources]);
 case 'resources/templates/list': reply(['resourceTemplates'=>[]]);
 case 'resources/read':
    foreach ($resources as $r) {
        if (($req->params->uri ?? '') === $r['uri']) {
            $r['text']=file_get_contents(__DIR__.'/'.basename($r['uri']));
            reply(['contents'=>[$r]]);
        }
    }
    reply('Resource not found',-32002);
 default: reply('Method not found',-32601);
}
