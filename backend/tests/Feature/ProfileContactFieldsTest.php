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
        $fields = ['province' => 'Tỉnh Đồng Nai', 'district' => 'Thành phố Biên Hòa', 'ward' => $options['wards'][0],
            'address' => '123 Đường dữ liệu thử', 'ethnicity' => 'Kinh', 'occupation' => 'Kỹ sư', 'email' => 'profile-contact@example.test'];
        $created = $this->postJson('/api/patient-profiles?mode=edit', $fields + [
            'full_name' => 'Hồ sơ địa chỉ thử', 'dob' => '1995-02-03', 'gender' => 'other',
            'relationship' => 'Bản thân', 'consent_agreed' => true,
        ])->assertCreated();
        $id = $created->json('data.id');
        foreach ($fields as $key => $value) {
            $created->assertJsonPath('data.'.$key, $value);
        }
        $loaded = $this->getJson('/api/patient-profiles/'.$id.'?mode=edit')->assertOk();
        foreach ($fields as $key => $value) {
            $loaded->assertJsonPath('data.'.$key, $value);
        }
        $normal = $this->getJson('/api/patient-profiles/'.$id)->assertOk();
        foreach (array_keys($fields) as $key) {
            $normal->assertJsonMissingPath('data.'.$key);
        }
        $this->assertArrayNotHasKey('email', PatientProfile::findOrFail($id)->toArray());

        $this->putJson('/api/patient-profiles/'.$id.'?mode=edit', ['address' => '456 Địa chỉ cập nhật', 'email' => 'updated-contact@example.test'])->assertOk()->assertJsonPath('data.address', '456 Địa chỉ cập nhật');
        $audit = AuditLog::where('entity_type', 'patient_profile')->where('entity_id', $id)->where('action', 'AU-07')->firstOrFail();
        $this->assertStringNotContainsString('456 Địa chỉ cập nhật', json_encode($audit->changes));
        $this->assertStringNotContainsString('updated-contact@example.test', json_encode($audit->changes));
        $this->putJson('/api/patient-profiles/'.$id.'?mode=edit', array_fill_keys(array_keys($fields), null))->assertOk();
        $this->assertNull(PatientProfile::findOrFail($id)->email);
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/patient-profiles/'.$id.'?mode=edit')->assertForbidden();
    }

    public function test_address_hierarchy_and_email_are_checked_even_on_partial_update(): void
    {
        $patient = User::factory()->create();
        Sanctum::actingAs($patient);
        $id = $this->postJson('/api/patient-profiles', ['full_name' => 'Hồ sơ kiểm tra', 'dob' => '1990-01-01',
            'gender' => 'male', 'relationship' => 'Bản thân', 'consent_agreed' => true])->assertCreated()->json('data.id');
        $this->putJson('/api/patient-profiles/'.$id, ['province' => 'Tỉnh Đồng Nai', 'district' => 'Quận 1', 'email' => 'not-an-email'])->assertUnprocessable()->assertJsonValidationErrors(['district', 'email']);
        $this->putJson('/api/patient-profiles/'.$id, ['province' => 'Tỉnh Đồng Nai', 'district' => 'Thành phố Biên Hòa'])->assertOk();
        $this->putJson('/api/patient-profiles/'.$id, ['province' => 'Thành phố Hà Nội'])->assertUnprocessable()->assertJsonValidationErrors('district');
        $this->putJson('/api/patient-profiles/'.$id, ['province' => 'Thành phố Hà Nội', 'district' => null, 'ward' => null])->assertOk();
        $options = $this->getJson('/api/profile-options?province='.urlencode('Tỉnh Đồng Nai'))->assertOk()->json('data');
        $this->assertNotContains('Quận 1', $options['districts']);
        $this->assertSame([], $options['wards']);
    }
}
