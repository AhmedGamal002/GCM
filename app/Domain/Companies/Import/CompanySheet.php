<?php

namespace App\Domain\Companies\Import;

use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;
use Throwable;
use ZipArchive;

/**
 * The Excel sheet of "add client companies from a file": the template, the rejected-rows file (same shape, so it can
 * be corrected and uploaded again) and reading an uploaded sheet back into plain strings. The columns are the text
 * fields of the create form (FRD §1.11.2); the logo and the three attachments are added later from the edit page.
 *
 * Headings sit on row 1 and are matched by name in either language, so an Arabic template can be uploaded from an
 * English interface. Nothing here validates a value — that is CompanyImport, with the form's own rules.
 */
final class CompanySheet
{
    /** Most companies one file may add. */
    public const MAX_ROWS = 500;

    /** Sheet rows looked at (blank ones included) before the file is refused as too long. */
    private const SCAN_ROWS = 5000;

    private const SCAN_COLUMNS = 40;

    /** An .xlsx is a zip: refuse one that unpacks to more than this before the reader loads it into memory. */
    private const MAX_UNPACKED_BYTES = 20 * 1024 * 1024;

    /** field => [heading, type]; the order is the template's column order. */
    private const COLUMNS = [
        'name' => ['Company name', 'text'],
        'prefix' => ['Short name', 'text'],
        'business_sector' => ['Business sector', 'text'],
        'phone' => ['Phone', 'text'],
        'email' => ['Email', 'text'],
        'address' => ['Address', 'text'],
        'location_url' => ['Location (map link)', 'text'],
        'operational_status' => ['Operational status', 'status'],
        'contract_number' => ['Contract No.', 'text'],
        'contract_start_date' => ['Contract start date', 'date'],
        'contract_end_date' => ['Contract end date', 'date'],
        'cr_number' => ['Commercial registration No.', 'text'],
        'tax_number' => ['Tax registration No.', 'text'],
        'additional_data' => ['Additional Data', 'text'],
    ];

    private const REQUIRED = ['name', 'prefix'];

    /**
     * Row 2 of the template, showing how each column is written. It is never added: a row still carrying this name and
     * short name is skipped on reading, so a user who leaves it in place gets no made-up company (companies can't be
     * deleted).
     */
    private const EXAMPLE = [
        'name' => 'Example company',
        'prefix' => 'XYZ',
        'business_sector' => 'Construction',
        'phone' => '0500000000',
        'email' => 'info@example.com',
        'address' => 'Riyadh, Al Olaya district',
        'location_url' => 'https://maps.google.com/?q=24.7136,46.6753',
        'operational_status' => 'Active',
        'contract_number' => '1001',
        'contract_start_date' => '2026-01-01',
        'contract_end_date' => '2026-12-31',
        'cr_number' => '1010101010',
        'tax_number' => '300000000000003',
        'additional_data' => 'Any notes about the company',
    ];

    /** The example cells written in the reader's language; the others are the same in both. */
    private const EXAMPLE_TRANSLATED = ['name', 'business_sector', 'address', 'operational_status', 'additional_data'];

    /** The extra last column of the rejected-rows file; ignored when that file is uploaded again. */
    private const REASON = 'Reason';

    /** @return list<array{key: string, label: string, required: bool}> in the reader's language */
    public static function columns(): array
    {
        return array_map(fn (string $key) => [
            'key' => $key,
            'label' => __(self::COLUMNS[$key][0]),
            'required' => in_array($key, self::REQUIRED, true),
        ], array_keys(self::COLUMNS));
    }

    /** The template (headings and the example row), as the bytes of an .xlsx file. */
    public static function template(): string
    {
        $example = self::EXAMPLE;
        foreach (self::EXAMPLE_TRANSLATED as $key) {
            $example[$key] = __($example[$key]);
        }

        return self::write([['data' => $example, 'errors' => []]], false);
    }

    /**
     * The refused rows with why each one was refused.
     *
     * @param  list<array{data: array<string, string>, errors: list<string>}>  $rows
     */
    public static function rejected(array $rows): string
    {
        return self::write($rows, true);
    }

