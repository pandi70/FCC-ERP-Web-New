<?php

namespace Modules\Bom\Livewire;

use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Modules\Bom\Services\MasterImporter;
use Modules\Bom\Support\BomMasters;

/** Load an old BOM master table from an SSMS export (Excel or CSV, old column names in row 1). */
class MasterImport extends Component
{
    use WithFileUploads;

    #[Url]
    public string $master = 'part-codes';

    public string $list = '';

    public $file = null;

    /** @var array<string, mixed>|null */
    public ?array $result = null;

    public function mount(): void
    {
        Gate::authorize('bom.masters.import');
        if (! BomMasters::exists($this->master) || isset(BomMasters::definition($this->master)['variant_of'])) {
            $this->master = 'part-codes';
        }
    }

    public function import(MasterImporter $importer): void
    {
        Gate::authorize('bom.masters.import');
        $this->validate([
            'master' => ['required', 'in:'.implode(',', array_keys(BomMasters::importable()))],
            'list' => [$this->master === 'reference' ? 'required' : 'nullable', 'string'],
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:51200'],
        ], [], ['file' => 'export file', 'list' => 'reference list']);

        @set_time_limit(600);
        $this->result = $importer->import($this->master, $this->file->getRealPath(), $this->list ?: null, $this->file->getClientOriginalExtension());
        $this->result['master'] = $this->master;
        $this->file = null;
    }

    public function render(): View
    {
        $bytes = fn (string $v) => (int) $v * match (strtoupper(substr(trim($v), -1))) {
            'G' => 1024 ** 3, 'M' => 1024 ** 2, 'K' => 1024, default => 1
        };
        $limit = min($bytes((string) ini_get('upload_max_filesize')), $bytes((string) ini_get('post_max_size')), 50 * 1024 ** 2);

        return view('bom::livewire.master-import', ['masters' => BomMasters::importable(), 'limitMb' => round($limit / 1024 ** 2, 1)]);
    }
}
