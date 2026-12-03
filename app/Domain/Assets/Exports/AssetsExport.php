<?php

namespace App\Domain\Assets\Exports;

use App\Support\ExportHeader;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class AssetsExport implements FromCollection, WithCustomStartCell, WithEvents, WithHeadings, WithMapping
{
    use ExportHeader;

    public function __construct(private readonly Collection $assets) {}

    public function collection(): Collection
    {
        return $this->assets;
    }

    public function headings(): array
    {
        return ['ID', 'Name', 'Type', 'Capacity', 'Affiliation', 'Status', 'Project', 'Created At'];
    }

    public function map($asset): array
    {
        return [
            $asset->id,
            $asset->name,
            $asset->asset_type,
            $asset->capacityCategory?->name,
            $asset->affiliation === 'gcm' ? 'GCM' : ($asset->contractor?->name ?? $asset->affiliation),
            $asset->operational_status,
            $asset->project?->name,
            $asset->created_at,
        ];
    }
}
