<?php

namespace App\Support;

class DataMasker
{
    /**
     * BR-AUTH-14: chỉ giữ ba số cuối, kể cả số điện thoại giám hộ.
     */
    public static function maskPhone(?string $phone): ?string
    {
        if (! $phone) {
            return null;
        }
        $length = strlen($phone);

        return $length <= 3 ? str_repeat('*', $length) : str_repeat('*', $length - 3).substr($phone, -3);
    }

    /**
     * BR-AUTH-14: giữ ba số đầu và ba số cuối, che toàn bộ phần giữa.
     */
    public static function maskIdentityCard(?string $idCard): ?string
    {
        if (! $idCard) {
            return null;
        }

        $length = strlen($idCard);
        if ($length <= 6) {
            return str_repeat('*', $length);
        }

        return substr($idCard, 0, 3).str_repeat('*', $length - 6).substr($idCard, -3);
    }

    /**
     * Che mờ mã thẻ Bảo hiểm y tế (BHYT): giữ 5 ký tự đầu (mã đối tượng/mức hưởng/tỉnh), 2 ký tự cuối
     * Ví dụ: DN4010123456789 -> DN401*****89
     */
    public static function maskHealthInsurance(?string $code): ?string
    {
        if (! $code) {
            return null;
        }

        $length = strlen($code);
        if ($length <= 6) {
            return str_repeat('*', $length);
        }

        $prefix = substr($code, 0, min(5, $length - 3));
        $suffix = substr($code, -2);

        return $prefix.'*****'.$suffix;
    }
}
