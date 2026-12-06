<?php

namespace App\Support;

class ProfileAddressCatalog
{
    private array $provinces;

    public function __construct()
    {
        $this->provinces = json_decode(file_get_contents(resource_path('data/vn-addresses-legacy.json')), true, flags: JSON_THROW_ON_ERROR)['provinces'];
    }

    public function options(?string $province = null, ?string $district = null): array
    {
        $districts = collect($this->provinces)->firstWhere('name', $province)['districts'] ?? [];

        return [
            'catalog' => 'vn-legacy-before-2025-07',
            'description' => 'Danh mục địa chỉ cũ trước 07/2025 (tỉnh/thành, quận/huyện, phường/xã).',
            'guardian_age_threshold' => (int) config('medsi.guardian_age_threshold', 18),
            'identity_card_age_threshold' => (int) config('medsi.identity_card_age_threshold', 14),
            'provinces' => array_column($this->provinces, 'name'),
            'districts' => array_column($districts, 'name'),
            'wards' => collect($districts)->firstWhere('name', $district)['wards'] ?? [],
        ];
    }
}
