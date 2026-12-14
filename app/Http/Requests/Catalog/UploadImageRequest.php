<?php

namespace App\Http\Requests\Catalog;

use Illuminate\Foundation\Http\FormRequest;

class UploadImageRequest extends FormRequest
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
        $maxSize = 5 * 1024; // 5MB in kilobytes

        return [
            'images' => ['required', 'array', 'min:1', 'max:10'],
            'images.*' => [
                'required',
                'image',
                'mimes:jpeg,jpg,png,webp',
                "max:{$maxSize}",
                'dimensions:min_width=100,min_height=100,max_width=5000,max_height=5000',
            ],
            'image_type' => ['nullable', 'string', 'in:catalog,detail,thumbnail'],
            'alt_text' => ['nullable', 'string', 'max:255'],
            'is_primary' => ['boolean'],
            'sort_order' => ['integer', 'min:0'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'images.required' => 'At least one image is required',
            'images.max' => 'Maximum 10 images allowed per upload',
            'images.*.image' => 'File must be an image',
            'images.*.mimes' => 'Allowed image formats: JPEG, JPG, PNG, WEBP',
            'images.*.max' => 'Image size must not exceed 5MB',
            'images.*.dimensions' => 'Image dimensions must be between 100x100 and 5000x5000 pixels',
        ];
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        // Ensure images is an array even if single file
        if ($this->hasFile('images') && !is_array($this->file('images'))) {
            $this->merge([
                'images' => [$this->file('images')],
            ]);
        }

        // Set default values
        $this->merge([
            'image_type' => $this->image_type ?? 'catalog',
            'is_primary' => $this->boolean('is_primary'),
            'sort_order' => $this->sort_order ?? 0,
        ]);
    }

    /**
     * Get validated data with additional processing.
     */
    public function validatedData(): array
    {
        $validated = $this->validated();

        // Convert images to array of UploadedFile objects
        $validated['images'] = $this->file('images');

        return $validated;
    }
}