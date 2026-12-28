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
  function token(){return $('meta[name=csrf-token]').content}
  /* Marks go around the selection, or in front of each line */
  function mark(f,a,z){
    var s=f.selectionStart,e=f.selectionEnd,v=f.value,text,from=s;
    if(z)text=a+(v.slice(s,e)||'text')+z;
    else{from=v.lastIndexOf('\n',s-1)+1;var n=0;text=v.slice(from,e).split('\n').map(function(l){n++;return(a==='1. '?n+'. ':a)+l}).join('\n')}
    f.focus();f.setSelectionRange(from,e);
    if(!document.execCommand('insertText',false,text)){f.setRangeText(text,from,e,'end');f.dispatchEvent(new Event('input',{bubbles:true}))}
  }
  window.SKAdmin={mark:mark,token:token,el:el,ago:ago,icon:icon,$:$,$$:$$,store:store};

  /* A label belongs to the field below it, also for screen readers and when it is tapped */
  var made=0;
  function tie(){
    $$('.main label:not([for])').forEach(function(l){
      if(l.querySelector('input,select,textarea')||!l.parentElement)return;
      var f=$('input:not([type=hidden]):not([type=checkbox]):not([type=radio]),select,textarea',l.parentElement);
      if(!f||(f.labels&&f.labels.length))return;
      if(!f.id)f.id='fld-'+(++made);l.htmlFor=f.id;
    });
    $$('.main input:not([type=hidden]):not([type=submit]),.main select,.main textarea').forEach(function(f){
      if((f.labels&&f.labels.length)||f.title||f.getAttribute('aria-label')||f.getAttribute('aria-labelledby'))return;
      var n=f.placeholder||(f.name||'').replace(/\[\d*\]/g,' ').replace(/[\[\]_]+/g,' ').trim();if(n)f.setAttribute('aria-label',n);
    });
  }
  tie();addEventListener('load',tie);document.addEventListener('click',function(){setTimeout(tie,60)});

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
    var cur=$('.nav-item.active',side),box=cur&&cur.getBoundingClientRect();if(box&&(box.bottom>innerHeight-110||box.top<80))side.scrollTop+=box.top-innerHeight/2;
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

  /* ── Notifications: polled. Read and archived are kept on the server, so they are the same on every device ── */
  var bell=$('#bell'),bbtn=$('#bell-btn'),panel=$('#bell-panel'),dot=$('#bell-dot'),list=$('#bell-list'),items=[],unread=0,last=0;
  function tell(path,data,method){var fd=new FormData();Object.keys(data).forEach(function(k){fd.append(k,data[k])});if(method)fd.append('_method',method);return fetch(bell.dataset.notices+path,{method:'POST',keepalive:true,headers:{Accept:'application/json','X-CSRF-TOKEN':token()},body:fd})}
  function seen(i){if(!i.read){i.read=true;unread--;tell('/'+i.id,{do:'read'},'PUT').catch(function(){})}}
  window.SKAdmin.seen=seen;
  function paintBell(){
    dot.hidden=!unread;dot.textContent=unread>99?'99+':unread;$('#bell-read').hidden=!unread;
    bbtn.setAttribute('aria-label','Notifications'+(unread?', '+unread+' unread':''));
    list.textContent='';
    if(!items.length)list.append(el('div',{class:'bell-empty',text:'You are all caught up.'}));
    items.forEach(function(i){list.append(el('a',{class:'note '+i.tone+(i.read?'':' new'),href:i.url,onclick:function(){seen(i)}},[el('span',{class:'note-ico'},[icon(i.icon)]),el('span',{},[el('b',{text:i.title}),i.sub&&el('small',{text:i.sub})]),el('time',{text:ago(i.at)})]))});
    dispatchEvent(new CustomEvent('sk-notes',{detail:items}));
  }
  function loadBell(){
    if(document.hidden)return;
    fetch(bell.dataset.url,{headers:{Accept:'application/json'}}).then(function(r){if(!r.ok)throw 0;return r.json()}).then(function(d){items=d.items;unread=d.unread;last=d.last;paintBell()}).catch(function(){if(!items.length){list.textContent='';list.append(el('div',{class:'bell-empty',text:'Notifications could not be loaded. Trying again shortly.'}))}});
  }
  function openBell(o){panel.hidden=!o;bbtn.setAttribute('aria-expanded',o)}
  bbtn.addEventListener('click',function(){openBell(panel.hidden)});
  $('#bell-read').addEventListener('click',function(){tell('/read',{last:last}).then(function(r){if(!r.ok)throw 0;loadBell()}).catch(loadBell)});
  document.addEventListener('click',function(e){if(!bell.contains(e.target))openBell(false);if(!sbox.contains(e.target)&&!e.target.closest('#search-open'))closeSearch()});
  document.addEventListener('keydown',function(e){if(e.key==='Escape')openBell(false)});
  loadBell();setInterval(loadBell,60000);document.addEventListener('visibilitychange',loadBell);

  /* Tells the live activity page that this dashboard is open, and in which section. Nothing else is sent. */
  var pulse=$('main').dataset.pulse,used=Date.now(),last=0;
  if(pulse){
    ['pointerdown','keydown','scroll','pointermove'].forEach(function(e){addEventListener(e,function(){var idle=Date.now()-used;used=Date.now();if(idle>120000)beat()},{passive:true})});
    var beat=function(){
      var idle=Date.now()-used;
      // An open but forgotten page stops reporting, so it does not keep the sign-in alive for ever
      if(idle>36e5||Date.now()-last<4000)return;
      last=Date.now();
      fetch(pulse,{method:'POST',keepalive:true,headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':token()},body:JSON.stringify({path:location.pathname.slice(0,200),active:!document.hidden&&idle<60000})})
        .then(function(r){if(r.status===401||r.status===419)location.reload()}).catch(function(){});
    };
    beat();setInterval(beat,25000);
    document.addEventListener('visibilitychange',function(){if(!document.hidden)used=Date.now();beat()});
    addEventListener('online',beat);addEventListener('pageshow',function(e){if(e.persisted)beat()});
  }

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

  /* Hide what this person may not do here. The server checks every request as well. */
  var no=($('.main').dataset.cannot||'').split(' ').filter(Boolean);
  if(no.length){
    var may=function(a){return no.indexOf(a)<0};
    $$('.content a[href]').forEach(function(a){var p=a.pathname||'';if(!a.dataset.allowed&&/\/admin\//.test(p)&&((/\/create$/.test(p)&&!may('create'))||(/\/edit$/.test(p)&&!may('edit')&&!a.closest('.list-row,.doc-dark'))))a.hidden=true});
    $$('.content form').forEach(function(f){
      if(f.method!=='post'||f.dataset.allowed||/\/(files|approvals|profile|documents|work)\//.test(f.action))return;
      var m=(f.elements._method||{}).value||'POST',ok=m==='DELETE'?may('delete'):m==='POST'?may('create')||may('edit'):may('edit');
      if(ok)return;
      if(m==='DELETE')f.hidden=true;else{$$('button,input[type=submit]',f).forEach(function(b){b.hidden=true});$$('input,select,textarea',f).forEach(function(x){x.disabled=true})}
    });
    if(!may('upload'))$$('.content form:not([data-allowed]) input[type=file]').forEach(function(x){x.disabled=true;x.title='Your role cannot upload files here'});
  }

  /* ── Searchable select: <select data-picker>. The select stays the real field. ── */
  $$('select[data-picker]').forEach(function(sel,n){
    var inp=el('input',{type:'text',class:'form-control',role:'combobox','aria-expanded':'false','aria-autocomplete':'list','aria-controls':'pk'+n,autocomplete:'off',placeholder:sel.options[0].text}),
        box=el('div',{class:'picker'}),list=el('div',{class:'picker-list',id:'pk'+n,role:'listbox',hidden:true}),at=-1;
    var label=sel.id&&$('label[for="'+sel.id+'"]')||sel.closest('label');
    if(label)inp.setAttribute('aria-label',(label.firstChild.textContent||label.textContent).trim());
    sel.before(box);box.append(sel,inp,list);sel.hidden=true;sel.tabIndex=-1;
    function show(){inp.value=sel.value?sel.selectedOptions[0].text:'';inp.disabled=sel.matches(':disabled')}
    function close(){list.hidden=true;inp.setAttribute('aria-expanded','false');inp.removeAttribute('aria-activedescendant');at=-1}
    function pick(v){sel.value=v;sel.dispatchEvent(new Event('change',{bubbles:true}));show();close()}
    function open(typed){
      var q=(typed||'').trim().toLowerCase();list.textContent='';at=-1;
      var hits=$$('option',sel).filter(function(o){return o.text.toLowerCase().indexOf(q)>-1&&(o.value||!q)});
      hits.slice(0,60).forEach(function(o,i){list.append(el('button',{type:'button',role:'option',id:'pk'+n+'-'+i,tabindex:'-1','aria-selected':String(o.selected),text:o.text,onclick:function(e){e.preventDefault();pick(o.value)}}))});
      if(hits.length>60)list.append(el('div',{class:'picker-note',text:'Type to narrow the list'}));
      if(!hits.length)list.append(el('div',{class:'picker-note',text:'Nothing found'}));
      if(sel.dataset.new)list.append(el('button',{type:'button',class:'picker-new',role:'option',tabindex:'-1',onclick:function(e){e.preventDefault();show();close();dispatchEvent(new CustomEvent('sk-new-client',{detail:{select:sel,name:(typed||'').trim()}}))}},[icon('plus'),q?'Add "'+typed.trim()+'"':'Add a new client']));
      list.hidden=false;inp.setAttribute('aria-expanded','true');
    }
    inp.addEventListener('focus',function(){inp.select();open('')});
    inp.addEventListener('input',function(e){e.stopPropagation();open(inp.value)});
    inp.addEventListener('change',function(e){e.stopPropagation()});
    inp.addEventListener('keydown',function(e){
      var o=$$('button',list);
      if(e.key==='ArrowDown'||e.key==='ArrowUp'){e.preventDefault();if(list.hidden)return open('');at=(at+(e.key==='ArrowDown'?1:-1)+o.length)%o.length;o.forEach(function(b,i){b.classList.toggle('on',i===at)});inp.setAttribute('aria-activedescendant',o[at].id);o[at].scrollIntoView({block:'nearest'})}
      if(e.key==='Enter'&&!list.hidden){e.preventDefault();var b=o[at<0?0:at];if(b)b.click()}
      if(e.key==='Escape'){show();close()}
    });
    list.addEventListener('pointerdown',function(e){if(e.pointerType==='mouse')e.preventDefault()});
    box.addEventListener('focusout',function(e){if(!box.contains(e.relatedTarget)){if(!inp.value&&sel.value&&!sel.options[0].value)pick('');else show();close()}});
    sel.addEventListener('change',show);show();
  });

  /* ── New client without leaving the page ── */
  var dlg=$('#quick-client');
  if(dlg){
    var qf=$('form',dlg),target,err=$('[data-error]',dlg),same=$('[data-same]',dlg),found;
    addEventListener('sk-new-client',function(e){target=e.detail.select;qf.reset();qf.keep_both.value='';qf.name.value=e.detail.name||'';err.hidden=same.hidden=true;dlg.showModal();qf.name.focus()});
    var use=function(c){
      var o=$('option[value="'+c.id+'"]',target)||el('option',{value:c.id});
      o.textContent=c.name+(c.company?' ('+c.company+')':'');o.dataset.client=JSON.stringify(c);target.append(o);target.value=c.id;target.dispatchEvent(new Event('change',{bubbles:true}));dlg.close();
    };
    $$('[data-close]',dlg).forEach(function(b){b.addEventListener('click',function(){dlg.close()})});
    $('[data-use]',dlg).addEventListener('click',function(){if(found)use(found)});
    $('[data-keep]',dlg).addEventListener('click',function(){qf.keep_both.value='1';qf.requestSubmit()});
    qf.addEventListener('submit',function(e){
      e.preventDefault();e.stopPropagation();var b=$('[data-save]',qf);b.disabled=true;err.hidden=same.hidden=true;
      fetch(qf.action,{method:'POST',body:new FormData(qf),headers:{Accept:'application/json'}}).then(function(r){return r.json().catch(function(){return{}}).then(function(j){
        if(r.ok)return use(j.client);
        if(r.status===409){found=j.existing;$('b',same).textContent=j.message;$('[data-use]',dlg).hidden=!found;same.hidden=false;return}
        throw new Error(r.status===422?Object.values(j.errors).map(function(x){return x[0]}).join(' '):'The client could not be saved. Check your connection and try again.');
      })}).catch(function(x){err.textContent=x.message||'The client could not be saved.';err.hidden=false}).then(function(){b.disabled=false});
    });
  }

  /* Copy buttons */
  document.addEventListener('click',function(e){
    var b=e.target.closest('[data-copy]');if(!b)return;var f=$(b.dataset.copy),t=b.textContent;f.select();
    navigator.clipboard.writeText(f.value).then(function(){b.textContent='Copied';setTimeout(function(){b.textContent=t},1800)}).catch(function(){b.textContent='Press Ctrl+C'});
  });
})();
