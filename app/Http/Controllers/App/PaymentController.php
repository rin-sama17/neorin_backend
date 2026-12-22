<?php

namespace App\Http\Controllers\App;

use App\Events\PaymentSucceeded;
use App\Http\Controllers\Controller;
use App\Http\Services\Payment\ZibalService;
use App\Models\Shop\Order;
use App\Models\Shop\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class PaymentController extends Controller
{
    /** پرداخت دوباره‌ی یک سفارش pending */
    public function createPayment(Request $request, ZibalService $zibalService): JsonResponse
    {
        $data = $request->validate([
            'order_id' => 'required|integer',
        ]);

        // مالکیت سفارش بررسی می‌شود و مبلغ از دیتابیس می‌آید، نه از کلاینت
        $order = Order::query()
            ->forUser($request->user()->id)
            ->findOrFail($data['order_id']);

        if ($order->order_status !== 'pending') {
            return response()->json([
                'success' => false,
                'message' => 'این سفارش قابل پرداخت نیست',
            ], 422);
        }

        try {
            $result = $zibalService->createPayment(
                (int) round($order->total_price),
                "پرداخت سفارش #{$order->id}",
                $request->user(),
                $order->id,
                route('payment.verify'),
            );
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'اتصال به درگاه پرداخت ناموفق بود',
            ], 502);
        }

        return response()->json($result);
    }

    public function verifyPayment(Request $request, ZibalService $zibalService): RedirectResponse
    {
        $trackId = (string) $request->input('trackId', '');

        $payment = $trackId === ''
            ? null
            : Payment::where('authority', $trackId)->first();

        if (! $payment) {
            return $this->redirectToFrontend($trackId, 'NOK');
        }

        if ($payment->status === 'paid') {
            return $this->redirectToFrontend($trackId, 'OK');
        }

        // مقادیر query string رشته‌اند. success=1 یعنی پرداخت موفق (هنوز تأیید نشده)
        if ((string) $request->input('success') !== '1') {
            $payment->update(['status' => 'failed']);

            return $this->redirectToFrontend($trackId, 'NOK');
        }

        $paidOrder = null;

        try {
            $status = DB::transaction(function () use ($payment, $trackId, $zibalService, &$paidOrder) {
                // قفل سفارش: callbackهای هم‌زمان و پرداخت‌های موازی پشت هم اجرا می‌شوند
                $order = Order::whereKey($payment->order_id)->lockForUpdate()->first();

                if (! $order) {
                    return 'NOK';
                }

                $payment->refresh();

                if ($payment->status === 'paid') {
                    return 'OK';
                }

                // سفارش با تراکنش دیگری پرداخت شده؛ این یکی را تأیید نمی‌کنیم
                if ($order->order_status === 'paid') {
                    $payment->update(['status' => 'failed']);

                    return 'OK';
                }

                $result = $zibalService->verifyPayment($trackId);
                $code = $result['result'] ?? null;

                // 201: قبلاً تأیید شده ولی در دیتابیس ما ثبت نشده
                if ($code == 201) {
                    $result = $zibalService->inquiry($trackId);
                    $code = $result['result'] ?? null;
                }

                if ($code != 100 || ($result['status'] ?? null) != 1) {
                    // 202: پرداخت نشده یا ناموفق. بقیه‌ی خطاها pending می‌مانند
                    if ($code == 202) {
                        $payment->update(['status' => 'failed']);
                    }

                    report(new \RuntimeException("Zibal verify failed [{$trackId}]: " . json_encode($result)));

                    return 'NOK';
                }

                $expectedRial = (int) round($payment->amount * 10);

                if ((int) ($result['amount'] ?? 0) !== $expectedRial) {
                    report(new \RuntimeException("Zibal amount mismatch [{$trackId}]: " . json_encode($result)));

                    return 'NOK';
                }

                $payment->update([
                    'status'           => 'paid',
                    'ref_id'           => $result['refNumber'] ?? null,
                    'card_pan'         => $result['cardNumber'] ?? null,
                    'trace_no'         => $trackId,
                    'gateway_response' => $result,
                ]);

                $order->update(['order_status' => 'paid']);
                $paidOrder = $order;

                return 'OK';
            });
        } catch (Throwable $e) {
            report($e);

            return $this->redirectToFrontend($trackId, 'NOK');
        }

        // بعد از commit و فقط یک بار
        if ($paidOrder) {
            // خطای listener نباید پرداخت ثبت‌شده را برای کاربر ناموفق نشان دهد
            rescue(fn () => event(new PaymentSucceeded($paidOrder, $payment)));
        }

        return $this->redirectToFrontend($trackId, $status);
    }

    public function getPayment(Request $request, int $id): JsonResponse
    {
        $payment = Payment::where('id', $id)
            ->where('user_id', $request->user()->id)
            ->first();

        if (!$payment) {
            return response()->json([
                'success' => false,
                'message' => 'تراکنش یافت نشد',
            ], 404);
        }

        return response()->json($payment->makeHidden('gateway_response'));
    }
    public function getPaymentByAuthority(Request $request, string $authority)
    { 
        $payment = Payment::where('authority', $authority)

            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        return response()->json($payment->only([
            'order_id', 'amount', 'status', 'ref_id', 'card_pan', 'authority', 'updated_at',
        ]));
    }

    private function redirectToFrontend(?string $trackId, string $status): RedirectResponse
    {
        $base = rtrim(config('app.frontend_url'), '/');

        $query = http_build_query([
            'Authority' => $trackId ?? '',
            'Status'    => $status,
        ]);

        return redirect()->away("{$base}/payment-status?{$query}");
    }
}