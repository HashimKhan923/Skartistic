@extends('admin.layouts.app')
@section('title', ($document->exists ? $document->number : 'New '.strtolower($meta['label'])))
@section('styles')<link rel="stylesheet" href="{{ \App\Support\Asset::url('css/documents.css') }}">@endsection
@php
    $type = $meta['key']; $d = $document->data ?? [];
    $letter = in_array('letter', $meta['extra']); $student = in_array('student', $meta['extra']);
    $items = ($d['items'] ?? []) ?: [['name' => '', 'details' => '', 'qty' => 1, 'price' => '']];
    $templates = config('documents.internship_templates');
    if ($student && ! $document->exists) $d += ['template' => 'offer'] + $templates['offer'];
@endphp
@section('banner')
<div class="doc-title ed-title">
    <a href="{{ route('admin.documents.index', $type) }}" class="round-btn" aria-label="Back to {{ strtolower($meta['plural']) }}"><x-icon name="arrow-left" :size="18"/></a>
    <div class="grow"><h1 id="ed-h1">{{ $document->exists ? $document->number : 'New '.strtolower($meta['label']) }}</h1><p id="ed-state" aria-live="polite">{{ $document->exists ? ($canSave ? 'Saved' : 'View only') : 'Not saved yet' }}</p></div>
    <div class="ed-actions">
        @if($type === 'invoice' && $document->exists && auth()->user()->allowed('income.view'))<a class="btn btn-ghost" data-allowed="1" href="{{ route('admin.finance.income.invoice', $document) }}"><x-icon name="dollar" :size="16"/> Payments</a>@endif
        @if($document->exists && ! $student && $document->type !== 'letterhead' && auth()->user()->allowed('clientmail.create') && auth()->user()->allowed($type.'.export'))<button type="button" class="btn btn-ghost" id="mail" data-url="{{ route('admin.clientmail.attach') }}" data-id="{{ $document->id }}"><x-icon name="mail" :size="16"/> Email</button>@endif
        @can($type.'.export')<button type="button" class="btn btn-ghost" id="png"><x-icon name="image" :size="16"/> PNG</button>
        <button type="button" class="btn btn-ghost" id="pdf"><x-icon name="download" :size="16"/> PDF</button>@endcan
        @if($canSave)<button type="submit" form="ed-form" class="btn btn-primary" id="save"><x-icon name="save" :size="16"/> Save</button>@endif
    </div>
