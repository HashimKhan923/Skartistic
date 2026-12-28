{{-- A small "Cancel" that asks for the reason. $url, $label, $method --}}
<details class="row-menu"><summary class="icon-btn danger" aria-label="{{ $label }}" title="{{ $label }}"><x-icon name="x" :size="16"/></summary>
    <form method="POST" action="{{ $url }}">@csrf @if(($method ?? 'DELETE') !== 'POST') @method($method ?? 'DELETE') @endif
        @foreach($hidden ?? [] as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
        <input class="form-control" name="reason" required maxlength="255" placeholder="Why is it cancelled?" aria-label="Reason"><button class="btn btn-danger">{{ $label }}</button></form></details>
