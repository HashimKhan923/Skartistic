<div class="ed-item" data-row>
    <label class="it-name">Item<input class="form-control" name="data[items][{{ $i }}][name]" value="{{ $item['name'] ?? '' }}" maxlength="255"></label>
    <label class="it-qty">Qty<input class="form-control" type="number" step="any" min="0" name="data[items][{{ $i }}][qty]" value="{{ $item['qty'] ?? '' }}"></label>
    <label class="it-price">Price<input class="form-control" type="number" step="any" min="0" name="data[items][{{ $i }}][price]" value="{{ $item['price'] ?? '' }}"></label>
    <label class="it-details">Description (optional)<textarea class="form-control" name="data[items][{{ $i }}][details]" rows="1" maxlength="2000">{{ $item['details'] ?? '' }}</textarea></label>
    <div class="it-tools"><button type="button" class="icon-btn" data-move="up" aria-label="Move up"><x-icon name="chevron-down" :size="16" class="flip"/></button><button type="button" class="icon-btn" data-move="down" aria-label="Move down"><x-icon name="chevron-down" :size="16"/></button><button type="button" class="icon-btn danger" data-remove aria-label="Remove item"><x-icon name="trash" :size="16"/></button></div>
</div>
