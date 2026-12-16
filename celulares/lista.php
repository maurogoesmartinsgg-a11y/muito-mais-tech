<?php
// A categoria acompanha os cartões da página inicial, inclusive sem JavaScript.
header('Content-Type: text/html; charset=UTF-8');
$template = file_get_contents(__DIR__.'/index.html');
$home = file_get_contents(dirname(__DIR__).'/index.html');
preg_match_all('~<a\b[^>]*\bclass="article-card"[^>]*>.*?</a>~is', $home, $matches);
$cards = array_filter($matches[0], static fn($card) =>
    preg_match('~<div\s+class="card-cat">\s*Celulares\s*</div>~iu', $card));
echo $matches[0] ? preg_replace_callback('~<!--posts-->.*?<!--fim-->~s',
    static fn() => implode("\n", $cards) ?: '<p>Nenhum artigo nesta categoria.</p>', $template) : $template;
