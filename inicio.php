<?php
header('Vary: Accept');
header('Cache-Control: no-cache, no-store');
header('Link: <https://muitomaistech.com/index.md>; rel="alternate"; type="text/markdown", <https://muitomaistech.com/llms.txt>; rel="describedby"; type="text/plain"');
$quality = [];
foreach (explode(',', strtolower($_SERVER['HTTP_ACCEPT'] ?? '')) as $item) {
    $parts = array_map('trim', explode(';', $item));
    $mime = array_shift($parts);
    $q = 1;
    foreach ($parts as $param) {
        if (str_starts_with($param, 'q=')) $q = (float) substr($param, 2);
    }
    $quality[$mime] = $q;
}
$md = ($quality['text/markdown'] ?? 0) > 0 && $quality['text/markdown'] >= ($quality['text/html'] ?? 0);
header('Content-Type: '.($md ? 'text/markdown' : 'text/html').'; charset=utf-8');
readfile(__DIR__.($md ? '/index.md' : '/index.html'));
