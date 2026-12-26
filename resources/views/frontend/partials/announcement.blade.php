@if($announcements->isNotEmpty())
<div class="ann" id="ann" role="region" aria-label="Announcements">
  @foreach($announcements as $i => $item)
  {{-- The key changes when the message does, so an edited announcement shows again after being closed --}}
  <div class="ann-item al-{{ $item->align }} {{ $i === 0 ? 'on' : '' }}" data-key="{{ $item->id }}-{{ $item->updated_at?->timestamp }}" style="background:{{ $item->bg_color }};color:{{ $item->text_color }}">
    <div class="ann-in">
      <p><span>{{ $item->message }}</span>@if($item->link_text && $item->link_url) <a href="{{ $item->link_url }}" style="color:{{ $item->link_color }}">{{ $item->link_text }} <x-icon name="arrow-right" size="14" stroke="2.4"/></a>@endif</p>
    </div>
    @if($item->is_dismissible)<button type="button" class="ann-x" aria-label="Close announcement"><x-icon name="x" size="16" stroke="2.2"/></button>@endif
  </div>
  @endforeach
</div>
<script>
(function(){
  var bar=document.getElementById('ann'),KEY='sk-ann',closed=[],items,at=0,timer,hold=false;
  try{closed=JSON.parse(localStorage.getItem(KEY)||'[]')}catch(e){}
  function list(){return Array.prototype.slice.call(bar.querySelectorAll('.ann-item'))}
  function show(n){items=list();if(!items.length){bar.remove();window.skMeasureBar&&window.skMeasureBar();return}
    at=n%items.length;items.forEach(function(el,i){el.classList.toggle('on',i===at);el.inert=i!==at});window.skMeasureBar&&window.skMeasureBar()}
  list().forEach(function(el){if(el.querySelector('.ann-x')&&closed.indexOf(el.dataset.key)>-1)el.remove()});
  show(0);
  bar.addEventListener('click',function(e){var x=e.target.closest('.ann-x');if(!x)return;var el=x.closest('.ann-item');
    closed=closed.concat(el.dataset.key).slice(-30);try{localStorage.setItem(KEY,JSON.stringify(closed))}catch(err){}el.remove();show(at)});
  ['pointerenter','focusin'].forEach(function(t){bar.addEventListener(t,function(){hold=true})});
  ['pointerleave','focusout'].forEach(function(t){bar.addEventListener(t,function(){hold=false})});
  timer=setInterval(function(){if(!bar.isConnected){clearInterval(timer);return}if(!hold&&!document.hidden&&items.length>1)show(at+1)},6000);
})();
</script>
@endif
