<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ReconcileMomoPayments
{
    public function run(): int
    {
        $limit = max(1, min(20, (int) config('payment.momo.reconcile.batch_size', 10)));
        $rows = DB::table('payment_transactions as t')->join('payments as p', 'p.id', '=', 't.payment_id')
            ->join('bookings as b', 'b.id', '=', 'p.booking_id')
            ->where('t.status', 'pending')->where('t.source', 'gateway')->where('t.transaction_code', 'like', 'MOMO-%')
            ->where('b.hold_expires_at', '<=', now())
            ->where('b.hold_expires_at', '>=', now()->subHours((int) config('payment.momo.reconcile.window_hours', 24)))
            ->whereRaw("COALESCE(JSON_UNQUOTE(JSON_EXTRACT(t.raw_payload, '$.auto_reconcile.stopped')), 'false') != 'true'")
            ->whereRaw("COALESCE(JSON_EXTRACT(t.raw_payload, '$.auto_reconcile.next_after'), 0) <= ?", [now()->timestamp])
            ->orderBy('t.updated_at')->limit($limit)->select('t.*')->get();
        $attempted = 0;
        foreach ($rows as $candidate) {
            $claimed = DB::transaction(function () use ($candidate) {
                $row = DB::table('payment_transactions')->where('id', $candidate->id)->lockForUpdate()->first();
                $meta = json_decode($row->raw_payload ?? '{}', true) ?: [];
                $state = $meta['auto_reconcile'] ?? [];
                $maximum = max(1, (int) config('payment.momo.reconcile.max_attempts', 8));
                if ($row->status !== 'pending' || ($meta['provider'] ?? '') !== 'momo_sandbox'
                    || ($state['stopped'] ?? false) || ($state['next_after'] ?? 0) > now()->timestamp) {
                    return null;
                }
                $count = (int) ($state['attempts'] ?? 0);
                if ($count >= $maximum) {
                    return null;
                }
                $meta['auto_reconcile'] = ['attempts' => $count + 1,
                    // Lease is persisted before HTTP; overlapping scheduler workers cannot query twice.
                    'next_after' => now()->timestamp + max(60, (int) config('payment.momo.reconcile.interval_seconds', 60)),
                    'last_attempt_at' => now()->toIso8601String(), 'stopped' => false];
                DB::table('payment_transactions')->where('id', $row->id)->update(['raw_payload' => json_encode($meta, JSON_THROW_ON_ERROR), 'updated_at' => now()]);

                return $row;
            });
            if (! $claimed) {
                continue;
            }
            $attempted++;
            try {
                app(MomoSandboxService::class)->refresh($claimed, app(PaymentGatewayService::class), true);
            } catch (Throwable $error) {
                // No credentials/payloads in logs; an unavailable query is not a failed collection.
                Log::warning('MoMo automatic reconciliation unavailable', ['transaction_id' => $claimed->id, 'error_type' => get_class($error)]);
            }
            DB::transaction(function () use ($claimed) {
                $row = DB::table('payment_transactions')->where('id', $claimed->id)->lockForUpdate()->first();
                $meta = json_decode($row->raw_payload ?? '{}', true) ?: [];
                if ($row->status === 'pending' && ($meta['auto_reconcile']['attempts'] ?? 0) >= max(1, (int) config('payment.momo.reconcile.max_attempts', 8))) {
                    $meta['auto_reconcile']['stopped'] = true;
                    $meta['auto_reconcile']['needs_review'] = true;
                    DB::table('payment_transactions')->where('id', $row->id)->update(['raw_payload' => json_encode($meta, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
                    app(AuditLogger::class)->log('PAYMENT_RECONCILIATION_REQUIRED', 'payment_transaction', $row->id, 'system',
                        ['transaction_code' => $row->transaction_code, 'attempts' => $meta['auto_reconcile']['attempts']]);
                }
            });
        }

        return $attempted;
    }
}
