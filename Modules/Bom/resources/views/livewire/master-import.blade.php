@php
    $def = $masters[$master];
@endphp
<div>
    @error('file') <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div> @enderror
    @error('list') <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</div> @enderror

    @if ($result)
        <div class="alert alert-success" style="display:block">
            <i class="fa-solid fa-circle-check"></i>
            <strong>{{ $result['source'] }}</strong> imported into {{ strtolower($masters[$result['master']]['label']) }}:
            {{ number_format($result['rows']) }} row(s), {{ number_format($result['created']) }} created, {{ number_format($result['updated']) }} updated,
            {{ number_format($result['skipped']) }} skipped{{ $result['truncated'] ? ', '.number_format($result['truncated']).' over-long value(s) shortened' : '' }}.
            <a href="{{ route('bom.'.$result['master']) }}">Open the list</a>
            @if ($result['errors'])
                <ul style="margin:8px 0 0 18px">@foreach ($result['errors'] as $e)<li>{{ $e }}</li>@endforeach</ul>
            @endif
        </div>
    @endif

    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-file-import"></i>Import old BOM data</h2></div>
        <div class="card-body">
            <div class="form-grid" style="grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:14px">
                <div class="form-group"><label>Master</label>
                    <select class="form-control" wire:model.live="master">
                        @foreach ($masters as $key => $m)<option value="{{ $key }}">{{ $m['label'] }}</option>@endforeach
                    </select></div>
                @if ($master === 'reference')
                    <div class="form-group"><label>Reference list *</label>
                        <select class="form-control" wire:model="list"><option value="">—</option>
                            @foreach ($def['lists'] as $key => $l)<option value="{{ $key }}">{{ $l[0] }} ({{ $l[1] }})</option>@endforeach
                        </select></div>
                @endif
                <div class="form-group"><label>Export file (Excel or CSV, up to {{ $limitMb }} MB on this server)</label>
                    <input type="file" class="form-control" wire:model="file" accept=".xlsx,.xls,.csv,.txt"></div>
            </div>
            <div class="toolbar" style="justify-content:flex-end;margin-top:8px">
                <span class="muted" wire:loading wire:target="import">Importing, please wait…</span>
                <button type="button" class="btn btn-accent" wire:click="import" wire:loading.attr="disabled" @disabled(! $file)><i class="fa-solid fa-upload"></i> Import</button>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-circle-info"></i>How to export from the old database</h2></div>
        <div class="card-body">
            <p>In SQL Server Management Studio run <code>SELECT * FROM</code> the table below, right-click the results and choose <em>Save Results As…</em> (CSV),
                or <em>Copy with Headers</em> and paste into Excel. Row 1 must have the old column names. Records are inserted or updated by
                <strong>{{ implode(' + ', $def['key']) }}</strong>, so the same file can be loaded again.
                @isset($def['replace']) All rows of each {{ strtolower($def['singular']) }} in the file replace the rows already stored for it. @endisset</p>
            <table class="list" style="margin-top:10px">
                <thead><tr><th>Old table</th><th>Columns kept as fields</th></tr></thead>
                <tbody>
                @if ($master === 'reference')
                    @foreach ($def['lists'] as $l)
                        <tr><td class="strong">{{ $l[1] }}</td><td>{{ $l[2] }} (code), {{ $l[3] }} (name); other columns are kept as extra data</td></tr>
                    @endforeach
                @else
                    @foreach ($def['sources'] as $table => $map)
                        <tr><td class="strong">{{ $table }}</td><td class="muted">{{ implode(', ', array_keys($map)) }}; other columns are kept as extra data</td></tr>
                    @endforeach
                @endif
                </tbody>
            </table>
            <p class="muted" style="margin-top:10px">Very large tables (for example PartNumDetailMaster) are quicker from the server:
                <code>php artisan bom:import {{ $master }} D:\exports\{{ array_key_first($def['sources'] ?? []) ?? 'PartCodePinMaster' }}.csv{{ $master === 'reference' ? ' --list=pin' : '' }}</code></p>
        </div>
    </div>
</div>
