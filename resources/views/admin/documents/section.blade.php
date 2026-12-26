<div class="ed-section" data-row>
    <div class="row" style="flex-wrap:nowrap"><input class="form-control grow" name="data[sections][{{ $i }}][heading]" value="{{ $s['heading'] ?? '' }}" placeholder="Section heading" aria-label="Section heading"><button type="button" class="icon-btn" data-move="up" aria-label="Move up"><x-icon name="chevron-down" :size="16" class="flip"/></button><button type="button" class="icon-btn danger" data-remove aria-label="Remove section"><x-icon name="trash" :size="16"/></button></div>
    <textarea class="form-control" name="data[sections][{{ $i }}][body]" rows="4" aria-label="Section text" placeholder="Start a line with - for a list">{{ $s['body'] ?? '' }}</textarea>
</div>
