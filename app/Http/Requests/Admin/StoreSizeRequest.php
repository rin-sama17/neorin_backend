<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class StoreSizeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // در multipart مقدارها رشته می‌آیند ("true"/"false")
        if ($this->has('is_active')) {
            $this->merge([
                'is_active' => filter_var($this->is_active, FILTER_VALIDATE_BOOLEAN),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'name'       => 'required|string|max:120|min:2',
            'width'      => 'required|string|max:20',
            'height'     => 'required|string|max:20',
            'type'       => 'nullable|string|max:50',
            'is_active'  => 'sometimes|boolean',
            'sort_order' => 'sometimes|integer|min:0',

            // فقط اگر جدول sizes ستون image دارد، وگرنه حذفش کنید
            'image'      => 'nullable|image|mimes:png,jpg,jpeg,webp|max:3000',
        ];
    }

    public function messages(): array
    {
        return [
            'name.required'      => 'نام سایز الزامی است.',
            'name.max'           => 'نام سایز نباید بیشتر از 120 کاراکتر باشد.',
            'name.min'           => 'نام سایز باید حداقل 2 کاراکتر داشته باشد.',

            'width.required'     => 'عرض الزامی است.',
            'width.max'          => 'عرض نباید بیشتر از 20 کاراکتر باشد.',

            'height.required'    => 'ارتفاع الزامی است.',
            'height.max'         => 'ارتفاع نباید بیشتر از 20 کاراکتر باشد.',

            'type.max'           => 'نوع سایز نباید بیشتر از 50 کاراکتر باشد.',

            'is_active.boolean'  => 'وضعیت سایز نامعتبر است.',

            'sort_order.integer' => 'ترتیب باید عدد صحیح باشد.',
            'sort_order.min'     => 'ترتیب نمی‌تواند منفی باشد.',

            'image.image'        => 'فایل انتخابی باید تصویر باشد.',
            'image.mimes'        => 'فرمت تصویر باید png، jpg، jpeg یا webp باشد.',
            'image.max'          => 'حجم تصویر نباید بیشتر از 3MB باشد.',
        ];
    }
}