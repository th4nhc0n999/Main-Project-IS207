<?php

namespace App\Http\Requests\Profile;

use App\Models\PatientProfile;
use Carbon\Carbon;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePatientProfileRequest extends FormRequest
{
    use ProfileContactFields;

    public const ALLOWED_RELATIONSHIPS = [
        'Bản thân',
        'Cha',
        'Mẹ',
        'Con',
        'Vợ',
        'Chồng',
        'Khác',
    ];

    public function authorize(): bool
    {
        return $this->user()?->can('create', PatientProfile::class) ?? false;
    }

    public function rules(): array
    {
        $userId = $this->user()?->id;
        $guardianThreshold = (int) config('medsi.guardian_age_threshold', 18);
        $cccdThreshold = (int) config('medsi.identity_card_age_threshold', 14);
        $tz = config('app.timezone', 'Asia/Ho_Chi_Minh');

        $age = null;
        if ($this->filled('dob')) {
            try {
                $parsedDob = Carbon::parse($this->input('dob'), $tz)->startOfDay();
                $today = Carbon::now($tz)->startOfDay();
                if ($parsedDob->lessThanOrEqualTo($today)) {
                    $age = (int) $parsedDob->diffInYears($today);
                }
            } catch (\Throwable $e) {
                $age = null;
            }
        }

        $requiresGuardian = $age !== null && $age < $guardianThreshold;
        $requiresIdentityCard = $age !== null && $age >= $cccdThreshold;
        $hasIdentityCard = $this->filled('identity_card_number');
        $requiresIdentityCardDetails = $requiresIdentityCard || $hasIdentityCard;

        return [
            ...$this->contactRules($requiresIdentityCardDetails),
            'full_name' => ['required', 'string', 'max:150'],
            'dob' => ['required', 'date', 'before_or_equal:today'],
            'gender' => ['required', Rule::in(['male', 'female', 'other'])],
            'phone' => ['nullable', 'string', 'regex:/^(0[3|5|7|8|9])[0-9]{8}$/'],
            'relationship' => ['required', 'string', Rule::in(self::ALLOWED_RELATIONSHIPS)],
            'identity_card_number' => [
                Rule::requiredIf($requiresIdentityCard),
                'nullable',
                'string',
                'regex:/^[0-9]{9,12}$/',
                Rule::unique('patient_profiles')->where(function ($query) use ($userId) {
                    return $query->where('user_id', $userId)->whereNull('deleted_at');
                }),
                function (string $attribute, mixed $value, Closure $fail) use ($userId): void {
                    $cccd = trim((string) ($value ?? ''));
                    if ($cccd === '' || ! $userId) {
                        return;
                    }
                    $existsArchived = PatientProfile::onlyTrashed()
                        ->where('user_id', $userId)
                        ->where('identity_card_number', $cccd)
                        ->exists();
                    if ($existsArchived) {
                        $fail('Số CCCD/Định danh này đang thuộc một hồ sơ đã lưu trữ. Vui lòng khôi phục hồ sơ cũ trong mục "Hồ sơ đã lưu trữ" thay vì tạo mới.');
                    }
                },
            ],
            'identity_card_issue_place' => [
                Rule::requiredIf($requiresIdentityCardDetails),
                'nullable',
                'string',
                'max:200',
            ],
            'identity_card_expiry_date' => [
                Rule::requiredIf($requiresIdentityCardDetails),
                'nullable',
                'date',
                'after_or_equal:today',
            ],
            'health_insurance_code' => ['nullable', 'string', 'max:20'],
            'is_default' => ['nullable', 'boolean'],

            // Người giám hộ bắt buộc khi tuổi dưới ngưỡng cấu hình (18 tuổi)
            'guardian_name' => [
                Rule::requiredIf($requiresGuardian),
                'nullable',
                'string',
                'max:150',
            ],
            'guardian_phone' => [
                Rule::requiredIf($requiresGuardian),
                'nullable',
                'string',
                'regex:/^(0[3|5|7|8|9])[0-9]{8}$/',
            ],
            'guardian_relationship' => [
                Rule::requiredIf($requiresGuardian),
                'nullable',
                'string',
                'max:50',
            ],

            // Bắt buộc đồng ý điều khoản trước khi lưu hồ sơ
            'consent_agreed' => ['required', 'accepted'],
        ];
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
            'identity_card_expiry_date.after_or_equal' => 'Ngày hết hạn CCCD/Định danh phải từ hôm nay trở đi.',
            'relationship.in' => 'Quan hệ với chủ tài khoản phải thuộc danh sách: Bản thân, Cha, Mẹ, Con, Vợ, Chồng, Khác.',
            'consent_agreed.accepted' => 'Bạn phải đồng ý với điều khoản sử dụng và chính sách xử lý dữ liệu y tế trước khi lưu hồ sơ.',
            'consent_agreed.required' => 'Bạn phải xác nhận đồng ý điều khoản để tạo hồ sơ.',
            'identity_card_number.unique' => 'Số CCCD/Định danh này đã tồn tại trong danh sách hồ sơ của bạn.',
        ];
    }
}
