<?php

namespace App\Http\Requests\Catalog;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $product = $this->route('product');

        return [
            'code' => [
                'sometimes',
                'required',
                'string',
                'max:20',
                Rule::unique('products', 'code')->ignore($product),
                'regex:/^[A-Z]{2}-\d{3}$/',
            ],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'category_id' => ['sometimes', 'required', 'exists:categories,id'],
            'description' => ['nullable', 'string'],
            'short_description' => ['nullable', 'string', 'max:500'],
            'catalog_price' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'specifications' => ['nullable', 'array'],
            'specifications.*.key' => ['required_with:specifications', 'string'],
            'specifications.*.value' => ['required_with:specifications', 'string'],
            'status' => ['sometimes', Rule::in(['active', 'inactive', 'discontinued'])],
            'is_featured' => ['boolean'],
            'sort_order' => ['integer', 'min:0', 'max:999'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'code.regex' => 'Product code must be in format: XX-001 (e.g., BP-001, HB-001)',
            'catalog_price.max' => 'Price cannot exceed Rp 100,000,000',
            'category_id.exists' => 'Selected category does not exist',
            'specifications.*.key.required_with' => 'Specification key is required',
            'specifications.*.value.required_with' => 'Specification value is required',
        ];
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        // Convert code to uppercase if provided
        if ($this->has('code')) {
            $this->merge([
                'code' => Str::upper($this->code),
            ]);
        }

        // Convert boolean values
        $this->merge([
            'is_featured' => $this->boolean('is_featured'),
        ]);

        // Convert numeric values
        if ($this->has('catalog_price')) {
            $this->merge([
                'catalog_price' => $this->catalog_price ? (float) $this->catalog_price : null,
            ]);
        }

        if ($this->has('sort_order')) {
            $this->merge([
                'sort_order' => (int) $this->sort_order,
            ]);
        }
    }

    /**
     * Get validated data with additional processing.
     */
    public function validatedData(): array
    {
        $validated = $this->validated();

        // Remove null values for partial updates
        $validated = array_filter($validated, function ($value) {
            return !is_null($value);
        });

        // Ensure specifications is properly formatted
        if (isset($validated['specifications']) && is_array($validated['specifications'])) {
            $validated['specifications'] = json_encode($validated['specifications']);
        }

        return $validated;
    }
}