<nav class="doc-nav" aria-label="Document types">
    @foreach(config('documents.types') as $key => $t)
    @can($key.'.view')<a href="{{ route('admin.documents.index', $key) }}" class="{{ ($meta['key'] ?? '') === $key ? 'on' : '' }}" @if(($meta['key'] ?? '') === $key) aria-current="page" @endif><x-icon :name="$t['icon']" :size="16"/> {{ $t['plural'] }}</a>@endcan
    @endforeach
    @can('designs.view')<a href="{{ route('admin.documents.designs') }}" class="{{ request()->routeIs('admin.documents.designs') ? 'on' : '' }}"><x-icon name="image" :size="16"/> A4 Design</a>@endcan
</nav>
