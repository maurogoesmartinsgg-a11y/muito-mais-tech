"""Patch current portal in place; refuse unexpected structure, no wholesale replacement."""
from pathlib import Path
import sys, re, shutil, datetime, xml.etree.ElementTree as ET
root=Path(sys.argv[1]); home=root/'index.html'; site=root/'sitemap.xml'
h=home.read_text(); s=site.read_text()
def once(old,new):
 global h
 if h.count(old)!=1: raise ValueError(f"Expected exactly one anchor: {old[:75]}")
 h=h.replace(old,new,1)
if 'id="tfa-home-entry"' not in h:
 once('</head>','<link rel="stylesheet" href="/tech-finder/advisor.css?v=1"></head>')
 old=re.search(r'<h2 id="tf-title">.*?</h2>\s*<p>.*?</p>',h,re.S)
 if not old: raise ValueError("Tech Finder headline not found")
 entry='''<h2 id="tf-title">Vai comprar tecnologia? Vamos ajudar você a escolher.</h2><p>Encontre a melhor decisão para seu orçamento e suas necessidades.</p>
<div id="tfa-home-entry" class="tfa-entry"><div class="tfa-choices">
<a class="tfa-choice" href="/comparativos/?modo=choose#assistente"><strong>Quero comprar</strong><small>Encontre opções para meu orçamento.</small></a>
<a class="tfa-choice" href="/comparativos/?modo=upgrade#assistente"><strong>Quero fazer upgrade</strong><small>Planeje quanto investir na troca.</small></a>
<a class="tfa-choice" href="/comparativos/?modo=compare#assistente"><strong>Estou entre dois produtos</strong><small>Compare preços e critérios de compra.</small></a>
<a class="tfa-choice" href="/comparativos/?modo=offer#assistente"><strong>Encontrei uma oferta</strong><small>Veja como o preço se compara à referência.</small></a>
</div><a class="tfa-secondary" href="/comparativos/">Ver artigos comparativos →</a></div>'''
 once(old.group(),entry)
 # Keep all legacy form IDs and behaviors intact, just collapse the existing form.
 once('<div class="tf-modes"','<details id="tfa-legacy-search"><summary class="tfa-secondary" style="cursor:pointer;color:#46ef90;margin-top:12px">Pesquisar diretamente no catálogo de ofertas</summary><div class="tf-modes"')
 once('</form><noscript>Ative o JavaScript para utilizar o comparador.</noscript>','</form></details><noscript>Ative o JavaScript para utilizar o comparador.</noscript>')
 # Add navigation in desktop/mobile/footer wherever exact old anchor exists.
 assert h.count('<a href="/celulares/">Celulares</a>')>=2
 h=h.replace('<a href="/celulares/">Celulares</a>','<a href="/celulares/">Celulares</a><a href="/comparativos/">Tech Finder</a>')
 once('<div class="article-grid" id="grid-artigos">','''<div class="article-grid" id="grid-artigos"><a class="article-card" href="/poco-x7-pro-vs-poco-x8-pro/"><div class="card-media"><img src="/tech-finder/poco-x8-pro-ilustracao.webp" alt="Ilustração de smartphone POCO" loading="lazy"><span class="badge">Tech Finder</span></div><div class="card-body"><div class="card-cat">Tech Finder</div><h3>POCO X7 Pro vs POCO X8 Pro: qual vale mais a pena em 2027?</h3><p>Compare jogos, bateria e preços e personalize sua decisão de compra.</p><div class="card-foot"><span>Muito Mais Tech</span><span>Leia o comparativo</span></div></div></a>''')
 once('<div class="filter-pills" id="filtros-container">','<div class="filter-pills" id="filtros-container"><button onclick="filtrarCategoria(\'Tech Finder\')">Tech Finder</button>')
for path in ('comparativos/','poco-x7-pro-vs-poco-x8-pro/'):
 url='https://muitomaistech.com/'+path
 if url not in s:
  if s.count('</urlset>')!=1:raise ValueError("Sitemap closing tag missing")
  s=s.replace('</urlset>',f'<url><loc>{url}</loc><lastmod>2026-12-28</lastmod></url>\n</urlset>')
ET.fromstring(s)
# Both validated before writing. Backup only if requested explicitly.
if '--backup' in sys.argv:
 backup=root.parent/('mtt-backup-techfinder-'+datetime.datetime.now().strftime('%Y%m%d-%H%M%S'));backup.mkdir(exist_ok=False)
 shutil.copy2(home,backup/'index.html');shutil.copy2(site,backup/'sitemap.xml')
home.write_text(h);site.write_text(s)
print("Portal + sitemap patch OK")
