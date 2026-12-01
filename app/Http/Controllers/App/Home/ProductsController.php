<?php

namespace App\Http\Controllers\App\Home;

use App\Http\Controllers\App\Panel\HistoryProductsController;
use App\Http\Controllers\Controller;
use App\Http\Resources\Home\ProductsResource;
use App\Models\Product\Category;
use App\Models\Product\CategoryAttribute;
use App\Models\Product\Color;
use App\Models\Product\Fabric;
use App\Models\Product\ProductSize;
use App\Models\Product\Products;
use App\Models\Product\Size;
use Illuminate\Http\Request;

class ProductsController extends Controller
{
    public function index(Request $r)
    {
        $query = Products::query()
            ->with(['gallery', 'discounts', 'category', 'productSizes.size', 'fabrics'])
            ->where('status', 1);

        if ($r->filled('search')) {
            $query->where(fn ($q) => $q
                ->where('title', 'like', "%{$r->search}%")
                ->orWhere('description', 'like', "%{$r->search}%"));
        }

        if ($r->filled('categories')) {
            $query->whereIn('category_id', (array) $r->categories);
        }

        if ($r->filled('sizes')) {
            $ids = (array) $r->sizes;
            $query->whereHas('productSizes', fn ($q) => $q->whereIn('size_id', $ids));
        }

        if ($r->filled('colors')) {
            $ids = (array) $r->colors;
            $query->whereHas('colors', fn ($q) => $q->whereIn('colors.id', $ids));
        }

        if ($r->filled('fabrics')) {
            $ids = (array) $r->fabrics;
            $query->whereHas('fabrics', fn ($q) => $q->whereIn('fabrics.id', $ids));
        }

        // dynamic attributes: attributes[1][]=2&attributes[1][]=9
        foreach ($r->input('attributes', []) as $attributeId => $valueIds) {
            $query->whereHas('categoryValues', fn ($q) => $q
                ->where('category_attribute_id', $attributeId)
                ->whereIn('category_attribute_value_id', (array) $valueIds));
        }

        if ($r->boolean('available')) {
            $query->whereHas('productSizes', fn ($q) => $q->where('stock', '>', 0));
        }
        if ($r->boolean('special')) {
            $query->where('is_special', 1);
        }
        if ($r->boolean('has_discount')) {
            $query->whereHas('discount');
        }

        // محصولی نمایش داده می‌شود که حداقل یک سایزش در بازه‌ی قیمت باشد
        if ($r->filled('min_price') || $r->filled('max_price')) {
            $query->whereHas('productSizes', function ($q) use ($r) {
                if ($r->filled('min_price')) $q->where('price', '>=', $r->min_price);
                if ($r->filled('max_price')) $q->where('price', '<=', $r->max_price);
            });
        }

        match ($r->get('sort', 'newest')) {
            'oldest'       => $query->oldest(),
            'most_viewed'  => $query->orderByDesc('view'),
            'best_selling' => $query->withCount('orderItems')->orderByDesc('order_items_count'),
            'price_asc'    => $query->withMin('productSizes as min_price', 'price')->orderBy('min_price'),
            'price_desc'   => $query->withMin('productSizes as min_price', 'price')->orderByDesc('min_price'),
            'discount'     => $query->whereHas('discount')->orderByDesc('discount_id'),
            default        => $query->latest(),
        };

        $products = $query->paginate($r->get('per_page', 12));

        return ProductsResource::collection($products)->response()->getData();
    }

    public function filters()
    {
        return response()->json([
            'categories' => Category::whereNull('parent_id')->with('children')->get(),

            'sizes' => Size::where('is_active', 1)
                ->orderBy('sort')
                ->get(['id', 'name', 'width', 'height']),

            'colors' => Color::select('id', 'name', 'hex')->get(),

            'fabrics' => Fabric::select('id', 'title', 'image', 'price')->get()->map(fn ($f) => [
                'id'    => $f->id,
                'title' => $f->title,
                'image' => $f->image['indexArray']['small'] ?? null,
            ]),

            'attributes' => CategoryAttribute::with('categoryValues')->get(),

            'price_range' => [
                'min' => ProductSize::min('price') ?? 0,
                'max' => ProductSize::max('price') ?? 0,
            ],
        ]);
    }

    public function show(Products $product)
    {
        abort_unless((int) $product->status === 1, 404);

        $product->increment('view');

        if (auth()->check()) {
            $historyController = new HistoryProductsController();
            $historyController->store($product);
        }

        $product->load([
            'category.parent.attributes.categoryValues',
            'category.attributes.categoryValues',
            'productSizes.size',
            'gallery',
            'colors',
            'fabrics.colors',
            'categoryValues',
            'city',
            'user',
        ]);

        return new ProductsResource($product);
    }
}