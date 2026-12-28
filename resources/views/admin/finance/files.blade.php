<section class="card" id="files"><div class="card-head"><div class="card-title"><x-icon name="lock"/> Private files</div></div>
    @forelse($record->files as $f)<div class="list-row"><span class="grow"><b>{{ $f->name }}</b><small>{{ collect([config('access.file_categories.'.$f->category), $f->readable_size, $f->uploader?->name, $f->created_at->format('j M Y')])->filter()->implode(' · ') }}</small></span>
        @can($section.'.download')<a class="icon-btn" href="{{ route('admin.files.download', $f) }}" data-no-curtain aria-label="Download {{ $f->name }}"><x-icon name="download" :size="16"/></a>@endcan
        @can($section.'.delete')<form method="POST" action="{{ route('admin.files.destroy', $f) }}" data-confirm="Delete {{ $f->name }}? This cannot be undone.">@csrf @method('DELETE')<button class="icon-btn danger" aria-label="Delete {{ $f->name }}"><x-icon name="trash" :size="16"/></button></form>@endcan</div>
    @empty<div class="empty">{{ $hint }}</div>@endforelse
    @can($section.'.upload')<form class="card-footer file-add" method="POST" enctype="multipart/form-data" action="{{ route('admin.files.store', [$type, $record->id]) }}">@csrf
        <input class="form-control" type="file" name="file" required aria-label="File" accept="{{ collect(explode(',', config('access.file_types')))->map(fn ($x) => '.'.$x)->implode(',') }}">
        <select class="form-control" name="category" aria-label="Kind of file">@foreach(config('access.file_categories') as $k => $l)<option value="{{ $k }}" @selected($k === 'other')>{{ $l }}</option>@endforeach</select>
        <button class="btn btn-primary"><x-icon name="upload" :size="16"/> Upload</button></form>@endcan</section>
