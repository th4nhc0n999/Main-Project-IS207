<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\User;

/** Historical store_pay rows remain readable; no new selection or counter collection. */
class StorePayService
{
    public function select(int $id, User $actor): Booking
    {
        abort(410, 'Đã ngừng thanh toán tại cơ sở. Vui lòng chọn phương thức trực tuyến.');
    }

    public function confirm(int $id, User $admin): Booking
    {
        abort(410, 'Đã ngừng thu tại quầy. Lịch sử cũ chỉ dùng để đối soát.');
    }
}
