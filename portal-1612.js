const artigos=[{"id":1,"titulo":"Melhores Notebooks Custo-Benefício: Do Mais Potente ao Mais Barato","categoria":"Novidades","resumo":"Compare cinco notebooks Acer, Lenovo, Samsung e ASUS e veja qual configuração combina com seus jogos, estudos ou trabalho.","url":"https://muitomaistech.com/notebooks-custo-beneficio/"},{"id":3,"titulo":"Setup Home Office até R$ 1.500: Como Montar Sem Gastar Além da Conta","categoria":"Novidades","resumo":"Guia prático para montar um cantinho de trabalho ou estudo confortável, funcional e organizado gastando até R$ 1.500.","url":"https://muitomaistech.com/setup-home-office-1500/"},{"id":4,"titulo":"10 Celulares Bons e Baratos para Comprar em 2026: Opções com Bom Custo-Benefício","categoria":"Celulares","resumo":"Confira 10 celulares bons e baratos de Samsung, Motorola e Xiaomi, veja o que observar antes de comprar e encontre opções para diferentes necessidades e orçamentos.","url":"https://muitomaistech.com/celulares-bons-e-baratos-2026/"},{"id":10,"titulo":"Como formatar PC em 2027: passo a passo seguro para iniciantes","categoria":"Tutoriais","resumo":"Saiba como fazer backup, restaurar ou reinstalar o Windows e evitar a perda de arquivos durante a formatação.","url":"https://muitomaistech.com/como-formatar-pc-2027/"},{"id":11,"titulo":"Como formatar notebook em 2027: guia completo com backup","categoria":"Tutoriais","resumo":"Aprenda a redefinir ou reinstalar o Windows do notebook, preservar seus arquivos com backup e instalar os drivers.","url":"https://muitomaistech.com/como-formatar-notebook-2027/"},{"id":12,"titulo":"Como instalar Windows 11 em 2027 pelo pendrive: guia passo a passo","categoria":"Tutoriais","resumo":"Confira os requisitos, crie um pendrive inicializável e instale o Windows 11 passo a passo.","url":"https://muitomaistech.com/como-instalar-windows-11-2027/"}];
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

    