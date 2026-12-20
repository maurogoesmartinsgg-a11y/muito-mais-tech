'use strict';
// Parse the clipboard format without URL decoding, rebuilding or shortening.
function mmtParseCapture(raw){
 const fields=Object.create(null);
 const labels={'nome':'product_name','nome do produto':'product_name','preco':'price','preco anunciado':'price','loja':'store','link de afiliado':'links','data':'price_date','data da captura':'price_date','capturado em':'price_date'};
 for(const line of raw.split(/\r?\n|\r/)){
  if(!line.trim())continue;
  const i=line.indexOf(':');
  const label=i<0?'':line.slice(0,i).trim().normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase();
  const key=labels[label];
  if(!Object.prototype.hasOwnProperty.call(labels,label))throw Error('Linha não reconhecida. Cole os dados completos, com o link em uma única linha.');
  if(Object.prototype.hasOwnProperty.call(fields,key))throw Error('Campo repetido. Cole apenas um produto por vez.');
  fields[key]=line.slice(i+1).trim();
 }
 for(const key of ['product_name','store','links'])if(!fields[key])throw Error('Informe nome, loja e link de afiliado.');
 if(fields.product_name.length>255||fields.store.length>100||fields.links.length>1500)throw Error('Campo muito longo. O link não foi cortado: use o link oficial gerado pela loja.');
 if(/\s/.test(fields.links))throw Error('O link contém espaços. Copie novamente o endereço completo.');
 let url;
 try{url=new URL(fields.links);}catch{throw Error('Link de afiliado inválido.');}
 if(url.protocol!=='https:'||url.username||url.password)throw Error('Use um link HTTPS válido.');
 if(/^amazon$/i.test(fields.store)&&!['amazon.com.br','www.amazon.com.br','m.amazon.com.br','amzn.to','amzn.eu'].includes(url.hostname.toLowerCase()))throw Error('O endereço não parece ser da Amazon Brasil. Confira o link de afiliado.');
 if(/^amazon$/i.test(fields.store)&&['amazon.com.br','www.amazon.com.br','m.amazon.com.br'].includes(url.hostname.toLowerCase())&&!url.searchParams.get('tag'))throw Error('Não encontramos o identificador de associado (tag). Copie seu link de afiliado oficial.');
 if(fields.price&&/^(?:não identificado|não informado)$/i.test(fields.price))fields.price='';
 fields.price=fields.price||'';
 if(fields.price.length>20)throw Error('Preço muito longo. Confira o valor.');
 if(fields.price_date){
  const d=fields.price_date.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/);
  if(!d)throw Error('Data inválida. Use DD/MM/AAAA.');
  const iso=d[3]+'-'+d[2].padStart(2,'0')+'-'+d[1].padStart(2,'0');
  const date=new Date(iso+'T00:00:00Z');
  if(isNaN(date.getTime())||date.toISOString().slice(0,10)!==iso)throw Error('Data inválida.');
  fields.price_date=iso;
 }
 return fields;
}
const captureForm=document.getElementById('inbox-add-form');
const captureText=document.getElementById('mmt-capture-text');
const captureStatus=document.getElementById('mmt-capture-status');
const captureFill=document.getElementById('mmt-capture-fill');
if(captureForm&&captureText&&captureStatus&&captureFill){
 captureFill.addEventListener('click',()=>{
  try{
   const data=mmtParseCapture(captureText.value);
   if(data.price_date&&data.price_date>captureForm.elements.price_date.max)throw Error('A data da captura não pode ser futura.');
   const values={...data,price_date:data.price_date||captureForm.elements.price_date.max};
   if(['product_name','store','links','price'].some(key=>captureForm.elements[key].value.trim()&&captureForm.elements[key].value!==values[key])&&!window.confirm('Substituir os dados que já estão no formulário?'))return;
   for(const key of ['product_name','store','links','price','price_date']){
    const input=captureForm.elements[key];input.value=values[key]||'';
    input.dispatchEvent(new Event('input',{bubbles:true}));
   }
   captureStatus.textContent='Campos preenchidos. Confira o link e o preço, depois clique em Adicionar à fila. Nada foi salvo ainda.';
   captureForm.elements.product_name.focus();
  }catch(error){captureStatus.textContent=error.message;}
 });
}
