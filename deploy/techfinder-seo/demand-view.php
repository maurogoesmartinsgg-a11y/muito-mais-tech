<?php
// This view is only included after the existing admin authentication gate.
if (!isset($authorized) || $authorized !== true || !isset($all, $offers) || !function_exists('h')) { http_response_code(404); exit; }
$seoCats=['Celulares','Placas de vídeo','Processadores','Notebooks'];
$seoCat=$_GET['category']??''; if(!is_string($seoCat)||!in_array($seoCat,$seoCats,true))$seoCat='';
$seoStatus=$_GET['status']??'pending'; if(!is_string($seoStatus)||!in_array($seoStatus,['pending','published','all'],true))$seoStatus='pending';
$seoRoot=dirname(__DIR__); $seoPath=dirname(__DIR__,3).'/techfinder-demand-v4.json';
$seoError=''; $seoProducts=$all; $seoRegistry=[]; $seoRows=[];
try{
  $seoExtra=json_decode((string)file_get_contents($seoRoot.'/compare-data.json'),true,512,JSON_THROW_ON_ERROR);
  foreach($seoExtra['products']??[] as $entry){if(!empty($entry['id']))$seoProducts[$entry['id']]=array_merge($entry,$seoProducts[$entry['id']]??[]);}
  foreach($seoExtra['articles']??[] as $entry){$ids=$entry['pair']??[];$url=$entry['url']??'';if(count($ids)!==2||!is_string($url)||!preg_match('~^/[a-z0-9-]+/$~D',$url)||!is_file(dirname($seoRoot).$url.'index.html'))continue;sort($ids,SORT_STRING);$seoRegistry[implode('|',$ids)]=$entry;}
  $raw=is_file($seoPath)?file_get_contents($seoPath,false,null,0,4000001):'[]';
  if($raw===false||strlen($raw)>4000000)throw new RuntimeException('read');
  $data=json_decode($raw,true,512,JSON_THROW_ON_ERROR);if(!is_array($data))throw new RuntimeException('format');
  $hasOffer=[];foreach($offers as $off){if(!empty($off['active'])&&!empty($off['url']))$hasOffer[$off['product_id']??'']=true;}
  foreach($data as $r){
    $ids=$r['ids']??[];$cat=$r['category']??'';$count=(int)($r['count']??0);if(!is_array($ids)||count($ids)!==2||!in_array($cat,$seoCats,true)||$count<=0)continue;
    if(!is_string($ids[0])||!is_string($ids[1])||!preg_match('/^[a-zA-Z0-9_-]{1,140}$/D',$ids[0])||!preg_match('/^[a-zA-Z0-9_-]{1,140}$/D',$ids[1]))continue;
    sort($ids,SORT_STRING);$article=$seoRegistry[implode('|',$ids)]??null;$names=[];$known=true;$links=0;$specs=0;
    foreach($ids as $id){$p=$seoProducts[$id]??null;if(!$p||($p['category']??'')!==$cat)$known=false;$names[]=$p['name']??$id;if(!empty($hasOffer[$id])||!empty($p['offer']))$links++;if(!empty($p['specs']))$specs++;}
    $seoRows[]=['ids'=>$ids,'names'=>$names,'category'=>$cat,'count'=>$count,'last'=>(string)($r['last']??''),'article'=>$article,'known'=>$known,'links'=>$links,'specs'=>$specs];
  }
}catch(Throwable $e){$seoError='Não foi possível ler o relatório de demanda. Nenhum dado foi alterado.';error_log('Tech Finder SEO: report unavailable');}
usort($seoRows,static fn($a,$b)=>($b['count']<=>$a['count'])?:strcmp($b['last'],$a['last']));
$seoPending=array_values(array_filter($seoRows,static fn($x)=>!$x['article']&&$x['known']));
$seoUnknown=count(array_filter($seoRows,static fn($x)=>!$x['known']));
$seoShown=array_values(array_filter($seoRows,static fn($x)=>($seoCat===''||$x['category']===$seoCat)&&($seoStatus==='all'||($seoStatus==='published'?(bool)$x['article']:!$x['article']))));
?>
<div class="top"><div><h1>Oportunidades SEO</h1><p>Transforme comparações solicitadas na Tech Finder em pautas de compra.</p></div><a class="button secondary" href="/comparativos/" target="_blank" rel="noopener">Ver Tech Finder ↗</a></div>
<?php if($seoError):?><div class="alert error" role="alert"><?=h($seoError)?></div><?php endif;?>
<div class="stats"><div><strong><?=array_sum(array_column($seoRows,'count'))?></strong><span>Solicitações acumuladas</span></div><div><strong><?=count($seoPending)?></strong><span>Pares sem artigo identificado</span></div><div><strong><?=count(array_filter($seoRows,static fn($x)=>!!$x['article']))?></strong><span>Pares com artigo</span></div></div>
<section class="panel"><h2>Fila de pesquisa</h2><p>Ordenada por solicitações. Uma solicitação não equivale a um visitante único nem a uma busca no Google; bots e repetições podem influenciar o total. Valide o potencial externo antes de publicar.</p>
<form method="get" class="fields"><input type="hidden" name="view" value="demand"><label>Categoria<select name="category"><option value="">Todas</option><?php foreach($seoCats as $c):?><option value="<?=h($c)?>" <?=$seoCat===$c?'selected':''?>><?=h($c)?></option><?php endforeach;?></select></label><label>Situação<select name="status"><?php foreach(['pending'=>'Sem artigo','published'=>'Com artigo','all'=>'Todas'] as $k=>$v):?><option value="<?=h($k)?>" <?=$seoStatus===$k?'selected':''?>><?=h($v)?></option><?php endforeach;?></select></label><div><button type="submit">Atualizar fila</button></div></form>
<?php if(!$seoError&&!$seoShown):?><p>Nenhuma comparação encontrada neste filtro. Os próximos visitantes alimentarão a fila automaticamente.</p><?php endif;?>
<?php if($seoUnknown):?><p><small><?=$seoUnknown?> par(es) têm identificação incompleta. Revise o cadastro antes de usar como pauta.</small></p><?php endif;?>
<?php foreach(array_slice($seoShown,0,100) as $r):$kw=implode(' vs ',$r['names']);$title=$kw.': qual vale mais a pena?';$brief="Muito Mais Tech — pauta SEO\nPalavra-chave: ".$kw."\nTítulo sugerido: ".$title."\nSinal interno: ".$r['count']." solicitação(ões), não volume Google.\nValide no Search Console/Google Trends e nos resultados de busca; consulte fabricantes e benchmarks comparáveis. Compare preço total, vantagens, limitações e variantes. Verifique ofertas de afiliados e datas. Apresente decisão por perfil, fontes e Tech Finder. Não invente dados nem publique sem revisão.";?>
<article class="panel"><h3><?=h($title)?></h3><p><strong><?=$r['count']?> solicitação(ões)</strong> · <?=h($r['category'])?> · Última: <?=h($r['last'])?></p>
<p><?= $r['article']?'Artigo integrado':($r['known']?'Pauta a validar':'Revisar identificação') ?> · Ficha técnica cadastrada: <?=$r['specs']?>/2 · Link de oferta cadastrado: <?=$r['links']?>/2</p>
<?php if($r['article']):?><a class="button secondary" href="<?=h($r['article']['url'])?>" target="_blank" rel="noopener">Abrir artigo</a><?php elseif($r['known']):?>
<div class="checks"><a class="button secondary" href="https://trends.google.com/trends/explore?geo=BR&amp;q=<?=h(rawurlencode($kw))?>" target="_blank" rel="noopener noreferrer">Validar no Google Trends ↗</a><a class="button secondary" href="https://www.google.com/search?q=<?=h(rawurlencode($kw))?>" target="_blank" rel="noopener noreferrer">Pesquisar concorrentes ↗</a></div>
<details><summary>Briefing para produzir o artigo</summary><label>Copie o pedido abaixo para o ChatGPT<textarea rows="8" readonly><?=h($brief)?></textarea></label></details><?php endif;?>
</article>
<?php endforeach;?>
<?php if(count($seoShown)>100):?><p>Mostrando as primeiras 100 comparações. Use os filtros para refinar.</p><?php endif;?>
</section>
