(function(){
'use strict';
const el=id=>document.getElementById(id), root=el('tech-finder');
if(!root)return;
const form=el('tf-form'),category=el('tf-category'),use=el('tf-use'),submit=el('tf-submit'),results=el('tf-results'),list=el('tf-product-list'),comparison=el('tf-compare'),more=el('tf-more'),compareSelected=el('tf-compare-selected'),modeButtons=[...root.querySelectorAll('.tf-mode')];
const money=new Intl.NumberFormat('pt-BR',{style:'currency',currency:'BRL'}), norm=s=>String(s??'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().trim(), date=s=>/^\d{4}-\d{2}-\d{2}$/.test(s||'')?s.split('-').reverse().join('/'):'data não informada';
let catalog=[],mode='budget',filtered=[],limit=6,selected=new Set();
const txt=(tag,value,cls)=>{const n=document.createElement(tag);n.textContent=value??'';if(cls)n.className=cls;return n};
const safeUrl=s=>{try{const u=new URL(s,location.origin);return u.protocol==='https:'||u.origin===location.origin?u.href:''}catch{return ''}};
const external=(label,url,cls,affiliate=false)=>{const a=txt('a',label,cls);if(safeUrl(url)){a.href=safeUrl(url);a.target='_blank';a.rel='noopener noreferrer'+(affiliate?' sponsored':'')}return a};
const option=(label,value)=>{let n=txt('option',label);n.value=value;return n};
const storeField=txt('div','','tf-field tf-wide'),store=el('tf-store')||document.createElement('select');
store.id='tf-store';const storeLabel=txt('label','Loja');storeLabel.htmlFor=store.id;storeField.append(storeLabel,store);category.closest('.tf-field').after(storeField);store.append(option('Todas as lojas',''));
const canonicalStore=s=>{const n=norm(s).replace(/[^a-z0-9]/g,'');return ({kabum:'KaBuM!',shopee:'Shopee',amazon:'Amazon',mercadolivre:'Mercado Livre',aliexpress:'AliExpress'})[n]||String(s||'').trim()};
const urlStore=url=>{try{const h=new URL(url).hostname.toLowerCase();const is=d=>h===d||h.endsWith('.'+d);if(is('shopee.com.br'))return 'Shopee';if(is('kabum.com.br'))return 'KaBuM!';if(is('amazon.com.br')||is('amzn.to')||is('link.amazon'))return 'Amazon';if(is('mercadolivre.com.br')||is('meli.la'))return 'Mercado Livre';if(is('aliexpress.com')||is('aliexpress.com.br'))return 'AliExpress'}catch{}return ''};
const legacyStore=p=>urlStore(p.offer)||(/(^|\.)awin1\.com$/i.test((()=>{try{return new URL(p.offer).hostname}catch{return ''}})())?urlStore(p.priceSource):'');
const storesFor=p=>Array.isArray(p.offers)?p.offers.map(o=>canonicalStore(o.store)).filter(Boolean):[legacyStore(p)].filter(Boolean);
function forStore(p){
if(!store.value)return p;
if(!Array.isArray(p.offers))return legacyStore(p)===store.value?p:null;
const offers=p.offers.filter(o=>canonicalStore(o.store)===store.value).sort((a,b)=>(a.price??Infinity)-(b.price??Infinity));if(!offers.length)return null;
const first=offers[0],price=Number.isFinite(first.price)?first.price:null;
return {...p,offers,price,priceDate:first.priceDate||'',condition:first.store+(first.condition?' · '+first.condition:''),estimate:undefined,priceSource:'',offer:first.url,affiliate:first.affiliate};
}
const categoryProducts=()=>catalog.filter(p=>p.category===category.value).map(forStore).filter(Boolean);
const scrollTo=node=>node.scrollIntoView({behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'instant':'smooth',block:'start'});
function showMessage(message){el('tf-message').textContent=message}
function refreshFields(){
const products=categoryProducts(), uses=[...new Set(products.flatMap(p=>p.uses||[]))].sort((a,b)=>a.localeCompare(b,'pt-BR')), old=use.value;
use.replaceChildren(option('Todos os usos',''),...uses.map(x=>option(x,x)));if(uses.includes(old))use.value=old;
el('tf-models').replaceChildren(...products.map(p=>option(p.name,p.name)));
el('tf-first').value='';el('tf-second').value='';selected.clear();syncSelected();
}
function changeMode(next){
mode=next;modeButtons.forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.mode===mode)));
el('tf-budget-fields').hidden=mode!=='budget';el('tf-compare-fields').hidden=mode!=='compare';for(const n of el('tf-budget-fields').querySelectorAll('input,select'))n.disabled=mode!=='budget';for(const n of el('tf-compare-fields').querySelectorAll('input'))n.disabled=mode!=='compare';
submit.firstChild.textContent=mode==='budget'?'Encontrar produtos ':'Comparar agora ';showMessage('');
}
function photo(p){
let f=document.createElement('figure');f.className='tf-photo';const img=document.createElement('img');img.loading='lazy';img.decoding='async';img.alt=p.imageKind==='Imagem de categoria'?'Ilustração da categoria '+p.category:'Imagem ilustrativa de '+p.name;
if(!p.image){f.classList.add('tf-photo-missing');f.append(txt('span','Imagem não cadastrada'));return f;}
img.src=safeUrl(p.image)||'/imagens/celulares.webp';img.addEventListener('error',()=>{img.hidden=true;f.classList.add('tf-photo-missing')},{once:true});f.append(img,txt('span',p.imageKind||'Imagem ilustrativa'));return f;
}
function priceBlock(p){
const d=document.createElement('div');
if(Number.isFinite(p.price)){
d.append(txt('div',money.format(p.price),'tf-price'));
const meta=txt('div',(p.condition||'Preço anunciado')+' • '+date(p.priceDate),'tf-price-meta');
if(p.priceSource&&!Array.isArray(p.offers)){meta.append(document.createTextNode(' · '),external('Fonte do preço',p.priceSource,'',false))}
d.append(meta);
}else if(p.estimate){
d.append(txt('div',money.format(p.estimate.min)+'–'+money.format(p.estimate.max),'tf-price'),txt('div',p.estimate.label,'tf-price-meta'));
}else d.append(txt('div','Consultar preço','tf-price'),txt('div','Sem preço confirmado nesta consulta','tf-price-meta'));
return d;
}
function card(p,compact=false){
let c=document.createElement('article');c.className='tf-product';
let b=document.createElement('div');b.className='tf-body';b.append(txt('div',p.brand,'tf-brand'),txt('h3',p.name),priceBlock(p));
const dl=document.createElement('dl');dl.className='tf-mini-specs';for(const [key,v] of Object.entries(p.specs||{}).filter(([,v])=>v).slice(0,4)){const row=document.createElement('div');row.append(txt('dt',key),txt('dd',v));dl.append(row)}b.append(dl,txt('p',p.note,'tf-note'));const moreSpecs=Object.entries(p.specs||{}).filter(([,v])=>v).slice(4);if(moreSpecs.length){const details=document.createElement('details');details.className='tf-extra-specs';details.append(txt('summary','Ver ficha técnica completa'));const list=document.createElement('dl');list.className='tf-mini-specs';for(const [key,value] of moreSpecs){const row=document.createElement('div');row.append(txt('dt',key),txt('dd',value));list.append(row)}details.append(list);b.append(details)}
const a=document.createElement('div');a.className='tf-card-actions';
if(Array.isArray(p.offers)){
 const section=txt('div','','tf-offers');
 if(!p.offers.length)section.append(txt('p','Nenhuma oferta ativa','tf-price-meta'));
 for(const offer of p.offers){
  const item=txt('div','','tf-offer');
  const info=txt('div','','tf-offer-info');info.append(txt('strong',offer.store),txt('span',Number.isFinite(offer.price)?money.format(offer.price):'Consultar preço','tf-offer-price'));
  const details=[offer.condition,offer.priceDate?'Conferido em '+date(offer.priceDate):'',offer.stale?'Preço antigo — consulte a loja':''].filter(Boolean).join(' · ');
  if(details)info.append(txt('small',details));
  item.append(info,external('Ver oferta ↗',offer.url,'tf-buy',offer.affiliate));section.append(item);
 }
 a.append(section);
}else if(p.offer){a.append(external(p.affiliate?(legacyStore(p)?'Ver oferta em '+legacyStore(p)+' ↗':'Ver oferta ↗'):p.offer.includes('/produto/')?'Consultar oferta ↗':'Localizar na loja ↗',p.offer,'tf-buy',p.affiliate));if(p.affiliate&&p.priceSource?.includes('kabum.com.br'))a.append(external('Ver preço na loja consultada ↗',p.priceSource,'tf-source'))}
else a.append(external('Buscar no Mercado Livre ↗','https://lista.mercadolivre.com.br/'+encodeURIComponent(p.name),'tf-buy'));
if(!compact){const button=txt('button',selected.has(p.id)?'✓ Selecionado':'Adicionar à comparação','tf-add');button.type='button';button.dataset.id=p.id;button.setAttribute('aria-pressed',String(selected.has(p.id)));button.addEventListener('click',()=>{if(selected.has(p.id))selected.delete(p.id);else if(selected.size<2)selected.add(p.id);else{showMessage('Você pode comparar 2 produtos. Desmarque um para alterar a seleção.');return}syncSelected()});a.append(button)}
b.append(a);if(p.source)b.append(external('Ficha técnica / referência ↗',p.source,'tf-source'));c.append(photo(p),b);return c;
}
function syncSelected(){
for(const button of list.querySelectorAll('.tf-add')){const active=selected.has(button.dataset.id);button.setAttribute('aria-pressed',String(active));button.textContent=active?'✓ Selecionado':'Adicionar à comparação'}
compareSelected.hidden=selected.size===0;compareSelected.disabled=selected.size!==2;compareSelected.textContent='Comparar selecionados ('+selected.size+'/2)';if(selected.size!==2)compareSelected.style.opacity='.55';else compareSelected.style.opacity='1';for(const b of list.querySelectorAll('.tf-add'))b.disabled=selected.size===2&&!selected.has(b.dataset.id);
}
function showResults(title,summary){results.hidden=false;el('tf-results-title').textContent=title;el('tf-summary').textContent=summary;scrollTo(results)}
function renderList(){
comparison.hidden=true;comparison.replaceChildren();
list.replaceChildren(...filtered.slice(0,limit).map(p=>card(p)));if(!filtered.length)list.append(txt('p','Nenhum produto atende a todos os filtros. Tente aumentar o orçamento, trocar o uso ou deixar o valor em branco para consultar o catálogo completo.','tf-empty'));
more.hidden=filtered.length<=limit;syncSelected();
}
function findModel(input,products){const q=norm(input);if(!q)return null;const exact=products.find(p=>norm(p.name)===q);if(exact)return exact;const matches=products.filter(p=>norm(p.name).includes(q));return matches.length===1?matches[0]:null}
function budgetSearch(){
const q=norm(el('tf-query').value),input=el('tf-budget').value,budget=input===''?null:Number(input);
if(budget!==null&&(!Number.isFinite(budget)||budget<1||budget>1000000)){showMessage('Informe um orçamento válido em reais.');return}
const matches=categoryProducts().filter(p=>(!use.value||p.uses?.includes(use.value))&&(!q||norm(p.name+' '+p.brand+' '+Object.values(p.specs||{}).join(' ')).includes(q)));
filtered=matches.filter(p=>budget===null||Number.isFinite(p.price)&&p.price<=budget||p.price===null&&p.estimate&&p.estimate.max<=budget).sort((a,b)=>((a.price??a.estimate?.max??Infinity)-(b.price??b.estimate?.max??Infinity))||a.name.localeCompare(b.name,'pt-BR'));
const estimated=filtered.filter(p=>p.price===null&&p.estimate).length,unknown=matches.filter(p=>p.price===null&&!p.estimate).length;
let msg=filtered.length+' produto(s) em '+category.value+(store.value?' · '+store.value:'')+(budget!==null?' até '+money.format(budget):'');
if(estimated)msg+=' · '+estimated+' com faixa editorial antiga (não é cotação)';
if(budget!==null&&unknown)msg+=' · '+unknown+' sem preço confirmado ficaram fora';
if(budget===null)msg+=' · preços e estoque sujeitos a alteração';
selected.clear();limit=6;renderList();showResults('Produtos para você',msg);showMessage('');
}
function compare(a,b){
if(!a||!b||a.id===b.id){showMessage('Escolha dois modelos diferentes da mesma categoria. Use as sugestões do campo.');return}
if(a.category!==b.category){showMessage('Escolha produtos da mesma categoria.');return}
list.replaceChildren();more.hidden=true;compareSelected.hidden=true;comparison.hidden=false;comparison.replaceChildren();
const grid=document.createElement('div');grid.className='tf-compare-grid';grid.append(card(a,true),card(b,true));comparison.append(grid);
const table=document.createElement('table');table.className='tf-table';const thead=document.createElement('thead'),hr=document.createElement('tr');['Característica',a.name,b.name].forEach(n=>{const h=txt('th',n);h.scope='col';hr.append(h)});thead.append(hr);table.append(thead);
const tbody=document.createElement('tbody');const keys=[...new Set([...Object.keys(a.specs||{}),...Object.keys(b.specs||{})])];for(const key of keys){if(!a.specs?.[key]&&!b.specs?.[key])continue;const tr=document.createElement('tr');let h=txt('th',key);h.scope='row';tr.append(h,txt('td',a.specs?.[key]||'Não informado'),txt('td',b.specs?.[key]||'Não informado'));tbody.append(tr)}
const ur=document.createElement('tr');let uh=txt('th','Perfil de uso');uh.scope='row';ur.append(uh,txt('td',a.uses.join(', ')),txt('td',b.uses.join(', ')));tbody.append(ur);table.append(tbody);const wrap=document.createElement('div');wrap.className='tf-tab-wrap';wrap.append(table);comparison.append(wrap);
let insight='Compare os recursos que mais importam para seu uso. Performance, qualidade e autonomia não podem ser concluídas apenas pelos números da ficha técnica.';
if(Number.isFinite(a.price)&&Number.isFinite(b.price)){const cheaper=a.price<=b.price?a:b;const gap=Math.abs(a.price-b.price);insight=(gap===0?'Os preços de referência são iguais.':cheaper.name+' aparece '+money.format(gap)+' abaixo do outro preço de referência.')+' Confira a configuração, data, condição e loja de cada oferta. '+insight}
else insight='Não há dois preços confirmados para calcular a diferença. '+insight;
if(a.category==='Celulares')insight+=' Capacidade em mAh e horas de vídeo são métricas distintas; testes de fabricantes diferentes não são diretamente comparáveis.';comparison.append(txt('p',insight,'tf-compare-insight'));showResults('Comparação lado a lado',a.category+' · fichas técnicas e preços de referência');showMessage('');
}
modeButtons.forEach(b=>b.addEventListener('click',()=>changeMode(b.dataset.mode)));
category.addEventListener('change',()=>{refreshFields();showMessage('');});
store.addEventListener('change',()=>{refreshFields();results.hidden=true;showMessage('');});
form.addEventListener('submit',e=>{e.preventDefault();if(mode==='budget')budgetSearch();else compare(findModel(el('tf-first').value,categoryProducts()),findModel(el('tf-second').value,categoryProducts()))});
more.addEventListener('click',()=>{limit+=6;renderList()});
compareSelected.addEventListener('click',()=>{if(selected.size===2){const [a,b]=[...selected].map(id=>categoryProducts().find(p=>p.id===id));compare(a,b)}});
el('tf-reset').addEventListener('click',()=>{results.hidden=true;selected.clear();scrollTo(root);category.focus({preventScroll:true})});
function isValid(data){return data && Array.isArray(data.categories)&&Array.isArray(data.products)&&data.products.every(p=>p.id&&p.name&&p.category&&Array.isArray(p.uses)&&p.specs)}
async function loadCatalog(){
let data;
for(const path of ['/tech-finder/catalog.php?v=3','/tech-finder/catalog.json?v=1']){
try{const response=await fetch(path,{credentials:'same-origin',cache:'no-cache',signal:AbortSignal.timeout?AbortSignal.timeout(7000):undefined});if(!response.ok)continue;const received=await response.json();if(isValid(received)){data=received;break}}catch{}
}
if(!data){category.replaceChildren(option('Catálogo indisponível',''));showMessage('Não foi possível carregar o catálogo. Atualize a página para tentar novamente.');return}
catalog=data.products;if(!catalog.length){category.replaceChildren(option('Nenhum produto publicado',''));showMessage('Ainda não há produtos publicados.');return;}category.replaceChildren(...data.categories.filter(c=>catalog.some(p=>p.category===c)).map(c=>option(c,c)));category.disabled=false;submit.disabled=false;
el('tf-count').textContent=catalog.length+' produtos • '+data.categories.length+' categorias';
const stores=[...new Set(catalog.flatMap(storesFor))].sort((a,b)=>a.localeCompare(b,'pt-BR'));store.replaceChildren(option('Todas as lojas',''),...stores.map(s=>option(s,s)));
refreshFields();showMessage('Escolha uma categoria. Deixe o orçamento vazio para ver todos os preços e modelos.');
}
loadCatalog();
})();
