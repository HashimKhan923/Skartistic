/* Email builder. The server draws the email; this file only changes the list of blocks and shows the result. */
(function(){
  'use strict';
  var A=SKAdmin,$=A.$,$$=A.$$,el=A.el,cfg=JSON.parse($('#eb-config').textContent),form=$('#eb-form'),state=$('#eb-state'),frame=$('#eb-frame'),look=$('#eb-look'),err=$('#eb-error');
  var blocks=form.dataset.mode==='blocks',design=cfg.design,src=$('#eb-src'),view=blocks?'edit':'100%',dirty=false,picked=null,past=[],next=[],last=blocks?JSON.stringify(design):'',timer,asked=0;
  function uid(){return Math.random().toString(36).slice(2,10).padEnd(8,'0')}
  function fault(m){err.textContent=m||'';err.hidden=!m;if(m)err.scrollIntoView({block:'center'})}
  function send(url,data){
    var fd=new FormData();Object.keys(data).forEach(function(k){fd.append(k,data[k])});
    return fetch(url,{method:'POST',headers:{Accept:'application/json','X-CSRF-TOKEN':A.token()},body:fd}).then(function(r){return r.json().catch(function(){return{}}).then(function(j){
      if(!r.ok)throw new Error(j.errors?Object.values(j.errors).map(function(x){return x[0]}).join(' '):r.status===419?'Your session ended. Open the login page in another tab, sign in, then try again.':r.status===413?'This is too large for the server.':j.message||'This did not work. Check your connection and try again.');return j})});
  }
  function content(){return blocks?{design:JSON.stringify(design)}:{html:src.value}}

  /* ── Finding things ── */
  function each(fn){design.sections.forEach(function(s,i){s.columns.forEach(function(c,j){c.forEach(function(b,k){fn(b,{s:i,c:j,b:k})})})})}
  function where(id){var hit=null;each(function(b,at){if(b.id===id)hit=at});return hit}
  function sectionAt(id){return design.sections.findIndex(function(s){return s.id===id})}
  function fresh(fields,base){Object.keys(fields).forEach(function(k){base[k]=fields[k][2]});return base}
  function newBlock(type){return fresh(cfg.blocks[type][2],{id:uid(),type:type})}
  function newSection(layout,list){var s=fresh(cfg.section,{id:uid(),layout:layout,columns:[]});for(var i=0;i<cfg.layouts[layout];i++)s.columns.push(i===0&&list?list:[]);return s}

  /* ── History ── */
  function changed(quiet){
    var now=JSON.stringify(design);if(now===last)return;
    // Typing in one field is one step, not one per letter
    if(!(quiet&&past.length&&past.quiet===quiet))past.push(last);
    past.quiet=quiet||null;if(past.length>80)past.shift();next=[];last=now;touch();draw();
  }
  function touch(){dirty=true;state.textContent='Unsaved changes';buttons()}
  function buttons(){if(blocks){$('#eb-undo').disabled=!past.length;$('#eb-redo').disabled=!next.length}}
  function go(from,to){if(!from.length)return;to.push(last);last=from.pop();past.quiet=null;design=JSON.parse(last);touch();draw();panel()}

  /* ── Drawing ── */
  function draw(){clearTimeout(timer);timer=setTimeout(now,blocks?140:400)}
  function now(){
    var id=++asked,data=content();data.preheader=form.preheader.value;
    if(view==='edit')data.edit=1;
    return send(cfg.draw,data).then(function(d){
      if(id!==asked)return;fault('');
      if(view==='edit')paint(d.html);else(blocks?look:frame).srcdoc=d.html;
    }).catch(function(e){if(id===asked)fault(e.message)});
  }
  var CSS='[data-b]{cursor:pointer;outline:1px dashed transparent;outline-offset:-1px}[data-b]:hover{outline-color:#6756e8}[data-s]:hover{box-shadow:inset 0 0 0 1px rgba(103,86,232,.35)}.sk-on{outline:2px solid #6756e8!important}[data-s].sk-on{outline-offset:-2px}'
    +'.sk-empty{border:2px dashed #b9b2ee;border-radius:10px;padding:22px 8px;text-align:center;color:#6b6785;font:14px Arial}.sk-hint{border:1px dashed #b9b2ee;border-radius:10px;padding:18px;text-align:center;color:#6b6785;font:14px Arial}'
    +'.sk-up{box-shadow:inset 0 4px 0 #6756e8!important}.sk-down{box-shadow:inset 0 -4px 0 #6756e8!important}.sk-in{background:#ece9ff!important}a{pointer-events:none}body{min-height:460px}';
  function paint(html){
    // Own HTML may be in here. It is cleaned on the server too; nothing that can run is put into this page.
    var doc=new DOMParser().parseFromString(html,'text/html');
    $$('script,iframe,object,embed,form,link,meta[http-equiv]',doc).forEach(function(n){n.remove()});
    $$('*',doc).forEach(function(n){Array.prototype.slice.call(n.attributes).forEach(function(a){if(/^on/i.test(a.name)||/^\s*(javascript|vbscript|data:text)/i.test(a.value))n.removeAttribute(a.name)})});
    doc.head.append(Object.assign(doc.createElement('style'),{textContent:CSS}));
    var d=frame.contentDocument;
    if(!d.skReady){d.open();d.write('<!doctype html><html><head></head><body></body></html>');d.close();d.skReady=true;listen(d)}
    d.documentElement.innerHTML=doc.documentElement.innerHTML;
    d.body.setAttribute('style',doc.body.getAttribute('style')||'');
    $$('[data-b]',d).forEach(function(n){n.draggable=true});$$('a,img',d).forEach(function(n){n.draggable=false});
    mark();size();$$('img',d).forEach(function(i){i.addEventListener('load',size)});
  }
  function size(){var d=frame.contentDocument;if(d&&d.body)frame.style.height=Math.max(480,d.body.scrollHeight)+'px'}
  function mark(){var d=frame.contentDocument;if(!d)return;$$('.sk-on',d).forEach(function(n){n.classList.remove('sk-on')});var n=picked&&d.querySelector((picked.b?'[data-b="'+picked.b:'[data-s="'+picked.s)+'"]');if(n)n.classList.add('sk-on')}
  function pick(p,open){picked=p;mark();panel();if(open!==false&&p&&innerWidth<=980)tab('set')}

  /* ── Dragging ── */
  var drag=null;
  function clear(d){$$('.sk-up,.sk-down,.sk-in',d).forEach(function(n){n.classList.remove('sk-up','sk-down','sk-in')})}
  function spot(e,d){
    var t=e.target.nodeType===1?e.target:e.target.parentElement,half=function(n){var r=n.getBoundingClientRect();return e.clientY>r.top+r.height/2},s=t.closest('[data-s]');
    if(drag.row){if(!s){var all=$$('[data-s]',d);s=all[all.length-1];if(!s)return{end:true};return{s:s.dataset.s,after:true,node:s}}return{s:s.dataset.s,after:half(s),node:s}}
    var b=t.closest('[data-b]');if(b)return{b:b.dataset.b,after:half(b),node:b};
    var c=t.closest('[data-c]');if(c)return{c:c.dataset.c,node:c};
    if(s)return{c:s.dataset.s+'-0',node:s};
    return{end:true};
  }
  function drop(at){
    var item,from;
    if(drag.row){
      var row=newSection(drag.row),i=at.end?design.sections.length:sectionAt(at.s)+(at.after?1:0);
      design.sections.splice(i,0,row);changed();pick({s:row.id},false);return;
    }
    if(drag.type)item=newBlock(drag.type);
    else{if(at.b===drag.id)return;from=where(drag.id);if(!from)return;item=design.sections[from.s].columns[from.c].splice(from.b,1)[0]}
    if(at.b){var w=where(at.b);design.sections[w.s].columns[w.c].splice(w.b+(at.after?1:0),0,item)}
    else if(at.c){var p=at.c.split('-'),col=design.sections[sectionAt(p[0])].columns[+p[1]];col.push(item)}
    else design.sections.push(newSection('1',[item]));
    changed();pick({b:item.id},false);
  }
  function listen(d){
    d.addEventListener('click',function(e){e.preventDefault();var b=e.target.closest('[data-b]'),s=e.target.closest('[data-s]');pick(b?{b:b.dataset.b}:s?{s:s.dataset.s}:null)});
    d.addEventListener('dragstart',function(e){var b=e.target.closest&&e.target.closest('[data-b]');if(!b)return e.preventDefault();drag={id:b.dataset.b};e.dataTransfer.setData('text/plain',' ');e.dataTransfer.effectAllowed='move'});
    d.addEventListener('dragover',function(e){if(!drag)return;e.preventDefault();clear(d);var at=spot(e,d);if(at.node)at.node.classList.add(at.c?'sk-in':at.after?'sk-down':'sk-up')});
    d.addEventListener('dragleave',function(e){if(!e.relatedTarget)clear(d)});
    d.addEventListener('drop',function(e){if(!drag)return;e.preventDefault();clear(d);var at=spot(e,d);drop(at);drag=null});
    d.addEventListener('dragend',function(){clear(d);drag=null});
    d.addEventListener('keydown',keys);
  }
  /* Tap to add: behind the chosen block, or at the end */
  function add(type,row){
    if(row){var s=newSection(row),i=picked?(picked.s?sectionAt(picked.s):(where(picked.b)||{s:design.sections.length-1}).s)+1:design.sections.length;design.sections.splice(i,0,s);changed();pick({s:s.id},false)}
    else{
      var b=newBlock(type),w=picked&&picked.b&&where(picked.b),si=picked&&picked.s?sectionAt(picked.s):-1;
      if(w)design.sections[w.s].columns[w.c].splice(w.b+1,0,b);
      else if(si>-1){var cols=design.sections[si].columns;(cols.find(function(c){return!c.length})||cols[cols.length-1]).push(b)}
      else design.sections.push(newSection('1',[b]));
      changed();pick({b:b.id},false);
    }
    if(innerWidth<=980)tab('page');
  }

  /* ── Settings of what is chosen ── */
  function field(key,f,obj,redo){
    var type=f[1],id='eb-f-'+key,v=obj[key],inp,set=function(x,q){obj[key]=x;changed(q?(obj.id||'style')+key:null)},wrap=el('div',{class:'form-group'},[el('label',{class:'form-label',for:id,text:f[0]})]);
    if(type==='area'||type==='html'){
      inp=el('textarea',{class:'form-control'+(type==='html'?' is-code':''),id:id,maxlength:type==='html'?60000:20000});inp.value=v;
      if(type==='area'){
        var bar=el('div',{class:'kb-tools',role:'toolbar','aria-label':'Text format'});
        [['**','**','Bold'],['*','*','Italic'],['## ','','Title'],['- ','','List'],['[','](https://)','Link']].forEach(function(m){bar.append(el('button',{type:'button',text:m[2],onclick:function(){A.mark(inp,m[0],m[1])}}))});wrap.append(bar);
      }
      inp.addEventListener('input',function(){set(inp.value,true)});wrap.append(inp);if(type==='area')wrap.append(fields(inp));
    }else if(type==='px'){
      var r=el('input',{type:'range',min:f[3],max:f[4],id:id}),n=el('input',{type:'number',class:'form-control',min:f[3],max:f[4],'aria-label':f[0]});r.value=n.value=v;
      r.addEventListener('input',function(){n.value=r.value;set(+r.value,true)});n.addEventListener('input',function(){if(n.value!==''){r.value=n.value;set(+r.value,true)}});n.addEventListener('change',function(){n.value=r.value});
      wrap.append(el('div',{class:'eb-num'},[r,n]));
    }else if(type==='color'){
      var c=el('input',{type:'color','aria-label':'Pick: '+f[0]}),t=el('input',{class:'form-control',id:id,maxlength:7,placeholder:'Automatic'});c.value=v||'#ffffff';t.value=v;
      c.addEventListener('input',function(){t.value=c.value;set(c.value,true)});t.addEventListener('input',function(){var x=t.value.trim();if(x===''||/^#[0-9a-f]{6}$/i.test(x)){if(x)c.value=x;set(x,true)}});
      wrap.append(el('div',{class:'eb-col'},[c,t]));
    }else if(type==='pick'){
      var opts=Object.keys(f[3]);
      if(opts.length<=3){inp=el('div',{class:'eb-seg',role:'group','aria-label':f[0]});opts.forEach(function(o){inp.append(el('button',{type:'button',class:o===v?'on':'','aria-pressed':String(o===v),text:f[3][o],onclick:function(e){$$('button',inp).forEach(function(b){b.classList.toggle('on',b===e.currentTarget);b.setAttribute('aria-pressed',b===e.currentTarget)});set(o)}}))});$('label',wrap).removeAttribute('for')}
      else{inp=el('select',{class:'form-control',id:id});opts.forEach(function(o){inp.append(el('option',{value:o,text:f[3][o]}))});inp.value=v;inp.addEventListener('change',function(){set(inp.value)})}
      wrap.append(inp);
    }else{
      inp=el('input',{class:'form-control',id:id,type:type==='url'||type==='image'?'url':'text',maxlength:type==='line'?300:900,placeholder:type==='line'?'':'https://'});inp.value=v;
      inp.addEventListener('input',function(){set(inp.value.trim()===''?'':inp.value,true)});wrap.append(inp);
      if(type==='line'&&key!=='alt')wrap.append(fields(inp));
      if(type==='image'){
        var up=el('input',{type:'file',accept:'image/png,image/jpeg,image/gif',hidden:true}),b=el('button',{type:'button',class:'btn btn-ghost btn-sm',text:'Upload',onclick:function(){up.click()}}),use=function(u){inp.value=u;set(u)};
        up.addEventListener('change',function(){if(!up.files[0])return;b.disabled=true;b.textContent='Uploading…';send(cfg.picture,{image:up.files[0]}).then(function(d){fault('');use(d.url)}).catch(function(e){fault(e.message)}).then(function(){b.disabled=false;b.textContent='Upload';up.value=''})});
        wrap.append(el('div',{class:'eb-img'},[b,up,cfg.library&&el('button',{type:'button',class:'btn btn-ghost btn-sm',text:'Library',onclick:function(){var g=$('#eb-pics');g.onpick=use;g.showModal()}}),el('button',{type:'button',class:'btn btn-ghost btn-sm',text:'Remove',onclick:function(){use('')}})]));
      }
    }
    return wrap;
  }
  function fields(inp){
    var s=el('select',{class:'form-control','aria-label':'Insert a field',style:'margin-top:8px'},[el('option',{value:'',text:'Insert a field…'})]);
    Object.keys(cfg.fields).forEach(function(k){s.append(el('option',{value:k==='first_name'?'{{first_name|there}}':'{{'+k+'}}',text:cfg.fields[k]}))});
    s.addEventListener('change',function(){if(!s.value)return;var a=inp.selectionStart||inp.value.length;inp.setRangeText(s.value,a,inp.selectionEnd||a,'end');inp.dispatchEvent(new Event('input'));s.value='';inp.focus()});return s;
  }
  function ops(list){return el('div',{class:'eb-ops'},list.map(function(o){return el('button',{type:'button',class:'icon-btn',title:o[1],'aria-label':o[1],onclick:o[2],disabled:o[3]},[o[0]==='up'||o[0]==='down'?el('span',{text:o[0]==='up'?'↑':'↓',style:'font-size:18px;line-height:1'}):A.icon(o[0])])}))}
  function panel(){
    var p=$('#eb-set');if(!p)return;p.textContent='';
    var w=picked&&picked.b&&where(picked.b),si=picked&&picked.s?sectionAt(picked.s):-1;
    if(w){
      var col=design.sections[w.s].columns[w.c],b=col[w.b],type=cfg.blocks[b.type],n=design.sections.length;
      p.append(el('h2',{text:type[0]}),ops([
        ['up','Move up',function(){step(-1)},w.b===0&&w.s===0],['down','Move down',function(){step(1)},w.b===col.length-1&&w.s===n-1],
        ['copy','Copy',function(){var c=JSON.parse(JSON.stringify(b));c.id=uid();col.splice(w.b+1,0,c);changed();pick({b:c.id},false)}],['trash','Delete',function(){remove()}]]));
      Object.keys(type[2]).forEach(function(k){
        p.append(field(k,type[2][k],b));
        if(k==='url'&&/^(button|banner)$/.test(b.type))p.append(el('p',{class:'form-hint',style:'margin:-6px 0 14px',text:'Without a web address the button is not in the sent email.'}));
      });
      p.append(el('button',{type:'button',class:'btn btn-ghost btn-sm',text:'Settings of this section',onclick:function(){pick({s:design.sections[w.s].id},false)}}));
    }else if(si>-1){
      var s=design.sections[si],lay=el('select',{class:'form-control',id:'eb-lay'});
      Object.keys(cfg.layouts).forEach(function(k){lay.append(el('option',{value:k,text:{'1':'1 column','1-1':'2 equal columns','1-2':'Narrow and wide','2-1':'Wide and narrow','1-1-1':'3 columns'}[k]}))});lay.value=s.layout;
      lay.addEventListener('change',function(){var want=cfg.layouts[lay.value];while(s.columns.length>want){var x=s.columns.pop();Array.prototype.push.apply(s.columns[s.columns.length-1],x)}while(s.columns.length<want)s.columns.push([]);s.layout=lay.value;changed()});
      var move=function(d){var x=design.sections.splice(si,1)[0];design.sections.splice(si+d,0,x);changed();pick({s:x.id},false)};
      p.append(el('h2',{text:'Section'}),ops([['up','Move up',function(){move(-1)},si===0],['down','Move down',function(){move(1)},si===design.sections.length-1],
        ['copy','Copy',function(){var c=JSON.parse(JSON.stringify(s));c.id=uid();c.columns.forEach(function(k){k.forEach(function(b){b.id=uid()})});design.sections.splice(si+1,0,c);changed();pick({s:c.id},false)}],['trash','Delete',function(){remove()}]]),
        el('div',{class:'form-group'},[el('label',{class:'form-label',for:'eb-lay',text:'Columns'}),lay]));
      Object.keys(cfg.section).forEach(function(k){p.append(field(k,cfg.section[k],s))});
      p.append(el('button',{type:'button',class:'btn btn-ghost btn-sm',text:'Settings of the whole email',onclick:function(){pick(null,false)}}));
    }else{
      p.append(el('h2',{text:'Whole email'}),el('p',{text:'Choose a block or section in the email to change it.',style:'margin-bottom:16px'}));
      Object.keys(cfg.style).forEach(function(k){p.append(field(k,cfg.style[k],design.style))});
    }
  }
  /* One place up or down, also into the next section */
  function step(d){
    var w=where(picked.b),col=design.sections[w.s].columns[w.c],b=col.splice(w.b,1)[0],to=w.b+d;
    if(to>=0&&to<=col.length)col.splice(to,0,b);
    else{var s=design.sections[w.s+d];if(!s)col.splice(w.b,0,b);else if(d<0)s.columns[s.columns.length-1].push(b);else s.columns[0].unshift(b)}
    changed();panel();
  }
  function remove(){
    if(!picked)return;
    if(picked.b){var w=where(picked.b);if(w)design.sections[w.s].columns[w.c].splice(w.b,1)}
    else{var i=sectionAt(picked.s);if(i>-1){if(design.sections[i].columns.some(function(c){return c.length})&&!confirm('Delete this section with everything in it?'))return;design.sections.splice(i,1)}}
    changed();pick(null,false);
  }
  function keys(e){
    var typing=/^(INPUT|TEXTAREA|SELECT)$/.test(e.target.tagName);
    if((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='s'){e.preventDefault();form.requestSubmit()}
    if(!blocks||typing)return;
    if((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='z'){e.preventDefault();e.shiftKey?go(next,past):go(past,next)}
    if((e.key==='Delete'||e.key==='Backspace')&&picked&&(e.target.ownerDocument!==document||e.target===document.body)){e.preventDefault();remove()}
  }
  document.addEventListener('keydown',keys);
  function tab(t){$('#eb').dataset.show=t;$$('.eb-tabs [data-tab]').forEach(function(x){x.setAttribute('aria-selected',x.dataset.tab===t)});if(t==='page')size()}

  if(blocks){
    $$('[data-new],[data-row]').forEach(function(b){
      b.addEventListener('click',function(){add(b.dataset.new,b.dataset.row)});
      b.addEventListener('dragstart',function(e){drag=b.dataset.new?{type:b.dataset.new}:{row:b.dataset.row};e.dataTransfer.setData('text/plain',' ');e.dataTransfer.effectAllowed='copyMove'});
      b.addEventListener('dragend',function(){drag=null;clear(frame.contentDocument)});
    });
    $('#eb-undo').addEventListener('click',function(){go(past,next)});$('#eb-redo').addEventListener('click',function(){go(next,past)});
    $$('.eb-tabs [data-tab]').forEach(function(t){t.addEventListener('click',function(){tab(t.dataset.tab)})});
    $('#eb-code').addEventListener('click',function(){var d=content();d.preheader=form.preheader.value;d.raw=1;send(cfg.draw,d).then(function(x){$('#eb-out').value=x.html;$('#eb-code-dlg').showModal()}).catch(function(e){fault(e.message)})});
    $('#eb-fork').addEventListener('click',function(){send(cfg.store,{mode:'html',name:((form.elements['name'].value||'Template').slice(0,140)+' (HTML)'),category:form.category.value,subject:form.subject.value,preheader:form.preheader.value,html:$('#eb-out').value}).then(function(d){if(!dirty||confirm('Leave this page? Your unsaved changes to the block template are lost.')){dirty=false;location.href=d.url}else $('#eb-code-dlg').close()}).catch(function(e){$('#eb-code-dlg').close();fault(e.message)})});
    $('#eb-pics').addEventListener('click',function(e){var b=e.target.closest('[data-src]');if(b){this.onpick(b.dataset.src);this.close()}});
    addEventListener('resize',size);panel();
  }else src.addEventListener('input',function(){touch();draw()});
  $('#eb-view').addEventListener('change',function(e){
    view=e.target.value;var ed=view==='edit',out=blocks?look:frame;if(blocks){frame.hidden=!ed;look.hidden=ed}
    out.style.width=ed?'':view;out.style.height=ed||blocks?'':'720px';if(blocks&&innerWidth<=980)tab('page');now();
  });
  form.addEventListener('input',function(){touch()});

  /* ── Test and save ── */
  $$('dialog [data-close]').forEach(function(b){b.addEventListener('click',function(){b.closest('dialog').close()})});
  $('#eb-test').addEventListener('click',function(){$('#eb-said').textContent='';$('#eb-test-dlg').showModal()});
  $('#eb-test-dlg form').addEventListener('submit',function(e){e.preventDefault();$('#eb-go').click()});
  $('#eb-go').addEventListener('click',function(){
    var b=this,said=$('#eb-said'),d=content();if(!$('#eb-to').reportValidity())return;d.to=$('#eb-to').value;d.subject=form.subject.value;d.preheader=form.preheader.value;b.disabled=true;said.className='fin-note';said.textContent='Sending…';
    send(cfg.test,d).then(function(x){said.textContent=x.message}).catch(function(x){said.className='fin-note bad';said.textContent=x.message}).then(function(){b.disabled=false});
  });
  form.addEventListener('submit',function(e){
    e.preventDefault();e.stopPropagation();fault('');var b=$('#eb-save'),d=content(),sent=JSON.stringify(d);
    ['category','subject','preheader'].forEach(function(k){d[k]=form[k].value});d.name=form.elements['name'].value;d.mode=form.dataset.mode;d.version=form.dataset.version;if(form.dataset.saved==='1')d._method='PUT';b.disabled=true;
    send(form.action,d).then(function(x){
      form.action=x.action;form.dataset.saved='1';form.dataset.version=x.version;history.replaceState(null,'',x.url);$('#eb-h1').textContent=d.name;
      dirty=JSON.stringify(content())!==sent;state.textContent=dirty?'Unsaved changes':'Saved at '+new Date().toLocaleTimeString([], {hour:'2-digit',minute:'2-digit'});
    }).catch(function(x){fault(x.message)}).then(function(){b.disabled=false});
  });
  form.addEventListener('invalid',function(){$('details',form).open=true},true);
  addEventListener('beforeunload',function(e){if(dirty){e.preventDefault();e.returnValue=''}});
  now();
})();
