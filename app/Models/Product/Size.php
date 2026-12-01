<?php

namespace App\Models\Product;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\Product\ProductSize;

class Size extends Model
{
    use SoftDeletes;

    protected $guarded = ["id"];
    
      public function productSizes()
    {
        return $this->hasMany(ProductSize::class);
    }
    
}
