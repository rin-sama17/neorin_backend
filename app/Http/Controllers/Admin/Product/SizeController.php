<?php

// namespace App\Http\Controllers\Admin\Product;

// use App\Http\Controllers\Controller;
// use App\Http\Requests\Admin\StoreSizeRequest;
// use App\Http\Requests\Admin\UpdateSizeRequest;
// use App\Http\Resources\Admin\Product\SizeCollection;
// use App\Http\Resources\Admin\Product\SizeResource;
// use App\Http\Services\Image\ImageService;
// use App\Models\Product\Size;
// use App\Traits\HttpResponses;
// use Illuminate\Http\Request;

// class SizeController extends Controller
// {
//     use HttpResponses;
//     /**
//      * Display a listing of the resource.
//      */
//     public function index()
//     {
//         return new SizeCollection(Size::all());
//     }

//     /**
//      * Store a newly created resource in storage.
//      */
//     public function store(StoreSizeRequest $request, ImageService $imageService)
//     {
//         $input = $request->all(); 
//         if ($request->hasFile('image')) {
//             $imageService->setExclusiveDirectory('images' . DIRECTORY_SEPARATOR . 'product-size-images');
//             $result = $imageService->createIndexAndSave($request->image);
//             if ($result) {
//                 $input['image'] = $result;
//             } else {
//                 $this->error(null, 'خطا در ذخیره عکس', 400);
//             }
//         };
        
//         $size = Size::create($input);
//         return new SizeResource($size);
//     }

//     /**
//      * Display the specified resource.
//      */
//     public function show(Size $size)
//     {
//         return new SizeResource($size);
//     }

//     /**
//      * Update the specified resource in storage.
//      */
//     public function update(UpdateSizeRequest $request, Size $size,ImageService $imageService)
//     {
//         $input = $request->all();
//          if ($request->hasFile('image')) {
//             if (!empty($product->image)) {
//                 $imageService->deleteDirectoryAndFiles($product->image['directory']);
//             }
//             $imageService->setExclusiveDirectory('images' . DIRECTORY_SEPARATOR . 'product-size-images');
//             $result = $imageService->createIndexAndSave($request->image);

//             if ($result == false) {
//                 return $this->error(null, 'خطا در فرایند اپلود عکس', 400);
//             }
//             $input['image'] = $result;
//         } else {
//             if (isset($input['currentImage']) && !empty($product->image)) {
//                 $image = $product->image;
//                 $image['currentImage'] = $input['currentImage'];
//                 $input['image'] = $image;
//             }
//         };

//         $size->update($input);
//         return new SizeResource($size);
//     }

//     /**
//      * Remove the specified resource from storage.
//      */
//     public function destroy(Size $size)
//     {
//         $size->delete();
//         return $this->success(null, "سایز با موفقیت حذف شد");
//     }
// }

namespace App\Http\Controllers\Admin\Product;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreSizeRequest;
use App\Http\Requests\Admin\UpdateSizeRequest;
use App\Http\Resources\Admin\Product\SizeCollection;
use App\Http\Resources\Admin\Product\SizeResource;
use App\Http\Services\Image\ImageService;
use App\Models\Product\Size;
use App\Traits\HttpResponses;
use Illuminate\Http\Request;

class SizeController extends Controller
{
    use HttpResponses;

    private const IMAGE_DIR = 'images' . DIRECTORY_SEPARATOR . 'product-size-images';

    /**
     * فیلترها: ?type=mattress  &  ?active=1
     */
    public function index(Request $request)
    {
        $sizes = Size::query()
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->type))
            ->when($request->has('active'), fn ($q) => $q->where('is_active', $request->boolean('active')))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return new SizeCollection($sizes);
    }

    public function store(StoreSizeRequest $request, ImageService $imageService)
    {
        $input = $request->except(['image', 'currentImage']);

        if ($request->hasFile('image')) {
            $imageService->setExclusiveDirectory(self::IMAGE_DIR);
            $result = $imageService->createIndexAndSave($request->image);

            if (!$result) {
                return $this->error(null, 'خطا در ذخیره عکس', 400);
            }
            $input['image'] = $result;
        }

        $size = Size::create($input);

        return new SizeResource($size);
    }

    public function show(Size $size)
    {
        return new SizeResource($size);
    }

    public function update(UpdateSizeRequest $request, Size $size, ImageService $imageService)
    {
        $input = $request->except(['image', 'currentImage']);
        $oldImage = null;

        if ($request->hasFile('image')) {
            $imageService->setExclusiveDirectory(self::IMAGE_DIR);
            $result = $imageService->createIndexAndSave($request->image);

            if (!$result) {
                return $this->error(null, 'خطا در فرایند اپلود عکس', 400);
            }
            $oldImage = $size->image;
            $input['image'] = $result;
        } elseif ($request->filled('currentImage') && !empty($size->image)) {
            $image = $size->image;
            $image['currentImage'] = $request->currentImage;
            $input['image'] = $image;
        }

        $size->update($input);

        // فایل قدیمی فقط بعد از ذخیره‌ی موفق پاک می‌شود
        if (!empty($oldImage['directory'])) {
            $imageService->deleteDirectoryAndFiles($oldImage['directory']);
        }

        return new SizeResource($size);
    }

    public function destroy(Size $size)
    {
        // product_sizes با restrictOnDelete محافظت شده؛ برای سایز استفاده‌شده، غیرفعال‌سازی پیشنهاد می‌شود
        if ($size->productSizes()->exists()) {
            return $this->error(
                null,
                'این سایز در محصولات استفاده شده و قابل حذف نیست. می‌توانید آن را غیرفعال کنید.',
                422
            );
        }

        $size->delete();

        return $this->success(null, 'سایز با موفقیت حذف شد');
    }

    public function toggle(Size $size)
    {
        $size->update(['is_active' => !$size->is_active]);

        return new SizeResource($size);
    }

    /** body: { "ids": [3, 1, 2] } به ترتیب جدید */
    public function reorder(Request $request)
    {
        $request->validate([
            'ids'   => ['required', 'array'],
            'ids.*' => ['integer', 'exists:sizes,id'],
        ]);

        foreach ($request->ids as $position => $id) {
            Size::where('id', $id)->update(['sort_order' => $position + 1]);
        }

        return $this->success(null, 'ترتیب سایزها ذخیره شد');
    }
}