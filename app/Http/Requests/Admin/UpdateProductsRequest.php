<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // در multipart مقدارها رشته می‌آیند ("true"/"false")
        if ($this->has('delete_main_image')) {
            $this->merge([
                'delete_main_image' => filter_var($this->delete_main_image, FILTER_VALIDATE_BOOLEAN),
            ]);
        }
    }

    public function rules(): array
    {
        // نام پارامتر route باید با route شما یکی باشد ({product})
        $product = $this->route('product');
        $productId = is_object($product) ? $product->id : $product;

        return [
            // اصلی
            'title'            => ['required', 'string', 'min:2', 'max:120', 'regex:/^[\p{Arabic}a-zA-Z0-9\-۰-۹.,\x{200C} ]+$/u'],
            'description'      => 'nullable|min:2|max:700',
            'material'         => 'nullable|min:2|max:255',
            'category_id'      => 'required|exists:categories,id',
            'city_id'          => 'nullable|exists:cities,id',
            'status'           => 'nullable|in:0,1,2',
            'is_special'       => 'nullable|boolean',
            'slug'             => ['nullable', 'string', Rule::unique('products', 'slug')->ignore($productId)],
            'tags'             => 'nullable|string',

            // تصویر اصلی (جایگزینی) و تصاویر جدید گالری
            'image'            => 'nullable|image|mimes:png,jpg,jpeg,webp|max:3000',
            'images'           => 'nullable|array|max:10',
            'images.*'         => 'image|mimes:png,jpg,jpeg,webp|max:3000',
            'currentImage'     => 'nullable|string|max:255',
            'delete_main_image' => 'sometimes|boolean',

            // مدیریت گالری موجود
            'deleted_gallery_ids'   => 'sometimes|array',
            'deleted_gallery_ids.*' => 'integer|exists:galleries,id',
            'gallery_order'         => 'sometimes|array',
            'gallery_order.*'       => 'integer|exists:galleries,id',

            // SEO
            'meta_title'       => 'nullable|max:120',
            'meta_description' => 'nullable|max:300',

            // روابط
            'fabric_ids'       => 'nullable|array',
            'fabric_ids.*'     => 'exists:fabrics,id',
            'color_ids'        => 'nullable|array',
            'color_ids.*'      => 'exists:colors,id',

            // سایزها (فقط اگر ارسال شود همگام می‌شود)
            'sizes'            => 'sometimes|array',
            'sizes.*.image'         => 'nullable|image|mimes:png,jpg,jpeg,webp|max:3000',
            'sizes.*.size_id'  => 'required|integer|distinct|exists:sizes,id,deleted_at,NULL',
            'sizes.*.price'    => 'required|integer|min:1',
            'sizes.*.stock'    => 'nullable|integer|min:0',
        ];
    }

    public function messages(): array
    {
        return [
            'title.required'       => 'عنوان محصول الزامی است.',
            'title.max'            => 'عنوان محصول نباید بیشتر از 120 کاراکتر باشد.',
            'title.min'            => 'عنوان محصول باید حداقل 2 کاراکتر داشته باشد.',
            'title.regex'          => 'عنوان محصول فقط شامل حروف فارسی، انگلیسی و اعداد باشد.',
            'category_id.required' => 'دسته‌بندی الزامی است.',
            'category_id.exists'   => 'دسته‌بندی معتبر نیست.',
            'city_id.exists'       => 'شهر معتبر نیست.',
            'slug.unique'          => 'این نامک قبلاً استفاده شده است.',

            'image.image'          => 'فایل انتخابی باید تصویر باشد.',
            'image.max'            => 'حجم تصویر نباید بیشتر از 3MB باشد.',
            'image.mimes'          => 'فرمت تصویر باید png، jpg، jpeg یا webp باشد.',
            'images.max'           => 'حداکثر 10 تصویر مجاز است.',
            'images.*.image'       => 'همه‌ی فایل‌های گالری باید تصویر باشند.',
            'images.*.max'         => 'حجم هر تصویر نباید بیشتر از 3MB باشد.',
            'images.*.mimes'       => 'فرمت تصاویر باید png، jpg، jpeg یا webp باشد.',

            'deleted_gallery_ids.*.exists' => 'یکی از تصاویر گالری معتبر نیست.',
            'gallery_order.*.exists'       => 'یکی از تصاویر گالری معتبر نیست.',

            'fabric_ids.*.exists'  => 'یکی از پارچه‌ها معتبر نیست.',
            'color_ids.*.exists'   => 'یکی از رنگ‌ها معتبر نیست.',

            'sizes.*.size_id.required' => 'سایز الزامی است.',
            'sizes.*.size_id.exists'   => 'یکی از سایزها معتبر نیست.',
            'sizes.*.size_id.distinct' => 'یک سایز را نمی‌توان دو بار انتخاب کرد.',
            'sizes.*.price.required'   => 'قیمت هر سایز الزامی است.',
            'sizes.*.price.integer'    => 'قیمت باید عدد صحیح باشد.',
            'sizes.*.price.min'        => 'قیمت باید بیشتر از صفر باشد.',
            'sizes.*.stock.integer'    => 'موجودی باید عدد صحیح باشد.',
            'sizes.*.stock.min'        => 'موجودی نمی‌تواند منفی باشد.',
        ];
    }
}