/* The assistant: one short request after another until the answer is there */
(function(){
  var A=window.SKAdmin,$=A.$,$$=A.$$,box=$('#ai');
  var old=$('[data-old]');if(old&&matchMedia('(min-width:981px)').matches)old.open=true;
  if(!box)return;
  var thread=$('[data-thread]',box),form=$('[data-form]',box),text=$('#ai-text'),state=$('[data-state]',box),say=$('[data-say]',box),dots=$('.ai-dots',box),again=$('[data-again]',box);
  var chat=box.dataset.chat,last=+box.dataset.last||0,busy=false,timer;
  function post(url,data){return fetch(url,{method:'POST',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':A.token()},body:JSON.stringify(data)}).then(function(r){return r.json().catch(function(){return{}}).then(function(d){if(!r.ok){var e=new Error(r.status===419||r.status===401?'You were signed out. Load this page again.':r.status===429?'That was very fast. Wait a minute.':d.message&&r.status<500?d.message:'That did not work. Please try again.');throw e}return d})},function(){throw new Error('No connection. Check your internet and try again.')})}
  function work(on){busy=on;if(form)$('button',form).disabled=on;clearTimeout(timer);state.hidden=!on;state.classList.remove('bad');dots.hidden=!on;again.hidden=true;box.setAttribute('aria-busy',on);if(on){say.textContent='Working on it';timer=setTimeout(function(){say.textContent='Still working on it. Long answers can take a minute.'},20000)}}
  function end(){window.scrollTo({top:document.documentElement.scrollHeight,behavior:matchMedia('(prefers-reduced-motion:reduce)').matches?'auto':'smooth'})}
  function add(d){
    chat=d.chat;last=d.last;var drafts=$('[data-drafts]',thread);if(drafts&&d.html.indexOf('data-drafts')>-1)drafts.remove();
    var hello=$('[data-hello]',thread);if(hello)hello.remove();var t=document.createElement('template');t.innerHTML=d.html;
    /* An answer is read from its start, not from its end */
    var first=t.content.querySelector('.ai-say');thread.appendChild(t.content);if(location.pathname!==d.url)history.replaceState(null,'',d.url);
    first?first.scrollIntoView({block:'nearest'}):end()}
  function failed(e,retry){work(false);state.hidden=false;state.classList.add('bad');say.textContent=e.message;again.hidden=!retry;again.onclick=retry||null}
  function go(){work(true);return post(box.dataset.base+'/'+chat+'/step',{after:last}).then(function(d){add(d);if(d.more)return go();work(false)}).catch(function(e){failed(e,go)})}
  function grow(){text.style.height='auto';text.style.height=Math.min(180,text.scrollHeight+2)+'px'}
  /* A new conversation also appears in the list at the side */
  function list(url,q){var nav=$('nav',old),none=$('p',nav),a=document.createElement('a'),b=document.createElement('b'),n=$('summary span',old);if(none)none.remove();b.textContent=q.length>70?q.slice(0,70)+'...':q;a.className='on';a.href=url;a.appendChild(b);nav.insertBefore(a,nav.firstChild);n.textContent=+n.textContent+1}
  function ask(q){if(busy||!q.trim())return;work(true);post(box.dataset.ask,{text:q,chat:chat||null,after:last}).then(function(d){text.value='';grow();if(!chat)list(d.url,q);add(d);return go()}).catch(function(e){failed(e,null)})}
  if(form){
    form.addEventListener('submit',function(e){e.preventDefault();ask(text.value)});text.addEventListener('input',grow);
    text.addEventListener('keydown',function(e){if(e.key==='Enter'&&!e.shiftKey&&!e.isComposing&&matchMedia('(pointer:fine)').matches){e.preventDefault();ask(text.value)}});
    $$('[data-idea]',box).forEach(function(b){b.addEventListener('click',function(){ask(b.textContent)})});
  }
  if(chat&&form)end();
  if(box.dataset.open==='1'){failed(new Error('This question has no answer yet.'),go);state.classList.remove('bad');again.textContent='Continue'}
})();
