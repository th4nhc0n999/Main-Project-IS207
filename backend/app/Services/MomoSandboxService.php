<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MomoSandboxService
{
    private const ENDPOINT = 'https://test-payment.momo.vn/v2/gateway/api/';

    public const METHODS = ['momo' => 'captureWallet', 'atm' => 'payWithATM', 'credit_card' => 'payWithCC'];

    private const CHECKOUT_EXPIRED_CODE = 1005;

    private const FAILURE_CODES = [98, 1001, 1002, 1003, 1004, self::CHECKOUT_EXPIRED_CODE, 1006, 1007, 1017, 1026, 4001, 4002, 4100];

    public static function shouldUseSandbox(string $method): bool
    {
        return isset(self::METHODS[$method])
            && (config('payment.momo.enabled')
                || (app()->environment(['local', 'testing']) && ! config('payment.demo_gateway.enabled')));
    }

    public function assertConfigured(bool $existing = false): void
    {
        abort_unless(
            $existing || config('payment.momo.enabled') || app()->environment(['local', 'testing']),
            403,
            'MoMo sandbox chỉ dùng trong môi trường thử nghiệm.'
        );
        $this->assertCredentials();
        if ($this->localCheckout()) {
            return;
        }
        foreach (['ipn_url', 'redirect_url'] as $key) {
            $url = config('payment.momo.'.$key);
            abort_unless(filter_var($url, FILTER_VALIDATE_URL) && parse_url($url, PHP_URL_SCHEME) === 'https',
                503, 'URL MoMo sandbox phải là HTTPS.');
        }
    }

    private function assertCredentials(): void
    {
        foreach (['partner_code', 'access_key', 'secret_key'] as $key) {
            abort_if(blank(config('payment.momo.'.$key)), 503, 'Laravel chưa nhận đủ thông tin đối tác MoMo Sandbox.');
        }
    }

    public static function isMomo(object $transaction): bool
    {
        $meta = json_decode($transaction->raw_payload ?? '{}', true) ?: [];

        return str_starts_with($transaction->transaction_code, 'MOMO-') || ($meta['provider'] ?? '') === 'momo_sandbox';
    }

    private function localCheckout(): bool
    {
        return app()->environment('local') && blank(config('payment.momo.ipn_url'))
            && blank(config('payment.momo.redirect_url'));
    }

    public function checkout(object $transaction, string $method, string $email, string $description, int $bookingId, ?string $origin): array
    {
        $this->assertConfigured(true);
        $max = $method === 'credit_card' ? 10000000 : 50000000;
        if ($transaction->amount < 1000 || $transaction->amount > $max) {
            throw ValidationException::withMessages(['amount' => 'Số tiền ngoài hạn mức của phương thức MoMo.']);
        }
        if ($method === 'credit_card' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['email' => 'Thanh toán thẻ quốc tế cần email tài khoản hợp lệ.']);
        }

        // Persist the attempt before HTTP. An uncertain response must not start a second collection.
        $state = DB::transaction(function () use ($transaction) {
            $row = DB::table('payment_transactions')->where('id', $transaction->id)->lockForUpdate()->first();
            $meta = $this->metadata($row);
            abort_unless(($meta['provider'] ?? '') === 'momo_sandbox', 422, 'Giao dịch không thuộc MoMo sandbox.');
            if ($row->status !== 'pending' || isset($meta['create_attempted_at'])) {
                return ['send' => false, 'meta' => $meta];
            }
            $meta['create_attempted_at'] = now()->toIso8601String();
            $meta['partner_code'] = config('payment.momo.partner_code');
            $this->saveMetadata($row->id, $meta);

            return ['send' => true, 'meta' => $meta];
        });
        if (! $state['send']) {
            return $this->checkoutData($state['meta']);
        }
        $code = $transaction->transaction_code;
        $baseRedirect = $this->localCheckout()
            ? ($this->localFrontend($origin).'/payment')
            : (string) config('payment.momo.redirect_url');
        $separator = str_contains($baseRedirect, '?') ? '&' : '?';
        $redirectUrl = "{$baseRedirect}{$separator}booking_id={$bookingId}&from=momo";
        $body = [
            'partnerCode' => config('payment.momo.partner_code'), 'requestId' => $code,
            'orderId' => $code, 'amount' => (int) $transaction->amount,
            'orderInfo' => $description,
            'redirectUrl' => $redirectUrl,
            // Sandbox create requires this field. Local checkout retrieves results via query.
            'ipnUrl' => $this->localCheckout() ? 'https://localhost/api/payments/momo/ipn' : config('payment.momo.ipn_url'),
            'requestType' => self::METHODS[$method],
            'extraData' => '', 'autoCapture' => true, 'lang' => 'vi',
        ];
        $body['signature'] = $this->sign($body, ['amount', 'extraData', 'ipnUrl', 'orderId',
            'orderInfo', 'partnerCode', 'redirectUrl', 'requestId', 'requestType']);
        if ($method === 'credit_card') {
            $body['userInfo'] = ['email' => $email];
        }
        $data = $this->post('create', $body);
        $this->assertIdentity($data, $transaction, $code);
        // resultCode=0 here means a checkout was created, NOT that money was received.
        $links = [];
        if ((int) $data['resultCode'] === 0) {
            foreach (['payUrl', 'qrCodeUrl', 'deeplink'] as $key) {
                if (isset($data[$key]) && is_string($data[$key]) && strlen($data[$key]) <= 8192) {
                    $links[$key] = $data[$key];
                }
            }
            if (isset($links['payUrl'])) {
                abort_unless(parse_url($links['payUrl'], PHP_URL_SCHEME) === 'https'
                    && parse_url($links['payUrl'], PHP_URL_HOST) === 'test-payment.momo.vn', 502, 'URL thanh toán MoMo không hợp lệ.');
            }
        }
        $meta = DB::transaction(function () use ($transaction, $data, $links) {
            $row = DB::table('payment_transactions')->where('id', $transaction->id)->lockForUpdate()->first();
            $meta = $this->metadata($row);
            $meta['create_result_code'] = (int) $data['resultCode'];
            $meta['checkout'] = $links;
            $meta['create_failed'] = in_array((int) $data['resultCode'], self::FAILURE_CODES, true);
            $this->saveMetadata($row->id, $meta);

            return $meta;
        });

        if ($meta['create_failed']) {
            $payment = DB::table('payments')->find($transaction->payment_id);
            app(PaymentGatewayService::class)->callback($payment->booking_id, $code, (int) $transaction->amount, 'failed');
        }

        return $this->checkoutData($meta);
    }

    public function ipn(array $data, PaymentGatewayService $gateway): void
    {
        $this->assertCredentials();
        abort_if($this->localCheckout(), 403, 'Khi chạy local, dùng chức năng kiểm tra kết quả từ MoMo.');
        $expected = $this->sign($data, ['amount', 'extraData', 'message', 'orderId', 'orderInfo',
            'orderType', 'partnerCode', 'payType', 'requestId', 'responseTime', 'resultCode', 'transId']);
        abort_unless(hash_equals($expected, $data['signature']), 403, 'Chữ ký MoMo không hợp lệ.');
        $transaction = $this->find($data['orderId']);
        $this->assertIdentity($data, $transaction, $transaction->transaction_code);
        $this->recordResult($transaction, $data, $gateway);
    }

    public function refresh(object $transaction, PaymentGatewayService $gateway, bool $automatic = false): object
    {
        $transaction = $this->find($transaction->transaction_code);
        $this->assertCredentials();
        $requestId = (string) Str::uuid();
        $body = ['partnerCode' => config('payment.momo.partner_code'), 'orderId' => $transaction->transaction_code,
            'requestId' => $requestId, 'lang' => 'vi'];
        $body['signature'] = $this->sign($body, ['orderId', 'partnerCode', 'requestId']);
        $data = $this->post('query', $body, $automatic ? (int) config('payment.momo.reconcile.timeout_seconds', 4) : 35);
        $this->assertIdentity($data, $transaction, $requestId, fromQuery: true);
        // Query responses are received directly over verified HTTPS, not from a browser redirect.
        $this->recordResult($transaction, $data, $gateway);

        return DB::table('payment_transactions')->find($transaction->id);
    }

    private function recordResult(object $transaction, array $data, PaymentGatewayService $gateway): void
    {
        $result = (int) $data['resultCode'];
        // autoCapture=true: 9000 is accepted for the one-step flow per MoMo result-code documentation.
        $status = in_array($result, [0, 9000], true) ? 'success'
            : (in_array($result, self::FAILURE_CODES, true) ? 'failed' : null);
        $receipt = $data['transId'] ?? null;
        $validReceipt = $receipt !== null && ctype_digit((string) $receipt) && (int) $receipt > 0;
        $payment = DB::table('payments')->find($transaction->payment_id);
        if ($status === 'success' && ! $validReceipt) {
            $gateway->flagConflict($payment->booking_id, $transaction->transaction_code,
                ['incoming_status' => 'success', 'resultCode' => $result]);

            return;
        }
        DB::transaction(function () use ($transaction, $data, $gateway, $status, $payment) {
            // Common lock order also protects receipt identity against concurrent IPN/query.
            $reference = DB::table('bookings')->find($payment->booking_id);
            DB::table('slots')->where('id', $reference->slot_id)->lockForUpdate()->first();
            DB::table('bookings')->where('id', $reference->id)->lockForUpdate()->first();
            DB::table('payments')->where('id', $payment->id)->lockForUpdate()->first();
            $row = DB::table('payment_transactions')->where('id', $transaction->id)->lockForUpdate()->first();
            $meta = $this->metadata($row);
            $previousReceipt = $meta['collection_trans_id'] ?? (($row->status === 'success') ? ($meta['result']['transId'] ?? null) : null);
            if ($status === 'success' && $previousReceipt && (string) $previousReceipt !== (string) $data['transId']) {
                $gateway->flagConflict($payment->booking_id, $row->transaction_code,
                    ['incoming_status' => 'success', 'resultCode' => (int) $data['resultCode'], 'transId' => (string) $data['transId']]);

                return;
            }
            if ($status !== null) {
                $gateway->callback($payment->booking_id, $row->transaction_code, (int) $row->amount, $status);
                $row = DB::table('payment_transactions')->find($row->id);
                $meta = $this->metadata($row);
            }
            $observation = array_intersect_key($data, array_flip(['transId', 'resultCode', 'responseTime']));
            $meta['last_observation'] = $observation;
            if ($status === 'success') {
                if (isset($meta['result']) && ($meta['result']['resultCode'] ?? 0) !== 0) {
                    $meta['previous_result'] ??= $meta['result'];
                }
                $meta['result'] = $observation;
                $meta['collection_trans_id'] = (string) $data['transId'];
            } elseif ($row->status !== 'success' && $status === 'failed') {
                $meta['result'] = $observation;
            }
            if ($status === null && ! in_array((int) $data['resultCode'], [1000, 7000, 7002], true)) {
                $meta['reconciliation'] = ['status' => 'needs_review', 'resultCode' => (int) $data['resultCode'], 'detected_at' => now()->toIso8601String()];
            }
            $this->saveMetadata($row->id, $meta);
        });
    }

    private function localFrontend(?string $origin): string
    {
        $configured = rtrim((string) config('payment.frontend_url', 'http://localhost:5173'), '/');
        $allowed = array_map(fn ($value) => rtrim($value, '/'), array_filter(config('cors.allowed_origins', [])));
        $allowed[] = $configured;
        $candidate = $origin && in_array(rtrim($origin, '/'), $allowed, true) ? rtrim($origin, '/') : $configured;
        $parts = parse_url($candidate);
        abort_unless($parts && in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            && in_array($parts['host'] ?? '', ['localhost', '127.0.0.1', '[::1]'], true)
            && empty($parts['user']) && empty($parts['pass']) && empty($parts['query']) && empty($parts['fragment'])
            && empty($parts['path']), 503, 'Cần cấu hình đúng FRONTEND_URL local được cho phép.');

        return $candidate;
    }

    private function find(string $code): object
    {
        $row = DB::table('payment_transactions')->where('transaction_code', $code)->first();
        abort_unless($row && ($this->metadata($row)['provider'] ?? '') === 'momo_sandbox', 404, 'Không tìm thấy giao dịch MoMo.');

        return $row;
    }

    private function assertIdentity(array $data, object $transaction, string $requestId, bool $fromQuery = false): void
    {
        $meta = $this->metadata(DB::table('payment_transactions')->find($transaction->id));
        $resultCode = filter_var($data['resultCode'] ?? null, FILTER_VALIDATE_INT);
        $amount = $data['amount'] ?? null;
        $amountMatches = is_scalar($amount) && preg_match('/^\d+$/', (string) $amount)
            && (string) $amount === (string) (int) $transaction->amount;
        // MoMo can omit the amount when a status query confirms an expired checkout.
        $expiredWithoutAmount = $fromQuery && $resultCode === self::CHECKOUT_EXPIRED_CODE && $amount === null;

        abort_unless(($data['partnerCode'] ?? null) === config('payment.momo.partner_code')
            && ($meta['partner_code'] ?? null) === config('payment.momo.partner_code')
            && ($data['orderId'] ?? null) === $transaction->transaction_code
            && ($data['requestId'] ?? null) === $requestId
            && $resultCode !== false && ($amountMatches || $expiredWithoutAmount),
            422, 'Kết quả MoMo không khớp giao dịch.');
    }

    private function sign(array $data, array $keys): string
    {
        $parts = ['accessKey='.config('payment.momo.access_key')];
        foreach ($keys as $key) {
            $parts[] = $key.'='.($data[$key] ?? '');
        }

        return hash_hmac('sha256', implode('&', $parts), config('payment.momo.secret_key'));
    }

    private function post(string $action, array $body, int $timeout = 35): array
    {
        try {
            $response = Http::asJson()->acceptJson()->connectTimeout(min(10, $timeout))->timeout($timeout)
                ->withOptions(['allow_redirects' => false])->post(self::ENDPOINT.$action, $body);
        } catch (ConnectionException) {
            Log::warning('MoMo Sandbox connection failed', ['action' => $action]);
            abort(503, 'Chưa nhận được phản hồi MoMo. Giữ giao dịch chờ và truy vấn lại, không tạo khoản thu mới.');
        }

        $data = $response->json();
        if (! $response->successful() || ! is_array($data)) {
            $contentType = trim(Str::before($response->header('Content-Type'), ';'));
            $cloudflareRay = $response->header('CF-Ray');
            $server = strtolower(trim(Str::before($response->header('Server'), '/')));
            Log::warning('MoMo Sandbox returned an invalid response', [
                'response_server' => in_array($server, ['nginx', 'openresty', 'cloudflare', 'cloudfront', 'akamai'], true) ? $server : null,
                'content_type' => preg_match('~^[a-z0-9.+-]+/[a-z0-9.+-]+$~iD', $contentType) ? $contentType : null,
                'cloudflare_challenge' => $response->header('cf-mitigated') === 'challenge',
                'cloudflare_ray' => preg_match('/^[a-f0-9]{16,32}-[A-Z]{3}$/D', $cloudflareRay) ? $cloudflareRay : null,
                'action' => $action,
                'http_status' => $response->status(),
                'result_code' => filter_var($data['resultCode'] ?? null, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE),
                'has_json_payload' => is_array($data),
            ]);
            abort(502, 'MoMo chưa trả kết quả hợp lệ. Cần truy vấn lại giao dịch.');
        }

        return $data;
    }

    private function metadata(object $row): array
    {
        return json_decode($row->raw_payload ?? '{}', true) ?: [];
    }

    private function saveMetadata(int $id, array $meta): void
    {
        DB::table('payment_transactions')->where('id', $id)->update([
            'raw_payload' => json_encode($meta, JSON_THROW_ON_ERROR), 'updated_at' => now(),
        ]);
    }

    private function checkoutData(array $meta): array
    {
        return ['provider' => 'momo_sandbox', 'simulation' => false, 'sandbox' => true,
            'checkout' => $meta['checkout'] ?? [], 'gateway_result_code' => $meta['create_result_code'] ?? null,
            'needs_query' => empty($meta['checkout']) && empty($meta['create_failed']),
            ...(! empty($meta['create_failed']) ? ['status' => 'failed'] : [])];
    }
}
