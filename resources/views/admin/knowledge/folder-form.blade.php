<form class="form-grid" method="POST" data-allowed="1" action="{{ $f->exists ? route('admin.knowledge.folders.update', $f) : route('admin.knowledge.folders.store') }}">@csrf @if($f->exists) @method('PUT') @endif
    <label class="ops-f">Name<input class="form-control" name="name" value="{{ $f->name }}" required maxlength="100"></label>
    @if(auth()->user()->isSuper())<label class="ops-f">Inside<select class="form-control" name="parent_id"><option value="">Nothing, a main category</option>@foreach($parents as $id => $path)@continue($f->exists && $id === $f->id)<option value="{{ $id }}" @selected($id === ($f->exists ? $f->parent_id : $in))>{{ $path }}</option>@endforeach</select></label>
    @else<input type="hidden" name="parent_id" value="{{ $f->exists ? $f->parent_id : $in }}">@endif
    <label class="ops-f wide">Description<input class="form-control" name="description" value="{{ $f->description }}" maxlength="500"></label>
    @if(auth()->user()->isSuper())<label class="form-check wide"><input type="checkbox" name="restricted" value="1" @checked($f->restricted)> Closed: only people and roles with a rule for this folder can open it</label>@endif
    <div><button class="btn btn-primary">{{ $f->exists ? 'Save folder' : 'Add folder' }}</button></div></form>
