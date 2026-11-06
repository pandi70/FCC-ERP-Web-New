<div>
    @can('quality.coc')
        <div class="card">
            <div class="card-header"><h2><i class="fa-solid fa-certificate"></i>New Certificate of Conformity</h2></div>
            <div class="card-body">
                @if ($notice)<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ $notice }}</div>@endif
                @error('coc')<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div>@enderror
                <div class="fgrid">
                    <div class="form-group"><label>Serial number</label><input type="text" class="form-control" wire:model="serial" wire:keydown.enter="find">@error('serial')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Part number contains</label><input type="text" class="form-control" wire:model="partFilter"></div>
                    <div class="form-group"><label>BOM</label><select class="form-control" wire:model="bomKind"><option value="general">General</option><option value="detailed">Detailed</option></select></div>
                    <div class="form-group" style="align-self:end"><button type="button" class="btn btn-outline" wire:click="find"><i class="fa-solid fa-magnifying-glass"></i> Show BOM</button></div>
                </div>
            </div>
            @if ($bom !== [])
                <div class="table-wrap"><table class="list">
                    <thead><tr><th></th><th>Part number</th><th>Description</th><th class="num">Qty</th></tr></thead>
                    <tbody>@foreach ($bom as $i => $l)
                        <tr wire:key="bom-{{ $i }}"><td><input type="checkbox" wire:model="picked.{{ $i }}" aria-label="Pick {{ $l['part_number'] }}"></td><td class="strong">{{ $l['part_number'] }}</td><td>{{ $l['description'] }}</td><td class="num">{{ (float) $l['qty'] }}</td></tr>
                    @endforeach</tbody>
                </table></div>
                <div class="card-footer"><button type="button" class="btn btn-outline" wire:click="add"><i class="fa-solid fa-plus"></i> Add picked parts</button></div>
            @endif
        </div>

        @if ($cart !== [])
            <div class="card" style="margin-top:14px">
                <div class="card-header"><h2><i class="fa-solid fa-list-check"></i>Certificate parts ({{ count($cart) }})</h2></div>
                <div class="card-body"><div class="fgrid">
                    <div class="form-group"><label>Work order</label><input type="text" class="form-control" value="{{ $head['wo_no'] }}" disabled></div>
                    <div class="form-group"><label>Type</label><select class="form-control" wire:model="head.coc_type">@foreach ($types as $k => $t)<option value="{{ $k }}">{{ $t }}</option>@endforeach</select>@error('head.coc_type')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Customer</label><input type="text" class="form-control" wire:model="head.customer" maxlength="150"></div>
                    <div class="form-group"><label>Project</label><input type="text" class="form-control" wire:model="head.project" maxlength="150"></div>
                    <div class="form-group"><label>Customer PO</label><input type="text" class="form-control" wire:model="head.customer_po" maxlength="100"></div>
                </div></div>
                <div class="table-wrap"><table class="list">
                    <thead><tr><th>Serial</th><th>Part number</th><th>Description</th><th>Qty</th><th>Heat number</th><th></th></tr></thead>
                    <tbody>@foreach ($cart as $i => $l)
                        <tr wire:key="cart-{{ $i }}"><td>{{ $l['serial_no'] }}</td><td class="strong">{{ $l['part_number'] }}</td><td>{{ $l['description'] }}</td>
                            <td><input type="number" step="0.001" min="0" class="form-control" style="max-width:110px" wire:model="cart.{{ $i }}.qty">@error("cart.{$i}.qty")<span class="error">{{ $message }}</span>@enderror</td>
                            <td><input type="text" class="form-control" style="max-width:170px" maxlength="60" wire:model="cart.{{ $i }}.heat_no"></td>
                            <td><button type="button" class="btn-link" wire:click="remove({{ $i }})" aria-label="Remove {{ $l['part_number'] }}"><i class="fa-solid fa-xmark"></i></button></td></tr>
                    @endforeach</tbody>
                </table></div>
                <div class="card-footer"><button type="button" class="btn btn-primary" wire:click="save"><i class="fa-solid fa-floppy-disk"></i> Save certificate</button></div>
            </div>
        @endif
    @endcan

    <div class="card" style="margin-top:14px">
        <div class="card-header"><h2><i class="fa-solid fa-certificate"></i>Certificates</h2>
            <div class="toolbar"><input type="text" class="form-control" placeholder="COC, serial or work order" wire:model.live.debounce.300ms="search"></div></div>
        <div class="table-wrap"><table class="list">
            <thead><tr><th>COC</th><th>Date</th><th>Work order</th><th>Serial</th><th>Customer</th><th>Type</th><th></th></tr></thead>
            <tbody>
            @forelse ($list as $c)
                <tr wire:key="coc-{{ $c->id }}"><td class="strong">COC/{{ $c->coc_no }}</td><td>{{ \Illuminate\Support\Carbon::parse($c->coc_date)->format('d-m-Y') }}</td><td>{{ $c->wo_no }}</td><td>{{ $c->serial_no }}</td><td>{{ $c->customer }}</td><td>{{ $types[$c->coc_type] ?? '' }}</td>
                    <td><a href="{{ route('quality.cocs.print', $c->id) }}" target="_blank" class="btn-link"><i class="fa-solid fa-print"></i> Print</a></td></tr>
            @empty
                <tr><td colspan="7"><div class="empty-state"><i class="fa-solid fa-certificate"></i>No certificates yet.</div></td></tr>
            @endforelse
            </tbody>
        </table></div>
    </div>
</div>