    /**
     * The filled rows of the first sheet. `errors` holds what could not be read from the cells themselves (a formula,
     * a number too long to have survived Excel, a date written as free text).
     *
     * @return list<array{row: int, data: array<string, string>, errors: list<string>}>
     */
    public static function read(string $path): array
    {
        self::assertReadableArchive($path);

        $filter = new CompanySheetFilter(self::SCAN_ROWS, self::SCAN_COLUMNS);

        try {
            $reader = new XlsxReader;
            $reader->setReadDataOnly(true);
            $reader->setReadEmptyCells(false);
            $reader->setReadFilter($filter);
            $reader->setLoadSheetsOnly([$reader->listWorksheetNames($path)[0]]);
            $sheet = $reader->load($path)->getSheet(0);
        } catch (Throwable) {
            self::refuse(__('The file could not be read. Upload an Excel (.xlsx) file built from the template.'));
        }

        if ($filter->overflowed) {
            self::refuse(__('The file has too many rows. One file can add up to :max companies.', ['max' => self::MAX_ROWS]));
        }

        $headings = self::headings($sheet->getCellCollection()->getCoordinates(), $sheet);

        $rows = [];
        $highest = $sheet->getHighestDataRow();
        for ($number = 2; $number <= $highest; $number++) {
            $data = array_fill_keys(array_keys(self::COLUMNS), '');
            $errors = [];
            $filled = false;

            foreach ($headings as $column => $key) {
                if (! $sheet->cellExists($column.$number)) {
                    continue;
                }
                [$value, $error] = self::cell($sheet->getCell($column.$number), self::COLUMNS[$key][1]);
                $data[$key] = $value;
                $filled = $filled || $value !== '';
                if ($error !== null) {
                    $errors[] = __($error, ['field' => __(self::COLUMNS[$key][0])]);
                }
            }

            if (! $filled || self::isExample($data)) {
                continue; // a blank line, or the template's example left as it was
            }

            $rows[] = ['row' => $number, 'data' => $data, 'errors' => $errors];

            if (count($rows) > self::MAX_ROWS) {
                self::refuse(__('The file has too many rows. One file can add up to :max companies.', ['max' => self::MAX_ROWS]));
            }
        }

        if ($rows === []) {
            self::refuse(__('The file has no companies yet. Replace the example row with your data, then upload it again.'));
        }

        return $rows;
    }

    /**
     * @param  list<string>  $coordinates  every filled cell of the sheet
     * @return array<string, string> column letter => field
     */
    private static function headings(array $coordinates, Worksheet $sheet): array
    {
        $names = [];
        foreach (self::COLUMNS as $key => [$label]) {
            foreach ([$key, $label, __($label, [], 'en'), __($label, [], 'ar')] as $name) {
                $names[self::normalizeHeading($name)] = $key;
            }
        }
        $ignored = array_map(self::normalizeHeading(...), [__(self::REASON, [], 'en'), __(self::REASON, [], 'ar')]);

        $headings = [];
        foreach ($coordinates as $coordinate) {
            [$column, $row] = Coordinate::coordinateFromString($coordinate);
            if ((int) $row !== 1) {
                continue;
            }
            $text = self::normalizeHeading((string) self::raw($sheet->getCell($coordinate)));
            if ($text === '' || in_array($text, $ignored, true)) {
                continue;
            }
            if (! isset($names[$text]) || in_array($names[$text], $headings, true)) {
                self::refuse(__('The column ":column" is not part of the template, or is repeated. Download the template and keep its headings.', ['column' => (string) self::raw($sheet->getCell($coordinate))]));
            }
            $headings[$column] = $names[$text];
        }

        foreach (self::REQUIRED as $key) {
            if (! in_array($key, $headings, true)) {
                self::refuse(__('The column ":column" is missing. Download the template and keep its headings.', ['column' => __(self::COLUMNS[$key][0])]));
            }
        }

        return $headings;
    }

    /** @param  array<string, string>  $data */
    private static function isExample(array $data): bool
    {
        $names = [__(self::EXAMPLE['name'], [], 'en'), __(self::EXAMPLE['name'], [], 'ar')];

        return in_array($data['name'], $names, true) && strcasecmp($data['prefix'], self::EXAMPLE['prefix']) === 0;
    }

    private static function normalizeHeading(string $heading): string
    {
        return mb_strtolower(trim(str_replace('*', '', $heading)));
    }

    private static function raw(Cell $cell): mixed
    {
        $value = $cell->getValue();

        return $value instanceof RichText ? $value->getPlainText() : $value;
    }

