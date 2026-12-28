(function(){
  'use strict';
  var A=SKAdmin,$=A.$,$$=A.$$,el=A.el;
  function post(url,body){return fetch(url,{method:'POST',headers:{Accept:'application/json','X-CSRF-TOKEN':A.token()},body:body}).then(function(r){return r.json().catch(function(){return{}}).then(function(j){if(!r.ok)throw new Error(j.errors?Object.values(j.errors).map(function(x){return x[0]}).join(' '):r.status===419?'Your session ended. Sign in again in another tab.':j.message||'This did not work. Check your connection and try again.');return j})})}

  /* Bulk changes */
  var bulk=$('#em-bulk');
  if(bulk){
    var ticks=$$('.em-tick'),all=$('#em-all'),what=bulk.elements['do'],every=bulk.elements.everything;
    var fields=function(){$$('[data-for]',bulk).forEach(function(x){var on=x.dataset.for.split(' ').indexOf(what.value)>-1;x.hidden=!on;x.disabled=!on;x.required=on})};
    var count=function(){var n=ticks.filter(function(t){return t.checked}).length;bulk.hidden=!n;$('[data-n]',bulk).textContent=(every&&every.checked?'All':n)+' selected';if(all){all.checked=n===ticks.length;all.indeterminate=n>0&&n<ticks.length}};
    ticks.forEach(function(t){t.addEventListener('change',count)});if(every)every.addEventListener('change',count);
    if(all)all.addEventListener('change',function(){ticks.forEach(function(t){t.checked=all.checked});count()});
    what.addEventListener('change',fields);fields();count();
    bulk.addEventListener('submit',function(e){var n=every&&every.checked?'everyone who matches':$('[data-n]',bulk).textContent.replace(' selected','')+' contacts';if((what.value==='delete'||every&&every.checked)&&!confirm(what.selectedOptions[0].text+': '+n+'. Continue?'))e.preventDefault()});
  }

  /* The consent field is needed only for a subscription */
  var consent=$('#em-consent');
  if(consent){
    var agreed=$('#em-agreed'),radios=$$('[name=status]'),show=function(){var on=agreed?agreed.checked:radios.some(function(r){return r.checked&&r.value==='subscribed'});consent.hidden=!on;$('input',consent).required=on};
    (agreed?[agreed]:radios).forEach(function(x){x.addEventListener('change',show)});show();
  }
  var map=$('#em-map');if(map)map.addEventListener('change',function(){map.submit()});

  /* Who gets a campaign */
  var camp=$('#em-camp');
  if(camp){
    var box=$('#em-count'),timer,ask=0,tpl=$('#template_id'),sub=$('#subject'),pre=$('#preheader');
    var paint=function(c){
      box.textContent='';box.append(el('b',{text:c.go.toLocaleString()}),el('p',{text:(c.go===1?'person gets':'people get')+' this email'}));
      var left=[[c.none,'never agreed'],[c.unsubscribed,'unsubscribed'],[c.blocked,'blocked or not working']].filter(function(x){return x[0]>0});
      if(left.length)box.append(el('p',{text:'Left out: '+left.map(function(x){return x[0].toLocaleString()+' '+x[1]}).join(', ')+'.'}));
      if(c.unknown.length)box.append(el('p',{class:'bad',text:'Not in your contacts: '+c.unknown.slice(0,5).join(', ')+(c.unknown.length>5?' and '+(c.unknown.length-5)+' more':'')}));
    };
    paint(JSON.parse(box.dataset.now));
    camp.addEventListener('change',function(e){
      var all=camp.elements.who.value==='all';$('#em-pick').hidden=all;
      if(e.target===tpl){var o=tpl.selectedOptions[0];if(!sub.value||sub.dataset.own!=='1')sub.value=o.dataset.subject||'';if(!pre.value||pre.dataset.own!=='1')pre.value=o.dataset.pre||''}
    });
    [sub,pre].forEach(function(x){if(x.value)x.dataset.own='1';x.addEventListener('input',function(){x.dataset.own='1'})});
    camp.addEventListener('input',function(){
      clearTimeout(timer);timer=setTimeout(function(){
        var fd=new FormData(camp),id=++ask;fd.delete('_method');
        post(camp.dataset.count,fd).then(function(c){if(id===ask)paint(c)}).catch(function(e){if(id===ask){box.textContent='';box.append(el('p',{class:'bad',text:e.message}))}});
      },350);
    });
  }

  /* Start now or later */
  var launch=$('#em-launch');
  if(launch)launch.addEventListener('change',function(){var later=launch.elements.when.value==='later';$('#em-at').hidden=!later;launch.elements.at.required=later});
  $$('[data-em-size]').forEach(function(p){p.addEventListener('change',function(e){$('iframe',p.closest('.card')).style.width=e.target.value})});

  /* A running campaign: numbers stay fresh, and the queue moves on */
  var run=$('#em-run');
  if(run&&run.dataset.live){
    var busy=false,tick=function(){
      if(busy||document.hidden)return;busy=true;
      fetch(run.dataset.url,{headers:{Accept:'application/json'}}).then(function(r){if(!r.ok)throw 0;return r.json()}).then(function(d){
        Object.keys(d.numbers).forEach(function(k){var n=$('[data-n="'+k+'"]');if(n)n.textContent=d.numbers[k].toLocaleString()});
        var t=$('#em-trouble');t.hidden=!d.trouble;if(d.trouble)$('small',t).textContent=d.trouble;
        if(d.status!==run.dataset.status)location.reload();
      }).catch(function(){}).then(function(){busy=false});
    };
    setTimeout(tick,1500);setInterval(tick,8000);
  }

  /* Format buttons */
  var body=$('#body');
  if(body)$$('.kb-tools button').forEach(function(b){b.addEventListener('click',function(){A.mark(body,b.dataset.a,b.dataset.b)})});

  /* Writing to a client */
  var write=$('#em-write');
  if(write){
    var paper=$('#em-paper'),say=$('#em-say'),t2,n2=0,drawn='',sending=false,draw=function(){
      if(!write.elements.document&&write.elements.client&&!write.elements.client.value){say.textContent='Choose a client to see the preview.';return}
      var fd=new FormData(write),id=++n2,now;fd.delete('files[]');now=new URLSearchParams(fd).toString();if(sending||now===drawn)return;drawn=now;
      post(write.dataset.preview,fd).then(function(d){if(id===n2){paper.srcdoc=d.html;say.textContent='Subject: '+d.subject}}).catch(function(e){drawn='';if(id===n2)say.textContent=e.message});
    };
    write.addEventListener('input',function(){clearTimeout(t2);t2=setTimeout(draw,600)});write.addEventListener('change',function(e){if(e.target.type!=='file'){clearTimeout(t2);t2=setTimeout(draw,300)}});
    $('#em-refresh').addEventListener('click',draw);draw();
    // A preview that runs at the same time would use up the message of the next page
    write.addEventListener('submit',function(){sending=true;clearTimeout(t2);var b=$('.btn-primary',write);setTimeout(function(){b.disabled=true},0)});
    addEventListener('pageshow',function(e){sending=false;if(e.persisted)$('.btn-primary',write).disabled=false});
  }

  /* Known providers fill in their servers */
  var mb=$('#em-mailbox');
  if(mb){
    var list=JSON.parse(mb.dataset.providers),pick=mb.elements.provider,hint=function(){$('[data-hint=google]',mb).hidden=pick.value!=='google'};
    pick.addEventListener('change',function(){var p=list[pick.value];mb.host.value=p[1];mb.port.value=p[2];mb.imap_host.value=p[3];mb.imap_port.value=p[4];$('details',mb).open=pick.value==='other';hint()});hint();
  }
})();