</div>
<div class="seg-tabs" role="tablist"><button type="button" role="tab" aria-selected="true" data-tab="form">Edit</button><button type="button" role="tab" aria-selected="false" data-tab="preview">Preview</button></div>
@endsection
@section('content')
<div class="alert alert-danger" id="ed-error" role="alert" hidden></div>
<div class="editor" id="editor" data-view="form">
<form id="ed-form" class="ed-form" data-lenis-prevent method="POST" action="{{ $document->exists ? route('admin.documents.update', [$type, $document]) : route('admin.documents.store', $type) }}" data-saved="{{ $document->exists ? 1 : 0 }}">
    @csrf
    <fieldset class="ed-all" @disabled(! $canSave)>
    <fieldset class="ed-card"><legend>Details</legend>
        <div class="ed-grid">
            <label>{{ $meta['label'] }} number<input class="form-control" name="number" value="{{ $document->number }}" required maxlength="60"></label>
            <label>Status<select class="form-control" name="status">@foreach($type === 'invoice' ? array_filter($meta['statuses'], fn ($k) => $k === $document->status || ! in_array($k, ['partial', 'paid']), ARRAY_FILTER_USE_KEY) : $meta['statuses'] as $k => $l)<option value="{{ $k }}" @selected($document->status === $k)>{{ $l }}</option>@endforeach</select></label>
            <label>Date<input class="form-control" type="date" name="issue_date" value="{{ $document->issue_date?->format('Y-m-d') }}" required></label>
            @if($meta['due_label'])<label>{{ $meta['due_label'] }}<input class="form-control" type="date" name="due_date" value="{{ $document->due_date?->format('Y-m-d') }}"></label>@endif
            @if($meta['priced'])<label>Currency<select class="form-control" name="currency">@foreach(config('documents.currencies') as $c)<option @selected($document->currency === $c)>{{ $c }}</option>@endforeach</select></label>
            <label>Title (optional)<input class="form-control" name="title" value="{{ $document->title }}" placeholder="Website design and development"></label>
            @else<input type="hidden" name="currency" value="{{ $document->currency }}">@endif
        </div>
    </fieldset>

    @if($student)
    <fieldset class="ed-card"><legend>Internship</legend>
        <label>Letter type<select class="form-control" name="data[template]" id="template"><option value="offer" @selected(($d['template'] ?? '') === 'offer')>Internship offer letter</option><option value="completion" @selected(($d['template'] ?? '') === 'completion')>Completion certificate letter</option></select></label>
        <div class="ed-grid">
            <label>Student name<input class="form-control" name="client_name" value="{{ $document->client_name }}" required></label>
            @foreach(['designation' => ['Designation', 'UI/UX Design Intern'], 'department' => ['Department', 'Design'], 'duration' => ['Duration', '3 months'], 'supervisor' => ['Supervisor', '']] as $k => [$l, $ph])<label>{{ $l }}<input class="form-control" name="data[{{ $k }}]" value="{{ $d[$k] ?? '' }}" placeholder="{{ $ph }}"></label>@endforeach
            <label>Start date<input class="form-control" type="date" name="data[start]" value="{{ $d['start'] ?? '' }}"></label>
            <label>End date<input class="form-control" type="date" name="data[end]" value="{{ $d['end'] ?? '' }}"></label>
        </div>
    </fieldset>
    @else
    <fieldset class="ed-card"><legend>{{ $letter ? 'Recipient' : 'Client' }}</legend>
        @php $canAdd = auth()->user()->allowed('clients.create'); $fill = auth()->user()->allowed('clients.sensitive') ? ['name', 'company', 'email', 'phone', 'address'] : ['name', 'company']; @endphp
        @if($clients->count() || $canAdd)<label>Client record<select class="form-control" name="client_id" id="client" data-picker @if($canAdd) data-new="quick-client" @endif><option value="">Search or choose a client</option>@foreach($clients as $c)<option value="{{ $c->id }}" @selected($document->client_id === $c->id) data-client="{{ json_encode($c->only($fill)) }}">{{ $c->name }}{{ $c->company ? ' ('.$c->company.')' : '' }}</option>@endforeach</select></label>@endif
        <div class="ed-grid">
            <label>Name<input class="form-control" name="client_name" value="{{ $document->client_name }}" required></label>
            <label>Company<input class="form-control" name="data[client_company]" value="{{ $d['client_company'] ?? '' }}"></label>
            <label>Email<input class="form-control" name="data[client_email]" value="{{ $d['client_email'] ?? '' }}"></label>
            <label>Phone<input class="form-control" name="data[client_phone]" value="{{ $d['client_phone'] ?? '' }}"></label>
        </div>
        <label>Address<textarea class="form-control" name="data[client_address]" rows="2">{{ $d['client_address'] ?? '' }}</textarea></label>
        @if($projects->count())<label>Project (optional)<select class="form-control" name="project_id" id="project" data-picker><option value="">No project</option>@foreach($projects as $p)<option value="{{ $p->id }}" data-owner="{{ $p->client_id }}" @selected($document->project_id === $p->id)>{{ $p->name }}</option>@endforeach</select></label>@endif
    </fieldset>
    @endif

    @if(in_array('sections', $meta['extra']))
    <fieldset class="ed-card" data-repeat><legend>Proposal content</legend>
        <div data-rows>@foreach(($d['sections'] ?? []) ?: [['heading' => 'Overview', 'body' => ''], ['heading' => 'Scope of work', 'body' => ''], ['heading' => 'Timeline', 'body' => '']] as $i => $s)@include('admin.documents.section', ['i' => $i, 's' => $s])@endforeach</div>
        <template>@include('admin.documents.section', ['i' => '__i__', 's' => []])</template>
        <button type="button" class="btn btn-ghost btn-sm" data-add><x-icon name="plus" :size="15"/> Add section</button>
    </fieldset>
    @endif

    @if($meta['priced'])
    <fieldset class="ed-card" data-repeat><legend>Items</legend>
        <div data-rows>@foreach($items as $i => $item)@include('admin.documents.item', ['i' => $i, 'item' => $item])@endforeach</div>
        <template>@include('admin.documents.item', ['i' => '__i__', 'item' => ['qty' => 1]])</template>
        <button type="button" class="btn btn-ghost btn-sm" data-add><x-icon name="plus" :size="15"/> Add item</button>
        <div class="ed-grid" style="margin-top:18px">
            <label>Discount<span class="join"><input class="form-control" type="number" step="any" min="0" name="data[discount]" value="{{ $d['discount'] ?? '' }}" placeholder="0"><select class="form-control" name="data[discount_type]" aria-label="Discount type"><option value="percent">%</option><option value="amount" @selected(($d['discount_type'] ?? '') === 'amount')>Amount</option></select></span></label>
            <label>Tax %<input class="form-control" type="number" step="any" min="0" max="100" name="data[tax]" value="{{ $d['tax'] ?? '' }}" placeholder="0"></label>
        </div>
        <div class="ed-total"><span>Total</span><b id="ed-total"></b></div>
    </fieldset>
    @endif

    @if($letter)
    <fieldset class="ed-card"><legend>Letter</legend>
        <label>Subject<input class="form-control" name="data[subject]" id="subject" value="{{ $d['subject'] ?? '' }}"></label>
        <label>Text<textarea class="form-control" name="data[body]" id="body" rows="14" placeholder="Leave an empty line between paragraphs.">{{ $d['body'] ?? '' }}</textarea></label>
        @if($student)<p class="form-hint">Words like @{{student}} and @{{start}} fill in from the fields above.</p>@endif
        <div class="ed-grid"><label>Signed by<input class="form-control" name="data[signer]" value="{{ $d['signer'] ?? auth()->user()->name }}"></label><label>Position<input class="form-control" name="data[signer_role]" value="{{ $d['signer_role'] ?? '' }}" placeholder="Founder"></label></div>
    </fieldset>
    @endif
    @if(in_array('payment', $meta['extra']))<fieldset class="ed-card"><legend>Payment details</legend><textarea class="form-control" name="data[payment]" rows="4" aria-label="Payment details" placeholder="Bank name&#10;Account title&#10;IBAN">{{ $d['payment'] ?? '' }}</textarea></fieldset>@endif
    @if(in_array('notes', $meta['extra']))<fieldset class="ed-card"><legend>Notes and terms</legend><textarea class="form-control" name="data[notes]" rows="4" aria-label="Notes and terms">{{ $d['notes'] ?? '' }}</textarea></fieldset>@endif
    </fieldset>
