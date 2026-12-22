<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\Shop\CheckoutRequest;
use App\Http\Requests\Shop\OrderIndexRequest;
use App\Http\Resources\Shop\OrderResource;
use App\Http\Services\Order\OrderService;
use App\Http\Services\Payment\ZibalService;
use App\Models\Shop\Cart;
use App\Models\Shop\Order;
use App\Models\User\Address;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class OrderController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly OrderService $orderService,
        private readonly ZibalService $zibalService,
    ) {}

    public function index(OrderIndexRequest $request): AnonymousResourceCollection
    {
        $orders = Order::query()
            ->forUser($request->user()->id)
            ->status($request->query('status'))
            ->with('items')
            ->latest()
            ->paginate($request->integer('per_page', 10));

        return OrderResource::collection($orders);
    }

    public function show(Order $order)
    {
        $this->authorize('view', $order);

        return new OrderResource($order->load(['items', 'payments']));
    }

    public function checkout(CheckoutRequest $request): JsonResponse
    {
        $user = $request->user();
        $notes = $request->validated('notes');

        try {
            $order = DB::transaction(function () use ($request, $user, $notes) {
                // قفل سبد: دو درخواست هم‌زمان (دوبار کلیک) پشت هم اجرا می‌شوند
                $cart = Cart::where('user_id', $user->id)
                    ->lockForUpdate()
                    ->first();

                if (! $cart || $cart->load('items')->items->isEmpty()) {
                    abort(422, 'سبد خرید خالی است');
                }

                $addressData = $this->formatAddress($this->resolveAddress($request));
                $fingerprint = $this->fingerprint($cart, $addressData, $notes);

                // فقط اگر اقلام، آدرس و توضیحات دقیقاً همان قبلی باشد
                if ($existing = $this->findReusablePendingOrder($user->id, $fingerprint)) {
                    return $existing;
                }

                $order = $this->orderService->checkout(
                    user: $user,
                    cart: $cart,
                    addressData: $addressData,
                    notes: $notes,
                );

                Cache::put($this->fingerprintKey($order->id), $fingerprint, now()->addHour());

                return $order;
            });
        } catch (HttpResponseException|HttpExceptionInterface|ModelNotFoundException|ValidationException $e) {
            // خطاهای ۴۰۴ و ۴۲۲ نباید تبدیل به ۵۰۰ شوند
            throw $e;
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'ثبت سفارش با خطا مواجه شد'], 500);
        }

        // سفارش ثبت شده؛ اگر درگاه خطا داد، سفارش pending می‌ماند و دفعه‌ی بعد دوباره استفاده می‌شود
        try {
            $payment = $this->zibalService->createPayment(
                (int) round($order->total_price),
                "پرداخت سفارش #{$order->id}",
                $user,
                $order->id,
                route('payment.verify'),
            );
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'message'  => 'اتصال به درگاه پرداخت ناموفق بود، لطفاً دوباره تلاش کنید',
                'order_id' => $order->id,
            ], 502);
        }

        return response()->json([
            'payment_url' => $payment['payment_url'],
            'authority'   => $payment['authority'],
        ]);
    }

    private function findReusablePendingOrder(int $userId, string $fingerprint): ?Order
    {
        $order = Order::query()
            ->forUser($userId)
            ->status('pending')
            ->latest()
            ->first();

        if (! $order || Cache::get($this->fingerprintKey($order->id)) !== $fingerprint) {
            return null;
        }

        return $order;
    }

    /** slug آیتم سبد شامل محصول، سایز، پارچه و ویژگی‌هاست */
    private function fingerprint(Cart $cart, array $addressData, ?string $notes): string
    {
        $items = $cart->items
            ->map(fn ($item) => "{$item->slug}:{$item->quantity}")
            ->sort()
            ->values()
            ->all();

        return hash('sha256', json_encode([$items, $addressData, $notes]));
    }

    private function fingerprintKey(int $orderId): string
    {
        return "checkout:fingerprint:{$orderId}";
    }

    private function resolveAddress(CheckoutRequest $request): Address
    {
        $addresses = $request->user()->addresses();

        if ($request->filled('address_id')) {
            $address = $addresses->findOrFail($request->integer('address_id'));
        } else {
            $data = $request->validated('new_address');

            $address = $addresses->firstOrCreate(
                Arr::only($data, ['state_id', 'city_id', 'address', 'plaque', 'unit', 'postal_code']),
                Arr::only($data, ['title']),
            );
        }

        return $address->loadMissing(['state', 'city']);
    }

    private function formatAddress(Address $address): array
    {
        return [
            'title'       => $address->title,
            'state'       => $address->state?->name,
            'city'        => $address->city?->name,
            'address'     => $address->address,
            'plaque'      => $address->plaque,
            'unit'        => $address->unit,
            'postal_code' => $address->postal_code,
        ];
    }
}