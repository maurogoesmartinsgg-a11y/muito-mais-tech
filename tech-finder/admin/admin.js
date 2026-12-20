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
