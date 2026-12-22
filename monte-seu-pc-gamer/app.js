(() => {
 const goal=document.getElementById('goal'),saved=document.getElementById('saved'),monthly=document.getElementById('monthly');
 const money=new Intl.NumberFormat('pt-BR',{style:'currency',currency:'BRL'});
 const safe=x=>Math.max(0,Math.min(1000000,Number(x.value)||0));
 function update(){
   const total=safe(goal),s=safe(saved),m=safe(monthly),left=Math.max(0,total-s),pct=total?Math.min(100,s/total*100):0;
   document.getElementById('left').textContent=money.format(left);
   document.getElementById('months').textContent=left===0?'Meta atingida':m===0?'Defina um valor':Math.ceil(left/m)+(Math.ceil(left/m)===1?' mês':' meses');
   document.getElementById('progress').value=pct;
   document.getElementById('progress-text').textContent=Math.round(pct)+'% da meta';
 }
 [goal,saved,monthly].forEach(x=>x.addEventListener('input',update));
 document.querySelector('#budget-form').addEventListener('submit',e=>e.preventDefault());
 document.querySelectorAll('.budget-select').forEach(b=>b.addEventListener('click',()=>{
   goal.value=b.dataset.goal;update();document.getElementById('planejador').scrollIntoView({behavior:'smooth'});goal.focus({preventScroll:true});
 }));
 // Eventos somente se uma camada de dados for adicionada posteriormente. Não carrega rastreadores.
 document.querySelectorAll('.product-link,.checkout').forEach(a=>a.addEventListener('click',()=>{
   if(Array.isArray(window.dataLayer))window.dataLayer.push({event:a.classList.contains('checkout')?'mmt_ebook_checkout_click':'mmt_affiliate_click',product:a.dataset.product||'ebook_pc_gamer'});
 }));
 update();
})();

(() => {
 const pop=document.getElementById('ebook-pop'); if(!pop)return;
 const key='mmt_ebook_offer_dismissed_v1'; let dismissed=false;
 try {dismissed=sessionStorage.getItem(key)==='1'}catch{}
 let shown=false;
 const close=()=>{dismissed=true;pop.hidden=true;try{sessionStorage.setItem(key,'1')}catch{}};
 const maybeShow=()=>{if(dismissed||shown)return;const offer=document.getElementById('ebook');const r=offer?.getBoundingClientRect();if(r&&r.top<innerHeight&&r.bottom>0)return;shown=true;pop.hidden=false;if(Array.isArray(window.dataLayer))window.dataLayer.push({event:'mmt_ebook_popup_view'});};
 pop.querySelector('.mmt-pop-close').addEventListener('click',close);
 pop.querySelector('.mmt-pop-cta').addEventListener('click',()=>{if(Array.isArray(window.dataLayer))window.dataLayer.push({event:'mmt_ebook_popup_click'});close()});
 document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!pop.hidden)close()});
 if(!dismissed){setTimeout(maybeShow,18000);window.addEventListener('scroll',()=>{if(scrollY>Math.max(600,(document.documentElement.scrollHeight-innerHeight)*.32))maybeShow()},{passive:true})}
})();
