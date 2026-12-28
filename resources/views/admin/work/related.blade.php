{{-- Everything linked to this client or project --}}
<div class="work-side">
    @if($m === 'projects' && $me->allowed('finance.view'))
    @foreach(\App\Support\Reports::profitability($record->id) as $p)
    @php $n = fn ($v) => $p['currency'].' '.number_format($v, 2); @endphp
    <section class="card"><div class="card-head"><div class="card-title"><x-icon name="trending"/> Profit</div>@if($p['margin'] !== null)<span class="badge {{ $p['estimated'] < 0 ? 'badge-red' : 'badge-ok' }}">{{ $p['margin'] }}% margin</span>@endif</div>
        <div class="card-body"><dl class="facts">@foreach(['Contract value' => $p['contract'], 'Invoiced' => $p['invoiced'], 'Received' => $p['received'], 'Outstanding' => $p['outstanding'], 'Team' => $p['team'], 'Outsourcing' => $p['outsourcing'], 'Other costs' => $p['other'], 'Total costs' => $p['costs'], 'Estimated profit' => $p['estimated'], 'Actual so far' => $p['actual']] as $k => $v)<div><dt>{{ $k }}</dt><dd>@if(in_array($k, ['Total costs', 'Estimated profit', 'Actual so far']))<b>{{ $n($v) }}</b>@else{{ $n($v) }}@endif</dd></div>@endforeach</dl></div>
        @can('expenses.create')<div class="card-footer"><a class="btn btn-ghost btn-sm" data-allowed="1" href="{{ route('admin.finance.expenses.create', ['project' => $record->id]) }}"><x-icon name="plus" :size="15"/> Add cost</a></div>@endcan</section>
    @endforeach
    @endif
    @if($m === 'clients' && $me->allowed('income.view'))
    @php $pays = \App\Models\Payment::with(['allocations', 'refunds'])->where('client_id', $record->id)->whereIn('kind', ['receipt', 'refund'])->whereNull('voided_at')->latest('date')->latest('id')->get(); $credit = $pays->groupBy('currency')->map(fn ($g) => $g->sum('available'))->filter(); @endphp
    <section class="card"><div class="card-head"><div class="card-title"><x-icon name="dollar"/> Payments</div>@can('income.create')<a class="btn btn-ghost btn-sm" data-allowed="1" href="{{ route('admin.finance.income.create', ['client' => $record->id]) }}">Record payment</a>@endcan</div>
        @if($credit->isNotEmpty())<div class="card-body" style="padding-bottom:8px">Unused credit: <b>{{ $credit->map(fn ($v, $c) => $c.' '.number_format($v, 2))->implode(', ') }}</b></div>@endif
        @forelse($pays->take(6) as $p)<a class="list-row" href="{{ route('admin.finance.income.show', $p) }}"><span class="grow"><b>{{ $p->number }}</b><small>{{ $p->date->format('j M Y') }}</small></span><b>{{ $p->kind === 'refund' ? '−' : '+' }} {{ $p->currency }} {{ number_format($p->amount, 2) }}</b></a>@empty<div class="empty">No payments from this client yet.</div>@endforelse</section>
    @endif
    @if($m === 'clients' && $me->allowed('clientmail.view'))
    <section class="card"><div class="card-head"><div class="card-title"><x-icon name="mail"/> Emails</div>@if($me->allowed('clientmail.create') && $record->email)<a class="btn btn-ghost btn-sm" data-allowed="1" href="{{ route('admin.clientmail.create', ['client' => $record->id]) }}">Write email</a>@endif</div>
        @forelse(\App\Models\EmailMessage::readableBy($me)->where('client_id', $record->id)->latest('id')->limit(5)->get() as $e)<a class="list-row" data-allowed="1" href="{{ $e->activityUrl() }}"><span class="grow"><b>{{ $e->title ?: $e->type }}</b><small>{{ ($e->sent_at ?? $e->created_at)->format('j M Y') }}</small></span><span class="badge {{ $e->badge[1] }}">{{ $e->badge[0] }}</span></a>@empty<div class="empty">{{ $record->email ? 'No emails to this client yet.' : 'Add an email address to write to this client.' }}</div>@endforelse</section>
    @endif
    @if($m === 'projects' && $record->client && $me->allowed('clients.view'))
    <section class="card"><div class="card-head"><div class="card-title"><x-icon name="users"/> Client</div></div>
        <a class="list-row" href="{{ route('admin.work.edit', ['clients', $record->client_id]) }}"><span class="grow"><b>{{ $record->client->name }}</b><small>{{ $record->client->company ?: 'Open client record' }}</small></span><x-icon name="chevron-right" :size="16"/></a></section>
    @endif
    @if($m === 'clients' && $me->allowed('projects.view'))
    <section class="card"><div class="card-head"><div class="card-title"><x-icon name="folder"/> Projects</div>@can('projects.create')<a class="btn btn-ghost btn-sm" href="{{ route('admin.work.create', ['projects', 'client_id' => $record->id]) }}">Add project</a>@endcan</div>
        @forelse($record->projects as $p)<a class="list-row" href="{{ route('admin.work.edit', ['projects', $p->id]) }}"><span class="grow"><b>{{ $p->name }}</b><small>{{ $p->deadline ? 'Due '.$p->deadline->format('j M Y') : 'No deadline' }}</small></span><span class="badge badge-yellow">{{ \App\Models\Project::STATUSES[$p->status] }}</span></a>@empty<div class="empty">No projects for this client yet.</div>@endforelse</section>
    @endif
    @php
        $desk = [
            ['contracts', 'Maintenance', 'server', fn ($r) => $r->title, fn ($r) => $r->cycle.($r->end_date ? ', until '.$r->end_date->format('j M Y') : '')],
            ['renewals', 'Renewals', 'refresh', fn ($r) => $r->name, fn ($r) => 'Ends '.$r->expires_on->format('j M Y')],
            ['engagements', 'Outsourced work', 'handshake', fn ($r) => $r->title, fn ($r) => $r->vendor->name.', '.$r->progress.'% done'],
        ];
    @endphp
    @foreach($desk as [$sec, $label, $ico, $name, $info]) @if($me->allowed("$sec.view"))
    @php $rows = $sec === 'engagements' ? \App\Models\Engagement::visibleTo($me)->with('vendor')->whereIn('project_id', $m === 'projects' ? [$record->id] : $record->projects()->select('id'))->latest('id')->get() : $record->{$sec}()->visibleTo($me)->latest('id')->get(); $add = $me->allowed("$sec.create") && ($sec !== 'contracts' || $me->allowed('contracts.sensitive')) && ($sec !== 'engagements' || $m === 'projects'); @endphp
    @if($add || $rows->isNotEmpty())<section class="card"><div class="card-head"><div class="card-title"><x-icon :name="$ico"/> {{ $label }}</div>@if($add)<a class="btn btn-ghost btn-sm" data-allowed="1" href="{{ route("admin.$sec.create", $m === 'projects' ? array_filter(['project' => $record->id, 'client' => $record->client_id]) : ['client' => $record->id]) }}">Add</a>@endif</div>
        @forelse($rows as $r)<a class="list-row" data-allowed="1" href="{{ $r->activityUrl() }}"><span class="grow"><b>{{ $name($r) }}</b><small>{{ $info($r) }}</small></span><span class="badge {{ $r->badge[1] }}">{{ $r->badge[0] }}</span></a>@empty<div class="empty">None yet.</div>@endforelse</section>@endif
    @endif @endforeach
    @if($m === 'projects' && $me->allowed('bugs.view'))
    @php $bugs = $record->bugs()->visibleTo($me)->whereIn('status', \App\Models\Bug::UNRESOLVED)->orderByRaw("case priority when 'critical' then 0 when 'high' then 1 when 'medium' then 2 else 3 end")->latest('id')->get(); $all = $record->bugs()->visibleTo($me)->count(); @endphp
    @if($all || $me->allowed('bugs.create'))<section class="card"><div class="card-head"><div class="card-title"><x-icon name="bug"/> Unresolved bugs</div>@can('bugs.create')<a class="btn btn-ghost btn-sm" data-allowed="1" href="{{ route('admin.bugs.create', ['project' => $record->id]) }}">Report</a>@endcan</div>
        @forelse($bugs->take(8) as $b)<a class="list-row" data-allowed="1" href="{{ $b->activityUrl() }}"><span class="grow"><b>{{ $b->title }}</b><small>{{ $b->number }}</small></span>@include('admin.ops.level', ['level' => $b->priority]) <span class="badge {{ $b->badge[1] }}">{{ $b->badge[0] }}</span></a>@empty<div class="empty">No unresolved bugs.</div>@endforelse
        @if($all > min(8, $bugs->count()))<a class="list-row" data-allowed="1" href="{{ route('admin.bugs.index', ['project' => $record->id, 'status' => 'all']) }}"><span class="grow"><small>See all {{ $all }} bugs</small></span><x-icon name="chevron-right" :size="16"/></a>@endif</section>@endif
    @endif
    @if($m === 'projects' && $me->allowed('releases.view'))
    @php $versions = $record->releases()->visibleTo($me)->latest('id')->limit(6)->get(); @endphp
    @if($versions->isNotEmpty() || $me->allowed('releases.create'))<section class="card"><div class="card-head"><div class="card-title"><x-icon name="rocket"/> Releases</div>@can('releases.create')<a class="btn btn-ghost btn-sm" data-allowed="1" href="{{ route('admin.releases.create', ['project' => $record->id]) }}">Add</a>@endcan</div>
        @forelse($versions as $r)<a class="list-row" data-allowed="1" href="{{ $r->activityUrl() }}"><span class="grow"><b>{{ $r->version }} {{ $r->name }}</b><small>{{ $r->released_at ? 'Released '.$r->released_at->format('j M Y') : ($r->target_date ? 'Target '.$r->target_date->format('j M Y') : 'No target date') }}</small></span><span class="badge {{ $r->badge[1] }}">{{ $r->badge[0] }}</span></a>@empty<div class="empty">None yet.</div>@endforelse</section>@endif
    @endif
    @if($m === 'projects' && $me->allowed('tasks.view'))
    <section class="card"><div class="card-head"><div class="card-title"><x-icon name="check-square"/> Tasks</div>@can('tasks.create')<a class="btn btn-ghost btn-sm" href="{{ route('admin.work.create', ['tasks', 'project_id' => $record->id]) }}">Add task</a>@endcan</div>
        @forelse($record->tasks as $t)<a class="list-row" href="{{ route('admin.work.edit', ['tasks', $t->id]) }}"><span class="grow"><b>{{ $t->title }}</b><small>{{ collect([$t->assignee?->name ?? 'Not assigned', $t->due_date ? 'Due '.$t->due_date->format('j M') : null])->filter()->implode(' · ') }}</small></span><span class="badge {{ $t->status === 'done' ? 'badge-ok' : 'badge-yellow' }}">{{ \App\Models\Task::STATUSES[$t->status] }}</span></a>@empty<div class="empty">No tasks yet.</div>@endforelse</section>
    @endif
    @php $types = collect(config('documents.types')); $seen = $types->keys()->filter(fn ($t) => $me->allowed("$t.view")); @endphp
    @if($seen->isNotEmpty())
    <section class="card"><div class="card-head"><div class="card-title"><x-icon name="receipt"/> Documents</div>@if($me->allowed('invoice.create') && $me->allowed('invoice.sensitive'))<a class="btn btn-ghost btn-sm" href="{{ route('admin.documents.create', ['invoice', ($m === 'clients' ? 'client' : 'project') => $record->id]) }}">New invoice</a>@endif</div>
        @forelse($record->documents as $d)
        @php $open = $me->allowed($d->type.'.sensitive'); @endphp
        <a class="list-row" @if($open) href="{{ $d->activityUrl() }}" @endif><span class="grow"><b>{{ $d->number }}</b><small>{{ collect([$types[$d->type]['label'], $d->issue_date?->format('j M Y'), $open && $types[$d->type]['priced'] ? $d->currency.' '.number_format((float) $d->total, 2) : null])->filter()->implode(' · ') }}</small></span><span class="badge {{ $d->is_overdue ? 'badge-red' : 'badge-yellow' }}">{{ $d->is_overdue ? 'Overdue' : $types[$d->type]['statuses'][$d->status] }}</span></a>
        @empty<div class="empty">No documents linked yet.</div>@endforelse</section>
    @endif
    <section class="card" id="files"><div class="card-head"><div class="card-title"><x-icon name="lock"/> Private files</div></div>
        @forelse($record->files as $f)
        <div class="list-row"><span class="grow"><b>{{ $f->name }}</b><small>{{ collect([config('access.file_categories.'.$f->category), $f->readable_size, $f->uploader?->name, $f->created_at->format('j M Y')])->filter()->implode(' · ') }}</small></span>
            @can($m.'.download')<a class="icon-btn" href="{{ route('admin.files.download', $f) }}" data-no-curtain aria-label="Download {{ $f->name }}"><x-icon name="download" :size="16"/></a>@endcan
            @can($m.'.delete')<form method="POST" action="{{ route('admin.files.destroy', $f) }}" data-confirm="Delete {{ $f->name }}? This cannot be undone.">@csrf @method('DELETE')<button class="icon-btn danger" aria-label="Delete {{ $f->name }}"><x-icon name="trash" :size="16"/></button></form>@endcan</div>
        @empty<div class="empty">Contracts, briefs and other files kept here can only be opened by people with access to this {{ strtolower($meta['one']) }}.</div>@endforelse
        @can($m.'.upload')<form class="card-footer file-add" method="POST" enctype="multipart/form-data" action="{{ route('admin.files.store', [Str::singular($m), $record->id]) }}">@csrf
            <input class="form-control" type="file" name="file" required aria-label="File" accept="{{ collect(explode(',', config('access.file_types')))->map(fn ($e) => '.'.$e)->implode(',') }}">
            <select class="form-control" name="category" aria-label="Kind of file">@foreach(config('access.file_categories') as $k => $l)<option value="{{ $k }}" @selected($k === 'other')>{{ $l }}</option>@endforeach</select>
            <button class="btn btn-primary"><x-icon name="upload" :size="16"/> Upload</button></form>@endcan</section>
</div>
