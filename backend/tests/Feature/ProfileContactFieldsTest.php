<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\PatientProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProfileContactFieldsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
    }

    public function test_optional_contact_fields_survive_reload_and_can_be_cleared_without_leaking(): void
    {
        $patient = User::factory()->create();
        Sanctum::actingAs($patient);
        $options = $this->getJson('/api/profile-options?province='.urlencode('Tỉnh Đồng Nai').'&district='.urlencode('Thành phố Biên Hòa'))->assertOk()->json('data');
        $this->assertSame(18, $options['guardian_age_threshold']);
        $this->assertSame(14, $options['identity_card_age_threshold']);
        $expiryDate = now()->addYears(10)->format('Y-m-d');
        $mandatoryFields = [
            'province' => 'Tỉnh Đồng Nai',
            'district' => 'Thành phố Biên Hòa',
            'ward' => $options['wards'][0],
            'ethnicity' => 'Kinh',
            'identity_card_issue_place' => 'Cục Cảnh sát QLHC về TTXH',
            'identity_card_expiry_date' => $expiryDate,
        ];
        $optionalFields = [
            'address' => '123 Đường dữ liệu thử',
            'occupation' => 'Kỹ sư',
            'email' => 'profile-contact@example.test',
        ];
        $allVisibleInEdit = $mandatoryFields + $optionalFields;
        $created = $this->postJson('/api/patient-profiles?mode=edit', $allVisibleInEdit + [
            'full_name' => 'Hồ sơ địa chỉ thử', 'dob' => '1995-02-03', 'gender' => 'other',
            'identity_card_number' => '079095000111', 'relationship' => 'Bản thân', 'consent_agreed' => true,
        ])->assertCreated();
        $id = $created->json('data.id');
        foreach ($allVisibleInEdit as $key => $value) {
            $created->assertJsonPath('data.'.$key, $value);
        }
        $loaded = $this->getJson('/api/patient-profiles/'.$id.'?mode=edit')->assertOk();
        foreach ($allVisibleInEdit as $key => $value) {
            $loaded->assertJsonPath('data.'.$key, $value);
        }
        $normal = $this->getJson('/api/patient-profiles/'.$id)->assertOk();
        foreach (array_keys($allVisibleInEdit) as $key) {
            $normal->assertJsonMissingPath('data.'.$key);
        }
        $this->assertArrayNotHasKey('email', PatientProfile::findOrFail($id)->toArray());
        $this->assertArrayNotHasKey('identity_card_issue_place', PatientProfile::findOrFail($id)->toArray());

        $this->putJson('/api/patient-profiles/'.$id.'?mode=edit', ['address' => '456 Địa chỉ cập nhật', 'email' => 'updated-contact@example.test'])->assertOk()->assertJsonPath('data.address', '456 Địa chỉ cập nhật');
        $audit = AuditLog::where('entity_type', 'patient_profile')->where('entity_id', $id)->where('action', 'AU-07')->firstOrFail();
        $this->assertStringNotContainsString('456 Địa chỉ cập nhật', json_encode($audit->changes));
        $this->assertStringNotContainsString('updated-contact@example.test', json_encode($audit->changes));
        $this->putJson('/api/patient-profiles/'.$id.'?mode=edit', array_fill_keys(array_keys($optionalFields), null))->assertOk();
        $this->assertNull(PatientProfile::findOrFail($id)->email);
        $this->putJson('/api/patient-profiles/'.$id, ['ethnicity' => null])->assertUnprocessable()->assertJsonValidationErrors(['ethnicity']);
        $this->putJson('/api/patient-profiles/'.$id, ['province' => null])->assertUnprocessable()->assertJsonValidationErrors(['province']);
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/patient-profiles/'.$id.'?mode=edit')->assertForbidden();
    }

    public function test_address_hierarchy_and_email_are_checked_even_on_partial_update(): void
    {
        $patient = User::factory()->create();
        Sanctum::actingAs($patient);
        $dongNai = $this->getJson('/api/profile-options?province='.urlencode('Tỉnh Đồng Nai').'&district='.urlencode('Thành phố Biên Hòa'))->assertOk()->json('data');
        $id = $this->postJson('/api/patient-profiles', [
            'full_name' => 'Hồ sơ kiểm tra',
            'dob' => '1990-01-01',
            'identity_card_number' => '079090000222',
            'identity_card_issue_place' => 'Cục Cảnh sát QLHC về TTXH',
            'identity_card_expiry_date' => now()->addYears(10)->format('Y-m-d'),
            'province' => 'Tỉnh Đồng Nai',
            'district' => 'Thành phố Biên Hòa',
            'ward' => $dongNai['wards'][0],
            'ethnicity' => 'Kinh',
            'gender' => 'male',
            'relationship' => 'Bản thân',
            'consent_agreed' => true,
        ])->assertCreated()->json('data.id');
        $this->putJson('/api/patient-profiles/'.$id, ['province' => 'Tỉnh Đồng Nai', 'district' => 'Quận 1', 'email' => 'not-an-email'])->assertUnprocessable()->assertJsonValidationErrors(['district', 'email']);
        $this->putJson('/api/patient-profiles/'.$id, ['province' => 'Tỉnh Đồng Nai', 'district' => 'Thành phố Biên Hòa'])->assertOk();
        $this->putJson('/api/patient-profiles/'.$id, ['province' => 'Thành phố Hà Nội'])->assertUnprocessable()->assertJsonValidationErrors('district');
        $this->putJson('/api/patient-profiles/'.$id, ['province' => 'Thành phố Hà Nội', 'district' => null, 'ward' => null])->assertUnprocessable()->assertJsonValidationErrors(['district', 'ward']);
        $hanoi = $this->getJson('/api/profile-options?province='.urlencode('Thành phố Hà Nội'))->assertOk()->json('data');
        $hanoiWards = $this->getJson('/api/profile-options?province='.urlencode('Thành phố Hà Nội').'&district='.urlencode($hanoi['districts'][0]))->assertOk()->json('data');
        $this->putJson('/api/patient-profiles/'.$id, ['province' => 'Thành phố Hà Nội', 'district' => $hanoi['districts'][0], 'ward' => $hanoiWards['wards'][0]])->assertOk();
        $options = $this->getJson('/api/profile-options?province='.urlencode('Tỉnh Đồng Nai'))->assertOk()->json('data');
        $this->assertNotContains('Quận 1', $options['districts']);
        $this->assertSame([], $options['wards']);
    }

    public function test_partial_update_enforces_effective_cccd_and_guardian_rules(): void
    {
        $patient = User::factory()->create();
        Sanctum::actingAs($patient);
        $tz = config('app.timezone', 'Asia/Ho_Chi_Minh');

        $adultId = $this->postJson('/api/patient-profiles', [
            'full_name' => 'Hồ sơ người lớn partial',
            'dob' => '1990-01-01',
            'gender' => 'male',
            'province' => 'Thành phố Hồ Chí Minh',
            'district' => 'Quận 1',
            'ward' => 'Phường Bến Nghé',
            'ethnicity' => 'Kinh',
            'identity_card_number' => '079090000333',
            'identity_card_issue_place' => 'Cục Cảnh sát QLHC về TTXH',
            'identity_card_expiry_date' => now()->addYears(10)->format('Y-m-d'),
            'relationship' => 'Bản thân',
            'consent_agreed' => true,
        ])->assertCreated()->json('data.id');

        // Partial update chỉ sửa địa chỉ vẫn 200 (không lỗi vì bỏ qua CCCD / nơi cấp / hết hạn / dân tộc)
        $this->putJson('/api/patient-profiles/'.$adultId, ['address' => '789 Đường partial'])
            ->assertOk();
        $this->getJson('/api/patient-profiles/'.$adultId.'?mode=edit')
            ->assertOk()
            ->assertJsonPath('data.address', '789 Đường partial');

        // Xóa trắng CCCD, nơi cấp, ngày hết hạn, tỉnh/thành hoặc dân tộc trên hồ sơ >= 14 tuổi -> 422
        $this->putJson('/api/patient-profiles/'.$adultId, ['identity_card_number' => null])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['identity_card_number']);
        $this->putJson('/api/patient-profiles/'.$adultId, ['identity_card_issue_place' => null])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['identity_card_issue_place']);
        $this->putJson('/api/patient-profiles/'.$adultId, ['identity_card_expiry_date' => null])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['identity_card_expiry_date']);
        $this->putJson('/api/patient-profiles/'.$adultId, ['province' => null])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['province']);
        $this->putJson('/api/patient-profiles/'.$adultId, ['ethnicity' => null])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['ethnicity']);

        // Sửa ngày sinh xuống dưới 18 tuổi khi chưa có thông tin giám hộ -> 422
        $this->putJson('/api/patient-profiles/'.$adultId, [
            'dob' => now($tz)->subYears(15)->format('Y-m-d'),
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['guardian_name', 'guardian_phone', 'guardian_relationship']);

        $childId = $this->postJson('/api/patient-profiles', [
            'full_name' => 'Hồ sơ trẻ em partial',
            'dob' => now($tz)->subYears(10)->format('Y-m-d'),
            'gender' => 'female',
            'relationship' => 'Con',
            'guardian_name' => 'Nguyễn Văn Cha',
            'guardian_phone' => '0901234567',
            'guardian_relationship' => 'Bố',
            'consent_agreed' => true,
        ])->assertCreated()->json('data.id');

        // Partial update chỉ sửa địa chỉ trên trẻ < 18 (không CCCD, không tỉnh/dân tộc) vẫn 200
        $this->putJson('/api/patient-profiles/'.$childId, ['address' => '101 Đường trẻ em'])
            ->assertOk();
        $this->getJson('/api/patient-profiles/'.$childId.'?mode=edit')
            ->assertOk()
            ->assertJsonPath('data.address', '101 Đường trẻ em');

        // Xóa trắng SĐT giám hộ trên hồ sơ < 18 -> 422
        $this->putJson('/api/patient-profiles/'.$childId, ['guardian_phone' => null])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['guardian_phone']);

        // Sửa ngày sinh lên >= 14 tuổi khi chưa có CCCD và thông tin trên CCCD -> 422
        $this->putJson('/api/patient-profiles/'.$childId, ['dob' => '1995-01-01'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['identity_card_number', 'identity_card_issue_place', 'identity_card_expiry_date', 'province', 'district', 'ward', 'ethnicity']);
    }
}
