<?php

namespace App\Http\Resources\Admin\Product;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SizeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'name'       => $this->name,
            'width'      => $this->width,
            'height'     => $this->height,
            'type'       => $this->type,
            'is_active'  => (bool) $this->is_active,
            'sort_order' => $this->sort_order,

            // فقط اگر جدول sizes ستون image دارد برگردانده می‌شود
            'image'      => $this->when(
                array_key_exists('image', $this->getAttributes()),
                fn () => $this->image
            ),

            // تعداد محصولات استفاده‌کننده (فقط با withCount('productSizes') پر می‌شود)
            'products_count' => $this->whenCounted('productSizes'),

            'deleted_at' => $this->deleted_at,
        ];
    }
}