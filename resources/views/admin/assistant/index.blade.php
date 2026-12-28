@extends('admin.assistant.layout')
@section('title', 'Assistant')
@section('content')
@php $settings = auth()->user()->allowed('assistant.settings'); $can = $ready && ! $closed && $left > 0 && ! $full; @endphp
<div class="ai-page">
<aside class="ai-side">
    <a class="btn btn-primary" href="{{ route('admin.assistant.index') }}"><x-icon name="plus" :size="16"/> New conversation</a>
    <details class="card ai-old" data-old><summary>Your conversations <span>{{ $chats->count() }}</span></summary>
        <nav aria-label="Your conversations">@forelse($chats as $c)<a href="{{ route('admin.assistant.show', $c) }}" data-allowed="1" @class(['on' => $chat?->id === $c->id]) @if($chat?->id === $c->id) aria-current="page" @endif><b>{{ $c->shown }}</b><small>{{ $c->updated_at->diffForHumans() }}</small></a>@empty<p>Nothing yet.</p>@endforelse</nav></details>
    @if($settings)<a class="btn btn-ghost btn-sm" href="{{ route('admin.assistant.settings') }}"><x-icon name="settings" :size="15"/> Settings and costs</a>@endif
</aside>
<section class="card ai-main" id="ai" data-ask="{{ route('admin.assistant.ask', [], false) }}" data-base="{{ route('admin.assistant.index', [], false) }}" data-chat="{{ $chat?->id }}" data-last="{{ $chat && ! $hidden ? $chat->messages->last()?->id : 0 }}" data-open="{{ $chat?->open && $can ? 1 : 0 }}">
    @if($chat)<div class="card-head"><div class="card-title">{{ $hidden ? 'Closed conversation' : $chat->title }}</div><form method="POST" action="{{ route('admin.assistant.destroy', $chat) }}" data-allowed="1" data-confirm="Delete this conversation? What was created from its drafts stays.">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm" aria-label="Delete this conversation"><x-icon name="trash" :size="15"/></button></form></div>@endif
    <div class="ai-thread" data-thread>
        @if($chat && ! $hidden)@include('admin.assistant.thread', ['messages' => $chat->messages, 'drafts' => $chat->drafts])
        @elseif(! $chat)<div class="ai-hello" data-hello><span class="ai-mark"><x-icon name="sparkle" :size="26"/></span><h2>What would you like to know?</h2><p>Answers come from the records you may see. It can also prepare tasks, emails and documents, and nothing is created or sent until you press the button.</p>
            @if($can)<div class="ai-ideas">@foreach($ideas as $q)<button type="button" class="chip-link" data-idea>{{ $q }}</button>@endforeach</div>@endif</div>@endif
    </div>
    <div class="ai-state" data-state hidden><span class="ai-dots" aria-hidden="true"><i></i><i></i><i></i></span><span data-say role="status"></span><button type="button" class="btn btn-ghost btn-sm" data-again hidden>Try again</button></div>
    @if(! $ready)<div class="ai-stop"><b>The assistant is not connected yet.</b> {{ $settings ? 'It needs a key from the AI service.' : 'An administrator has to connect it first.' }} @if($settings)<a href="{{ route('admin.assistant.settings') }}">Open its settings</a>@endif</div>
    @elseif($closed)<div class="ai-stop">{{ $closed }}</div>
    @elseif($full)<div class="ai-stop">The monthly limit for the assistant is reached. It works again next month, or when an administrator raises the limit.</div>
    @elseif($left < 1)<div class="ai-stop">You have used all your questions for today. It works again tomorrow.</div>
    @else<form class="ai-form" data-form data-allowed="1" data-no-busy><label class="sr-only" for="ai-text">Your question</label><textarea class="form-control" id="ai-text" rows="1" maxlength="4000" placeholder="Ask a question" required></textarea><button class="btn btn-primary" aria-label="Send"><x-icon name="send" :size="18"/></button></form>
    <p class="ai-note">It can make mistakes. Check important figures in the records it links.</p>@endif
</section>
</div>
@endsection
