<?php

namespace App\Domain\Facilities\Exports;

use App\Support\ExportHeader;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class FacilitiesExport implements FromCollection, WithCustomStartCell, WithEvents, WithHeadings, WithMapping
{
    use ExportHeader;

    public function __construct(private readonly Collection $facilities) {}

    public function collection(): Collection
    {
        return $this->facilities;
    }

    public function headings(): array
    {
        return ['ID', 'Name', 'Prefix', 'Environmental Service', 'Recycling Efficiency (%)', 'Status', 'Created At'];
    }

    public function map($facility): array
    {
        return [
            $facility->code,
            $facility->name,
            $facility->prefix,
            $facility->environmental_service,
            $facility->recycling_efficiency,
            $facility->operational_status,
            $facility->created_at,
        ];
    }
}
