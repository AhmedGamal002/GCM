<?php

namespace App\Http\Requests\Services;

use App\Http\Requests\Concerns\NormalizesRichTextInput;
use App\Http\Requests\Services\Concerns\ValidatesSubServiceComponents;
use App\Models\MainService;
use App\Models\SubService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Edit a sub-service (FRD V01.14 §1.9.2, client notes PH02 row 72). Each
 * field but the name is optional: what isn't sent stays as it is. What a
 * USED sub-service may still change is UpdateSubServiceAction's decision,
 * under a lock; the checks here are the create form's, run on the values the
 * sub-service would end up with. operational_status changes only through the
 * status endpoint.
 *
 * Not route-model-bound (`{service}` is a raw id, see SubServiceController).
 */
class UpdateSubServiceRequest extends FormRequest
{
    use NormalizesRichTextInput, ValidatesSubServiceComponents;

    private ?SubService $target = null;

    private function target(): SubService
    {
        return $this->target ??= SubService::findOrFail($this->route('service'));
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
        $sub = $this->target();
        $tenantId = app('tenant')->id;

        return [
            'name' => [
                'required', 'string', 'max:255',
                Rule::unique('sub_services', 'name')->where('main_service_id', (int) $this->input('main_service_id', $sub->main_service_id))->ignore($sub->id),
            ],
            'main_service_id' => ['sometimes', 'required', 'integer', Rule::exists('main_services', 'id')->where('tenant_id', $tenantId)],
            'asset_type' => ['sometimes', 'required', Rule::in(SubService::ASSET_TYPES)],
            'capacity_ids' => ['sometimes', 'required', 'array', 'min:1'],
            'capacity_ids.*' => ['integer', 'distinct', Rule::exists('asset_capacity_categories', 'id')->where('tenant_id', $tenantId)],
            'facility_ids' => ['sometimes', 'nullable', 'array'],
            'facility_ids.*' => ['integer', 'distinct', Rule::exists('intermediate_facilities', 'id')->where('tenant_id', $tenantId)],
            'requires_recycle_receipt' => ['sometimes', 'boolean'],
            'skip_color_code' => ['nullable', Rule::in(array_keys(SubService::SKIP_COLORS))],
            'additional_data' => ['nullable', 'string'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->hasAny(['main_service_id', 'asset_type', 'capacity_ids', 'capacity_ids.*', 'facility_ids', 'facility_ids.*'])) {
                return;
            }

            $sub = $this->target();
            $main = MainService::find((int) $this->input('main_service_id', $sub->main_service_id));

            // Moving it needs an active main service; the one it is already under may stay whatever its status.
            if ($main->id !== $sub->main_service_id && ! $main->isActive()) {
                $validator->errors()->add('main_service_id', __('The selected main service is deactivated.'));

                return;
            }

            if ($this->hasAny(['asset_type', 'capacity_ids'])) {
                $type = $this->input('asset_type', $sub->asset_type);
                $linked = $sub->capacities()->pluck('asset_capacity_categories.id')->map(fn ($id) => (int) $id)->all();
                $chosen = array_map('intval', $this->input('capacity_ids', $linked));

                // While the type stays, the capacities it already has stay whatever they are (a used sub-service
                // can't drop one); a new type needs all of them to fit.
                $this->checkCapacitiesFitType($validator, $type, $type === $sub->asset_type ? array_diff($chosen, $linked) : $chosen);
            }

            if ($this->has('facility_ids') || $main->id !== $sub->main_service_id) {
                $linked = $sub->facilities()->pluck('intermediate_facilities.id')->map(fn ($id) => (int) $id)->all();
                $this->checkFacilities($validator, $main, $this->has('facility_ids') ? $this->input('facility_ids') : $linked, $linked);
            }
        });
    }
}
