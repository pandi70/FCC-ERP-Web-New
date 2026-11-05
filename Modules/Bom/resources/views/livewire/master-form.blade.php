@php
    $f = $form;
    $grid = 'display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:12px 16px';
    $select = function (string $model, array $options, string $placeholder = '—') {
        $html = '<select class="form-control" wire:model.live="'.$model.'"><option value="">'.e($placeholder).'</option>';
        foreach ($options as $value => $label) {
            $html .= '<option value="'.e($value).'">'.e($label).'</option>';
        }

        return $html.'</select>';
    };
@endphp
<div>
    <div class="toolbar" style="margin-bottom:16px">
        <a href="{{ route('bom.'.$master) }}" class="btn btn-outline btn-sm"><i class="fa-solid fa-arrow-left"></i> Back to {{ strtolower($def['label']) }}</a>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $errors->first() }}</div>
    @endif

    <div class="card">
        <div class="card-header">
            <h2><i class="{{ $def['icon'] }}"></i>{{ $editing ? 'Modify '.strtolower($def['singular']) : 'New '.strtolower($def['singular']) }}</h2>
            @if ($preview)
                <span class="badge badge-blue" style="font-size:.8rem">Will be created as <strong>{{ $preview }}</strong></span>
            @elseif ($editing)
                <span class="badge badge-gray" style="font-size:.8rem">{{ $code ?? ($f['part_number'] ?? $f['part_code'] ?? $f['mat_code'] ?? '') }}</span>
            @endif
        </div>
        <div class="card-body">

            {{-- ───────────── Part code ───────────── --}}
            @if ($type === 'part-codes')
                @unless ($editing)
                    <div style="{{ $grid }};margin-bottom:12px">
                        @if ($f['kind'] === 'product')
                            <div class="form-group"><label>Part group *</label>{!! $select('form.part_group', $partGroups) !!}@error('form.part_group')<span class="error">{{ $message }}</span>@enderror</div>
                            <div class="form-group"><label>Component table (Brisch key) *</label>{!! $select('form.component_table', $componentTables, ($f['part_group'] ?? '') === '' ? 'Choose the part group first' : '—') !!}@error('form.component_table')<span class="error">{{ $message }}</span>@enderror</div>
                            <div class="form-group"><label>Brisch ext 1</label><input type="text" class="form-control" maxlength="5" wire:model.live.debounce.400ms="form.ext1"></div>
                            <div class="form-group"><label>Brisch ext 2</label><input type="text" class="form-control" maxlength="5" wire:model.live.debounce.400ms="form.ext2"></div>
                            <div class="form-group"><label>Actual part code (blank = suggested)</label><input type="text" class="form-control" maxlength="18" wire:model="form.part_code" placeholder="{{ $preview }}">@error('form.part_code')<span class="error">{{ $message }}</span>@enderror</div>
                        @elseif ($f['kind'] === 'resource')
                            <div class="form-group"><label>Resource category / sub category *</label>{!! $select('form.resource_table', $resourceTables) !!}@error('form.resource_table')<span class="error">{{ $message }}</span>@enderror</div>
                        @else
                            <div class="form-group"><label>Customer *</label>{!! $select('form.customer', $customers) !!}@error('form.customer')<span class="error">{{ $message }}</span>@enderror</div>
                        @endif
                    </div>
                @endunless
                @if ($f['kind'] === 'customer')
                    <div style="{{ $grid }};margin-bottom:12px">
                        <div class="form-group"><label>Customer part number *</label><input type="text" class="form-control" maxlength="28" wire:model="form.customer_part_no">@error('form.customer_part_no')<span class="error">{{ $message }}</span>@enderror</div>
                        <div class="form-group"><label>MRP code</label><input type="text" class="form-control" maxlength="20" wire:model="form.mrp_code"></div>
                        <div class="form-group"><label>Part supplied by</label><input type="text" class="form-control" maxlength="40" wire:model="form.supplied_by"></div>
                    </div>
                @endif
                <div style="{{ $grid }}">
                    <div class="form-group" style="grid-column:1/-1"><label>Description *</label><input type="text" class="form-control" maxlength="100" wire:model="form.description">@error('form.description')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Part type *</label>{!! $select('form.part_type', $partTypes) !!}@error('form.part_type')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Unit of measurement *</label>{!! $select('form.uom', array_combine($units, $units)) !!}@error('form.uom')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Part status *</label>{!! $select('form.part_status', $statuses) !!}</div>
                    <div class="form-group"><label>Part categorization *</label>{!! $select('form.part_category', $categories) !!}</div>
                    <div class="form-group"><label>Reference document</label><input type="text" class="form-control" maxlength="50" wire:model="form.ref_document"></div>
                    <div class="form-group"><label>Issue no</label><input type="text" class="form-control" maxlength="20" wire:model="form.issue_no"></div>
                    <div class="form-group"><label>Estimated weight (kg)</label><input type="number" step="0.001" class="form-control" wire:model="form.weight">@error('form.weight')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Drawing available for the schedule?</label>{!! $select('form.schedule_drawing', ['Yes' => 'Yes', 'No' => 'No']) !!}</div>
                    <div class="form-group" style="grid-column:1/-1"><label>DAC / design inputs</label><input type="text" class="form-control" maxlength="200" wire:model="form.design_input"></div>
                    <div class="form-group" style="grid-column:1/-1"><label>Remarks</label><input type="text" class="form-control" maxlength="50" wire:model="form.special_remarks"></div>
                </div>
                <div class="toolbar" style="margin-top:10px">
                    <label class="form-check"><input type="checkbox" wire:model="form.part_designed"> <span>Part designed</span></label>
                    <label class="form-check"><input type="checkbox" wire:model="form.tooling_pattern_required"> <span>Tooling / pattern required</span></label>
                    <label class="form-check"><input type="checkbox" wire:model="form.rspare"> <span>Recommended spare</span></label>
                </div>
            @endif

            {{-- ───────────── Material code ───────────── --}}
            @if ($type === 'material-codes')
                <div style="{{ $grid }};margin-bottom:12px">
                    <div class="form-group"><label>Category *</label>
                        @if ($editing)
                            <input type="text" class="form-control" value="{{ $f['category'] }} - {{ $flags[$f['category']] ?? '' }}" disabled>
                        @else
                            {!! $select('form.category', collect($flags)->only(array_keys(\Modules\Bom\Services\BomNumbering::MATERIAL_PREFIX))->mapWithKeys(fn ($n, $c) => [$c => $c.' - '.$n])->all()) !!}
                        @endif
                    </div>
                    <div class="form-group"><label>Standard / special *</label>{!! $select('form.std_spl', ['0' => 'Standard', '1' => 'Special']) !!}</div>
                    <div class="form-group"><label>Material code status *</label>{!! $select('form.material_status', ['1' => 'Active', '2' => 'Inactive']) !!}</div>
                </div>
                @if (in_array($panel, ['machined', 'assembly'], true))
                    <p class="muted" style="margin-bottom:8px">{{ $panel === 'assembly' ? 'Trims M/C material codes that make up the assembly (FP1 to FP4).' : 'Raw material codes for this part (RM1 to RM4).' }}</p>
                    <div style="{{ $grid }};margin-bottom:12px">
                        @foreach ([1, 2, 3, 4] as $n)
                            <div class="form-group"><label>{{ $panel === 'assembly' ? 'FP' : 'RM' }}{{ $n }}{{ $n === 1 ? ' *' : '' }}</label>{!! $select('form.sub_material_code'.$n, $subCodes) !!}@error('form.sub_material_code'.$n)<span class="error">{{ $message }}</span>@enderror</div>
                        @endforeach
                        @if ($panel === 'assembly')
                            <div class="form-group"><label>Assembly code</label><input type="text" class="form-control" maxlength="20" wire:model="form.assemblycode"></div>
                        @else
                            <div class="form-group" style="grid-column:1/-1"><label>Special requirements</label><input type="text" class="form-control" maxlength="100" wire:model="form.splrequirement"></div>
                        @endif
                    </div>
                @else
                    <div style="{{ $grid }};margin-bottom:12px">
                        @if ($panel === 'raw')
                            <div class="form-group"><label>Material group</label>{!! $select('form.material_group', $groups) !!}</div>
                        @endif
                        <div class="form-group"><label>Material form</label>{!! $select('form.material_form', $forms) !!}</div>
                        <div class="form-group"><label>Material grade</label>{!! $select('form.material_grade', $grades) !!}</div>
                        @if ($panel === 'raw')
                            <div class="form-group"><label>Base spec</label>{!! $select('form.base_spec', $baseSpecs) !!}</div>
                            <div class="form-group"><label>Chemistry</label>{!! $select('form.chemistry', $chemistry) !!}</div>
                            <div class="form-group"><label>Mechanical</label>{!! $select('form.mechanical', $mechanical) !!}</div>
                            <div class="form-group"><label>Heat treatment</label><input type="text" class="form-control" maxlength="10" wire:model="form.heattreatmentno"></div>
                            <div class="form-group"><label>Test coupon</label><input type="text" class="form-control" maxlength="10" wire:model="form.testcoupon"></div>
                            <div class="form-group"><label>MT / PT</label><input type="text" class="form-control" maxlength="10" wire:model="form.mtpt"></div>
                            <div class="form-group"><label>RT / UT</label><input type="text" class="form-control" maxlength="10" wire:model="form.rtut"></div>
                            <div class="form-group"><label>RT required</label>{!! $select('form.rtreqd', ['1' => 'Yes', '0' => 'No']) !!}</div>
                        @else
                            <div class="form-group"><label>Base spec</label><input type="text" class="form-control" maxlength="150" wire:model="form.base_spec"></div>
                            <div class="form-group"><label>Component group</label>{!! $select('form.componentgrp', $componentGroups) !!}</div>
                            <div class="form-group"><label>Component category</label>{!! $select('form.componentcategory', $componentCategories) !!}</div>
                            <div class="form-group"><label>Product series</label><input type="text" class="form-control" maxlength="40" wire:model="form.productseries1"></div>
                            <div class="form-group"><label>Coating</label><input type="text" class="form-control" maxlength="40" wire:model="form.coating"></div>
                            <div class="form-group"><label>Gasket type</label><input type="text" class="form-control" maxlength="40" wire:model="form.gaskettype"></div>
                        @endif
                    </div>
                    <div style="{{ $grid }};margin-bottom:12px">
                        @foreach (['nace' => 'NACE', 'ped' => 'PED', 'api' => 'API', 'impact_test' => 'Impact test'] as $k => $label)
                            <div class="form-group"><label>{{ $label }}</label>{!! $select('form.'.$k, ['1' => 'Yes', '0' => 'No']) !!}</div>
                        @endforeach
                    </div>
                @endif
                <div style="{{ $grid }}">
                    <div class="form-group" style="grid-column:1/-1"><label>Material description *</label><input type="text" class="form-control" maxlength="150" wire:model="form.description">@error('form.description')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group" style="grid-column:1/-1"><label>Additional description</label><input type="text" class="form-control" maxlength="150" wire:model="form.add_description"></div>
                    <div class="form-group"><label>Reference document</label><input type="text" class="form-control" maxlength="50" wire:model="form.ref_docs"></div>
                    <div class="form-group"><label>Issue no</label><input type="text" class="form-control" maxlength="20" wire:model="form.issue_no"></div>
                    <div class="form-group" style="grid-column:span 2"><label>Remarks</label><input type="text" class="form-control" maxlength="255" wire:model="form.special_remarks"></div>
                </div>
            @endif

            {{-- ───────────── Part number ───────────── --}}
            @if ($type === 'part-numbers')
                <div style="{{ $grid }};margin-bottom:12px">
                    <div class="form-group"><label>Part code *</label>
                        <input type="text" class="form-control" wire:model.live.debounce.500ms="form.part_code" @disabled($editing)>
                        @if ($partCodeRow)<small class="muted">{{ $partCodeRow->description }} &middot; type {{ $partCodeRow->part_type }} &middot; {{ $partCodeRow->approval_status }}</small>@elseif (($f['part_code'] ?? '') !== '' && ! $editing)<small class="error">Not in the part code master</small>@endif
                        @error('form.part_code')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Material code * (000 = none)</label>
                        <input type="text" class="form-control" wire:model.live.debounce.500ms="form.mat_code" @disabled($editing)>
                        @if ($matCodeRow)<small class="muted">{{ $matCodeRow->description }} &middot; {{ $matCodeRow->approval_status }}</small>@elseif (($f['mat_code'] ?? '') !== '' && $f['mat_code'] !== '000' && ! $editing)<small class="error">Not in the material code master</small>@endif
                        @error('form.mat_code')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Batch code (project specific)</label>
                        @if ($editing)<input type="text" class="form-control" value="{{ $f['batch_code'] }}" disabled>@else{!! $select('form.batch_code', collect($batchCodes)->map(fn ($d, $c) => $c.' - '.\Illuminate\Support\Str::limit((string) $d, 50))->all(), 'None') !!}@endif
                        @error('form.batch_code')<span class="error">{{ $message }}</span>@enderror</div>
                </div>
                <div style="{{ $grid }}">
                    <div class="form-group" style="grid-column:1/-1"><label>Description *</label><input type="text" class="form-control" maxlength="100" wire:model="form.description">@error('form.description')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Part type *</label>{!! $select('form.part_type', $partTypes) !!}@error('form.part_type')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Part category *</label>{!! $select('form.part_category', $categories) !!}</div>
                    <div class="form-group"><label>Part status *</label>{!! $select('form.part_status', $pnStatuses) !!}</div>
                    <div class="form-group"><label>Unit *</label>{!! $select('form.uom', array_combine($units, $units)) !!}@error('form.uom')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Estimated cost *</label><input type="number" step="0.01" class="form-control" wire:model="form.estimated_cost">@error('form.estimated_cost')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Batch size *</label><input type="number" step="1" class="form-control" wire:model="form.batch_size">@error('form.batch_size')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Recommended stock / re-order qty *</label><input type="number" step="1" class="form-control" wire:model="form.recommended_stock">@error('form.recommended_stock')<span class="error">{{ $message }}</span>@enderror</div>
                    <div class="form-group"><label>Estimated weight (kg)</label><input type="number" step="0.001" class="form-control" wire:model="form.estimated_weight"></div>
                    <div class="form-group"><label>Certification</label>{!! $select('form.cert_code', $certifications) !!}</div>
                    <div class="form-group"><label>TPI</label>{!! $select('form.tpi_code', $tpis) !!}</div>
                    <div class="form-group" style="grid-column:1/-1"><label>Remarks {{ ($f['part_category'] ?? '0') !== '0' ? '* (special category)' : '' }}</label><input type="text" class="form-control" maxlength="255" wire:model="form.special_remarks">@error('form.special_remarks')<span class="error">{{ $message }}</span>@enderror</div>
                </div>
                <label class="form-check" style="margin-top:10px"><input type="checkbox" wire:model="form.rec_spare"> <span>Recommended spare</span></label>
            @endif

            {{-- ───────────── Batch code lines ───────────── --}}
            @if ($type === 'batch-codes')
                @if ($editing)<p class="muted" style="margin-bottom:10px">Saving stores a new revision of {{ $code }}; earlier revisions are kept.</p>@endif
                <table class="list">
                    <thead><tr><th class="num">S.no</th><th>Description *</th><th>Reference docs</th><th>Issue no</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($items as $i => $item)
                        <tr wire:key="line-{{ $i }}">
                            <td class="num">{{ $i + 1 }}</td>
                            <td><input type="text" class="form-control" wire:model="items.{{ $i }}.description">@error("items.$i.description")<span class="error">{{ $message }}</span>@enderror</td>
                            <td><input type="text" class="form-control" wire:model="items.{{ $i }}.ref_docs" placeholder="batch code"></td>
                            <td><input type="text" class="form-control" style="max-width:90px" wire:model="items.{{ $i }}.issue_no"></td>
                            <td><button type="button" class="btn btn-sm btn-outline" wire:click="removeItem({{ $i }})" title="Remove"><i class="fa-solid fa-xmark"></i></button></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                <button type="button" class="btn btn-outline btn-sm" style="margin-top:8px" wire:click="addItem"><i class="fa-solid fa-plus"></i> Add line</button>
            @endif

            {{-- ───────────── Tree / cluster ───────────── --}}
            @if (in_array($type, ['trees', 'clusters'], true))
                <div class="form-group" style="max-width:420px;margin-bottom:12px">
                    <label>Top part number * ({{ $type === 'trees' ? 'M or A part' : 'X part' }})</label>
                    <input type="text" class="form-control" wire:model.live.debounce.500ms="parent">
                    @if (isset($pn[trim($parent)]))<small class="muted">{{ $pn[trim($parent)]->description }} &middot; type {{ $pn[trim($parent)]->part_type }}</small>@endif
                    @error('parent')<span class="error">{{ $message }}</span>@enderror
                </div>
                <table class="list">
                    <thead><tr><th class="num">Order</th><th>Child part number *</th><th>Description</th><th class="num">Qty *</th><th class="num">Lead days</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($items as $i => $item)
                        <tr wire:key="item-{{ $i }}">
                            <td class="num">{{ $i + 1 }}</td>
                            <td><input type="text" class="form-control" wire:model.live.debounce.500ms="items.{{ $i }}.child_part_number">@error("items.$i.child_part_number")<span class="error">{{ $message }}</span>@enderror</td>
                            <td>{{ $pn[trim((string) $item['child_part_number'])]->description ?? '' }}</td>
                            <td><input type="number" step="0.001" class="form-control" style="max-width:100px" wire:model="items.{{ $i }}.qty">@error("items.$i.qty")<span class="error">{{ $message }}</span>@enderror</td>
                            <td><input type="number" class="form-control" style="max-width:90px" wire:model="items.{{ $i }}.lead_days"></td>
                            <td><button type="button" class="btn btn-sm btn-outline" wire:click="removeItem({{ $i }})" title="Remove"><i class="fa-solid fa-xmark"></i></button></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                @error('items')<span class="error">{{ $message }}</span>@enderror
                <button type="button" class="btn btn-outline btn-sm" style="margin-top:8px" wire:click="addItem"><i class="fa-solid fa-plus"></i> Add child</button>
            @endif
        </div>
    </div>

    <div class="toolbar" style="justify-content:flex-end;margin-top:12px">
        <a href="{{ route('bom.'.$master) }}" class="btn btn-outline">Cancel</a>
        <button type="button" class="btn btn-accent" wire:click="save" wire:loading.attr="disabled">
            <i class="fa-solid fa-floppy-disk"></i> {{ ($def['approval'] ?? false) ? 'Save and issue for approval' : 'Save' }}
        </button>
    </div>
</div>
