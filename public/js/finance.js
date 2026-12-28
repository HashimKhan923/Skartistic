(function(){
  'use strict';
  var A=SKAdmin,el=A.el,$=A.$,$$=A.$$;
  function n(v){return Math.round((parseFloat(v)||0)*100)}
  function show(c){return(c/100).toLocaleString('en',{minimumFractionDigits:2,maximumFractionDigits:2})}

  /* An account in another currency needs the amount that really moved there */
  $$('form [data-account]').forEach(function(sel){
    var f=sel.form,box=$('[data-other]',f);if(!box)return;
    function paint(){
      var cur=f.elements.currency?f.elements.currency.value:f.dataset.currency,o=sel.selectedOptions[0],c=o&&o.dataset.currency,on=!!c&&!!cur&&c!==cur&&!sel.matches(':disabled');
      box.hidden=!on;var i=$('input',box);i.disabled=!on;i.required=on;$('[data-cur]',box).textContent=c||'';
    }
    sel.addEventListener('change',paint);f.addEventListener('change',paint);paint();
  });

  /* Payment spread over invoices */
  var sp=$('[data-spread]');
  if(sp){
    var amt=sp.form||sp.closest('form'),rows=$$('[data-open]',sp),touched=rows.some(function(r){return r.value});
    var total=function(){return n(amt.elements.amount.value)+n(amt.elements.withheld&&amt.elements.withheld.value)};
    var paint=function(){
      var t=total(),used=rows.reduce(function(s,r){return s+n(r.value)},0);
      $('[data-used]',sp).textContent=show(used);$('[data-left]',sp).textContent=show(Math.max(0,t-used));
      $('[data-over]',sp).hidden=used<=t;
    };
    var fill=function(){var left=total();rows.forEach(function(r){var u=Math.min(left,n(r.dataset.open));r.value=u?(u/100).toFixed(2):'';left-=u});paint()};
    rows.forEach(function(r){r.addEventListener('input',function(){touched=true;paint()})});
    ['amount','withheld'].forEach(function(k){if(amt.elements[k])amt.elements[k].addEventListener('input',function(){touched?paint():fill()})});
    $('[data-fill]',sp).addEventListener('click',function(){touched=false;fill()});
    touched?paint():fill();
  }
  var go=$('[data-go]');if(go)go.addEventListener('change',function(){location.href=go.dataset.go+(go.value?'?client='+go.value:'')});

  /* Manual entry totals */
  var j=$('[data-journal]');
  if(j){
    var sum=function(){
      var d=0,c=0;$$('[name$="[debit]"]',j).forEach(function(i){d+=n(i.value)});$$('[name$="[credit]"]',j).forEach(function(i){c+=n(i.value)});
      $('[data-d]',j).textContent=show(d);$('[data-c]',j).textContent=show(c);$('[data-gap]',j).textContent=d===c?(d?'Balanced':''):'Difference '+show(Math.abs(d-c));$('[data-gap]',j).className=d===c?'':'bad';
    };
    j.addEventListener('input',sum);sum();
  }

  /* Statement check */
  var r=$('[data-reconcile]');
  if(r){
    var calc=function(){
      var s=n(r.dataset.start);$$('input[type=checkbox]:checked',r).forEach(function(i){s+=n(i.dataset.net)});
      var gap=n(r.elements.statement_balance.value)-s,filled=r.elements.statement_balance.value!=='';
      $('[data-sum]',r).textContent=show(s);var g=$('[data-gap]',r);g.textContent=filled?(gap?show(gap):'None'):'Enter the statement balance';g.className=filled&&gap?'bad':'';
      $('[data-save]',r).disabled=!filled||gap!==0;
    };
    var every=$('[data-all]',r);if(every)every.addEventListener('click',function(){var b=$$('input[type=checkbox]',r),on=b.some(function(i){return!i.checked});b.forEach(function(i){i.checked=on});calc()});
    r.addEventListener('input',calc);calc();
  }

  /* Parts of a form that depend on a choice: data-when="field=value|value" */
  $$('[data-when]').forEach(function(box){
    var p=box.dataset.when.split('='),f=box.closest('form'),want=p[1].split('|');
    function paint(){
      var e=f.elements[p[0]],v=e instanceof RadioNodeList?e.value:e.type==='checkbox'?(e.checked?'1':''):e.value,on=want.indexOf(v)>-1;
      box.hidden=!on;$$('input,select,textarea',box).forEach(function(i){if(!i.closest('[data-other]'))i.disabled=!on});
      $$('[data-account]',box).forEach(function(s){s.dispatchEvent(new Event('change'))});
    }
    f.addEventListener('change',function(e){if(e.target.name===p[0])paint()});paint();
  });
  var adv=$('[data-advances]');
  if(adv){
    var all=JSON.parse(adv.dataset.advances),af=adv.closest('form'),say=function(){var o=(all[af.elements.user_id.value]||{})[af.elements.currency.value];adv.textContent=o?'Advances not paid back yet: '+af.elements.currency.value+' '+show(n(o)):'';adv.hidden=!o};
    af.addEventListener('change',say);say();
  }

  /* Chart tooltip */
  $$('.bars').forEach(function(box){
    var tip=el('div',{class:'bar-tip',hidden:true});box.append(tip);
    function on(b){
      tip.textContent='';tip.append(el('b',{text:b.dataset.full}));
      [['Income',b.dataset.a],['Costs',b.dataset.b]].forEach(function(x){tip.append(el('div',{},[el('span',{text:x[0]}),el('strong',{text:x[1]})]))});
      tip.hidden=false;var x=b.offsetLeft+b.offsetWidth/2-tip.offsetWidth/2;tip.style.left=Math.max(0,Math.min(box.clientWidth-tip.offsetWidth,x))+'px';
    }
    $$('button',box).forEach(function(b){b.addEventListener('pointerenter',function(){on(b)});b.addEventListener('focus',function(){on(b)});b.addEventListener('blur',function(){tip.hidden=true})});
    box.addEventListener('pointerleave',function(){tip.hidden=true});
  });

  /* One press is enough: a second click cannot send the form again */
  document.addEventListener('submit',function(e){if(e.defaultPrevented||e.target.method!=='post')return;var b=e.submitter;if(b)setTimeout(function(){b.disabled=true},0)});
  addEventListener('pageshow',function(e){if(e.persisted)$$('button:disabled').forEach(function(b){b.disabled=false})});
})();
