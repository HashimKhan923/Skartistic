(function(){
  'use strict';
  var A=SKAdmin,el=A.el,$=A.$;

  /* A running backup: look again until it is finished */
  var wait=$('[data-reload]');
  if(wait)setTimeout(function again(){if(document.hidden||document.querySelector('details[open]'))return setTimeout(again,2000);location.reload()},wait.dataset.reload*1000);

  var box=$('#live');if(!box)return;
  var data=JSON.parse($('#live-data').textContent),who=$('#live-who'),busy=0,WORDS={online:'Online',away:'Away',offline:'Offline'},TONE={online:'badge-ok',away:'badge-warn',offline:'badge-yellow'};
  function time(iso){var d=new Date(iso),t=new Date();return(d.toDateString()===t.toDateString()?'':d.toLocaleDateString('en-GB',{day:'numeric',month:'short'})+', ')+d.toLocaleTimeString('en-GB',{hour:'2-digit',minute:'2-digit'})}
  function span(iso){var m=Math.max(0,Math.floor((Date.now()-new Date(iso))/6e4)),d=Math.floor(m/1440),h=Math.floor(m%1440/60);return d?d+' d '+h+' h':h?h+' h '+m%60+' min':m<1?'under a minute':m+' min'}
  function person(p){
    var lines=[];
    if(p.state==='offline')lines.push(el('small',{text:p.last?'Last active '+time(p.last):'Has not signed in yet'}));
    else{
      lines.push(el('small',{text:'In '+p.section+(p.state==='away'?' · last active '+time(p.last):'')}));
      if(p.sessions.length===1)lines.push(el('small',{text:p.sessions[0].on+' · signed in '+time(p.since)+' · '+span(p.since)}));
      else p.sessions.forEach(function(s){lines.push(el('small',{text:s.on+' · '+WORDS[s.state].toLowerCase()+' in '+s.section+' · signed in '+time(s.since)+' · '+span(s.since)}))});
    }
    var name=el('b',{text:p.name});
    return el('div',{class:'live-row '+p.state},[el('span',{class:'user-avatar'},[p.avatar?el('img',{src:p.avatar,alt:''}):document.createTextNode(p.name.charAt(0).toUpperCase())]),el('span',{class:'grow'},[box.dataset.people?el('a',{href:box.dataset.people+p.id},[name]):name,el('small',{text:p.role+(p.sessions.length>1?' · '+p.sessions.length+' sessions':'')})].concat(lines)),el('span',{class:'badge '+TONE[p.state],text:WORDS[p.state]})]);
  }
  function draw(){
    A.$$('[data-n]',box).forEach(function(n){n.textContent=n.dataset.n==='sessions'?data.sessions:data.counts[n.dataset.n]});
    $('#live-people').replaceChildren.apply($('#live-people'),data.people.map(person));
    var feed=$('#live-feed');feed.textContent='';
    if(!data.activity.length)feed.append(el('div',{class:'empty',text:'Nothing recorded yet.'}));
    data.activity.forEach(function(a){feed.append(el('div',{class:'list-row'},[el('span',{class:'grow'},[el('b',{text:a.what}),el('small',{text:[a.who,a.label].filter(Boolean).join(' · ')})]),el('small',{class:'muted',text:A.ago(a.at)})]))});
    $('#live-at').textContent='Updated '+new Date(data.at).toLocaleTimeString('en-GB',{hour:'2-digit',minute:'2-digit',second:'2-digit'});
  }
  function load(){
    var id=++busy;
    fetch(box.dataset.url+(who.value?'?person='+who.value:''),{headers:{Accept:'application/json'}}).then(function(r){if(!r.ok)throw 0;return r.json()}).then(function(d){if(id!==busy)return;data=d;$('#live-error').hidden=true;draw()}).catch(function(){if(id===busy)$('#live-error').hidden=false});
  }
  who.addEventListener('change',load);
  setInterval(function(){if(!document.hidden)load()},15000);
  document.addEventListener('visibilitychange',function(){if(!document.hidden)load()});
  addEventListener('online',load);
  draw();setTimeout(load,1500);
})();
