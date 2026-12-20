'use strict';
const filter=document.getElementById('filter');
if(filter){
  const norm=s=>String(s||'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().trim();
  filter.addEventListener('input',()=>document.querySelectorAll('#product-list .item').forEach(a=>{a.hidden=!norm(a.dataset.search).includes(norm(filter.value));}));
}

const research=document.getElementById('copy-research');
if(research)research.addEventListener('click',async()=>{
 const form=research.closest('form'),value=k=>form.elements[k]?.value||'';
 const prompt=['Pesquise as especificações técnicas verificáveis para o Mucho Mais Tech (Muito Mais Tech).','Produto: '+value('name'),'Marca: '+value('brand'),'Categoria: '+value('category'),'Fonte / link: '+(value('source')||value('url')),'Use fontes oficiais quando disponíveis, não invente dados. Retorne as especificações no formato característica: valor, uma por linha, e indique a fonte técnica separadamente.'].join('\n').replace('Mucho Mais Tech (Muito Mais Tech)','Muito Mais Tech');
 try{await navigator.clipboard.writeText(prompt);document.getElementById('copy-status').textContent='Pedido copiado. Cole no ChatGPT para pesquisar.';}
 catch{document.getElementById('copy-status').textContent='Não foi possível copiar. Peça ao ChatGPT as especificações usando o nome do produto.';}
});
const selectAll=document.getElementById('inbox-select-all');
if(selectAll){
 const boxes=[...document.querySelectorAll('input[name="publish_ids[]"]')];
 selectAll.addEventListener('change',()=>boxes.forEach(box=>box.checked=selectAll.checked));
 boxes.forEach(box=>box.addEventListener('change',()=>{selectAll.checked=boxes.every(b=>b.checked);selectAll.indeterminate=!selectAll.checked&&boxes.some(b=>b.checked)}));
}

const inboxAdd=document.getElementById('inbox-add-form');
if(inboxAdd){
 const price=inboxAdd.elements.price;
 const priceError=document.getElementById('inbox-price-error');
 const links=inboxAdd.elements.links;
 const name=inboxAdd.elements.product_name;
 const submit=inboxAdd.querySelector('button[type="submit"]');
 const normalizePrice=value=>{
  let s=value.trim().replace(/^R\$\s*/i,'');
  if(/^\d{1,3}(?:\.\d{3})+(?:,\d{1,2})?$/.test(s))s=s.replace(/\./g,'');
  else if(/^\d{1,3}(?:,\d{3})+\.\d{1,2}$/.test(s))s=s.replace(/,/g,'');
  if(!/^\d{1,7}(?:[.,]\d{1,2})?$/.test(s))return 'Preço inválido. Use 1299,90 ou R$ 1.299,90.';
  if(Number(s.replace(',','.'))<=0)return 'Informe um preço maior que zero.';
  return '';
 };
 const showPriceError=message=>{
  price.setCustomValidity(message);
  priceError.textContent=message;
  priceError.hidden=!message;
 };
 for(const field of [price,links,name])field.addEventListener('input',()=>{
  showPriceError('');
  links.setCustomValidity('');
  name.setCustomValidity('');
 });
 let sending=false;
 window.addEventListener('pageshow',()=>{sending=false;submit.disabled=false;});
 inboxAdd.addEventListener('submit',event=>{
  if(sending){event.preventDefault();return;}
  const count=new Set(links.value.split(/\r\n|[\n\r\v\f\u0085\u2028\u2029]/).map(s=>s.trim()).filter(Boolean)).size;
  const message=price.value.trim()?normalizePrice(price.value):'';
  if(message){event.preventDefault();showPriceError(message);price.reportValidity();return;}
  if(!count||count>50){event.preventDefault();links.setCustomValidity('Cole de 1 a 50 links, um por linha.');links.reportValidity();return;}
  if(count>1&&name.value.trim()){event.preventDefault();name.setCustomValidity('Para vários links, deixe o nome em branco.');name.reportValidity();return;}
  if(count>1&&price.value.trim()){event.preventDefault();showPriceError('Informe o preço somente para um link por vez.');price.reportValidity();return;}
  sending=true;submit.disabled=true;
 });
}
