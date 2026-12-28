/* Document maker: the form is the only source of data, and every change redraws the A4 pages.
   Totals follow the same steps as App\Models\Document::totals(). */
(function(){
  'use strict';
  var A=SKAdmin,el=A.el,$=A.$,$$=A.$$,cfg=JSON.parse($('#doc-config').textContent),form=$('#ed-form'),host=$('#pages'),state=$('#ed-state'),MM=96/25.4,PW=794,PH=1123,dirty=false;

  var all=$('.ed-all',form),fixed=all.disabled;
  function read(){
    var out={},fd;
    // Disabled fields are left out of FormData, but a view-only document still has to be drawn
    all.disabled=false;fd=new FormData(form);all.disabled=fixed;
    fd.forEach(function(v,name){
      var path=name.replace(/\]/g,'').split('['),o=out;
      path.forEach(function(k,i){if(i===path.length-1)o[k]=v;else o=o[k]=o[k]||{}});
    });
    out.data=out.data||{};
    // Row order comes from the page, not from the numbers in the names
    ['items','sections'].forEach(function(key){
      var rows=out.data[key]||{},order=[];
      $$('[name^="data['+key+']"]',form).forEach(function(i){var id=i.name.split('[')[2].replace(']','');if(order.indexOf(id)<0)order.push(id)});
      out.data[key]=order.map(function(id){return rows[id]});
    });
    return out;
  }
  var n=function(v){v=parseFloat(v);return isFinite(v)?v:0},r2=function(v){return Math.round((v+Number.EPSILON)*100)/100};
  function totals(d){
    var sub=d.items.reduce(function(s,i){return s+r2(n(i.qty)*n(i.price))},0),x=n(d.discount);
    var disc=r2((d.discount_type||'percent')==='percent'?sub*Math.min(Math.max(x,0),100)/100:Math.min(Math.max(x,0),sub)),tax=r2((sub-disc)*Math.max(n(d.tax),0)/100);
    return{sub:sub,disc:disc,tax:tax,total:r2(sub-disc+tax)};
  }
  var fmt=function(v){return v.toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2})};
  var date=function(v){return v?new Date(v+'T00:00').toLocaleDateString('en-GB',{day:'numeric',month:'long',year:'numeric'}):''};
  var lines=function(t){return String(t||'').replace(/\r/g,'').split('\n')};

  /* ── Pages ── */
  var page,body,pages;
  function newPage(){
    var d=cfg.design,m=d.margins,c=cfg.company;
    page=el('div',{class:'a4'});
    if(d.image)page.append(el('img',{class:'a4-bg',src:d.image,alt:''}));
    else page.append(el('div',{class:'a4-head'},[c.logo?el('img',{src:c.logo,alt:''}):el('b',{text:c.name}),el('div',{},[c.phone,c.email,c.site].filter(Boolean).map(function(t){return el('span',{text:t})}))]),el('div',{class:'a4-foot'},[el('span',{text:c.name}),c.address&&el('span',{text:c.address})]));
    body=el('div',{class:'a4-body'});
    body.style.cssText='left:'+m.left*MM+'px;top:'+m.top*MM+'px;width:'+(PW-(m.left+m.right)*MM)+'px';
    body.max=PH-(m.top+m.bottom)*MM;page.append(body);
    host.append(el('div',{class:'a4-wrap'},[page]));pages.push(page);table=null;
  }
  var full=function(){return body.offsetHeight>body.max+1};
  function place(node){
    body.append(node);table=null;
    if(!full())return;
    if(body.children.length>1){node.remove();newPage();body.append(node)}
    if(full())split(node);
  }
  // One block taller than a page: carry the words that do not fit to the next page
  function split(node){
    var p=node.matches('[data-flow]')?node:$('[data-flow]:last-child',node);if(!p)return;
    var words=p.textContent.split(/(\s+)/),lo=0,hi=words.length;
    while(lo<hi){var mid=(lo+hi+1)>>1;p.textContent=words.slice(0,mid).join('');if(full())hi=mid-1;else lo=mid}
    if(!lo){p.textContent=words.join('');return}
    p.textContent=words.slice(0,lo).join('');
    var rest=el(p.tagName,{class:p.className,'data-flow':true,text:words.slice(lo).join('').trim()});
    newPage();body.append(rest);if(full())split(rest);
  }
  var table=null;
  function row(tr){
    function open(){table=el('tbody');body.append(el('table',{class:'a4-items'},[el('thead',{},[el('tr',{},['Item','Qty','Price','Amount'].map(function(t){return el('th',{text:t})}))]),table]))}
    if(!table)open();table.append(tr);
    if(full()){
      var t=table.parentNode;tr.remove();if(!table.children.length)t.remove();
      if(body.children.length)newPage();open();table.append(tr);
    }
  }
  /* Text to blocks: blank line = new paragraph, "- " = bullet */
  function text(t,lead){
    var first=true;
    lines(t).forEach(function(l){
      var s=l.trim();if(!s){if(!first&&body.lastElementChild)body.lastElementChild.classList.add('gap');return}
      var b=/^[-•*]\s+/.test(s),p=el('p',{class:b?'li':'','data-flow':true,text:b?s.replace(/^[-•*]\s+/,''):s});
      place(first&&lead?el('div',{},[lead,p]):p);first=false;
    });
    if(first&&lead)place(lead);
    if(body.lastElementChild)body.lastElementChild.classList.add('gap');
  }
  function fillIn(t,v){
    var d=v.data,map={student:v.client_name,company:cfg.company.name,designation:d.designation,department:d.department,duration:d.duration,supervisor:d.supervisor,start:date(d.start),end:date(d.end),date:date(v.issue_date)};
    return String(t||'').replace(/\{\{\s*(\w+)\s*\}\}/g,function(m,k){return k in map?(map[k]||'['+k+']'):m});
  }
  var kv=function(k,v,c){return v?el('div',{class:c||''},[el('small',{text:k}),el('b',{text:v})]):null};

  function draw(){
    var v=read(),d=v.data;host.textContent='';pages=[];newPage();
    if(cfg.letter){
      place(el('div',{class:'a4-row'},[el('span',{text:date(v.issue_date)}),el('span',{text:'Ref: '+v.number})]));
      if(!cfg.student){
        var to=el('div',{class:'a4-to'},[el('b',{text:v.client_name||'Recipient name'})]);
        [d.client_company].concat(lines(d.client_address)).filter(Boolean).forEach(function(t){to.append(el('span',{text:t}))});place(to);
      }
      var subject=cfg.student?fillIn(d.subject,v):d.subject;
      if(subject)place(el('h3',{class:'a4-subject',text:subject}));
      text(cfg.student?fillIn(d.body,v):d.body);
      if(d.signer)place(el('div',{class:'a4-sign'},[el('i'),el('b',{text:d.signer}),d.signer_role&&el('span',{text:d.signer_role}),el('span',{text:cfg.company.name})]));
    }else{
      var paid=cfg.type==='invoice'&&v.status==='paid';
      place(el('div',{class:'a4-title'},[el('div',{},[cfg.design.show_heading&&el('h2',{text:cfg.heading}),v.title&&el('p',{text:v.title})]),paid&&el('span',{class:'a4-paid',text:'Paid'})]));
      var to2=el('div',{class:'a4-to'},[el('small',{text:cfg.type==='invoice'?'Billed to':'Prepared for'}),el('b',{text:v.client_name||'Client name'})]);
      [d.client_company,d.client_email,d.client_phone].concat(lines(d.client_address)).filter(Boolean).forEach(function(t){to2.append(el('span',{text:t}))});
      place(el('div',{class:'a4-info'},[to2,el('div',{class:'a4-meta'},[kv(cfg.label+' no.',v.number),kv('Date',date(v.issue_date)),cfg.due&&kv(cfg.due,date(v.due_date))])]));
      d.sections.forEach(function(s){if((s.heading||'').trim()||(s.body||'').trim())text(s.body,s.heading&&el('h3',{text:s.heading}))});
      var items=d.items.filter(function(i){return(i.name||'').trim()||(i.details||'').trim()||n(i.price)}),t=totals(d);
      items.forEach(function(i){row(el('tr',{},[el('td',{},[el('b',{text:i.name||'Item'}),(i.details||'').trim()&&el('span',{text:i.details})]),el('td',{text:String(n(i.qty))}),el('td',{text:fmt(n(i.price))}),el('td',{text:fmt(r2(n(i.qty)*n(i.price)))})]))});
      if(items.length)place(el('div',{class:'a4-totals'},[
        (t.disc||t.tax)&&el('div',{},[el('span',{text:'Subtotal'}),el('b',{text:fmt(t.sub)})]),
        t.disc&&el('div',{},[el('span',{text:'Discount'+((d.discount_type||'percent')==='percent'?' ('+n(d.discount)+'%)':'')}),el('b',{text:'- '+fmt(t.disc)})]),
        t.tax&&el('div',{},[el('span',{text:'Tax ('+n(d.tax)+'%)'}),el('b',{text:fmt(t.tax)})]),
        el('div',{class:'sum'},[el('span',{text:'Total'}),el('b',{text:v.currency+' '+fmt(t.total)})]),
        cfg.adjusted&&el('div',{},[el('span',{text:cfg.adjusted<0?'Credit':'Added by debit note'}),el('b',{text:(cfg.adjusted<0?'- ':'')+fmt(Math.abs(cfg.adjusted))})]),
        cfg.received&&el('div',{},[el('span',{text:'Received'}),el('b',{text:'- '+fmt(cfg.received)})]),
        (cfg.received||cfg.adjusted)&&el('div',{},[el('span',{text:'Balance due'}),el('b',{text:v.currency+' '+fmt(r2(t.total+cfg.adjusted-cfg.received))})])]));
      if((d.payment||'').trim())text(d.payment,el('h3',{text:'Payment details'}));
      if((d.notes||'').trim())text(d.notes,el('h3',{text:'Notes and terms'}));
      $('#ed-total').textContent=v.currency+' '+fmt(t.total);
    }
    if(pages.length>1)pages.forEach(function(p,i){p.append(el('div',{class:'a4-no',text:(i+1)+' / '+pages.length}))});
    fit();
  }
  function fit(){
    var w=host.clientWidth;if(!w)return;var s=Math.min(1,w/PW);
    $$('.a4-wrap',host).forEach(function(x){x.style.width=PW*s+'px';x.style.height=PH*s+'px';x.firstChild.style.transform='scale('+s+')'});
  }

  /* ── Export ── */
  var fonts;
  function shot(p){
    var opt={width:PW,height:PH,pixelRatio:3,backgroundColor:'#fff',style:{transform:'none'}};
    return document.fonts.ready.then(function(){return fonts||(fonts=htmlToImage.getFontEmbedCSS(p))}).then(function(css){
      opt.fontEmbedCSS=css;
      // Safari paints images only from the second pass
      return /^((?!chrome|android).)*safari/i.test(navigator.userAgent)?htmlToImage.toCanvas(p,opt).then(function(){return htmlToImage.toCanvas(p,opt)}):htmlToImage.toCanvas(p,opt);
    });
  }
  function give(url,name){var a=el('a',{href:url,download:name});document.body.append(a);a.click();a.remove()}
  function fileName(){var v=read();return(v.number+' '+(v.client_name||'')).trim().replace(/[^\w\-. ]+/g,'').replace(/\s+/g,'-')}
  function busy(b,on,label){b.disabled=on;if(on){b.dataset.t=b.innerHTML;b.textContent=label}else b.innerHTML=b.dataset.t}
  function logExport(kind){
    if(form.dataset.saved!=='1')return;
    fetch(form.action+'/exported',{method:'POST',keepalive:true,headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':A.token()},body:JSON.stringify({format:kind})}).catch(function(){});
  }
  /* The same PDF, handed to the email page instead of the download folder */
  var mail=$('#mail');
  if(mail)mail.addEventListener('click',function(){
    if(dirty)return error('Save your changes first, so that the email shows the same as the document.');
    var pdf=new jspdf.jsPDF({unit:'mm',format:'a4',compress:true}),chain=Promise.resolve();busy(mail,true,'Preparing…');error('');
    pages.forEach(function(p,i){chain=chain.then(function(){return shot(p)}).then(function(c){if(i)pdf.addPage();pdf.addImage(c.toDataURL('image/jpeg',.9),'JPEG',0,0,210,297)})});
    chain.then(function(){
      pdf.setProperties({title:read().number});var fd=new FormData();fd.append('pdf',pdf.output('blob'),'d.pdf');fd.append('name',fileName());fd.append('document',mail.dataset.id);
      return fetch(mail.dataset.url,{method:'POST',body:fd,headers:{Accept:'application/json','X-CSRF-TOKEN':A.token()}});
    }).then(function(r){return r.json().catch(function(){return{}}).then(function(j){if(!r.ok)throw new Error(j.message||'');location.href=j.url})}).catch(function(e){error(e.message||'The PDF could not be prepared. Reload the page and try again.');busy(mail,false)});
  });
  function exportAs(kind){
    var b=$('#'+kind),name=fileName(),chain=Promise.resolve(),pdf;
    busy(b,true,'Preparing…');
    if(kind==='pdf')pdf=new jspdf.jsPDF({unit:'mm',format:'a4',compress:true});
    pages.forEach(function(p,i){chain=chain.then(function(){return shot(p)}).then(function(c){
      if(pdf){if(i)pdf.addPage();pdf.addImage(c.toDataURL('image/jpeg',.95),'JPEG',0,0,210,297)}
      else return new Promise(function(done,fail){c.toBlob(function(blob){if(!blob)return fail();var u=URL.createObjectURL(blob);give(u,name+(pages.length>1?'-page-'+(i+1):'')+'.png');setTimeout(function(){URL.revokeObjectURL(u);done()},400)},'image/png')});
    })});
    return chain.then(function(){logExport(kind);if(pdf){pdf.setProperties({title:read().number});pdf.save(name+'.pdf')}}).catch(function(e){console.error(e);error('The file could not be created. Reload the page and try again.')}).then(function(){busy(b,false)});
  }
  if($('#pdf')){$('#pdf').addEventListener('click',function(){exportAs('pdf')});$('#png').addEventListener('click',function(){exportAs('png')})}

  /* ── Saving ── */
  function error(m){var b=$('#ed-error');b.textContent=m||'';b.hidden=!m;if(m)b.scrollIntoView({block:'center',behavior:'smooth'})}
  form.addEventListener('submit',function(e){
    e.preventDefault();e.stopPropagation();if(fixed)return;
    var fd=new FormData();fd.append('_token',form._token.value);if(form.dataset.saved==='1')fd.append('_method','PUT');
    var v=read(),b=$('#save');
    (function walk(o,p){Object.keys(o).forEach(function(k){if(!p&&k[0]==='_')return;var key=p?p+'['+k+']':k;if(o[k]&&typeof o[k]==='object')walk(o[k],key);else fd.append(key,o[k]==null?'':o[k])})})(v,'');
    busy(b,true,'Saving…');error('');
    fetch(form.action,{method:'POST',body:fd,headers:{Accept:'application/json'}}).then(function(r){return r.json().catch(function(){return{}}).then(function(j){
      if(!r.ok)throw new Error(r.status===422?Object.values(j.errors||{}).map(function(x){return x[0]}).join(' '):r.status===403?'You no longer have permission to save this.':r.status===419?'Your session ended. Open the login page in another tab, sign in, then save again.':'Could not save. Check your connection and try again.');
      form.action=j.action;form.dataset.saved='1';history.replaceState(null,'',j.url);dirty=false;state.textContent='Saved at '+new Date().toLocaleTimeString([], {hour:'2-digit',minute:'2-digit'});$('#ed-h1').textContent=v.number;
    })}).catch(function(x){error(x.message||'Could not save. Check your connection and try again.')}).then(function(){busy(b,false)});
  });
  addEventListener('beforeunload',function(e){if(dirty){e.preventDefault();e.returnValue=''}});
  document.addEventListener('keydown',function(e){if((e.ctrlKey||e.metaKey)&&e.key==='s'){e.preventDefault();form.requestSubmit()}});

  /* ── Form helpers ── */
  var client=$('#client');
  if(client)client.addEventListener('change',function(){
    var o=client.selectedOptions[0],c=o&&o.dataset.client?JSON.parse(o.dataset.client):null;if(!c)return;
    form.client_name.value=c.name||'';['company','email','phone','address'].forEach(function(k){form['data[client_'+k+']'].value=c[k]||''});
  });
  var project=$('#project');
  if(project)project.addEventListener('change',function(){
    var own=project.selectedOptions[0].dataset.owner;
    if(own&&client&&client.value!==own&&$('option[value="'+own+'"]',client)){client.value=own;client.dispatchEvent(new Event('change',{bubbles:true}))}
  });
  var tpl=$('#template');
  if(tpl)tpl.addEventListener('change',function(){
    var own=$('#body').value.trim(),stock=Object.values(cfg.templates).some(function(t){return t.body.replace(/\r/g,'').trim()===own.replace(/\r/g,'')});
    if(own&&!stock&&!confirm('Replace the letter text with the standard '+tpl.selectedOptions[0].text.toLowerCase()+'?'))return;
    $('#subject').value=cfg.templates[tpl.value].subject;$('#body').value=cfg.templates[tpl.value].body;
  });
  var timer;
  function changed(){dirty=true;state.textContent='Unsaved changes';clearTimeout(timer);timer=setTimeout(draw,90)}
  form.addEventListener('input',changed);form.addEventListener('change',changed);
  $$('[data-tab]').forEach(function(t){t.addEventListener('click',function(){$('#editor').dataset.view=t.dataset.tab;$$('[data-tab]').forEach(function(x){x.setAttribute('aria-selected',x===t)});fit()})});
  addEventListener('resize',fit);
  document.fonts.load('600 14px Inter').then(function(){draw();if(cfg.download==='pdf'||cfg.download==='png')setTimeout(function(){exportAs(cfg.download)},300)});
  window.SKDoc={pages:function(){return pages},shot:shot};
})();
