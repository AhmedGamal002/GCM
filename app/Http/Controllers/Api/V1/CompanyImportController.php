<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Companies\Import\CompanyImport;
use App\Domain\Companies\Import\CompanySheet;
use App\Http\Controllers\Controller;
use App\Http\Requests\Companies\ImportCompaniesRequest;
use App\Models\Company;
use Illuminate\Support\Facades\Gate;

/**
 * Client companies from an Excel sheet — whoever may create one company may do this (System Admin / Data Entry).
 * template → preview (saves nothing) → import (the same file again).
 */
class CompanyImportController extends Controller
{
    public function template()
    {
        Gate::authorize('create', Company::class);

        return response()->streamDownload(
            function () {
                echo CompanySheet::template();
            },
            'client-companies-template.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    public function preview(ImportCompaniesRequest $request, CompanyImport $import)
    {
        $rows = $import->preview($request->file('file')->getRealPath());
        $rejected = array_values(array_filter($rows, fn (array $row) => $row['errors'] !== []));
        $invalid = count($rejected);

        return response()->json(['data' => [
            'rows' => $rows,
            'summary' => ['total' => count($rows), 'valid' => count($rows) - $invalid, 'invalid' => $invalid],
            // offered before anything is added too, and the only way out when no row is good
            'rejected_file' => $this->rejectedFile($rejected),
        ]]);
    }

    public function store(ImportCompaniesRequest $request, CompanyImport $import)
    {
        $result = $import->import($request->file('file')->getRealPath(), $request->user());

        // The refused rows come back as a ready file: rebuilding it later from the upload would report the rows just
        // added as "already used".
        $result['rejected_file'] = $this->rejectedFile($result['rejected']);

        return response()->json(['data' => $result], $result['created'] === [] ? 200 : 201);
    }

    /** The refused rows as a base64 .xlsx that can be corrected and uploaded; null when there are none. */
    private function rejectedFile(array $rejected): ?string
    {
        return $rejected === [] ? null : base64_encode(CompanySheet::rejected($rejected));
    }
}
