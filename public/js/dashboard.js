(function(){
  'use strict';
  var A=SKAdmin,el=A.el,$=A.$,$$=A.$$,box=$('#dash'),data=JSON.parse($('#dash-data').textContent),range='30d',custom={},currency=null,busy=0;
  var num=function(n){return Number(n).toLocaleString()},NS='http://www.w3.org/2000/svg';
  function money(n,c){try{return new Intl.NumberFormat(undefined,{style:'currency',currency:c,maximumFractionDigits:n%1?2:0}).format(n)}catch(e){return c+' '+num(n)}}
  function svg(tag,at){var n=document.createElementNS(NS,tag);for(var k in at)n.setAttribute(k,at[k]);return n}
  function fill(id,nodes,empty){var h=$('#'+id);if(!h)return;h.textContent='';if(!nodes.length)h.append(typeof empty==='string'?el('div',{class:'empty',text:empty}):empty);else h.append.apply(h,nodes)}

  /* ── Greeting and clock, from the visitor's own time ── */
  function clock(){
    var d=new Date(),h=d.getHours();
    $('#hello-word').textContent=h<5?'Good night':h<12?'Good morning':h<17?'Good afternoon':h<21?'Good evening':'Good night';
    $('#hello-date').textContent=d.toLocaleDateString('en-GB',{weekday:'long',day:'numeric',month:'long',year:'numeric'});
    $('#hello-clock').textContent=d.toLocaleTimeString('en-US',{hour:'2-digit',minute:'2-digit',second:'2-digit'});
  }
  clock();setInterval(clock,1000);

  /* ── Charts ── */
  function nice(max){if(max<=5)return 5;var p=Math.pow(10,Math.floor(Math.log10(max))),m=max/p;return(m<=1?1:m<=2?2:m<=5?5:10)*p}
  function short(n){return n>=1e6?+(n/1e6).toFixed(1)+'M':n>=1e4?Math.round(n/1e3)+'K':n>=1e3?+(n/1e3).toFixed(1)+'K':''+n}
  function chart(host,points,kind,label,fmt){
    host.textContent='';
    var W=Math.max(260,host.clientWidth),H=host.clientHeight,L=42,R=10,T=14,B=26,iw=W-L-R,ih=H-T-B,top=nice(Math.max.apply(null,points.map(function(p){return p.value}))),n=points.length;
    var s=svg('svg',{viewBox:'0 0 '+W+' '+H,role:'img','aria-label':label+': '+points.map(function(p){return(p.full||p.label)+' '+fmt(p.value)}).slice(-14).join(', ')});
    var y=function(v){return T+ih-v/top*ih},step=kind==='bar'?iw/n:iw/Math.max(1,n-1),x=function(i){return kind==='bar'?L+step*(i+.5):n===1?L+iw/2:L+step*i};
    for(var g=0;g<=4;g++){
      var v=top/4*g,gy=y(v);s.append(svg('line',{x1:L,x2:W-R,y1:gy,y2:gy,class:'grid'}));
      if(g%2===0||H>200){if(v%1===0){var t=svg('text',{x:L-8,y:gy+4,'text-anchor':'end'});t.textContent=short(v);s.append(t)}}
    }
    var every=Math.max(1,Math.ceil(n/Math.floor(iw/62)));
    points.forEach(function(p,i){if((n-1-i)%every)return;var t=svg('text',{x:x(i),y:H-6,'text-anchor':kind==='line'&&i===n-1&&n>1?'end':kind==='line'&&i===0?'start':'middle'});t.textContent=p.label;s.append(t)});
    var bars=[];
    if(kind==='line'){
      var d=points.map(function(p,i){return(i?'L':'M')+x(i).toFixed(1)+' '+y(p.value).toFixed(1)}).join(' ');
      var gr=svg('linearGradient',{id:'va',x1:0,x2:0,y1:0,y2:1});gr.append(svg('stop',{offset:'0','stop-color':'#6756e8','stop-opacity':.28}),svg('stop',{offset:'1','stop-color':'#6756e8','stop-opacity':0}));
      var df=svg('defs',{});df.append(gr);
      s.append(df,svg('path',{d:d+' L'+x(n-1)+' '+(T+ih)+' L'+x(0)+' '+(T+ih)+' Z',fill:'url(#va)'}),svg('path',{d:d,class:'line'}));
    }else points.forEach(function(p,i){
      var w=Math.min(26,step*.62),h=p.value?Math.max(3,ih-(y(p.value)-T)):0,yy=T+ih-h,r=Math.min(4,h);
      var b=svg('path',{class:'bar',d:h?'M'+(x(i)-w/2)+' '+(T+ih)+'v'+(-(h-r))+'q0 '+(-r)+' '+r+' '+(-r)+'h'+(w-2*r)+'q'+r+' 0 '+r+' '+r+'v'+(h-r)+'z':''});bars.push(b);s.append(b);
    });
    var cross=svg('line',{y1:T,y2:T+ih,class:'cross',visibility:'hidden'}),dot=svg('circle',{r:5,class:'dot',visibility:'hidden'}),tip=el('div',{class:'tip-box',hidden:true});
    if(kind==='line')s.append(cross,dot);
    host.append(s,tip);
    function show(i){
      i=Math.max(0,Math.min(n-1,i));var p=points[i],px=x(i),py=y(p.value);
      if(kind==='line'){cross.setAttribute('x1',px);cross.setAttribute('x2',px);dot.setAttribute('cx',px);dot.setAttribute('cy',py);cross.setAttribute('visibility','visible');dot.setAttribute('visibility','visible')}
      else{s.classList.add('dim');bars.forEach(function(b,k){b.classList.toggle('on',k===i)})}
      tip.textContent='';tip.append(el('b',{text:fmt(p.value)}),p.full||p.label);tip.hidden=false;
      var half=tip.offsetWidth/2;tip.style.left=Math.max(half,Math.min(W-half,px))+'px';tip.style.top=Math.max(48,py-12)+'px';
    }
    function hide(){tip.hidden=true;s.classList.remove('dim');cross.setAttribute('visibility','hidden');dot.setAttribute('visibility','hidden')}
    s.addEventListener('pointermove',function(e){var r=s.getBoundingClientRect(),px=(e.clientX-r.left)*W/r.width-L;show(kind==='bar'?Math.floor(px/step):Math.round(px/step))});
    s.addEventListener('pointerdown',function(e){var r=s.getBoundingClientRect(),px=(e.clientX-r.left)*W/r.width-L;show(kind==='bar'?Math.floor(px/step):Math.round(px/step))});
    s.addEventListener('pointerleave',hide);
  }

  /* ── Widgets ── */
  function change(now,before){
    if(!before)return el('em',{text:now?'No earlier data':'\u00a0'});
    var p=Math.round((now-before)/before*100);
    return el('em',{class:p>0?'up':p<0?'down':'',text:(p>0?'▲ ':p<0?'▼ ':'')+Math.abs(p)+'% vs previous'});
  }
  function when(date){
    var d=new Date(date+'T00:00'),t=new Date();t.setHours(0,0,0,0);var n=Math.round((d-t)/864e5);
    return n<0?['late',n===-1?'Yesterday':-n+' days late']:n===0?['soon','Today']:n===1?['soon','Tomorrow']:['',d.toLocaleDateString(undefined,{day:'numeric',month:'short'})];
  }
  function drawMoney(){
    var host=$('#money'),cur=$('#currency');if(!host||!data.money)return;host.textContent='';cur.textContent='';
    if(!data.money.length){host.append(el('div',{class:'empty'},[el('b',{text:'No invoices yet'}),'Paid and outstanding amounts appear here once you create an invoice.']));return}
    var m=data.money.filter(function(x){return x.currency===currency})[0]||data.money[0];currency=m.currency;
    if(data.money.length>1)data.money.forEach(function(x){cur.append(el('button',{type:'button',text:x.currency,'aria-pressed':String(x.currency===currency),onclick:function(){currency=x.currency;drawMoney()}}))});
    var row=el('div',{class:'money-row'});
    [['Received on invoices',m.revenue],['Received in this period',m.paid],['Outstanding',m.outstanding],['Overdue',m.overdue]].forEach(function(r){row.append(el('div',{},[el('span',{text:r[0]}),el('b',{text:money(r[1],m.currency)})]))});
    var c=el('div',{class:'chart'});host.append(row,c);chart(c,m.months,'bar','Received per month in '+m.currency,function(v){return money(v,m.currency)});
  }
  var ICONS={contact:'mail',auditlead:'search',client:'users',project:'folder',task:'check-square',invoice:'receipt',quotation:'calculator',proposal:'file-text',letterhead:'mail',internship:'graduation-cap','maintenance contract':'server',renewal:'refresh','outsourced work':'handshake',vendor:'handshake',expense:'wallet',payment:'dollar',bug:'bug',release:'rocket',knowledge:'book'};
  var NAMES={contact:'Message',auditlead:'Audit request',internship:'Internship letter',letterhead:'Letter'};
  function draw(){
    $$('[data-stat]').forEach(function(n){var v=num(data.stats[n.dataset.stat]);if(n.textContent!==v)n.textContent=v});
    /* Parts this person may not see arrive as null and have no panel */
    var a=data.analytics;if(a)drawVisits(a);
    drawMoney();drawLists();
    $('#updated').textContent='Updated '+new Date(data.at).toLocaleTimeString('en-US',{hour:'2-digit',minute:'2-digit'});
  }
  function drawVisits(a){
    var n=a.now,b=a.before,rate=function(x){return x.visitors?x.enquiries/x.visitors*100:0};
    fill('metrics',[['Page views',num(n.views),change(n.views,b.views)],['Visitors',num(n.visitors),change(n.visitors,b.visitors)],['Enquiries',num(n.enquiries),change(n.enquiries,b.enquiries)],['Enquiry rate',rate(n).toFixed(1)+'%',el('em',{text:'of visitors'})]].map(function(m){return el('div',{class:'metric'},[el('span',{text:m[0]}),el('b',{text:m[1]}),m[2]])}),'');
    chart($('#views-chart'),a.series,'line','Page views',function(v){return num(v)+(v===1?' view':' views')});
    var max=a.top.length?a.top[0].n:1;
    fill('top',a.top.map(function(t){return el('div',{class:'hbar'},[el('span',{text:t.label==='/'?'Homepage':t.label,title:t.label}),el('i',{style:'--w:'+(t.n/max*100)+'%'}),el('b',{text:num(t.n)})])}),'No visits in this period.');
  }
  function drawLists(){
    fill('activity',(data.activity||[]).map(function(x){
      var name=NAMES[x.subject]||x.subject.charAt(0).toUpperCase()+x.subject.slice(1);
      return el(x.url?'a':'div',{class:'note',href:x.url},[el('span',{class:'note-ico'},[A.icon(ICONS[x.subject]||'activity')]),el('span',{},[el('b',{text:x.title}),el('small',{text:name+' '+x.action})]),el('time',{text:A.ago(x.at)})]);
    }),'New invoices, clients, tasks and enquiries will show up here.');
    fill('projects',(data.projects||[]).map(function(p){
      return el('a',{class:'line-item',href:p.url},[el('span',{},[el('b',{text:p.name}),el('small',{text:[p.client,p.label].filter(Boolean).join(' · ')})]),p.progress===null?el('span',{class:'progress',style:'flex:0 0 auto',text:'No tasks'}):el('span',{class:'progress',style:'flex:0 0 84px'},[p.progress+'%',el('i',{style:'--w:'+p.progress+'%'})])]);
    }),el('div',{class:'empty'},['No projects yet.',$('#dash-error').dataset.new==='1'&&el('br'),$('#dash-error').dataset.new==='1'&&el('a',{class:'btn btn-primary btn-sm',href:'/admin/work/projects/create',text:'Create project'})]));
    fill('deadlines',data.deadlines.map(function(d){
      var w=when(d.date),row=el('div',{class:'line-item'});
      if(d.id)row.append(el('button',{type:'button',class:'tick','aria-label':'Mark "'+d.title+'" done',onclick:function(e){done(d,e.currentTarget)}},[A.icon('check')]));
      else row.append(el('i',{class:'kind'},[A.icon(d.icon||'folder')]));
      row.append(el('span',{},[el('a',{href:d.url},[el('b',{text:d.title})]),el('small',{text:d.sub||d.kind})]),el('em',{class:'when '+w[0],style:'font-style:normal',text:w[1]}));
      return row;
    }),'Nothing due. Tasks, projects, renewals, outsourced work, bugs and releases with a date appear here.');
    fill('checks',(data.system||[]).map(function(c){return el('li',{class:c.ok===false?'no':''},[A.icon(c.ok?'check':c.ok===null?'clock':'alert'),c.label,el('span',{text:c.note})])}),'');
    fill('ops',(data.ops||[]).map(function(o){return el('a',{href:o.url},[o.label,el('b',{class:o.bad?'bad':'',text:typeof o.n==='number'?num(o.n):o.n})])}),'');
    fill('content-list',(data.content||[]).map(function(c){return el('a',{href:c.url},[c.label,el('b',{text:num(c.n)})])}),'');
  }
  function done(d,b){
    b.disabled=true;
    fetch('/admin/work/tasks/'+d.id+'/status',{method:'PATCH',headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':A.token()},body:JSON.stringify({status:'done'})})
      .then(function(r){if(!r.ok)throw 0;return load()}).catch(function(){b.disabled=false;$('#dash-error').hidden=false});
  }

  /* ── Live updates and filters ── */
  function load(){
    var id=++busy,q=new URLSearchParams(Object.assign({range:range},range==='custom'?custom:{}));
    return fetch(box.dataset.url+'?'+q,{headers:{Accept:'application/json'}}).then(function(r){if(!r.ok)throw 0;return r.json()}).then(function(d){if(id!==busy)return;data=d;$('#dash-error').hidden=true;$('#live-tag').textContent='Live';draw()})
      .catch(function(){if(id===busy){$('#dash-error').hidden=false;$('#live-tag').textContent='Offline'}}).then(function(){if(id===busy)box.classList.remove('loading')});
  }
  $('#range').addEventListener('click',function(e){
    var b=e.target.closest('button');if(!b)return;
    $$('#range button').forEach(function(x){x.setAttribute('aria-pressed',x===b)});
    $('#custom-range').hidden=b.dataset.range!=='custom';
    if(b.dataset.range==='custom')return;
    range=b.dataset.range;box.classList.add('loading');load();
  });
  $('#custom-range').addEventListener('submit',function(e){e.preventDefault();e.stopPropagation();custom={from:this.from.value,to:this.to.value};range='custom';box.classList.add('loading');load()});
  $('#dash-retry').addEventListener('click',load);
  setInterval(function(){if(!document.hidden)load()},45000);
  document.addEventListener('visibilitychange',function(){if(!document.hidden)load()});
  addEventListener('sk-notes',function(e){
    fill('notes',e.detail.slice(0,6).map(function(i){return el('a',{class:'note '+i.tone+(i.read?'':' new'),href:i.url,onclick:function(){A.seen(i)}},[el('span',{class:'note-ico'},[A.icon(i.icon)]),el('span',{},[el('b',{text:i.title}),i.sub&&el('small',{text:i.sub})]),el('time',{text:A.ago(i.at)})])}),'You are all caught up.');
  });

  /* The site is up when this browser gets an answer from it, and this is how long that took */
  function ping(){
    var t=performance.now(),b=$('#site-badge');if(!b)return;
    fetch('/robots.txt?ping='+Date.now(),{cache:'no-store'}).then(function(r){if(!r.ok)throw 0;b.className='badge badge-ok';b.textContent='Online';$('#site-ms').textContent='Responds in '+Math.round(performance.now()-t)+' ms'}).catch(function(){b.className='badge badge-red';b.textContent='Not responding';$('#site-ms').textContent=''});
  }
  ping();setInterval(function(){if(!document.hidden)ping()},60000);
  var rt;addEventListener('resize',function(){clearTimeout(rt);rt=setTimeout(draw,180)});
  draw();
})();
