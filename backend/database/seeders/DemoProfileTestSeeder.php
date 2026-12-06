<?php

namespace Database\Seeders;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Doctor;
use App\Models\PatientConsent;
use App\Models\PatientProfile;
use App\Models\Payment;
use App\Models\Slot;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DemoProfileTestSeeder extends Seeder
{
    public function run(): void
    {
        $password = Hash::make('Password@123');
        $expiryDate = now()->addYears(10)->format('Y-m-d');

        // 1 tai khoan demo all-in-one: 4 ho so (E17-1/E17-2/E17-3 + 1 ho so tre nho < 14 tuoi) va 3 lich kham
        $demoUser = User::updateOrCreate(
            ['email' => 'demo.profile@medsi.vn'],
            [
                'name' => 'Nguyễn Minh Hiếu (Demo All-in-One)',
                'password' => $password,
                'phone' => '0909000123',
                'role' => 'patient',
                'status' => 'active',
                'hospital_id' => null,
            ]
        );

        $doctors = Doctor::orderBy('id')->take(2)->get();
        $doctor1 = $doctors->first();
        if (! $doctor1) {
            return;
        }
        $doctor2 = $doctors->get(1) ?? $doctor1;

        $today = now('Asia/Ho_Chi_Minh')->startOfDay();
        $futureSlot = Slot::firstOrCreate(
            [
                'owner_type' => 'doctor',
                'owner_id' => $doctor1->id,
                'specialty_id' => $doctor1->specialty_id,
                'work_date' => $today->copy()->addDays(2)->toDateString(),
                'start_time' => '14:00:00',
            ],
            [
                'end_time' => '14:30:00',
                'capacity' => 1,
                'booked_count' => 1,
                'status' => 'full',
            ]
        );

        $pastSlot = Slot::firstOrCreate(
            [
                'owner_type' => 'doctor',
                'owner_id' => $doctor1->id,
                'specialty_id' => $doctor1->specialty_id,
                'work_date' => $today->copy()->subDays(2)->toDateString(),
                'start_time' => '14:00:00',
            ],
            [
                'end_time' => '14:30:00',
                'capacity' => 1,
                'booked_count' => 1,
                'status' => 'full',
            ]
        );

        $childFutureSlot = Slot::firstOrCreate(
            [
                'owner_type' => 'doctor',
                'owner_id' => $doctor2->id,
                'specialty_id' => $doctor2->specialty_id,
                'work_date' => $today->copy()->addDays(3)->toDateString(),
                'start_time' => '14:00:00',
            ],
            [
                'end_time' => '14:30:00',
                'capacity' => 1,
                'booked_count' => 1,
                'status' => 'full',
            ]
        );

        $todaySlot = Slot::firstOrCreate(
            [
                'owner_type' => 'doctor',
                'owner_id' => $doctor1->id,
                'specialty_id' => $doctor1->specialty_id,
                'work_date' => $today->toDateString(),
                'start_time' => '14:00:00',
            ],
            [
                'end_time' => '14:30:00',
                'capacity' => 1,
                'booked_count' => 1,
                'status' => 'full',
            ]
        );

        $serviceFee = (int) config('medsi.service_fee_amount', 20000);
        $attachConsent = function (PatientProfile $profile, $agreedAt) use ($demoUser) {
            PatientConsent::firstOrCreate(
                [
                    'user_id' => $demoUser->id,
                    'patient_profile_id' => $profile->id,
                ],
                [
                    'policy_version' => config('medsi.policy_version', 'v1.0'),
                    'is_agreed' => true,
                    'agreed_at' => $agreedAt,
                    'ip_address' => '127.0.0.1',
                    'user_agent' => 'DemoProfileTestSeeder',
                ]
            );
        };
        $attachPayment = function (Booking $booking, Doctor $doctor, $paidAt) use ($serviceFee) {
            $examFee = (int) ($doctor->consultation_fee ?? 200000);
            $totalAmount = $examFee + $serviceFee;
            Payment::firstOrCreate(
                ['booking_id' => $booking->id],
                [
                    'method' => 'qr_pay',
                    'exam_fee' => $examFee,
                    'discount_amount' => 0,
                    'service_fee' => $serviceFee,
                    'total_amount' => $totalAmount,
                    'received_amount' => $totalAmount,
                    'refunded_amount' => 0,
                    'status' => PaymentStatus::PAID,
                    'paid_at' => $paidAt,
                ]
            );
        };

        // Ho so 1 (E17-1 - Chan xoa): Dang co lich kham confirmed (Sap toi) -> Xoa bi chan EX-PRF-06
        $case1Profile = PatientProfile::withTrashed()->updateOrCreate(
            [
                'user_id' => $demoUser->id,
                'identity_card_number' => '079092000101',
            ],
            [
                'full_name' => 'E17-1. Nguyễn Văn Chờ Khám',
                'dob' => '1992-04-15',
                'gender' => 'male',
                'phone' => '0911000101',
                'relationship' => 'Bản thân',
                'province' => 'Thành phố Hồ Chí Minh',
                'district' => 'Quận 1',
                'ward' => 'Phường Bến Nghé',
                'address' => '12 Lê Lợi',
                'ethnicity' => 'Kinh',
                'occupation' => 'Nhân viên văn phòng',
                'identity_card_issue_place' => 'Cục Cảnh sát QLHC về TTXH',
                'identity_card_expiry_date' => $expiryDate,
                'health_insurance_code' => 'DN4790920001011',
                'email' => 'chokham.demo@medsi.vn',
                'is_default' => true,
            ]
        );
        if ($case1Profile->trashed()) {
            $case1Profile->restore();
        }
        $attachConsent($case1Profile, now()->subDays(1));

        $booking1 = Booking::updateOrCreate(
            ['code' => 'DEMO-E17-CASE1'],
            [
                'user_id' => $demoUser->id,
                'patient_profile_id' => $case1Profile->id,
                'booking_type' => 'doctor',
                'doctor_id' => $doctor1->id,
                'hospital_id' => null,
                'exam_type_id' => null,
                'slot_id' => $futureSlot->id,
                'symptoms' => 'Khám kiểm tra tim mạch định kỳ',
                'patient_snapshot' => $case1Profile->makePatientSnapshot(),
                'status' => BookingStatus::CONFIRMED,
                'decided_by' => $doctor1->user_id,
                'decided_at' => now(),
                'request_key' => 'demo-e17-case1-booking',
            ]
        );
        $attachPayment($booking1, $doctor1, now()->subMinutes(20));

        // Ho so 2 (E17-2 - Xoa mem): Da co lich kham completed (Da kham) -> Xoa mem & khoi phuc
        $case2Profile = PatientProfile::withTrashed()->updateOrCreate(
            [
                'user_id' => $demoUser->id,
                'identity_card_number' => '079093000202',
            ],
            [
                'full_name' => 'E17-2. Nguyễn Thị Đã Khám',
                'dob' => '1993-08-20',
                'gender' => 'female',
                'phone' => '0911000202',
                'relationship' => 'Vợ',
                'province' => 'Thành phố Hồ Chí Minh',
                'district' => 'Quận 1',
                'ward' => 'Phường Bến Nghé',
                'address' => '45 Nguyễn Huệ',
                'ethnicity' => 'Kinh',
                'occupation' => 'Kế toán',
                'identity_card_issue_place' => 'Cục Cảnh sát QLHC về TTXH',
                'identity_card_expiry_date' => $expiryDate,
                'health_insurance_code' => 'DN4790930002022',
                'email' => 'dakham.demo@medsi.vn',
                'is_default' => false,
            ]
        );
        if ($case2Profile->trashed()) {
            $case2Profile->restore();
        }
        $attachConsent($case2Profile, now()->subDays(3));

        $booking2 = Booking::updateOrCreate(
            ['code' => 'DEMO-E17-CASE2'],
            [
                'user_id' => $demoUser->id,
                'patient_profile_id' => $case2Profile->id,
                'booking_type' => 'doctor',
                'doctor_id' => $doctor1->id,
                'hospital_id' => null,
                'exam_type_id' => null,
                'slot_id' => $pastSlot->id,
                'symptoms' => 'Tái khám tổng quát',
                'patient_snapshot' => $case2Profile->makePatientSnapshot(),
                'status' => BookingStatus::COMPLETED,
                'decided_by' => $doctor1->user_id,
                'decided_at' => now()->subDays(2),
                'request_key' => 'demo-e17-case2-booking',
            ]
        );
        $attachPayment($booking2, $doctor1, now()->subDays(3));

        // Ho so 3 (E17-3 - Xoa cung): Chua tung co lich kham nao -> Xoa cung khoi danh sach (giu consent & audit)
        $case3Profile = PatientProfile::withTrashed()->updateOrCreate(
            [
                'user_id' => $demoUser->id,
                'identity_card_number' => '079095000303',
            ],
            [
                'full_name' => 'E17-3. Lê Văn Chưa Đặt Lịch',
                'dob' => '1995-11-10',
                'gender' => 'male',
                'phone' => '0911000303',
                'relationship' => 'Khác',
                'province' => 'Thành phố Hồ Chí Minh',
                'district' => 'Quận 1',
                'ward' => 'Phường Bến Nghé',
                'address' => '88 Đồng Khởi',
                'ethnicity' => 'Kinh',
                'occupation' => 'Kỹ sư',
                'identity_card_issue_place' => 'Cục Cảnh sát QLHC về TTXH',
                'identity_card_expiry_date' => $expiryDate,
                'email' => 'chuadat.demo@medsi.vn',
                'is_default' => false,
            ]
        );
        if ($case3Profile->trashed()) {
            $case3Profile->restore();
        }
        $attachConsent($case3Profile, now()->subDays(1));

        // Ho so 4 (Tre nho < 14 tuoi): Khong bat buoc CCCD, bat buoc nguoi giam ho + lich kham #3 dang cho duyet
        $childProfile = PatientProfile::withTrashed()->updateOrCreate(
            [
                'user_id' => $demoUser->id,
                'full_name' => 'Nguyễn Minh An',
            ],
            [
                'dob' => '2018-05-12',
                'gender' => 'male',
                'phone' => null,
                'relationship' => 'Con',
                'identity_card_number' => null,
                'identity_card_issue_place' => null,
                'identity_card_expiry_date' => null,
                'health_insurance_code' => 'TE1792180004044',
                'guardian_name' => 'E17-1. Nguyễn Văn Chờ Khám',
                'guardian_phone' => '0911000101',
                'guardian_relationship' => 'Bố',
                'province' => 'Thành phố Hồ Chí Minh',
                'district' => 'Quận 1',
                'ward' => 'Phường Bến Nghé',
                'address' => '12 Lê Lợi',
                'ethnicity' => 'Kinh',
                'occupation' => 'Học sinh',
                'email' => null,
                'is_default' => false,
            ]
        );
        if ($childProfile->trashed()) {
            $childProfile->restore();
        }
        $attachConsent($childProfile, now()->subHours(6));

        $booking3 = Booking::updateOrCreate(
            ['code' => 'DEMO-CHILD-PEND'],
            [
                'user_id' => $demoUser->id,
                'patient_profile_id' => $childProfile->id,
                'booking_type' => 'doctor',
                'doctor_id' => $doctor2->id,
                'hospital_id' => null,
                'exam_type_id' => null,
                'slot_id' => $childFutureSlot->id,
                'symptoms' => 'Khám nhi tổng quát cho bé',
                'patient_snapshot' => $childProfile->makePatientSnapshot(),
                'status' => BookingStatus::PENDING_APPROVAL,
                'approval_expires_at' => now()->addHours(2),
                'request_key' => 'demo-child-pend-booking',
            ]
        );
        $attachPayment($booking3, $doctor2, now()->subMinutes(10));

        // Ho so 5 (Da tiep nhan - checked_in): Lich kham hom nay voi doctor1 da check-in tai quay
        $checkedInProfile = PatientProfile::withTrashed()->updateOrCreate(
            [
                'user_id' => $demoUser->id,
                'identity_card_number' => '079091000404',
            ],
            [
                'full_name' => 'Trần Quốc Bảo',
                'dob' => '1991-03-18',
                'gender' => 'male',
                'phone' => '0911000404',
                'relationship' => 'Cha',
                'province' => 'Thành phố Hồ Chí Minh',
                'district' => 'Quận 1',
                'ward' => 'Phường Bến Nghé',
                'address' => '25 Hai Bà Trưng',
                'ethnicity' => 'Kinh',
                'occupation' => 'Kinh doanh',
                'identity_card_issue_place' => 'Cục Cảnh sát QLHC về TTXH',
                'identity_card_expiry_date' => $expiryDate,
                'health_insurance_code' => 'DN4790910004044',
                'email' => 'datiepnhan.demo@medsi.vn',
                'is_default' => false,
            ]
        );
        if ($checkedInProfile->trashed()) {
            $checkedInProfile->restore();
        }
        $attachConsent($checkedInProfile, now()->subDays(2));

        $booking4 = Booking::updateOrCreate(
            ['code' => 'DEMO-CHECKED-IN'],
            [
                'user_id' => $demoUser->id,
                'patient_profile_id' => $checkedInProfile->id,
                'booking_type' => 'doctor',
                'doctor_id' => $doctor1->id,
                'hospital_id' => null,
                'exam_type_id' => null,
                'slot_id' => $todaySlot->id,
                'symptoms' => 'Khám theo dõi huyết áp',
                'patient_snapshot' => $checkedInProfile->makePatientSnapshot(),
                'status' => BookingStatus::CHECKED_IN,
                'decided_by' => $doctor1->user_id,
                'decided_at' => now()->subHours(2),
                'request_key' => 'demo-checked-in-booking',
            ]
        );
        $attachPayment($booking4, $doctor1, now()->subHours(3));

        DB::table('tickets')->updateOrInsert(
            ['booking_id' => $booking4->id],
            [
                'ticket_code' => 'TK-DEMO-CI01',
                'qr_token' => 'demo-checked-in-qr-token',
                'queue_scope' => "doctor:{$doctor1->id}:{$doctor1->specialty_id}:{$today->toDateString()}",
                'queue_seq' => 99,
                'queue_number' => 'CK03-099',
                'room_number' => 'Phòng 201',
                'status' => 'checked_in',
                'check_in_at' => now()->subMinutes(15),
                'instructions' => 'Đã tiếp nhận tại quầy, vui lòng chờ gọi tên vào phòng khám.',
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
    }
}
