<?php

namespace App\Http\Services\Payment;

use App\Models\Shop\Payment;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ZibalService
{
    private string $merchantId;

    private string $baseUrl;

    public function __construct()
    {
        $this->merchantId = (string) config('services.zibal.merchant_id');
        $this->baseUrl = rtrim((string) config('services.zibal.base_url'), '/');
    }

    /**
     * مبلغ ورودی به تومان است.
     *
     * @throws RuntimeException|\Illuminate\Http\Client\RequestException|\Illuminate\Http\Client\ConnectionException
     */
    public function createPayment(int $amount, string $description, $user, int $orderId, string $callbackUrl): array
    {
        $result = $this->post('/v1/request', [
            'amount'      => $amount * 10, // ریال
            'description' => $description,
            'callbackUrl' => $callbackUrl,
            'mobile'      => $user->mobile,
            'orderId'     => (string) $orderId,
        ]);

        if (($result['result'] ?? null) != 100 || empty($result['trackId'])) {
            throw new RuntimeException('Zibal request failed: ' . json_encode($result));
        }

        $payment = Payment::create([
            'user_id'     => $user->id,
            'order_id'    => $orderId,
            'amount'      => $amount,
            'description' => $description,
            'authority'   => $result['trackId'],
            'status'      => 'pending',
        ]);

        return [
            'success'     => true,
            'payment_url' => $this->baseUrl . '/start/' . $result['trackId'],
            'authority'   => $result['trackId'],
            'payment_id'  => $payment->id,
        ];
    }

    /** فقط با درگاه صحبت می‌کند؛ ذخیره در دیتابیس به عهده‌ی کنترلر است. */
    public function verifyPayment(string $trackId): array
    {
        return $this->post('/v1/verify', ['trackId' => $trackId]);
    }

    public function inquiry(string $trackId): array
    {
        return $this->post('/v1/inquiry', ['trackId' => $trackId]);
    }

    private function post(string $path, array $data): array
    {
        return Http::timeout(15)
            ->acceptJson()
            ->post($this->baseUrl . $path, ['merchant' => $this->merchantId] + $data)
            ->throw()
            ->json() ?? [];
    }
}