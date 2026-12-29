(()=>{'use strict';
const categories=['Celulares','Placas de vídeo','Processadores','Notebooks'];
const norm=s=>String(s??'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().trim();
const key=s=>norm(s).replace(/[^a-z0-9]+/g,' ').trim();
const money=n=>n.toLocaleString('pt-BR',{style:'currency',currency:'BRL'});
const valid=n=>typeof n==='number'&&Number.isFinite(n)&&n>0;
const safe=s=>{try{const u=new URL(s,location.origin);return u.protocol==='https:'&&s?u.href:''}catch{return ''}};
const n=(tag,text,cls)=>{const e=document.createElement(tag);if(text!==undefined)e.textContent=text;if(cls)e.className=cls;return e};
const link=(label,url,affiliate=false)=>{if(!safe(url))return null;const a=n('a',label);a.href=safe(url);if(a.origin!==location.origin){a.target='_blank';a.rel='noopener noreferrer'+(affiliate?' sponsored':'')}return a};
const aliases={'capacidade de bateria tipica':'bateria','capacidade de bateria':'bateria','memoria ram':'ram','ram':'ram','nucleos threads':'nucleos threads','taxa de atualizacao':'taxa de atualizacao'};
const specs=p=>{let m=new Map();for(const [k,v] of Object.entries(p.specs||{})){if(typeof v!=='string'&&typeof v!=='number')continue;if(!String(v).trim())continue;let id=aliases[key(k)]||key(k);if(!m.has(id))m.set(id,[k,String(v)])}return m};
const pair=(a,b)=>[a,b].sort().join('|');
let dataset;
async function getData(){if(dataset)return dataset;dataset=(async()=>{const get=async url=>{const r=await fetch(url,{credentials:'same-origin',signal:AbortSignal.timeout(12000)});if(!r.ok)throw Error('catalog');return r.json()};
const d=await get('/tech-finder/compare-data.json?v=1');let products=[],fallback=false;
try{const r=await get('/tech-finder/catalog.php?v=4');products=r.products||[];fallback=r.storage!=='database'}catch{try{products=(await get('/tech-finder/catalog.json')).products||[];fallback=true}catch{fallback=true}}
const map=new Map();for(const p of products){if(p&&typeof p.id==='string'&&typeof p.name==='string'&&categories.includes(p.category))map.set(p.id,p)}
for(const p of d.products){const matched=map.get(p.id)||[...map.values()].find(x=>x.category===p.category&&p.offer&&(x.offer===p.offer||(Array.isArray(x.offers)&&x.offers.some(o=>o.url===p.offer))));if(matched){map.delete(matched.id);map.set(p.id,{...p,...matched,id:p.id,specs:{...p.specs,...matched.specs}})}else map.set(p.id,p)}
return {products:[...map.values()],articles:d.articles,fallback};})();return dataset}
const seen=new Set();
function record(a,b,article){const k=pair(a.id,b.id);if(seen.has(k))return;seen.add(k);
const ids=[a.id,b.id].sort();const payload={ids,category:a.category,editorial:!!article};if(Array.isArray(window.dataLayer))window.dataLayer.push({event:'tf_compare_requested',product_a:ids[0],product_b:ids[1],category:a.category,has_article:!!article});
fetch('/tech-finder/compare-demand.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(payload),credentials:'same-origin',keepalive:true}).catch(()=>{})}
function table(a,b){const t=n('table'),head=n('thead'),row=n('tr');for(const label of ['Especificação',a.name,b.name]){const th=n('th',label);th.scope='col';row.append(th)}head.append(row);t.append(head);const body=n('tbody'),sa=specs(a),sb=specs(b);
for(const k of new Set([...sa.keys(),...sb.keys()])){const r=n('tr'),th=n('th',(sa.get(k)||sb.get(k))[0]);th.scope='row';r.append(th,n('td',sa.get(k)?.[1]||'Não informado'),n('td',sb.get(k)?.[1]||'Não informado'));body.append(r)}t.append(body);return {table:t,count:body.children.length}}
function offers(p,box){const a=n('div',undefined,'tfc-offers');a.append(n('strong',p.name),n('p',valid(p.price)?money(p.price)+(p.priceDate?' · referência '+p.priceDate:' · data não informada'):'Preço não informado'));if(p.condition)a.append(n('small',p.condition));const list=Array.isArray(p.offers)&&p.offers.length?p.offers:[{url:p.offer,affiliate:p.affiliate,store:'Loja'}];for(const o of list.slice(0,3)){const l=link('Ver oferta'+(o.store?' · '+o.store:''),o.url,o.affiliate);if(l)a.append(l)}if(p.note)a.append(n('small',p.note));const src=link('Fonte da ficha técnica',p.source);if(src)a.append(src);box.append(a)}
async function mount(root){let data;const status=n('p','Carregando catálogo…','tfc-note');status.setAttribute('role','status');root.append(status);try{data=await getData()}catch{status.textContent='Não foi possível carregar a comparação. Tente novamente mais tarde.';return}
status.textContent=data.fallback?'Catálogo de referência; alguns produtos e preços podem estar indisponíveis.':'Escolha dois modelos da mesma categoria.';
const grid=n('div',undefined,'tfc-inputs'),result=n('div',undefined,'tfc-result');result.setAttribute('aria-live','polite');let selected=[null,null];let inputs=[],lists=[];
const params=new URLSearchParams(location.search);const initial=root.dataset.first||'';const category=params.get('categoria');const byId=id=>data.products.find(p=>p.id===id);
const matches=(s,i)=>{const w=key(s).split(' ').filter(Boolean),other=selected[1-i];return data.products.filter(p=>(i===0?!categories.includes(category)||p.category===category:(!other?!categories.includes(category)||p.category===category:p.category===other.category))&&p.id!==other?.id&&w.every(x=>key(p.name+' '+p.id).includes(x))).sort((a,b)=>Number(specs(b).size>0)-Number(specs(a).size>0)||a.name.localeCompare(b.name,'pt-BR')).slice(0,8)};
function render(log=true){result.replaceChildren();const [a,b]=selected;if(!a||!b)return;if(a.category!==b.category||a.id===b.id){result.append(n('p','Escolha produtos diferentes da mesma categoria.'));return}const article=data.articles.find(x=>pair(...x.pair)===pair(a.id,b.id));if(article){const current=location.pathname===article.url;const banner=n('div',undefined,'tfc-verdict');banner.append(n('strong',current?'Você está lendo nosso comparativo editorial':'Já temos uma análise completa desses modelos'));if(!current){const l=link('Ler '+article.title+' →',article.url);if(l)banner.append(l)}result.append(banner)}
result.append(n('h3','Comparação técnica'),n('p','Dados cadastrados, não testes próprios. Diferenças de versão, condições e data podem afetar a análise.'));
const prices=n('div',undefined,'tfc-inputs');offers(a,prices);offers(b,prices);result.append(prices);
if(valid(a.price)&&valid(b.price)){const gap=Math.abs(a.price-b.price);result.append(n('p',gap===0?'Os preços de referência são iguais.':(a.price<b.price?a.name:b.name)+' custa '+money(gap)+' menos nas referências cadastradas. Confirme versões e preços na loja.','tfc-verdict'))}
const t=table(a,b);if(t.count){const wrap=n('div',undefined,'tfc-table');wrap.append(t.table);result.append(wrap)}else result.append(n('p','Ainda não temos fichas técnicas para estes modelos. Confira os anúncios; não é possível recomendar um vencedor.'));
if(!article)result.append(n('p','Comparação automática: ainda não existe análise editorial deste par. Sem benchmarks comparáveis, não atribuímos vencedor.','tfc-note'));if(log){record(a,b,article);if(article&&location.pathname!==article.url)location.assign(article.url)}}
function choose(i,p,log=true){selected[i]=p;inputs[i].value=p.name;lists[i].replaceChildren();if(selected[1-i]&&(selected[1-i].category!==p.category||selected[1-i].id===p.id)){selected[1-i]=null;inputs[1-i].value='';lists[1-i].replaceChildren()}render(log)}
for(let i=0;i<2;i++){const field=n('div',undefined,'tfc-field'),label=n('label',i===0?'Primeiro produto':'Comparar com');const input=n('input');input.type='search';input.maxLength=100;input.placeholder=i===0?'Ex.: RTX 5060':'Digite outro modelo…';label.htmlFor='tfc-'+i;input.id=label.htmlFor;const list=n('div',undefined,'tfc-suggest');inputs.push(input);lists.push(list);function suggest(){list.replaceChildren();const rows=matches(input.value,i);if(!rows.length){list.append(n('p','Nenhum modelo encontrado.'));return}for(const p of rows){const btn=n('button',p.name+' · '+p.category+(specs(p).size?'':' · sem ficha'));btn.type='button';btn.addEventListener('click',()=>choose(i,p));list.append(btn)}}
input.addEventListener('input',()=>{selected[i]=null;result.replaceChildren();suggest()});input.addEventListener('focus',()=>{if(!selected[i])suggest()});input.addEventListener('keydown',e=>{if(e.key==='Escape')list.replaceChildren();if(e.key==='Enter'){const first=list.querySelector('button');if(first){e.preventDefault();first.click()}}});field.append(label,input,list);grid.append(field)}
root.append(grid,result);const first=byId(initial);if(first)choose(0,first,false);else if(params.get('busca')){inputs[0].value=params.get('busca').slice(0,100);inputs[0].dispatchEvent(new Event('input'))}const second=byId(root.dataset.second);if(first&&second)choose(1,second,false);
}
document.querySelectorAll('[data-tfc]').forEach(mount);
})();
