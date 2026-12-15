<?php

namespace Tests\Feature;

use App\Models\{Invoice, Patient, User};
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class MedicalReportReferralColumnTest extends TestCase
{
    use DatabaseMigrations;

    public function test_list_shows_referring_lab_or_doctor_name(): void
    {
        $this->seed(ReferenceDataSeeder::class);
        $lab = User::create(['name' => 'Main Lab', 'email' => 'ref-col-lab@example.test', 'password' => 'test-password', 'role_id' => 2]);
        $lab->givePermissionTo(Permission::findOrCreate('invoices view', 'api'));
        $partner = User::create(['name' => 'Partner Lab', 'email' => 'ref-col-partner@example.test', 'password' => 'test-password', 'role_id' => 4]);
        $doctor = User::create(['name' => 'Dr. Referrer', 'email' => 'ref-col-doctor@example.test', 'password' => 'test-password']);
        $person = User::create(['name' => 'Patient', 'email' => 'ref-col-patient@example.test', 'password' => 'test-password']);
        $patient = Patient::create(['user_id' => $person->id, 'creator_id' => $lab->id, 'code' => 'REF-COL']);
        $make = fn ($attributes) => Invoice::create(array_merge(['lab_id_fk' => $lab->id, 'patient_id_fk' => $patient->id, 'total' => 1000], $attributes));
        $fromLab = $make(['from_lab_id_fk' => $partner->id, 'referral_id_fk' => $doctor->id]);
        $fromDoctor = $make(['referral_id_fk' => $doctor->id]);
        $direct = $make([]);

        $rows = collect($this->actingAs($lab)->getJson('/api/invoices?per_page=100')->assertOk()->json('data'))->keyBy('id');

        $this->assertSame(['type' => 'lab', 'name' => 'Partner Lab'], $rows[$fromLab->id]['referral_source'], 'a referring lab wins over a doctor');
        $this->assertSame(['type' => 'doctor', 'name' => 'Dr. Referrer'], $rows[$fromDoctor->id]['referral_source']);
        $this->assertNull($rows[$direct->id]['referral_source']);
    }
}
