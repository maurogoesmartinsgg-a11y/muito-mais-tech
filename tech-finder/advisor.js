(function(){
'use strict';
const money=n=>Number(n).toLocaleString('pt-BR',{style:'currency',currency:'BRL'});
const norm=s=>String(s??'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().trim();
const validPrice=n=>typeof n==='number'&&Number.isFinite(n)&&n>0;
const safeUrl=s=>{if(typeof s!=='string'||!s.trim())return '';try{const u=new URL(s,location.origin);return u.protocol==='https:'||u.origin===location.origin?u.href:''}catch{return ''}};
const node=(tag,text,cls)=>{const n=document.createElement(tag);if(text!==undefined)n.textContent=text;if(cls)n.className=cls;return n};
const addLink=(parent,label,url,affiliate)=>{if(!safeUrl(url))return;const a=node('a',label,'tfa-action');a.href=safeUrl(url);a.target='_blank';a.rel='noopener noreferrer'+(affiliate?' sponsored':'');a.addEventListener('click',()=>track('tf_advisor_offer_click',{affiliate:!!affiliate}));parent.append(a)};
const formatDate=s=>/^\d{4}-\d{2}-\d{2}$/.test(s||'')?s.split('-').reverse().join('/'):'data não informada';
const curated=[
{id:'editorial-poco-x7-pro-8-256',name:'POCO X7 Pro — 8 GB / 256 GB',category:'Celulares',image:'/tech-finder/poco-x7-pro-ilustracao.webp',uses:['Jogos','Economia'],price:2850,priceDate:'2026-12-25',offer:'https://meli.la/2thd1Re',affiliate:true,condition:'Preço informado pelo editor • Mercado Livre',editorial:'x7'},
{id:'editorial-poco-x8-pro-8-256',name:'POCO X8 Pro — 8 GB / 256 GB',category:'Celulares',image:'/tech-finder/poco-x8-pro-ilustracao.webp',uses:['Jogos','Bateria'],price:3455.53,priceDate:'2026-12-25',offer:'https://meli.la/2tejtSr',affiliate:true,condition:'Preço informado pelo editor • Mercado Livre',editorial:'x8'}
];
const modes={choose:'Encontrar produto',compare:'Comparar dois',upgrade:'Trocar o meu',offer:'Checar oferta'};
const modeIcons={choose:'⌕',compare:'⇄',upgrade:'↗',offer:'✓'};
const priceFor=p=>validPrice(p?.price)?p.price:null;
const eligible=(p,budget)=>validPrice(priceFor(p))&&(!budget||p.price<=budget);
const track=(event,props={})=>{if(Array.isArray(window.dataLayer))window.dataLayer.push({event,...props})};
let catalogRequest;
function loadCatalog(){
 if(!catalogRequest)catalogRequest=(async()=>{for(const url of ['/tech-finder/catalog.php?v=3','/tech-finder/catalog.json?v=1']){try{const r=await fetch(url,{credentials:'same-origin',cache:'no-cache',signal:AbortSignal.timeout?AbortSignal.timeout(7000):undefined});if(r.ok){const d=await r.json();if(Array.isArray(d.products))return d.products.filter(p=>p.id&&p.name&&p.category)}}catch{}}return []})();
 return catalogRequest;
}
function render(root){
 const pilot=root.dataset.context==='poco', query=new URLSearchParams(location.search);
 let mode=pilot?'compare':Object.hasOwn(modes,query.get('modo'))?query.get('modo'):'choose',products=pilot?curated:[],ready=pilot;
 root.replaceChildren();
 root.append(node('h2',pilot?'Qual POCO vale mais para você?':'Encontre o produto certo'),node('p',pilot?'Escolha sua prioridade. A comparação muda na hora.':'Escolha o que precisa. Veja os resultados na hora.'));
 const choices=node('div',undefined,'tfa-choices');root.append(choices);
 const form=node('form'),fields=node('div',undefined,'tfa-fields'),status=node('p','','tfa-status'),result=node('section',undefined,'tfa-result');
 status.setAttribute('role','status');result.hidden=true;result.setAttribute('aria-live','polite');result.tabIndex=-1;
 const submit=node('button','Ver resultados','tfa-action tfa-manual');submit.type='submit';form.append(fields,submit,status);root.append(form,result);
 const f=(label,type,options)=>{let l=node('label',label),i=node(type==='select'?'select':'input');if(type!=='select')i.type=type;if(options)for(const [v,t] of options){const o=node('option',t);o.value=v;i.append(o)}l.append(i);const w=node('div',undefined,'tfa-field');w.append(l);fields.append(w);return i};
 const number=(label,placeholder,required=false)=>{let i=f(label,'number');i.min='0';i.max='1000000';i.step='.01';i.placeholder=placeholder;i.required=required;return i};
 const category=f('O que você procura?','select');const search=f('Modelo (opcional)','search');search.placeholder='Ex.: POCO, Ryzen, PS5';search.value=query.get('modelo')||'';
 const first=f('Produto','select'),second=f('Segundo produto','select');
 const purpose=f('Sua prioridade','select',[['','Equilíbrio'],['Jogos','Jogos'],['Bateria','Bateria'],['Economia','Economia'],['Fotos e vídeos','Câmera'],['Estudo e trabalho','Trabalho']]);
 const current=f('Equipamento atual (opcional)','text');current.placeholder='Informe o modelo exato';
 const budget=number('Quanto quer gastar?','Outro valor em R$'),resale=number('Quanto vale seu usado? (R$)','Ex.: 500'),offer=number('Preço que encontrou (R$)','Ex.: 3000');
 const refine=node('details',undefined,'tfa-refine');const refineBody=node('div',undefined,'tfa-refine-fields');refine.append(node('summary','Filtrar por modelo ou prioridade (opcional)'),refineBody);fields.append(refine);refine.open=!!query.get('modelo');
 let autoTimer, lastTracked='',explicit=false;
 function chips(input,items,hideInput=false){const wrap=input.closest('.tfa-field'), group=node('div',undefined,'tfa-chips');group.setAttribute('role','group');group.setAttribute('aria-label',input.parentElement.firstChild.textContent);if(hideInput)input.hidden=true;wrap.append(group);for(const [val,label] of items){const b=node('button',label,'tfa-chip');b.type='button';b.dataset.value=String(val);b.addEventListener('click',()=>{input.value=String(val);input.dispatchEvent(new Event('input',{bubbles:true}));});group.append(b)}return ()=>{for(const b of group.children)b.setAttribute('aria-pressed',String(b.dataset.value===input.value))};}
 const syncPurpose=chips(purpose,Array.from(purpose.options).map(o=>[o.value,o.textContent]),true);
 const syncBudget=chips(budget,[['','Sem limite'],['1000','Até R$ 1 mil'],['2000','Até R$ 2 mil'],['3000','Até R$ 3 mil'],['5000','Até R$ 5 mil']]);
 function setVisible(input,show){input.closest('.tfa-field').hidden=!show;input.disabled=!show}
 function schedule(delay=0){clearTimeout(autoTimer);syncPurpose();syncBudget();autoTimer=setTimeout(()=>{if(!ready||!products.length)return;const requiresSecond=mode==='compare';if((mode!=='choose'&&!first.value)||(requiresSecond&&(!second.value||second.value===first.value))||(mode==='offer'&&!validPrice(Number(offer.value)))){result.hidden=true;status.textContent=mode==='compare'?'Selecione dois produtos diferentes.':mode==='offer'&&first.value?'Informe o preço que encontrou.':'Escolha um produto para continuar.';return}if(!form.checkValidity()){result.hidden=true;status.textContent='Confira os valores informados.';return}explicit=false;form.requestSubmit();},delay)}
 function options(select,items,old,placeholder){select.replaceChildren();let p=node('option',placeholder);p.value='';select.append(p);for(const [id,label] of items){const o=node('option',label);o.value=id;select.append(o)}if(items.some(([id])=>id===old))select.value=old}
 function refreshCategories(){const cats=[...new Set(products.map(p=>p.category))].sort((a,b)=>a.localeCompare(b,'pt-BR'));options(category,cats.map(c=>[c,c]),pilot?'Celulares':category.value,'Selecione uma categoria');if(!category.value&&query.get('categoria')&&cats.includes(query.get('categoria')))category.value=query.get('categoria');if(!category.value&&cats.includes('Celulares'))category.value='Celulares';if(!category.value&&cats.length)category.value=cats[0]}
 function candidates(){const q=mode==='compare'?'':norm(search.value);return products.filter(p=>p.category===category.value&&(!q||norm(p.name+' '+(p.brand||'')).includes(q))).sort((a,b)=>a.name.localeCompare(b.name,'pt-BR'))}
 function refreshModels(){const list=candidates();const pairs=(mode==='compare'?list:list.slice(0,150)).map(p=>[p.id,p.name]);options(first,pairs,first.value,'Selecione o modelo');options(second,pairs,second.value,'Selecione outro modelo');if(pilot){if(!first.value)first.value=curated[0].id;if(!second.value)second.value=curated[1].id}if(!pilot&&mode!=='choose'&&mode!=='compare'&&list.length===1)first.value=list[0].id;status.textContent=mode!=='compare'&&list.length>150?'Refine a busca para ver outros modelos.':''}
 function updateMode(next,userAction=false){mode=next;const quick=mode==='choose'&&!pilot;refine.hidden=!quick;if(quick){refineBody.append(search.closest('.tfa-field'),purpose.closest('.tfa-field'))}else{fields.insertBefore(search.closest('.tfa-field'),first.closest('.tfa-field'));fields.insertBefore(purpose.closest('.tfa-field'),current.closest('.tfa-field'))}for(const b of choices.children)b.setAttribute('aria-pressed',String(b.dataset.mode===mode));setVisible(first,mode!=='choose'&&!(pilot&&mode==='compare'));setVisible(second,mode==='compare'&&!pilot);setVisible(current,mode==='upgrade');setVisible(resale,mode==='upgrade');setVisible(offer,mode==='offer');setVisible(purpose,mode==='choose'||mode==='compare');setVisible(budget,mode!=='offer');setVisible(search,!pilot&&mode!=='compare');setVisible(category,!pilot);offer.required=mode==='offer';result.hidden=true;submit.disabled=!ready;if(userAction){refreshModels();track('tf_advisor_start',{mode,context:pilot?'poco':'comparativos'});schedule()}}
 for(const [key,label] of Object.entries(modes)){const b=node('button',undefined,'tfa-choice');const symbol=node('span',modeIcons[key],'tfa-mode-icon');symbol.setAttribute('aria-hidden','true');b.append(symbol,node('strong',label));b.type='button';b.dataset.mode=key;b.addEventListener('click',()=>updateMode(key,true));choices.append(b)}
 category.addEventListener('change',refreshModels);search.addEventListener('input',refreshModels);
 form.addEventListener('input',e=>{result.hidden=true;schedule(e.target===search||e.target.type==='number'||e.target===current?320:0)});
 form.addEventListener('change',e=>{if(e.target.type!=='number'&&e.target!==search)schedule()});
 submit.addEventListener('click',()=>{clearTimeout(autoTimer);explicit=true});
 function appendCard(p){const card=node('div',undefined,'tfa-option');const imgUrl=safeUrl(p.image);if(imgUrl){const img=node('img');img.src=imgUrl;img.alt='Imagem de referência de '+p.name;img.loading='lazy';img.addEventListener('error',()=>img.remove(),{once:true});card.append(img)}card.append(node('h3',p.name),node('strong',priceFor(p)?money(p.price):'Preço não informado'),node('p',(p.condition||'Preço de referência')+' · '+formatDate(p.priceDate)));if(Array.isArray(p.offers)&&p.offers.length){for(const o of p.offers.slice(0,5)){const row=node('p',(o.store||'Loja')+' · '+(validPrice(o.price)?money(o.price):'Consultar preço')+' · '+formatDate(o.priceDate));card.append(row);addLink(card,'Ver oferta na '+(o.store||'loja'),o.url,o.affiliate)}}else addLink(card,'Ver preço na loja',p.offer,p.affiliate);return card}
 function appendDifferences(items){if(mode!=='compare'||items.length!==2)return;const [a,b]=items;if(!a.specs||!b.specs)return;const priority=purpose.value==='Bateria'?/bateria|autonomia|carregamento|reprodu/i:purpose.value==='Jogos'?/processador|gpu|taxa|memória|ram/i:purpose.value==='Fotos e vídeos'?/câmera|camera|vídeo/i:/processador|tela|memória|armazenamento|bateria|câmera/i;const keys=Object.keys(a.specs).filter(k=>Object.hasOwn(b.specs,k)&&a.specs[k]!=null&&b.specs[k]!=null&&String(a.specs[k])!==String(b.specs[k])).sort((x,y)=>Number(priority.test(y))-Number(priority.test(x))).slice(0,4);if(!keys.length)return;const details=node('details',undefined,'tfa-spec-details');details.append(node('summary','Ver diferenças técnicas ('+keys.length+')'));const table=node('table'),head=node('tr');for(const label of ['Característica',a.name,b.name]){const th=node('th',label);th.scope='col';head.append(th)}const thead=node('thead');thead.append(head);table.append(thead);const tbody=node('tbody');for(const k of keys){const row=node('tr'),th=node('th',k);th.scope='row';row.append(th,node('td',String(a.specs[k])),node('td',String(b.specs[k])));tbody.append(row)}table.append(tbody);const scroll=node('div',undefined,'tfa-table-scroll');scroll.append(table);details.append(scroll);result.append(details)}
 function display(title,lines,items){result.replaceChildren(node('h3',title));const ul=node('ul');for(const line of lines)ul.append(node('li',line));result.append(ul);if(items.length){const grid=node('div',undefined,'tfa-options');for(const p of items)grid.append(appendCard(p));result.append(grid)}appendDifferences(items);result.append(node('small','Preços de referência. Confirme estoque, versão, garantia e frete na loja. Links de afiliado podem gerar comissão.'));result.hidden=false;if(explicit){result.focus({preventScroll:true});result.scrollIntoView({block:'nearest',behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'auto':'smooth'})}const signature=mode+'|'+title+'|'+items.map(p=>p.id).join(',');if(signature!==lastTracked){lastTracked=signature;track('tf_advisor_complete',{mode,context:pilot?'poco':'comparativos'})}}
 form.addEventListener('submit',e=>{
 e.preventDefault();if(explicit)track('tf_advisor_submit',{mode,context:pilot?'poco':'comparativos'});const b=budget.value===''?0:Number(budget.value),r=resale.value===''?0:Number(resale.value),a=products.find(p=>p.id===first.value),other=products.find(p=>p.id===second.value),price=Number(offer.value);
 status.textContent='';
 if(!ready)return;
 if(mode==='choose'){
 let pool=candidates().filter(p=>eligible(p,b));if(!pool.length){display('Nenhum preço de referência atende aos filtros',['Tente outro orçamento ou modelo. Produtos sem preço ficam fora desta análise.'],[]);return}
 let relevant=purpose.value&&purpose.value!=='Economia'?pool.filter(p=>p.uses?.some(u=>norm(u)===norm(purpose.value))):pool;
 const matched=relevant.length>0;if(!matched)relevant=pool;relevant.sort((a,b)=>a.price-b.price);
 if(pilot&&purpose.value==='Bateria'&&eligible(curated[1],b)){display('POCO X8 Pro merece atenção para autonomia',['A versão global tem 6.500 mAh contra 6.000 mAh do X7 Pro. Capacidade nominal não garante autonomia em uso real.','O modelo custa '+money(curated[1].price-curated[0].price)+' a mais nas referências.'],[curated[1],curated[0]]);return}
 display(b?'Opções dentro do seu orçamento':'Opções com menor preço registrado',[matched?'Ordenadas pelo menor preço registrado.':'Sem dados suficientes para sua prioridade: veja opções por preço.'],relevant.slice(0,3));return
 }
 if(!a||(mode==='compare'&&(!other||other.id===a.id))){status.textContent='Selecione '+(mode==='compare'?'dois produtos diferentes.':'um produto.');return}
 if(mode==='offer'){
 if(!validPrice(price)){status.textContent='Informe um preço maior que zero.';return}
 if(!priceFor(a)){display('Ainda não há preço de referência',['Não é possível avaliar o desconto com segurança. Compare a mesma versão e condição em outras lojas.'],[a]);return}
 const gap=price-a.price;display(gap<0?'Oferta abaixo da referência':gap>0?'Oferta acima da referência':'Oferta igual à referência',[money(Math.abs(gap))+' '+(gap<0?'abaixo':gap>0?'acima':'de diferença em relação')+' do preço registrado em '+formatDate(a.priceDate)+'.','Isso não comprova desconto real ou segurança do vendedor.'],[a]);return
 }
 if(mode==='upgrade'){
 if(!priceFor(a)){display('Falta o preço do novo equipamento',['Não é possível calcular o investimento.'],[a]);return}
 const net=Math.max(0,a.price-r);let lines=['Custo líquido estimado: '+money(net)+'.',b?(net<=b?'Cabe no orçamento se a revenda ocorrer pelo valor informado.':'Faltam '+money(net-b)+' para caber no orçamento.'):'Informe um orçamento para avaliar se cabe no bolso.','A revenda é uma estimativa sua; não é uma avaliação garantida.','Não calculamos ganho de desempenho sem identificar e validar seu modelo atual.'];
 if(pilot&&a.editorial==='x8'&&/poco\s*x7\s*pro/i.test(current.value))lines.push('Para quem já tem o X7 Pro, compare ganhos em jogos e autonomia antes de gastar; a troca não é automática.');
 display('Seu plano de upgrade',lines,[a]);return
 }
 const items=[a,other];let lines=[];const usable=items.filter(p=>eligible(p,b));if(b&&!usable.length)lines.push('Nenhum dos dois tem preço registrado dentro do orçamento. Considere outra oferta ou adiar.');
 if(items.every(p=>priceFor(p))){const sorted=[...items].sort((a,b)=>a.price-b.price);lines.push(sorted[0].name+' custa '+money(sorted[1].price-sorted[0].price)+' a menos nas referências registradas.');}else lines.push('Não há dois preços de referência para calcular a diferença.');
 if(pilot){const x7=curated[0],x8=curated[1];let suggested=usable.length===1?usable[0]:usable.length===2?(['Fotos e vídeos','Estudo e trabalho'].includes(purpose.value)?null:purpose.value==='Bateria'?x8:x7):null;if(!suggested&&usable.length===2)lines.push('Não há dados revisados suficientes para recomendar um vencedor pela prioridade escolhida.');if(suggested){lines.unshift('Opção a avaliar primeiro: '+suggested.name+'.');if(purpose.value==='Bateria')lines.push('O X8 Pro tem maior capacidade nominal de bateria (6.500 vs 6.000 mAh) e carga de 100 W vs 90 W.');else if(purpose.value==='Jogos')lines.push('Os testes publicados mostram desempenho próximo em vários jogos; o X8 Pro é mais recente, mas verifique o ganho no seu jogo.');else if(purpose.value==='Fotos e vídeos')lines.push('Não há evidência suficiente para eleger um vencedor por câmera; compare amostras de fotos.');else lines.push('A economia favorece o X7 Pro quando as necessidades são atendidas.');}}
 else lines.push('Compare mesma condição, configuração e data. Sem critérios técnicos revisados para este par, não elegemos um vencedor geral.');
 display('Sua comparação personalizada',lines,items);
 });
 refreshCategories();refreshModels();updateMode(mode);syncPurpose();syncBudget();
 if(pilot)schedule();else{submit.disabled=true;status.textContent='Carregando catálogo…';loadCatalog().then(data=>{products=data;ready=true;refreshCategories();refreshModels();submit.disabled=!products.length;if(!products.length)status.textContent='Catálogo indisponível. Tente novamente ou leia os comparativos.';else schedule()})}
}
document.querySelectorAll('[data-tfa-advisor]').forEach(render);
})();
