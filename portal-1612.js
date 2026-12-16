const artigos=[{"id":1,"titulo":"Melhores Notebooks Custo-Benefício: Do Mais Potente ao Mais Barato","categoria":"Tutoriais","resumo":"Compare cinco notebooks Acer, Lenovo, Samsung e ASUS e veja qual configuração combina com seus jogos, estudos ou trabalho.","url":"https://muitomaistech.com/notebooks-custo-beneficio/"},{"id":2,"titulo":"Novidades em Periféricos: O que vale a pena no seu Setup em 2026","categoria":"Novidades","resumo":"Veja como escolher mouse e teclado sem fio pelo tipo de conexão, conforto, ruído e espaço disponível na mesa.","url":"https://muitomaistech.com/perifericos-sem-fio/"},{"id":3,"titulo":"Setup Home Office até R$ 1.500: Como Montar Sem Gastar Além da Conta","categoria":"Tutoriais","resumo":"Guia prático para montar um cantinho de trabalho ou estudo confortável, funcional e organizado gastando até R$ 1.500.","url":"https://muitomaistech.com/setup-home-office-1500/"},{"id":4,"titulo":"10 Celulares Bons e Baratos para Comprar em 2026: Opções com Bom Custo-Benefício","categoria":"Celulares","resumo":"Confira 10 celulares bons e baratos de Samsung, Motorola e Xiaomi, veja o que observar antes de comprar e encontre opções para diferentes necessidades e orçamentos.","url":"https://muitomaistech.com/celulares-bons-e-baratos-2026/"}];
function irParaSecao(id){document.getElementById(id)?.scrollIntoView()}
function filtrarCategoria(cat){
 document.querySelectorAll('.article-card').forEach(a=>a.hidden=cat!=='Todos'&&a.querySelector('.card-cat').textContent!==cat)
 document.querySelectorAll('.filter-pills button').forEach(b=>b.classList.toggle('selected',b.textContent===cat))
 document.querySelector('#titulo-secao-artigos').textContent=cat==='Todos'?'Todos os Artigos':cat
 irParaSecao('secao-artigos')
}
function rota(){
 let h=location.hash.slice(1),p=artigos.find(a=>h==='post-'+a.id)
 if(p)return location.replace(p.url)
 if(document.querySelector('#home-page')&&['tutoriais','novidades','celulares'].includes(h))filtrarCategoria(h[0].toUpperCase()+h.slice(1))
}
rota();addEventListener('hashchange',rota)
if(navigator.modelContext?.registerTool){
 try{navigator.modelContext.registerTool({name:'buscar_artigos',description:'Busca guias publicados pelo Muito Mais Tech por título, resumo ou categoria.',inputSchema:{type:'object',properties:{termo:{type:'string'}},additionalProperties:false},execute:async({termo=''})=>{
 const norm=s=>s.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase()
 return {content:[{type:'text',text:JSON.stringify(artigos.filter(a=>norm(a.titulo+' '+a.categoria+' '+a.resumo).includes(norm(termo))))}]}
 }})}catch(e){console.warn(e)}
}
function inscreverNewsletter(e) {
      e.preventDefault();
      document.getElementById('email-news').value = '';
      document.getElementById('msg-news').style.display = 'block';
    }

    