    /** @return array{0: string, 1: ?string} the cell as a string, and the message key when it can't be used */
    private static function cell(Cell $cell, string $type): array
    {
        $value = self::raw($cell);

        if (is_string($value)) {
            $value = trim($value);
            // Formulas are never calculated and never stored.
            if (str_starts_with($value, '=')) {
                return [$value, 'The ":field" cell holds a formula; type the value itself.'];
            }
            if ($type === 'date' && $value !== '' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                // "03/04/2026" would silently be read month-first.
                return [$value, 'Write ":field" as YYYY-MM-DD, or use an Excel date cell.'];
            }

            return [$value, null];
        }

        if (is_bool($value)) {
            return [$value ? '1' : '0', null];
        }

        if (is_int($value) || is_float($value)) {
            if ($type === 'date') {
                return $value >= 1 && $value <= 2958465
                    ? [ExcelDate::excelToDateTimeObject($value)->format('Y-m-d'), null]
                    : [(string) $value, 'Write ":field" as YYYY-MM-DD, or use an Excel date cell.'];
            }

            if (floor((float) $value) !== (float) $value) {
                return [(string) $value, null];
            }

            // Excel keeps 15 digits: a longer number typed into a number cell has already lost its last digits.
            $digits = sprintf('%.0f', $value);

            return abs((float) $value) < 1e15
                ? [$digits, null]
                : [$digits, 'The number in ":field" is too long for a number cell; format the cell as Text and type it again.'];
        }

        return ['', null];
    }

    private static function assertReadableArchive(string $path): void
    {
        $zip = new ZipArchive;
        $message = __('The file could not be read. Upload an Excel (.xlsx) file built from the template.');

        if ($zip->open($path) !== true) {
            self::refuse($message);
        }

        $unpacked = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $unpacked += $zip->statIndex($i)['size'] ?? 0;
        }
        $isWorkbook = $zip->locateName('xl/workbook.xml') !== false;
        $zip->close();

        if (! $isWorkbook || $unpacked > self::MAX_UNPACKED_BYTES) {
            self::refuse($message);
        }
    }

    private static function refuse(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }

    /** @param  list<array{data: array<string, string>, errors: list<string>}>  $rows */
    private static function write(array $rows, bool $withReason): string
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Companies');
        $sheet->setRightToLeft(app()->getLocale() === 'ar');

        $columns = self::columns();
        $count = count($columns) + ($withReason ? 1 : 0);

        for ($i = 1; $i <= $count; $i++) {
            $letter = Coordinate::stringFromColumnIndex($i);
            $column = $columns[$i - 1] ?? null;
            $heading = $column === null ? __(self::REASON) : $column['label'].($column['required'] ? ' *' : '');

            $type = $column === null ? 'text' : self::COLUMNS[$column['key']][1];
            // Text columns keep phone and registration numbers exactly as typed (leading zeros, long numbers).
            $sheet->getStyle("{$letter}:{$letter}")->getNumberFormat()->setFormatCode($type === 'date' ? 'yyyy-mm-dd' : '@');
            $sheet->getColumnDimension($letter)->setWidth($column === null ? 60 : 24);
            $sheet->setCellValueExplicit("{$letter}1", $heading, DataType::TYPE_STRING);
        }

        $sheet->getStyle('A1:'.Coordinate::stringFromColumnIndex($count).'1')->getFont()->setBold(true);
        $sheet->freezePane('A2');

        foreach ($rows as $index => $row) {
            $values = array_values(array_map(fn (array $c) => $row['data'][$c['key']] ?? '', $columns));
            if ($withReason) {
                $values[] = implode(' — ', $row['errors']);
            }
            foreach ($values as $i => $value) {
                if ($value !== '') {
                    // always a string: nothing from an uploaded file may come back as a live formula
                    $sheet->setCellValueExplicit(Coordinate::stringFromColumnIndex($i + 1).($index + 2), $value, DataType::TYPE_STRING);
                }
            }
        }

        if (! $withReason) {
            // the template's example row reads as a hint, not as data
            $sheet->getStyle('A2:'.Coordinate::stringFromColumnIndex($count).'2')->getFont()->setItalic(true)->getColor()->setRGB('808080');
        }

        $status = Coordinate::stringFromColumnIndex(array_search('operational_status', array_keys(self::COLUMNS), true) + 1);
        $list = (new DataValidation)
            ->setType(DataValidation::TYPE_LIST)
            ->setAllowBlank(true)
            ->setShowDropDown(true)
            ->setFormula1('"'.__('Active').','.__('Deactivated').'"');
        // one row more than the limit: the example row may stay above the user's own
        $sheet->setDataValidation($status.'2:'.$status.(self::MAX_ROWS + 2), $list);

        $sheet->setSelectedCell('A2');

        ob_start();
        (new XlsxWriter($spreadsheet))->save('php://output');
        $bytes = (string) ob_get_clean();
        $spreadsheet->disconnectWorksheets();

        return $bytes;
    }
}
