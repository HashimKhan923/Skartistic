<nav class="doc-nav" aria-label="Document types">
    @foreach(config('documents.types') as $key => $t)
    <a href="{{ route('admin.documents.index', $key) }}" class="{{ ($meta['key'] ?? '') === $key ? 'on' : '' }}" @if(($meta['key'] ?? '') === $key) aria-current="page" @endif><x-icon :name="$t['icon']" :size="16"/> {{ $t['plural'] }}</a>
    @endforeach
    <a href="{{ route('admin.documents.designs') }}" class="{{ request()->routeIs('admin.documents.designs') ? 'on' : '' }}"><x-icon name="image" :size="16"/> A4 Design</a>
</nav>
