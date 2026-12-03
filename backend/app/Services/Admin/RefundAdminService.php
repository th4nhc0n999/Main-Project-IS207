<?php

namespace App\Services\Admin;

use App\Models\Refund;
use App\Models\User;
use App\Services\RefundService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class RefundAdminService
{
    /**
     * Tra cứu danh sách hoàn tiền (có thể lọc theo status).
     */
    public function list(?string $status = null): Collection
    {
        $query = Refund::with(['booking', 'payment', 'requestedUser', 'approvedUser'])
            ->latest('id');

        if ($status) {
            $query->where('status', $status);
        }

        return $query->get();
    }

    /**
     * Xem chi tiết một yêu cầu hoàn tiền.
     */
    public function find(int $id): Refund
    {
        return Refund::with(['booking', 'payment', 'requestedUser', 'approvedUser'])->findOrFail($id);
    }

    /**
     * Quyết định của Admin: Duyệt (approved) hoặc Từ chối (rejected).
     */
    public function decide(int $id, string $decision, User $admin, ?string $reason = null): Refund
    {
        if (! in_array($decision, ['approve', 'reject'], true)) {
            throw new InvalidArgumentException('Quyết định không hợp lệ.');
        }

        return DB::transaction(function () use ($id, $decision, $admin, $reason) {
            app(RefundService::class)->transition($id, $decision === 'approve' ? 'approved' : 'rejected', $admin);
            if ($reason !== null) {
                DB::table('refunds')->where('id', $id)->update(['reason' => $reason]);
            }

            return Refund::findOrFail($id);
        });
    }

    /**
     * Xử lý giải ngân mô phỏng: chuyển từ approved/processing sang succeeded.
     * Cập nhật payments.refunded_amount và payments.status.
     */
    public function processSimulatedSuccess(int $id, User $admin): Refund
    {
        return DB::transaction(function () use ($id, $admin) {
            $service = app(RefundService::class);
            $refund = Refund::findOrFail($id);
            if ($refund->status->value === 'approved') {
                $service->transition($id, 'processing', $admin);
            }
            $service->transition($id, 'succeeded', $admin);

            return Refund::findOrFail($id);
        });
    }
}
