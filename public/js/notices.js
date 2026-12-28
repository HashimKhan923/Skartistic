/* Notification center: reading, and the switch for this phone or browser */
(function(){
  var A=window.SKAdmin,$=A.$,$$=A.$$;
  $$('[data-pick-go]').forEach(function(s){s.addEventListener('change',function(){s.form.submit()})});
  function send(url,data,method){var f=new FormData();Object.keys(data).forEach(function(k){f.append(k,data[k])});if(method)f.append('_method',method);return fetch(url,{method:'POST',keepalive:true,headers:{Accept:'application/json','X-CSRF-TOKEN':A.token()},body:f}).then(function(r){return r.json().catch(function(){return{}}).then(function(d){if(!r.ok)throw new Error(d.message||'That did not work. Please try again.');return d})})}
  $$('[data-seen]').forEach(function(a){a.addEventListener('click',function(){send(a.dataset.seen,{do:'read'},'PUT').catch(function(){})})});

  /* Messages: several at once */
  var bulk=$('#in-bulk');
  if(bulk){
    var ticks=$$('.em-tick'),all=$('#in-all'),count=function(){var n=ticks.filter(function(t){return t.checked}).length;bulk.hidden=!n;$('[data-n]',bulk).textContent=n+' selected';if(all){all.checked=n===ticks.length;all.indeterminate=n>0&&n<ticks.length}};
    ticks.forEach(function(t){t.addEventListener('change',count)});if(all)all.addEventListener('change',function(){ticks.forEach(function(t){t.checked=all.checked});count()});
    bulk.addEventListener('submit',function(e){var q=e.submitter&&e.submitter.dataset.sure;if(q&&!confirm(q)){e.preventDefault();e.stopImmediatePropagation()}});count();
  }

  var box=$('#device');if(!box)return;
  var on=$('[data-on]',box),off=$('[data-off]',box),test=$('[data-test-it]',box),say=$('[data-say]',box),why=$('[data-why]',box),mine=box.dataset.mine.split(' ');
  var apple=/iPhone|iPad/.test(navigator.userAgent)||(navigator.platform==='MacIntel'&&navigator.maxTouchPoints>1),home=matchMedia('(display-mode: standalone)').matches||navigator.standalone;
  function show(text,more,state){say.textContent=text;why.textContent=more||'';why.hidden=!more;on.hidden=state!=='off';off.hidden=test.hidden=state!=='on'}
  function key(){var s=atob(box.dataset.key.replace(/-/g,'+').replace(/_/g,'/')),a=new Uint8Array(s.length);for(var i=0;i<s.length;i++)a[i]=s.charCodeAt(i);return a}
  function hash(s){return crypto.subtle.digest('SHA-256',new TextEncoder().encode(s)).then(function(b){return Array.from(new Uint8Array(b)).map(function(x){return x.toString(16).padStart(2,'0')}).join('')})}
  function name(){var u=navigator.userAgent,b=/Edg\//.test(u)?'Edge':/Firefox|FxiOS/.test(u)?'Firefox':/SamsungBrowser/.test(u)?'Samsung Internet':/Chrome|CriOS/.test(u)?'Chrome':'Safari',d=/iPhone/.test(u)?'iPhone':apple?'iPad':/Android/.test(u)?'Android':/Windows/.test(u)?'Windows':/Mac/.test(u)?'Mac':'Computer';return b+' on '+d}
  function old(){return navigator.serviceWorker.getRegistration('/admin').then(function(r){return r?r.pushManager.getSubscription():null})}
  function look(){
    if(!box.dataset.key)return show('Not possible at the moment','The server could not make the key it needs for this.');
    if(!('serviceWorker' in navigator)||!('PushManager' in window)||!window.Notification)return apple&&!home?show('One step is needed on iPhone and iPad','Open this page in Safari, tap Share, then Add to Home Screen. Open the dashboard from there and switch notifications on here.'):show('This browser cannot show notifications','Try the current version of Chrome, Edge, Firefox or Safari.');
    if(Notification.permission==='denied')return show('Notifications are blocked','Allow them for this website in the settings of your browser, then load this page again.');
    old().then(function(s){return s?hash(s.endpoint).then(function(h){return mine.indexOf(h)>-1}):false}).then(function(yes){yes?show('Notifications are on','','on'):show('Notifications are off on this device','They also arrive when the dashboard is closed.','off')});
  }
  function busy(b,work){b.disabled=true;work().catch(function(e){why.textContent=e.message;why.hidden=false}).then(function(){b.disabled=false})}
  on.addEventListener('click',function(){busy(on,function(){
    return Notification.requestPermission().then(function(p){
      if(p!=='granted'){look();return}
      return navigator.serviceWorker.register('/admin-sw.js',{scope:'/admin'}).then(function(r){return ready(r)}).then(function(r){return r.pushManager.getSubscription().then(function(s){
        /* A subscription made with an older key would never be delivered */
        return s?s.unsubscribe():null}).then(function(){return r.pushManager.subscribe({userVisibleOnly:true,applicationServerKey:key()})})})
        .then(function(s){return send(box.dataset.url,{endpoint:s.endpoint,name:name()})}).then(function(){location.hash='settings';location.reload()});
    });
  })});
  function ready(r){return r.active?r:new Promise(function(ok){var w=r.installing||r.waiting;w.addEventListener('statechange',function(){if(w.state==='activated')ok(r)})})}
  off.addEventListener('click',function(){busy(off,function(){return old().then(function(s){if(!s)return;return send(box.dataset.url,{endpoint:s.endpoint},'DELETE').then(function(){return s.unsubscribe()})}).then(function(){location.reload()})})});
  test.addEventListener('click',function(){busy(test,function(){return send(box.dataset.test,{}).then(function(d){why.textContent=d.message;why.hidden=false})})});
  look();
})();
