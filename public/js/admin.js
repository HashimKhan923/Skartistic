(function(){
  'use strict';
  var root=document.documentElement,$=function(s,c){return(c||document).querySelector(s)},$$=function(s,c){return Array.prototype.slice.call((c||document).querySelectorAll(s))};
  var store={get:function(k){try{return localStorage.getItem(k)}catch(e){return null}},set:function(k,v){try{localStorage.setItem(k,v)}catch(e){}}};

  /* Safe element builder: text never becomes markup */
  function el(tag,props,kids){
    var n=document.createElement(tag);
    Object.keys(props||{}).forEach(function(k){
      var v=props[k];if(v==null||v===false)return;
      if(k==='text')n.textContent=v;else if(k==='html')n.innerHTML=v;else if(k==='class')n.className=v;else if(k.slice(0,2)==='on')n.addEventListener(k.slice(2),v);else n.setAttribute(k,v===true?'':v);
    });
    (kids||[]).forEach(function(c){if(c)n.append(c)});
    return n;
  }
  function ago(iso){
    var s=(Date.now()-new Date(iso))/1000,f=s<0,a=Math.abs(s);
    if(a<60)return'now';
    var t=a<3600?Math.floor(a/60)+'m':a<86400?Math.floor(a/3600)+'h':a<2592000?Math.floor(a/86400)+'d':new Date(iso).toLocaleDateString(undefined,{day:'numeric',month:'short'});
    return f?'in '+t:t;
  }
  function icon(name){var t=$('#ic-'+name);return el('span',{class:'ico',html:t?t.innerHTML:''}).firstElementChild||document.createTextNode('')}
  window.SKAdmin={el:el,ago:ago,icon:icon,$:$,$$:$$,store:store};

  /* ── Sidebar ── */
  var side=$('#sidebar'),scrim=$('#sidebar-scrim'),btn=$('#menu-btn'),spb=$('#spb');
  function setMenu(open){
    side.classList.toggle('open',open);scrim.classList.toggle('open',open);btn.setAttribute('aria-expanded',open);
    document.body.style.overflow=open?'hidden':'';
    if(open)$('#side-close').focus();
  }
  btn.addEventListener('click',function(){setMenu(true)});
  scrim.addEventListener('click',function(){setMenu(false)});
  $('#side-close').addEventListener('click',function(){setMenu(false);btn.focus()});
  document.addEventListener('keydown',function(e){if(e.key==='Escape'&&side.classList.contains('open')){setMenu(false);btn.focus()}});
  $$('.nav-item').forEach(function(i){i.addEventListener('click',function(){if(side.classList.contains('open'))setMenu(false)})});
  var mini=$('#side-toggle');
  function paintMini(){var m=root.classList.contains('side-mini');mini.setAttribute('aria-expanded',!m);mini.setAttribute('aria-label',m?'Expand menu':'Collapse menu')}
  mini.addEventListener('click',function(){store.set('sk-a-mini',root.classList.toggle('side-mini')?'1':'0');paintMini()});paintMini();
  var shut=(store.get('sk-a-shut')||'').split('|').filter(Boolean);
  $$('.nav-section').forEach(function(sec){
    var g=sec.dataset.group,b=$('.nav-group',sec);
    function set(s){sec.classList.toggle('shut',s);b.setAttribute('aria-expanded',!s)}
    set(shut.indexOf(g)>-1&&!$('.active',sec));
    b.addEventListener('click',function(){var s=!sec.classList.contains('shut');set(s);shut=shut.filter(function(x){return x!==g});if(s)shut.push(g);store.set('sk-a-shut',shut.join('|'))});
  });
  try{
    var saved=sessionStorage.getItem('sk-a-side');if(saved)side.scrollTop=+saved;
    addEventListener('pagehide',function(){sessionStorage.setItem('sk-a-side',side.scrollTop)});
  }catch(e){}
  function onScroll(){var max=root.scrollHeight-innerHeight;spb.style.width=(max>0?scrollY/max*100:0)+'%'}
  addEventListener('scroll',onScroll,{passive:true});onScroll();

  /* Tables scroll sideways in their own box */
  $$('.content table').forEach(function(t){
    if(t.closest('.table-wrap,.no-wrap'))return;
    var w=el('div',{class:'table-wrap'});t.parentNode.insertBefore(w,t);w.append(t);
  });

  /* ── Search ── */
  var sbox=$('#top-search'),sin=$('#top-search-input'),sres=$('#top-search-results'),stimer,sreq=0,sel=-1;
  var pages=$$('.nav-item').map(function(a){return{label:a.title,type:'Page',url:a.href,ic:$('.ic',a)}});
  function closeSearch(){sres.hidden=true;sbox.classList.remove('open')}
  function showResults(list){
    sel=-1;sres.textContent='';
    if(!list.length)sres.append(el('div',{class:'sr-none',text:'Nothing found.'}));
    list.forEach(function(r){var a=el('a',{class:'sr-item',href:r.url},[r.ic?r.ic.cloneNode(true):icon(r.icon),el('span',{text:r.label}),el('small',{text:r.type})]);sres.append(a)});
    sres.hidden=false;
  }
  sin.addEventListener('input',function(){
    clearTimeout(stimer);var q=sin.value.trim(),id=++sreq;
    if(q.length<2){sres.hidden=true;return}
    var local=pages.filter(function(p){return p.label.toLowerCase().indexOf(q.toLowerCase())>-1}).slice(0,6);
    stimer=setTimeout(function(){
      fetch(sin.dataset.url+'?q='+encodeURIComponent(q),{headers:{Accept:'application/json'}}).then(function(r){if(!r.ok)throw 0;return r.json()}).then(function(d){if(id===sreq)showResults(local.concat(d.results))}).catch(function(){if(id===sreq)showResults(local)});
    },220);
  });
  sin.addEventListener('keydown',function(e){
    var items=$$('.sr-item',sres);
    if(e.key==='Escape'){closeSearch();sin.blur()}
    if(e.key==='ArrowDown'||e.key==='ArrowUp'){e.preventDefault();sel=Math.max(0,Math.min(items.length-1,sel+(e.key==='ArrowDown'?1:-1)));items.forEach(function(i,n){i.classList.toggle('on',n===sel)});if(items[sel])items[sel].scrollIntoView({block:'nearest'})}
    if(e.key==='Enter'){e.preventDefault();var go=items[sel<0?0:sel];if(go)go.click()}
  });
  $('#search-open').addEventListener('click',function(){sbox.classList.add('open');sin.focus()});

  /* ── Notifications: polled, and only counted until seen in this browser ── */
  var bell=$('#bell'),bbtn=$('#bell-btn'),panel=$('#bell-panel'),dot=$('#bell-dot'),list=$('#bell-list'),items=[];
  function seen(){return(store.get('sk-a-seen')||'').split(',')}
  function paintBell(){
    var s=seen(),fresh=items.filter(function(i){return s.indexOf(i.key)<0});
    dot.hidden=!fresh.length;dot.textContent=fresh.length>99?'99+':fresh.length;
    bbtn.setAttribute('aria-label','Notifications'+(fresh.length?', '+fresh.length+' new':''));
    list.textContent='';
    if(!items.length)list.append(el('div',{class:'bell-empty',text:'You are all caught up.'}));
    items.forEach(function(i){list.append(el('a',{class:'note '+i.tone+(s.indexOf(i.key)<0?' new':''),href:i.url},[el('span',{class:'note-ico'},[icon(i.icon)]),el('span',{},[el('b',{text:i.title}),i.sub&&el('small',{text:i.sub})]),el('time',{text:ago(i.at)})]))});
    dispatchEvent(new CustomEvent('sk-notes',{detail:items}));
  }
  function loadBell(){
    if(document.hidden)return;
    fetch(bell.dataset.url,{headers:{Accept:'application/json'}}).then(function(r){if(!r.ok)throw 0;return r.json()}).then(function(d){items=d.items;paintBell()}).catch(function(){if(!items.length){list.textContent='';list.append(el('div',{class:'bell-empty',text:'Notifications could not be loaded. Trying again shortly.'}))}});
  }
  function openBell(o){panel.hidden=!o;bbtn.setAttribute('aria-expanded',o)}
  bbtn.addEventListener('click',function(){openBell(panel.hidden)});
  $('#bell-read').addEventListener('click',function(){store.set('sk-a-seen',items.map(function(i){return i.key}).join(','));paintBell()});
  document.addEventListener('click',function(e){if(!bell.contains(e.target))openBell(false);if(!sbox.contains(e.target)&&!e.target.closest('#search-open'))closeSearch()});
  document.addEventListener('keydown',function(e){if(e.key==='Escape')openBell(false)});
  loadBell();setInterval(loadBell,60000);document.addEventListener('visibilitychange',loadBell);

  /* Forms with data-confirm ask first */
  document.addEventListener('submit',function(e){var m=e.target.dataset.confirm;if(m&&!confirm(m)){e.preventDefault();e.stopImmediatePropagation()}},true);

  /* Repeating rows: data-repeat holds the rows, its template the blank one */
  $$('[data-repeat]').forEach(function(box){
    var tpl=$('template',box),host=$('[data-rows]',box),n=host.children.length+1000;
    box.addEventListener('click',function(e){
      if(e.target.closest('[data-add]')){host.insertAdjacentHTML('beforeend',tpl.innerHTML.replace(/__i__/g,n++));var f=$('input,textarea',host.lastElementChild);if(f)f.focus();box.dispatchEvent(new Event('input',{bubbles:true}))}
      var rm=e.target.closest('[data-remove]');if(rm){rm.closest('[data-row]').remove();box.dispatchEvent(new Event('input',{bubbles:true}))}
      var mv=e.target.closest('[data-move]');
      if(mv){var r=mv.closest('[data-row]');if(mv.dataset.move==='up'&&r.previousElementSibling)r.previousElementSibling.before(r);if(mv.dataset.move==='down'&&r.nextElementSibling)r.nextElementSibling.after(r);box.dispatchEvent(new Event('input',{bubbles:true}))}
    });
  });
})();
