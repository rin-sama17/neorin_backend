<?php

namespace App\Http\Resources\Admin\Product;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $discount = $this->getActiveDiscount();

        // محاسبه‌ی قیمت نهایی با تخفیف (null اگر تخفیف یا قیمت نباشد)
        $finalPrice = fn ($price) => ($discount && $price !== null)
            ? $discount->calculateFinalPrice($price)
            : null;

        $productSizes = $this->productSizes; // رکوردهای soft-delete شده خودکار حذف می‌شوند
        $prices       = $productSizes->pluck('price')->filter(fn ($p) => $p !== null);

        $minPrice = $prices->isNotEmpty() ? (int) $prices->min() : $this->price;
        $maxPrice = $prices->isNotEmpty() ? (int) $prices->max() : $this->price;

        return [
            'id'          => $this->id,
            'title'       => $this->title,
            'description' => $this->description,
            'material'    => $this->material,
            'slug'        => $this->slug,
            'tags'        => $this->tags,
            'status'      => $this->status,
            'is_special'  => $this->is_special,
            'view'        => $this->view,
            'image'       => $this->image,

            // قیمت: «price» برای سازگاری با فرانت فعلی = حداقل قیمت سایزها
            'price'       => $minPrice,
            'min_price'   => $minPrice,
            'max_price'   => $maxPrice,
            'total_stock' => (int) $productSizes->sum('stock'),
            'in_stock'    => $productSizes->contains(fn ($ps) => $ps->stock > 0),

            'discount' => $discount ? [
                'id'                => $discount->id,
                'product_id'        => $discount->product?->id,
                'category_id'       => $discount->category?->id,
                'value'             => $discount->value,
                'final_price'       => $finalPrice($minPrice),
                'final_price_range' => [
                    'min' => $finalPrice($minPrice),
                    'max' => $finalPrice($maxPrice),
                ],
            ] : null,

            // سایزها: id = product_size_id (همان چیزی که باید در Cart فرستاده شود)
            'sizes' => $productSizes->map(function ($ps) use ($discount, $finalPrice) {
                return [
                    'id'             => $ps->id,
                    'size_id'        => $ps->size_id,
                    'name'           => $ps->size?->name,
                    'width'          => $ps->size?->width,
                    'height'         => $ps->size?->height,
                    'type'           => $ps->size?->type,
                    'is_active'      => (bool) ($ps->size?->is_active),
                    'original_price' => $ps->price,
                    'stock'          => $ps->stock,
                    'in_stock'       => $ps->stock > 0,
                    'image'          => $ps->image,
                    'discount'       => $discount ? [
                        'value'       => $discount->value,
                        'final_price' => $finalPrice($ps->price),
                    ] : null,
                ];
            })->sortBy('size_id')->values(),

            // گالری به ترتیب نمایش، فقط تصاویر فعال
            'gallery' => $this->gallery
                ->where('status', 1)
                ->sortBy('sort_order')
                ->values()
                ->map(fn ($g) => [
                    'id'         => $g->id,
                    'image'      => $g->image,
                    'url'        => $g->image, // فقط برای سازگاری با GallerySlider فعلی (g.url.indexArray)
                    'sort_order' => $g->sort_order,
                ]),

            // روابط
            'category' => $this->category,
            'city'     => $this->city,
            'user'     => $this->user,
            'fabrics'  => $this->fabrics,
            'colors'   => $this->colors,

            // SEO
            'seo' => [
                'meta_title'       => $this->meta_title ?? $this->title,
                'meta_description' => $this->meta_description ?? $this->description,
            ],

            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    public function with($request): array
    {
        return ['status' => true];
    }
}