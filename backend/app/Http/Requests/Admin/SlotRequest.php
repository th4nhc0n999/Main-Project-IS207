<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class SlotRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin';
    }

    public function rules(): array
    {
        return [
            'owner_type' => ['required', 'in:doctor,hospital'],
            'owner_id' => ['required', 'integer', 'min:1'],
            'specialty_id' => ['required', 'integer', 'exists:specialties,id'],
            'work_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'start_time' => [
                'required',
                'date_format:H:i,H:i:s',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $hhmm = substr((string) $value, 0, 5);
                    if ($hhmm < '06:00' || $hhmm >= '21:00') {
                        $fail('Khung giờ khám chỉ được mở từ 06:00 đến 21:00.');
                    }
                },
            ],
            'end_time' => [
                'required',
                'date_format:H:i,H:i:s',
                'after:start_time',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $hhmm = substr((string) $value, 0, 5);
                    if ($hhmm > '21:00') {
                        $fail('Giờ kết thúc khung giờ không được muộn hơn 21:00.');
                    }
                },
            ],
            'capacity' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', 'in:available,full,blocked'],
        ];
    }
}
