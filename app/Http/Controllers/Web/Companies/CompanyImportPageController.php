<?php

namespace App\Http\Controllers\Web\Companies;

use App\Domain\Companies\Import\CompanySheet;
use App\Http\Controllers\Controller;

/**
 * Blade shell only — "add client companies from a file" talks to /api/v1/companies/import/*.
 */
class CompanyImportPageController extends Controller
{
    public function index()
    {
        return view('tenant.companies.import', [
            'columns' => CompanySheet::columns(),
            'maxRows' => CompanySheet::MAX_ROWS,
        ]);
    }
}
