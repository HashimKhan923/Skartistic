<div class="q-row" data-row>
    <input class="form-control" name="{{ $field }}[{{ $i }}][name]" value="{{ $row['name'] }}" placeholder="{{ $example }}" maxlength="80" aria-label="Name">
    <input class="form-control" type="number" step="any" min="0" name="{{ $field }}[{{ $i }}][price]" value="{{ $row['price'] }}" placeholder="Price" aria-label="Price">
    @if($field === 'options')<label class="form-check" title="Already ticked when a visitor opens it"><input type="checkbox" name="options[{{ $i }}][on]" value="1" @checked($row['on'] ?? false)> <span>Ticked</span></label>@endif
    <button type="button" class="icon-btn danger" data-remove aria-label="Remove"><x-icon name="trash" :size="16"/></button>
</div>
