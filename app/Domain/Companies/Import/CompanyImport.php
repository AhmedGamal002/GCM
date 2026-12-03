<?php

namespace App\Domain\Companies\Import;

use App\Domain\Companies\Actions\CreateCompanyAction;
use App\Http\Requests\Companies\StoreCompanyRequest;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Adds many client companies from one sheet, under the create form's own rules. A bad row never holds the good ones
 * back: it is reported and skipped. When a short name repeats inside the file, the first otherwise-valid row takes it
 * and the later ones are refused.
 *
 * preview() and import() share analyse(), so what the preview shows is what gets saved. Nothing is kept between the
 * two calls: the page sends the same file again.
 */
final class CompanyImport
{
    public function __construct(private readonly CreateCompanyAction $create) {}

    /** @return list<array{row: int, data: array<string, string>, errors: list<string>}> */
    public function preview(string $path): array
    {
        return array_map(fn (array $row) => Arr::only($row, ['row', 'data', 'errors']), $this->analyse($path));
    }

    /**
     * @return array{created: list<array{id: int, code: string, row: int, data: array<string, string>}>, rejected: list<array{row: int, data: array<string, string>, errors: list<string>}>}
     */
    public function import(string $path, User $actor): array
    {
        $created = [];
        $rejected = [];

        foreach ($this->analyse($path) as $row) {
            if ($row['errors'] !== []) {
                $rejected[] = Arr::only($row, ['row', 'data', 'errors']);

                continue;
            }

            // One transaction per company (inside the action): a failure costs its own row only.
            try {
                $company = $this->create->execute($row['values'], [], $actor);
                $created[] = ['id' => $company->id, 'code' => $company->code, 'row' => $row['row'], 'data' => $row['data']];
            } catch (Throwable $e) {
                report($e);
                $taken = Company::query()->where('prefix', $row['values']['prefix'])->exists();
                $rejected[] = [
                    'row' => $row['row'],
                    'data' => $row['data'],
                    'errors' => [$taken ? __('This short name is already used by another company.') : __('This row could not be saved. Upload it again.')],
                ];
            }
        }

        return ['created' => $created, 'rejected' => $rejected];
    }

    /** @return list<array{row: int, data: array<string, string>, errors: list<string>, values: array<string, mixed>}> */
    private function analyse(string $path): array
    {
        $rules = StoreCompanyRequest::baseRules(Rule::unique('companies', 'prefix')->where('tenant_id', app('tenant')->id));
        // files are added later, from the company's edit page
        $rules = Arr::except($rules, ['logo', 'contract_attachment', 'cr_attachment', 'tax_attachment']);
        $rules['operational_status'] = ['required', Rule::in(['active', 'deactivated'])];

        $claimed = [];

        return array_map(function (array $row) use ($rules, &$claimed) {
            if ($row['data']['prefix'] !== '') {
                $row['data']['prefix'] = StoreCompanyRequest::normalizePrefix($row['data']['prefix']);
            }

            $values = array_map(fn (string $value) => $value === '' ? null : $value, $row['data']);
            $values['operational_status'] = $this->status($row['data']['operational_status']);
            $values['additional_data'] = $this->paragraphs($row['data']['additional_data']);

            $validator = Validator::make($values, $rules, StoreCompanyRequest::fieldMessages());
            $errors = array_values(array_unique([...$row['errors'], ...$validator->errors()->all()]));
            $prefix = (string) $values['prefix'];

            if ($errors === []) {
                if (isset($claimed[$prefix])) {
                    $errors[] = __('The short name :prefix is repeated in the file (first used in row :row).', ['prefix' => $prefix, 'row' => $claimed[$prefix]]);
                } else {
                    $claimed[$prefix] = $row['row'];
                }
            }

            return ['row' => $row['row'], 'data' => $row['data'], 'errors' => $errors, 'values' => Arr::only($values, array_keys($rules))];
        }, CompanySheet::read($path));
    }

    /** Empty means active, like the form's default; either language is accepted; anything else is left to be refused. */
    private function status(string $value): string
    {
        $value = mb_strtolower($value);

        return match (true) {
            in_array($value, ['', 'active', 'نشط', 'نشطة', mb_strtolower(__('Active', [], 'ar'))], true) => 'active',
            in_array($value, ['deactivated', 'معطل', 'معطلة', 'معطّل', mb_strtolower(__('Deactivated', [], 'ar'))], true) => 'deactivated',
            default => $value,
        };
    }

    /** The sheet holds plain text; the field is stored as the editor's HTML. */
    private function paragraphs(string $text): ?string
    {
        if ($text === '') {
            return null;
        }

        return implode('', array_map(fn (string $line) => '<p>'.e(trim($line)).'</p>', preg_split('/\R/u', $text)));
    }
}
