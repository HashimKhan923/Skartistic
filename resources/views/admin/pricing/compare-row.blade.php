<tr data-row>
    <td><input class="form-control" name="rows[{{ $i }}][label]" value="{{ $row['label'] }}" maxlength="120" aria-label="Feature"></td>
    @foreach($plans as $plan)<td><input class="form-control" name="rows[{{ $i }}][values][{{ $plan->id }}]" value="{{ $row['values'][$plan->id] ?? 'no' }}" maxlength="120" aria-label="{{ $plan->name }}"></td>@endforeach
    <td><input type="checkbox" name="rows[{{ $i }}][highlight]" value="1" @checked($row['highlight']) aria-label="Highlight this row" style="width:20px;height:20px;accent-color:var(--p)"></td>
    <td><div class="row" style="flex-wrap:nowrap;gap:6px"><button type="button" class="icon-btn" data-move="up" aria-label="Move up"><x-icon name="chevron-down" :size="16" class="flip"/></button><button type="button" class="icon-btn" data-move="down" aria-label="Move down"><x-icon name="chevron-down" :size="16"/></button><button type="button" class="icon-btn danger" data-remove aria-label="Remove"><x-icon name="trash" :size="16"/></button></div></td>
</tr>
