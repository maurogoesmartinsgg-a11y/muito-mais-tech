'use strict';
(async function(){
 const main=document.querySelector('main');if(!main||document.querySelector('.mmt-related-offers'))return;
 const script=document.currentScript;
 const path=location.pathname.replace(/\/index\.html$/,'/').replace(/\/?$/,'/');
 if(!/^\/[a-z0-9][a-z0-9-]{0,130}\/$/.test(path))return;
 function element(tag,text,cls){const el=document.createElement(tag);if(text)el.textContent=text;if(cls)el.className=cls;return el;}
 function safe(value){try{const url=new URL(value,location.origin);return url.protocol==='https:'&&!url.username&&!url.password?url.href:null}catch{return null}}
 const money=new Intl.NumberFormat('pt-BR',{style:'currency',currency:'BRL'});
 try{
  const response=await fetch('/tech-finder/catalog.php?article='+encodeURIComponent(path),{cache:'no-store'});
  if(!response.ok)return;
  const data=await response.json();if(!Array.isArray(data.products)||!data.products.length)return;
  const section=element('section','','mmt-related-offers');
  section.append(element('h2','Produtos relacionados a este guia'),element('p','Ofertas de afiliados. Podemos receber comissão pela compra, sem custo adicional para você. Confira valores e disponibilidade na loja.'));
  const grid=element('div','','mmt-offers-grid');
  for(const product of data.products){
    const offers=Array.isArray(product.offers)?product.offers.filter(o=>o.url&&safe(o.url)):[];
    // If the article already contains an identical offer, avoid repeating the listing.
    const existing=new Set([...main.querySelectorAll('a[href]')].map(a=>safe(a.href)));
    const available=offers.filter(o=>!existing.has(safe(o.url)));
    if(!available.length)continue;
    const card=element('article','','mmt-offers-card'),img=product.image&&safe(product.image);
    if(img){const photo=element('img');photo.src=img;photo.alt=String(product.imageKind||'Imagem ilustrativa')+' de '+product.name;photo.loading='lazy';photo.decoding='async';photo.referrerPolicy='no-referrer';photo.addEventListener('error',()=>photo.remove(),{once:true});card.append(photo)}
    const body=element('div','','mmt-offers-body');
    body.append(element('h3',product.name),element('p',product.note));
    const specs=Object.entries(product.specs||{}).slice(0,3);
    if(specs.length){const list=element('ul');for(const [k,v] of specs)list.append(element('li',k+': '+v));body.append(list)}
    for(const offer of available){
      const line=element('div','','mmt-offers-line'), info=element('div');
      info.append(element('strong',offer.store),element('small',Number.isFinite(offer.price)?money.format(offer.price)+(offer.priceDate?' · conferido em '+offer.priceDate.split('-').reverse().join('/'):''):'Consultar preço'));
      if(offer.condition)info.append(element('small',offer.condition));
      const link=element('a','Ver oferta','mmt-offers-button');link.href=safe(offer.url);link.target='_blank';link.rel=offer.affiliate?'sponsored noopener noreferrer':'noopener noreferrer';
      line.append(info,link);body.append(line);
    }
    card.append(body);grid.append(card);
  }
  if(!grid.childElementCount)return;
  section.append(grid);
  const stylesheet=element('link');stylesheet.rel='stylesheet';stylesheet.href='/tech-finder/article-offers.css?v=1';document.head.append(stylesheet);
  // Place above the related articles where the page already has that block.
  const related=main.querySelector('.reader-related,.related-articles,.related-posts,.related');
  if(related)related.before(section);else (main.querySelector('article')||main).append(section);
 }catch(e){/* Existing articles remain readable if the catalog is unavailable. */}
})();
