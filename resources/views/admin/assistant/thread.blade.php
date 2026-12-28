{{-- Messages of a conversation, also sent piece by piece while an answer is made --}}
@foreach($messages as $m)
@isset($m->look['ask'])<div class="ai-ask"><span class="sr-only">You asked:</span>{{ $m->look['ask'] }}</div>@endisset
@if(! empty($m->look['used']))<details class="ai-used"><summary>Looked at {{ count($m->look['used']) === 1 ? '1 record' : count($m->look['used']).' records' }}</summary><div class="ai-chips">@foreach($m->look['used'] as $s) @if($s['url'])<a href="{{ $s['url'] }}" data-allowed="1">{{ $s['label'] }}</a>@else<span>{{ $s['label'] }}</span>@endif @endforeach</div></details>@endif
@isset($m->look['say'])<div class="ai-say">{!! \App\Support\AiTalk::html($m->look['say']) !!}</div>@endisset
@endforeach
@if($drafts->isNotEmpty())<div class="ai-drafts" data-drafts>@foreach($drafts as $d)
@php [$name, $icon, $button] = \App\Models\AiDraft::KINDS[$d->kind]; $x = $d->data; $form = in_array($d->kind, ['email', 'article']); @endphp
<section class="ai-draft {{ $d->status === 'dropped' ? 'is-off' : '' }}" aria-label="Draft: {{ $name }}">
    <header><x-icon :name="$icon" :size="17"/><b>{{ $name }}</b><span class="badge {{ $d->status === 'waiting' ? 'badge-warn' : ($d->status === 'done' ? 'badge-ok' : '') }}">{{ ['waiting' => 'Draft, not saved', 'done' => $form ? 'Opened in the form' : 'Created', 'dropped' => 'Dismissed'][$d->status] }}</span></header>
    @if($d->status !== 'dropped')<h3>{{ $x['title'] ?? $x['subject'] }}</h3>
    <p class="ai-facts">{{ collect([isset($x['client_name']) ? 'Client: '.$x['client_name'] : null, isset($x['project']) ? 'Project: '.$x['project'] : null, isset($x['person']) ? 'For: '.$x['person'] : null, isset($x['due_date']) ? 'Due: '.\Illuminate\Support\Carbon::parse($x['due_date'])->format('j M Y') : null, isset($x['priority']) ? 'Priority: '.$x['priority'] : null])->filter()->implode(' · ') }}</p>
    @if(! empty($x['items']))<div class="ai-table"><table><thead><tr><th>Item</th><th>Quantity</th><th>Price</th></tr></thead><tbody>@foreach($x['items'] as $i)<tr><td>{{ $i['name'] }}@if(! empty($i['details']))<br><small>{{ $i['details'] }}</small>@endif</td><td>{{ $i['qty'] }}</td><td>{{ number_format($i['price'], 2) }}</td></tr>@endforeach<tr><td><b>Total</b></td><td></td><td><b>{{ $x['currency'] }} {{ number_format(collect($x['items'])->sum(fn ($i) => $i['qty'] * $i['price']), 2) }}</b></td></tr></tbody></table></div>@endif
    @php $text = trim(collect([$x['message'] ?? $x['body'] ?? null, ...collect($x['sections'] ?? [])->map(fn ($s) => $s['heading']."\n".$s['body']), $x['notes'] ?? null])->filter()->implode("\n\n")); @endphp
    @if($text !== '')<div class="ai-text" tabindex="0" role="group" aria-label="Text of the draft">{{ $text }}</div>@endif @endif
    @if($d->status === 'waiting' || ($form && $d->status === 'done'))<footer><form method="POST" action="{{ route('admin.assistant.draft', $d) }}">@csrf @method('PUT')<input type="hidden" name="do" value="accept"><button class="btn btn-primary btn-sm">{{ $d->status === 'done' ? 'Open again' : $button }}</button></form>@if($d->status === 'waiting')<form method="POST" action="{{ route('admin.assistant.draft', $d) }}">@csrf @method('PUT')<input type="hidden" name="do" value="drop"><button class="btn btn-ghost btn-sm">Dismiss</button></form>@endif</footer>
    @elseif($d->url)<footer><a class="btn btn-ghost btn-sm" href="{{ $d->url }}">Open</a></footer>@endif
</section>@endforeach</div>@endif
