<?php

namespace App\Http\Requests\Services;

use App\Http\Requests\Concerns\NormalizesRichTextInput;
use App\Models\MainService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Edit a main service (FRD V01.14 §1.9.1, client notes PH02 row 67): the
 * name, the additional data and the supported vehicle categories — always;
 * the type of service — until the service is used, which
 * UpdateMainServiceAction decides under a lock. Each is optional: what
 * isn't sent stays as it is. operational_status changes only through the
 * status endpoint.
 *
 * Not route-model-bound (`{service}` is a raw id, see MainServiceController).
 */
class UpdateMainServiceRequest extends FormRequest
{
    use NormalizesRichTextInput;

    private ?MainService $target = null;

    private function target(): MainService
    {
        return $this->target ??= MainService::findOrFail($this->route('service'));
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('additional_data')) {
            $this->merge(['additional_data' => $this->normalizeRichText($this->input('additional_data'))]);
        }
    }

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->target());
    }

    public function rules(): array
    {
        $tenantId = app('tenant')->id;

        return [
            'name' => [
                'required', 'string', 'max:255',
                Rule::unique('main_services', 'name')->where('tenant_id', $tenantId)->ignore($this->target()->id),
            ],
            'service_type' => ['sometimes', 'required', Rule::in(MainService::TYPES)],
            'vehicle_category_ids' => ['sometimes', 'required', 'array', 'min:1'],
            'vehicle_category_ids.*' => ['integer', 'distinct', Rule::exists('vehicle_categories', 'id')->where('tenant_id', $tenantId)],
            'additional_data' => ['nullable', 'string'],
        ];
    }
}
