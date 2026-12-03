<?php

namespace App\Domain\Companies\Import;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;

/** Keeps a huge sheet out of memory, and remembers that rows were left out so the file is refused, never cut. */
final class CompanySheetFilter implements IReadFilter
{
    public bool $overflowed = false;

    public function __construct(private readonly int $rows, private readonly int $columns) {}

    /** The parameters are untyped in this PhpSpreadsheet version's interface. */
    public function readCell($columnAddress, $row, $worksheetName = ''): bool
    {
        if ($row > $this->rows) {
            $this->overflowed = true;

            return false;
        }

        return Coordinate::columnIndexFromString($columnAddress) <= $this->columns;
    }
}
