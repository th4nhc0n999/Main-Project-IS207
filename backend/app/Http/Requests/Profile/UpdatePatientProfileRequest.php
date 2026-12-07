<?php

namespace App\Http\Requests\Profile;

use App\Models\PatientProfile;
use Carbon\Carbon;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdatePatientProfileRequest extends FormRequest
{
    use ProfileContactFields {
        withValidator as private validateContactFields;
    }

    public function authorize(): bool
    {
        $profile = $this->route('patient_profile');

        return $profile && ($this->user()?->can('update', $profile) ?? false);
    }

    public function rules(): array
    {
        $profile = $this->route('patient_profile');
        $ownerId = $profile?->user_id ?? $this->user()?->id;

        return [
            ...$this->contactRules(false),
            'full_name' => ['sometimes', 'required', 'string', 'max:150'],
            'dob' => ['sometimes', 'required', 'date', 'before_or_equal:today'],
            'gender' => ['sometimes', 'required', Rule::in(['male', 'female', 'other'])],
            'phone' => ['nullable', 'string', 'regex:/^(0[3|5|7|8|9])[0-9]{8}$/'],
            'relationship' => ['sometimes', 'required', 'string', Rule::in(StorePatientProfileRequest::ALLOWED_RELATIONSHIPS)],
            'identity_card_number' => [
                'nullable',
                'string',
                'regex:/^[0-9]{9,12}$/',
                Rule::unique('patient_profiles')
                    ->ignore($profile?->id)
                    ->where(function ($query) use ($ownerId) {
                        return $query->where('user_id', $ownerId)->whereNull('deleted_at');
                    }),
                function (string $attribute, mixed $value, Closure $fail) use ($ownerId, $profile): void {
                    $cccd = trim((string) ($value ?? ''));
                    if ($cccd === '' || ! $ownerId) {
                        return;
                    }
                    $existsArchived = PatientProfile::onlyTrashed()
                        ->where('user_id', $ownerId)
                        ->when($profile?->id, fn ($query, $id) => $query->where('id', '<>', $id))
                        ->where('identity_card_number', $cccd)
                        ->exists();
                    if ($existsArchived) {
                        $fail('Số CCCD/Định danh này đang thuộc một hồ sơ đã lưu trữ. Vui lòng khôi phục hồ sơ cũ trong mục "Hồ sơ đã lưu trữ" thay vì dùng lại số này.');
                    }
                },
            ],
            'identity_card_issue_place' => [
                'nullable',
                'string',
                'max:200',
            ],
            'identity_card_expiry_date' => [
                'nullable',
                'date',
            ],
            'health_insurance_code' => ['nullable', 'string', 'max:20'],
            'is_default' => ['nullable', 'boolean'],
            'guardian_name' => [
                'nullable',
                'string',
                'max:150',
            ],
            'guardian_phone' => [
                'nullable',
                'string',
                'regex:/^(0[3|5|7|8|9])[0-9]{8}$/',
            ],
            'guardian_relationship' => [
                'nullable',
                'string',
                'max:50',
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $this->validateContactFields($validator);

        $validator->after(function (Validator $validator) {
            if ($validator->errors()->has('dob')) {
                return;
            }
            $profile = $this->route('patient_profile');
            if (! $profile) {
                return;
            }

            $guardianThreshold = (int) config('medsi.guardian_age_threshold', 18);
            $cccdThreshold = (int) config('medsi.identity_card_age_threshold', 14);
            $tz = config('app.timezone', 'Asia/Ho_Chi_Minh');

            $effectiveDob = $this->exists('dob') ? $this->input('dob') : $profile->dob?->format('Y-m-d');
            if (! $effectiveDob) {
                return;
            }

            try {
                $parsedDob = Carbon::parse($effectiveDob, $tz)->startOfDay();
                $today = Carbon::now($tz)->startOfDay();
                if (! $parsedDob->lessThanOrEqualTo($today)) {
                    return;
                }
                $age = (int) $parsedDob->diffInYears($today);
            } catch (\Throwable $e) {
                return;
            }

            $effective = fn (string $field) => $this->exists($field) ? $this->input($field) : $profile->{$field};
            $effectiveCccd = trim((string) $effective('identity_card_number'));

            if ($age >= $cccdThreshold
                && $effectiveCccd === ''
                && ! $validator->errors()->has('identity_card_number')) {
                $validator->errors()->add(
                    'identity_card_number',
                    "Số CCCD/Định danh là bắt buộc đối với bệnh nhân từ đủ {$cccdThreshold} tuổi trở lên."
                );
            }

            $requiresIdentityCardDetails = ($age >= $cccdThreshold) || ($effectiveCccd !== '');
            if ($requiresIdentityCardDetails) {
                foreach ([
                    'identity_card_issue_place' => 'Vui lòng nhập Nơi cấp CCCD/Định danh.',
                    'province' => 'Vui lòng chọn Tỉnh / Thành phố.',
                    'district' => 'Vui lòng chọn Quận / Huyện.',
                    'ward' => 'Vui lòng chọn Phường / Xã.',
                    'ethnicity' => 'Vui lòng nhập Dân tộc.',
                ] as $field => $message) {
                    if (trim((string) $effective($field)) === '' && ! $validator->errors()->has($field)) {
                        $validator->errors()->add($field, $message);
                    }
                }

                $effectiveExpiry = $this->exists('identity_card_expiry_date')
                    ? $this->input('identity_card_expiry_date')
                    : $profile->identity_card_expiry_date?->format('Y-m-d');

                if (trim((string) $effectiveExpiry) === ''
                    && ! $validator->errors()->has('identity_card_expiry_date')) {
                    $validator->errors()->add(
                        'identity_card_expiry_date',
                        'Vui lòng nhập Ngày hết hạn CCCD/Định danh.'
                    );
                }
            }

            if ($age < $guardianThreshold) {
                foreach ([
                    'guardian_name' => "Họ tên người giám hộ là bắt buộc đối với bệnh nhân dưới {$guardianThreshold} tuổi.",
                    'guardian_phone' => "Số điện thoại người giám hộ là bắt buộc đối với bệnh nhân dưới {$guardianThreshold} tuổi.",
                    'guardian_relationship' => "Mối quan hệ với người giám hộ là bắt buộc đối với bệnh nhân dưới {$guardianThreshold} tuổi.",
                ] as $field => $message) {
                    if (trim((string) $effective($field)) === '' && ! $validator->errors()->has($field)) {
                        $validator->errors()->add($field, $message);
                    }
                }
            }
        });
    }

    public function messages(): array
    {
        $guardianThreshold = (int) config('medsi.guardian_age_threshold', 18);
        $cccdThreshold = (int) config('medsi.identity_card_age_threshold', 14);

        return [
            'province.required' => 'Vui lòng chọn Tỉnh / Thành phố.',
            'district.required' => 'Vui lòng chọn Quận / Huyện.',
            'ward.required' => 'Vui lòng chọn Phường / Xã.',
            'ethnicity.required' => 'Vui lòng nhập Dân tộc.',
            'guardian_name.required' => "Họ tên người giám hộ là bắt buộc đối với bệnh nhân dưới {$guardianThreshold} tuổi.",
            'guardian_phone.required' => "Số điện thoại người giám hộ là bắt buộc đối với bệnh nhân dưới {$guardianThreshold} tuổi.",
            'guardian_relationship.required' => "Mối quan hệ với người giám hộ là bắt buộc đối với bệnh nhân dưới {$guardianThreshold} tuổi.",
            'identity_card_number.required' => "Số CCCD/Định danh là bắt buộc đối với bệnh nhân từ đủ {$cccdThreshold} tuổi trở lên.",
            'identity_card_number.regex' => 'Số CCCD/Định danh phải gồm từ 9 đến 12 chữ số.',
            'identity_card_issue_place.required' => 'Vui lòng nhập Nơi cấp CCCD/Định danh.',
            'identity_card_expiry_date.required' => 'Vui lòng nhập Ngày hết hạn CCCD/Định danh.',
            'identity_card_number.unique' => 'Số CCCD/Định danh này đã tồn tại trong danh sách hồ sơ của bạn.',
            'relationship.in' => 'Quan hệ với chủ tài khoản phải thuộc danh sách: Bản thân, Cha, Mẹ, Con, Vợ, Chồng, Khác.',
        ];
    }
}
