{{-- Tells robots from people without a puzzle: a field nobody sees, the time taken, and whether anyone typed or touched --}}
<div class="hp-field" aria-hidden="true"><label>Leave this empty<input type="text" name="company_site" tabindex="-1" autocomplete="off"></label></div>
<input type="hidden" name="form_time" value="{{ \Illuminate\Support\Facades\Crypt::encryptString((string) now()->timestamp) }}"><input type="hidden" name="form_hand" value="" data-hand>
<script>(function(){var h=document.currentScript.previousElementSibling,f=h.form;['pointerdown','keydown','touchstart','input'].forEach(function(e){f.addEventListener(e,function(x){if(x.isTrusted)h.value='1'},{passive:true})})})()</script>
