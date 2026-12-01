<?php

namespace App\Models\Product;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\Product\Products;
use App\Models\Product\Size;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductSize extends Model
{
    protected $fillable = [
        'product_id',
        'size_id',
        'price',
        'stock',
        "image",
        'is_active',
        ];
        use SoftDeletes;

    protected $guarded = ["id"];
    protected function casts(): array
    {
        return [
            'image' => 'array',
        ];
    }

   public function product()
{
    return $this->belongsTo(Products::class, 'product_id');
}
    public function size(): BelongsTo
    {
        return $this->belongsTo(Size::class);
    }
}