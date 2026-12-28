{{-- On top of one message: why it is in Spam, or a way to put it there --}}
<div class="in-spam {{ $m->is_spam ? 'is-spam' : '' }}"><span>@if($m->is_spam)<b>This is in Spam.</b> {{ $m->spam_why }}@elseif(! empty($m->source))Came in through {{ $m->source }}.@endif</span>
<form method="POST" action="{{ route($route.'.move') }}" data-allowed="1">@csrf @method('PUT')<input type="hidden" name="ids[]" value="{{ $m->id }}"><button class="btn btn-ghost btn-sm" name="do" value="{{ $m->is_spam ? 'ok' : 'spam' }}">{{ $m->is_spam ? 'Not spam' : 'Mark as spam' }}</button></form></div>
