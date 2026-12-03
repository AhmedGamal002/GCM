<?php

namespace App\Http\Requests\AssetCapacityCategories;

use App\Models\AssetCapacityCategory;
use App\Http\Requests\Concerns\NormalizesRichTextInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Edit a capacity. The name and the additional data are always editable;
 * `applies_to` and the capacities only until the capacity is used (client
 * notes PH02, row 52) — UpdateAssetCapacityCategoryAction decides that under
 * a lock. Each is optional: what isn't sent stays as it is.
 */
class UpdateAssetCapacityCategoryRequest extends FormRequest
{
    use NormalizesRichTextInput;

    private ?AssetCapacityCategory $targetCategory = null;

    protected function prepareForValidation(): void
    {
        if ($this->has('additional_data')) {
            $this->merge(['additional_data' => $this->normalizeRichText($this->input('additional_data'))]);
        }
    }

    private function targetCategory(): AssetCapacityCategory
    {
        return $this->targetCategory ??= AssetCapacityCategory::findOrFail($this->route('category'));
    }

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->targetCategory());
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'applies_to' => ['sometimes', 'required', Rule::in(['container', 'tank', 'both'])],
            'capacity_cbm' => ['sometimes', 'required', 'numeric', 'gt:0'],
            'capacity_ton' => ['sometimes', 'required', 'numeric', 'gt:0'],
            'additional_data' => ['nullable', 'string'],
        ];
    }
}
