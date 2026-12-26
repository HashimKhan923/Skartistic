<div class="form-grid">
    <div class="form-group"><label class="form-label">Name <span class="req">*</span></label><input class="form-control" name="name" value="{{ $item?->name }}" required></div>
    <div class="form-group"><label class="form-label">Subtitle</label><input class="form-control" name="subtitle" value="{{ $item?->subtitle }}" placeholder="Verified profile"></div>
    <div class="form-group"><label class="form-label">Logo {{ $item ? '(leave empty to keep)' : '' }} @if(!$item)<span class="req">*</span>@endif</label><input class="form-control" type="file" name="logo" accept=".png,.jpg,.jpeg,.webp,.svg" @required(!$item)></div>
    <div class="form-group"><label class="form-label">Link (optional)</label><input class="form-control" type="url" name="url" value="{{ $item?->url }}" placeholder="https://"></div>
    <div class="form-group"><label class="form-label">Group</label><select class="form-control" name="trust_group_id">@foreach($groups as $g)<option value="{{ $g->id }}" @selected($g->id === ($item->trust_group_id ?? $group->id))>{{ $g->title }}</option>@endforeach</select></div>
    <div class="form-group"><label class="form-label">Order</label><input class="form-control" type="number" name="sort_order" value="{{ $item->sort_order ?? $group->items->count() }}"></div>
</div>
<label class="toggle" style="margin-bottom:18px"><input type="checkbox" name="is_published" value="1" @checked($item->is_published ?? true)><i></i> Show on website</label>
