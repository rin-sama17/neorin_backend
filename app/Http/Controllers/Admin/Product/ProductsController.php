<?php

namespace App\Http\Controllers\Admin\Product;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreProductsRequest;
use App\Http\Requests\Admin\UpdateProductsRequest;
use App\Http\Resources\Admin\Product\ProductsCollection;
use App\Http\Resources\Admin\Product\ProductsResource;
use App\Http\Services\Image\ImageService;
use App\Models\Product\ProductSize;
use App\Models\Product\Products;
use App\Traits\HttpResponses;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class ProductsController extends Controller
{
    use HttpResponses;

    private const IMAGE_DIR = 'images' . DIRECTORY_SEPARATOR . 'product-images';
    private const SIZE_IMAGE_DIR = 'images' . DIRECTORY_SEPARATOR . 'product-size-images';

    private const NON_COLUMN_FIELDS = [
        '_method', 'image', 'images', 'sizes', 'fabric_ids', 'color_ids', 'category_values',
        'deleted_gallery_ids', 'gallery_order', 'currentImage', 'delete_main_image',
        'main_size_name', 'width', 'height',
    ];

    public function index()
    {
        return new ProductsCollection(
            Products::with(['productSizes.size'])->get()
        );
    }

    public function store(StoreProductsRequest $request, ImageService $imageService)
    {
        $uploaded = []; // برای پاک‌سازی در صورت شکست

        try {
            $product = DB::transaction(function () use ($request, $imageService, &$uploaded) {
                $input = $request->except(self::NON_COLUMN_FIELDS);

                // تصویر اصلی: image، وگرنه اولین عضو images[]
                $extra = $this->extraImages($request);
                $mainFile = $request->file('image') ?? array_shift($extra);

                if ($mainFile) {
                    $input['image'] = $uploaded[] = $this->saveImage($imageService, $mainFile);
                }

                $product = Products::create($input);

                // باقی تصاویر = گالری (به ترتیب ارسال)
                foreach (array_values($extra) as $i => $file) {
                    $saved = $uploaded[] = $this->saveImage($imageService, $file);
                    $product->gallery()->create([
                        'image'      => $saved,
                        'status'     => 1,
                        'sort_order' => $i + 1,
                    ]);
                }

                $noDelete = []; // در ایجاد، فایل قدیمی وجود ندارد
                $this->syncSizes($product, $request, $imageService, $uploaded, $noDelete);
                $this->syncRelations($product, $request);

                return $product;
            });
        } catch (Throwable $e) {
            report($e);
            $this->cleanupFiles($imageService, $uploaded);
            return $this->error($e, 'خطا در ثبت محصول', 500);
        }

        return new ProductsResource($this->loadRelations($product));
    }

    public function show(Products $product)
    {
        return new ProductsResource($this->loadRelations($product));
    }

    public function update(UpdateProductsRequest $request, Products $product, ImageService $imageService)
    {
        $uploaded = [];       // فایل‌های جدید (پاک‌سازی در صورت شکست)
        $toDeleteAfter = [];  // فایل‌های قدیمی (فقط بعد از commit پاک می‌شوند)

        try {
            DB::transaction(function () use ($request, $product, $imageService, &$uploaded, &$toDeleteAfter) {
                $input = $request->except(self::NON_COLUMN_FIELDS);
                $newGallery = $this->extraImages($request);

                // ۱) حذف تصاویر گالری (فقط تصاویر همین محصول)
                $deletedIds = $request->input('deleted_gallery_ids', []);
                if (!empty($deletedIds)) {
                    foreach ($product->gallery()->whereIn('id', $deletedIds)->get() as $item) {
                        if (!empty($item->image['directory'])) {
                            $toDeleteAfter[] = $item->image;
                        }
                        $item->forceDelete(); // فایلش پاک می‌شود، پس ردیف بی‌فایل نمی‌ماند
                    }
                }

                // ۲) تصویر اصلی
                if ($request->hasFile('image')) {
                    if (!empty($product->image['directory'])) {
                        $toDeleteAfter[] = $product->image;
                    }
                    $input['image'] = $uploaded[] = $this->saveImage($imageService, $request->file('image'));
                } elseif ($request->boolean('delete_main_image')) {
                    if (!empty($product->image['directory'])) {
                        $toDeleteAfter[] = $product->image;
                    }
                    if (!empty($newGallery)) {
                        // اولین عکس جدید می‌شود تصویر اصلی
                        $input['image'] = $uploaded[] = $this->saveImage($imageService, array_shift($newGallery));
                    } elseif ($promote = $product->gallery()->orderBy('sort_order')->first()) {
                        // اولین عکس گالری ارتقا می‌یابد (فایلش پاک نمی‌شود)
                        $input['image'] = $promote->image;
                        $promote->forceDelete();
                    } else {
                        $input['image'] = null;
                    }
                } elseif ($request->filled('currentImage') && !empty($product->image)) {
                    $image = $product->image;
                    $image['currentImage'] = $request->currentImage;
                    $input['image'] = $image;
                }

                // ۳) تصاویر جدید گالری (به انتها اضافه می‌شوند)
                if (!empty($newGallery)) {
                    $max = (int) $product->gallery()->max('sort_order');
                    foreach (array_values($newGallery) as $i => $file) {
                        $saved = $uploaded[] = $this->saveImage($imageService, $file);
                        $product->gallery()->create([
                            'image'      => $saved,
                            'status'     => 1,
                            'sort_order' => $max + $i + 1,
                        ]);
                    }
                }

                // ۴) ترتیب گالری
                foreach ($request->input('gallery_order', []) as $position => $galleryId) {
                    $product->gallery()->where('id', $galleryId)->update(['sort_order' => $position + 1]);
                }

                $product->update($input);

                // ۵) سایزها: فقط اگر ارسال شده باشد
                if ($request->has('sizes')) {
                    $this->syncSizes($product, $request, $imageService, $uploaded, $toDeleteAfter);
                }

                $this->syncRelations($product, $request);
            });
        } catch (Throwable $e) {
            report($e);
            $this->cleanupFiles($imageService, $uploaded);
            return $this->error(null, 'خطا در ویرایش محصول', 500);
        }

        // فایل‌های قدیمی فقط بعد از commit موفق پاک می‌شوند
        $this->cleanupFiles($imageService, $toDeleteAfter);

        return new ProductsResource($this->loadRelations($product->fresh()));
    }

    public function destroy(Products $product)
    {
        // فایل‌ها پاک نمی‌شوند تا سفارش‌های قدیمی و بازگردانی حفظ شود
        $product->delete();
        return $this->success(null, 'محصول با موفقیت حذف شد');
    }

    // ---------------------------------------------------------------- helpers

    private function extraImages(Request $request): array
    {
        $files = $request->file('images', []);
        return array_values(array_filter(is_array($files) ? $files : [$files]));
    }

    private function saveImage(ImageService $imageService, $file, string $dir = self::IMAGE_DIR): array
    {
        $imageService->setExclusiveDirectory($dir);
        $result = $imageService->createIndexAndSave($file);
        if (!$result) {
            throw new \RuntimeException('خطا در ذخیره عکس');
        }
        return $result;
    }

    /** هر عکس پوشه‌ی یکتای خودش را دارد (uniqid)، پس حذف پوشه امن است. */
    private function cleanupFiles(ImageService $imageService, array $images): void
    {
        foreach ($images as $img) {
            if (!empty($img['directory'])) {
                try {
                    $imageService->deleteIndex($img);
                } catch (Throwable $e) {
                    report($e);
                }
            }
        }
    }

    /** سایزهای حذف‌شده از فرم soft delete می‌شوند؛ رکورد soft-delete شده دوباره restore می‌شود. */
    private function syncSizes(
        Products $product,
        Request $request,
        ImageService $imageService,
        array &$uploaded,
        array &$toDeleteAfter
    ): void {
        $keepIds = [];

        foreach ($request->input('sizes', []) as $i => $row) {
            $ps = ProductSize::withTrashed()->firstOrNew([
                'product_id' => $product->id,
                'size_id'    => $row['size_id'],
            ]);

            if ($ps->exists && $ps->trashed()) {
                $ps->restore();
            }

            $ps->price = $row['price'];
            $ps->stock = $row['stock'] ?? 0;

            $file = $request->file("sizes.$i.image");

            if ($file) {
                if (!empty($ps->image['directory'])) {
                    $toDeleteAfter[] = $ps->image;
                }
                $ps->image = $uploaded[] = $this->saveImage($imageService, $file, self::SIZE_IMAGE_DIR);
            } elseif (filter_var($row['delete_image'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                if (!empty($ps->image['directory'])) {
                    $toDeleteAfter[] = $ps->image;
                }
                $ps->image = null;
            }
            // در غیر این صورت، تصویر قبلی دست‌نخورده می‌ماند

            $ps->save();
            $keepIds[] = $ps->id;
        }

        // سایزهای حذف‌شده از فرم: soft delete
$product->productSizes()->whereNotIn('id', $keepIds)->get()->each->delete();
    }

    private function syncRelations(Products $product, Request $request): void
    {
        if ($request->has('fabric_ids')) {
            $product->fabrics()->sync($request->fabric_ids);
        }
        if ($request->has('color_ids')) {
            $product->colors()->sync($request->color_ids);
        }
        if ($request->has('category_values')) {
            $product->categoryValues()->delete();
            foreach ($request->category_values as $item) {
                $product->categoryValues()->create([
                    'attribute_id'      => $item['attribute_id'],
                    'category_value_id' => $item['value_id'] ?? null,
                    'value'             => $item['value'] ?? null,
                ]);
            }
        }
    }

    private function loadRelations(Products $product): Products
    {
        return $product->load([
            'gallery' => fn ($q) => $q->orderBy('sort_order'),
            'productSizes.size',
        ]);
    }
}