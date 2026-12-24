<?php
// This view is included by index.php only after authentication.
if (($authorized??false)!==true) {http_response_code(404);exit;}
$preview=$_SESSION['awin_preview']??null;
$sample=is_array($preview)&&time()-($preview['time']??0)<=1800?$preview['products']:[];
?>
<div class="top"><div><h1>Integrações de afiliados</h1><p>KaBuM! via Awin · Catálogo automático e piloto de revisão.</p></div><a class="button secondary" href="?view=inbox&amp;status=pending">Ver pendências</a></div>
<section class="panel">
  <h2>Catálogo completo — Tech Finder</h2>
  <p><?=h($awinStatus['active'])?> produtos elegíveis no banco automático. Produtos manuais com o mesmo identificador têm prioridade.</p>
  <p>Última sincronização UTC: <?=h($awinStatus['last_sync']??'Ainda não sincronizado')?></p>
  <p>A sincronização inclui novos produtos disponíveis, atualiza preços do feed e oculta itens ausentes. Os 20 registros do piloto permanecem na fila de revisão.</p>
  <form method="post" action="?view=awin"><?php token();?>
    <input type="hidden" name="action" value="awin_sync_full">
    <button type="submit" <?=!is_readable(tf_awin_config_path())?'disabled':''?>>Sincronizar catálogo completo e disponibilizar no Tech Finder</button>
  </form>
</section>
<section class="panel">
  <h2>KaBuM! — Awin (piloto)</h2>
  <p>Programa 17729 · catálogo 46967 · conta de afiliado 3194314.</p>
  <p>Seleção inicial: até cinco itens por grupo (hardware, computadores, periféricos e celulares). O arquivo de origem nunca é armazenado no repositório.</p>
  <form method="post" action="?view=awin" enctype="multipart/form-data"><?php token();?>
    <input type="hidden" name="action" value="awin_preview">
    <label>Catálogo CSV ou GZIP (até 12 MB)<input type="file" name="awin_file" accept=".csv,.gz,application/gzip,text/csv" required></label>
    <button type="submit">Gerar prévia do arquivo</button>
  </form>
  <hr>
  <form method="post" action="?view=awin"><?php token();?>
    <input type="hidden" name="action" value="awin_download">
    <p>Feed remoto: <?=is_readable(tf_awin_config_path())?'arquivo privado localizado (conexão ainda não verificada)':'configuração privada pendente'?>.</p>
    <button type="submit" class="secondary" <?=!is_readable(tf_awin_config_path())?'disabled':''?>>Baixar e gerar prévia do feed</button>
  </form>
</section>
<?php if($sample):?>
<section class="panel">
  <h2>Prévia — <?=count($sample)?> itens</h2>
  <p>Os preços abaixo são valores informados pelo feed, sem data comprovada de atualização. Eles não serão considerados cotações verificadas na fila. Confira variantes e preços antes da publicação.</p>
  <?php foreach($sample as $p):?>
    <details class="offer"><summary><?=h($p['name'])?> · R$ <?=h(number_format((float)$p['price'],2,',','.'))?></summary>
      <p><?=h($p['category'])?> · <?=h($p['brand'])?></p>
      <?php if($p['image']!==''):?><div class="preview"><img loading="lazy" src="<?=h($p['image'])?>" alt="Imagem fornecida pela Awin"></div><?php endif;?>
      <p><?=h($p['description'])?></p>
      <p>EAN: <?=h($p['ean']?:'Não informado')?> · MPN: <?=h($p['mpn']?:'Não informado')?></p>
      <p><a href="<?=h($p['source'])?>" target="_blank" rel="noopener noreferrer">Produto na KaBuM!</a></p>
    </details>
  <?php endforeach;?>
  <form method="post" action="?view=awin"><?php token();?><input type="hidden" name="action" value="awin_queue"><button type="submit">Importar para revisão (não publicar)</button></form>
</section>
<?php endif;?>
<section class="panel"><h2>Histórico do piloto — <?=count($awinRows)?> / <?=TF_AWIN_LIMIT?></h2>
  <p>Os registros permanecem na caixa de entrada, não no catálogo público. Repetições e links já cadastrados são ignorados. O limite total do piloto é 20.</p>
  <?php if(!$awinRows):?><p>Nenhum item importado.</p><?php endif;?>
  <?php foreach($awinRows as $row):$p=json_decode($row['payload'],true);if(!is_array($p))continue;?>
    <details class="offer"><summary><?=h($p['name'])?> · pendência #<?=h($row['inbox_id'])?></summary>
      <p><?=h($p['category'])?> · <?=h($p['brand'])?></p>
      <p>Preço no feed: R$ <?=h(number_format((float)$p['price'],2,',','.'))?> (não verificado)</p>
      <p><?=h($p['description'])?></p>
      <p>EAN: <?=h($p['ean']?:'Não informado')?> · MPN: <?=h($p['mpn']?:'Não informado')?></p>
      <p><a href="<?=h($p['source'])?>" target="_blank" rel="noopener noreferrer">Produto na KaBuM!</a></p>
    </details>
  <?php endforeach;?>
  <a class="button secondary" href="?view=inbox&amp;status=pending">Abrir caixa de entrada de links</a>
</section>

<?php require __DIR__.'/shopee-feed-review.php'; ?>
