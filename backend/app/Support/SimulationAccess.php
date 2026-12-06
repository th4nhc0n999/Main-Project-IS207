<?php

namespace App\Support;

class SimulationAccess
{
    public static function allowed(): bool
    {
        return app()->environment(['local', 'testing']) || config('payment.demo_gateway.enabled');
    }

    public static function ensureAllowed(): void
    {
        abort_unless(self::allowed(), 403, 'Chỉ dùng chức năng mô phỏng trong môi trường được bật.');
    }
}
