(function(){
  'use strict';
  var $=SKAdmin.$,$$=SKAdmin.$$;
  document.addEventListener('click',function(e){
    var b=e.target.closest('.kb-copy');
    if(b){var t=b.textContent,v=b.dataset.text||$(b.dataset.from).textContent,say=function(m){b.textContent=m;setTimeout(function(){b.textContent=t},1500)};
      if(!b.dataset.busy){b.dataset.busy=1;setTimeout(function(){delete b.dataset.busy},1600);(navigator.clipboard?navigator.clipboard.writeText(v):Promise.reject()).then(function(){say('Copied')},function(){say('Copy failed')})}return}
    var add=$('.kb-add[open]');if(add&&!add.contains(e.target))add.open=false;
  });
  document.addEventListener('keydown',function(e){var add=$('.kb-add[open]');if(e.key==='Escape'&&add){add.open=false;$('summary',add).focus()}});

  /* Favourites without leaving the page */
  $$('.kb-star').forEach(function(f){f.addEventListener('submit',function(e){
    e.preventDefault();var b=$('button',f);b.disabled=true;
    fetch(f.action,{method:'POST',headers:{Accept:'application/json'},body:new FormData(f)}).then(function(r){if(!r.ok)throw 0;return r.json()}).then(function(d){b.classList.toggle('on',d.on);b.setAttribute('aria-pressed',d.on)}).catch(function(){f.submit()}).then(function(){b.disabled=false});
  })});

  var jump=$('.kb-jump');if(jump)jump.addEventListener('change',function(){if(!jump.value)jump.disabled=true;jump.form.submit()});

  var form=$('.kb-form');if(!form)return;
  var file=$('#file'),big=$('#too-big');
  if(file)file.addEventListener('change',function(){
    var f=file.files[0],over=f&&f.size>form.dataset.max*1048576;big.hidden=!over;
    if(over){big.textContent='This file has '+(f.size/1048576).toFixed(1)+' MB. The largest possible is '+form.dataset.max+' MB.';file.value=''}
    var t=$('#title');if(f&&!over&&!t.value)t.value=f.name.replace(/\.[^.]+$/,'').replace(/[-_]+/g,' ');
  });
  var hex=$('#hex');
  if(hex){var pick=$('.kb-hex input[type=color]'),rgb=function(){var m=/^#?([0-9a-f]{6})$/i.exec(hex.value.trim());$('#rgb').textContent=m?'RGB '+m[1].match(/../g).map(function(x){return parseInt(x,16)}).join(', '):'';if(m)pick.value='#'+m[1].toLowerCase()};
    hex.addEventListener('input',rgb);hex.addEventListener('change',function(){if(/^[0-9a-f]{6}$/i.test(hex.value.trim()))hex.value='#'+hex.value.trim();rgb()});pick.addEventListener('input',function(){hex.value=pick.value;rgb()});rgb()}

  /* Format buttons: marks go around the selection or in front of each line */
  var body=$('#body');
  $$('.kb-tools button').forEach(function(b){b.addEventListener('click',function(){
    var a=b.dataset.a,z=b.dataset.b,s=body.selectionStart,e=body.selectionEnd,v=body.value,text,from=s;
    if(z)text=a+(v.slice(s,e)||'text')+z;
    else{from=v.lastIndexOf('\n',s-1)+1;var n=0;text=v.slice(from,e).split('\n').map(function(l){n++;return(a==='1. '?n+'. ':a)+l}).join('\n')}
    body.focus();body.setSelectionRange(from,e);
    if(!document.execCommand('insertText',false,text))body.setRangeText(text,from,e,'end');
  })});
  var dirty=false;form.addEventListener('input',function(){dirty=true});form.addEventListener('submit',function(){dirty=false});
  addEventListener('beforeunload',function(e){if(dirty){e.preventDefault();e.returnValue=''}});
})();
