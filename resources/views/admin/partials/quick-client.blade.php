<dialog class="dlg" id="quick-client" aria-labelledby="qc-h" data-lenis-prevent>
    <form method="POST" action="{{ route('admin.work.store', 'clients') }}">
        @csrf <input type="hidden" name="keep_both" value="">
        <div class="dlg-head"><h2 id="qc-h">New client</h2><button type="button" class="icon-btn" data-close aria-label="Close"><x-icon name="x" :size="17"/></button></div>
        <div class="alert alert-danger" data-error role="alert" hidden></div>
        <div class="dlg-same" data-same role="alert" hidden><b></b><div class="row"><button type="button" class="btn btn-primary btn-sm" data-use>Use the existing client</button><button type="button" class="btn btn-ghost btn-sm" data-keep>Add as a separate client</button></div></div>
        <div class="form-grid" style="row-gap:0">
            @foreach(['name' => ['Name', 'text'], 'company' => ['Company', 'text'], 'email' => ['Email', 'email'], 'phone' => ['Phone', 'tel']] as $k => [$l, $t])
            <div class="form-group"><label class="form-label" for="qc-{{ $k }}">{{ $l }} @if($k === 'name')<span class="req">*</span>@endif</label><input class="form-control" id="qc-{{ $k }}" type="{{ $t }}" name="{{ $k }}" @required($k === 'name') autocomplete="off"></div>
            @endforeach
        </div>
        <div class="form-group"><label class="form-label" for="qc-address">Address</label><textarea class="form-control" id="qc-address" name="address" rows="2" style="min-height:74px"></textarea></div>
        <div class="row"><button class="btn btn-primary" data-save>Save client</button><button type="button" class="btn btn-ghost" data-close>Cancel</button></div>
    </form>
</dialog>
