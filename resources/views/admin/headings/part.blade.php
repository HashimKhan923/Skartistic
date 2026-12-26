@php $mode = $color === 'accent' ? 'accent' : ($color ? 'custom' : ''); @endphp
<div class="h-part" data-row>
    <input class="form-control" data-text name="parts[{{ $i }}][text]" value="{{ rtrim($text) }}" maxlength="160" required placeholder="Words" aria-label="Words">
    <select class="form-control" data-mode aria-label="Colour">
        <option value="" @selected($mode === '')>Normal</option><option value="accent" @selected($mode === 'accent')>Brand</option><option value="custom" @selected($mode === 'custom')>Pick colour</option>
    </select>
    <input type="color" class="swatch" value="{{ $mode === 'custom' ? $color : '#6756e8' }}" aria-label="Pick colour" @if($mode !== 'custom') hidden @endif>
    <input type="hidden" data-color name="parts[{{ $i }}][color]" value="{{ $color }}">
    <label class="form-check" title="Add a space after this part"><input type="checkbox" data-space name="parts[{{ $i }}][space]" value="1" @checked($space)> <span>Space after</span></label>
    <button type="button" class="icon-btn danger" data-remove aria-label="Remove part"><x-icon name="trash" :size="16"/></button>
</div>
