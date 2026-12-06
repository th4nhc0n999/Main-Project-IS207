<?php

namespace App\Http\Requests\Profile;

use App\Support\ProfileAddressCatalog;
use Illuminate\Validation\Validator;

trait ProfileContactFields
{
    private function contactRules(bool $partial = false): array
    {
        $prefix = $partial ? ['sometimes', 'required'] : ['required'];

        return [
            'province' => [...$prefix, 'string', 'max:150'],
            'district' => [...$prefix, 'string', 'max:150'],
            'ward' => [...$prefix, 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:500'],
            'ethnicity' => [...$prefix, 'string', 'max:100'],
            'occupation' => ['nullable', 'string', 'max:150'],
            'email' => ['nullable', 'email:rfc', 'max:254'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->hasAny(['province', 'district', 'ward'])) {
                return;
            }
            $profile = $this->route('patient_profile');
            $province = $this->input('province', $profile?->province);
            $district = $this->input('district', $profile?->district);
            $ward = $this->input('ward', $profile?->ward);
            $options = app(ProfileAddressCatalog::class)->options($province, $district);
            foreach (['province' => ['provinces', 'Tỉnh/thành không có trong danh mục địa chỉ đã chọn.'],
                'district' => ['districts', 'Quận/huyện không thuộc tỉnh/thành đã chọn.'],
                'ward' => ['wards', 'Phường/xã không thuộc quận/huyện đã chọn.']] as $field => [$list, $message]) {
                if ($$field && ! in_array($$field, $options[$list], true)) {
                    $validator->errors()->add($field, $message);
                }
            }
        });
    }
}