</form>
<div class="ed-preview" id="preview"><div class="ed-pages" id="pages" aria-label="A4 preview"></div>
    <p class="ed-hint">{{ $design['image'] ? 'Using your uploaded A4 design.' : 'Using the site logo and contact details.' }} @if(! $design['image'] && auth()->user()->can('designs.view')) Upload your own A4 page under <a href="{{ route('admin.documents.designs') }}">A4 Design</a>.@endif</p></div>
</div>
@if(! $student && auth()->user()->allowed('clients.create'))@include('admin.partials.quick-client')@endif
<script type="application/json" id="doc-config">{!! json_encode(['type' => $type, 'heading' => $meta['heading'], 'label' => $meta['label'], 'due' => $meta['due_label'], 'priced' => $meta['priced'], 'received' => (float) $document->received, 'adjusted' => (float) $document->adjusted, 'letter' => $letter, 'student' => $student, 'design' => $design, 'company' => $company, 'templates' => $student ? $templates : null, 'download' => auth()->user()->allowed($type.'.export') ? request('download') : null], JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endsection
@section('scripts')
<script src="{{ \App\Support\Asset::url('vendor/html-to-image.js') }}" defer></script>
<script src="{{ \App\Support\Asset::url('vendor/jspdf.umd.min.js') }}" defer></script>
<script src="{{ \App\Support\Asset::url('js/documents.js') }}" defer></script>
@endsection
