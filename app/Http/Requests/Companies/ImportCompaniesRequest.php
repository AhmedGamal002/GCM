<?php

namespace App\Http\Requests\Companies;

use App\Models\Company;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The sheet of "add client companies from a file". Only the name's extension is checked here (generated .xlsx files
 * are often detected as a plain zip); CompanySheet refuses a file that is not really a workbook.
 */
class ImportCompaniesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Company::class);
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:2048', 'extensions:xlsx'],
        ];
    }
}
