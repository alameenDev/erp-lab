<?php

namespace Tests\Feature;

use App\Models\{User, Patient, Test as Assay, Subscription, PaymentMethod};
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Str;
use Tests\TestCase;

class HybridPilotTest extends TestCase
{
    use DatabaseMigrations;

    public function test_explicit_enablement_and_idempotent_visit(): void
    {
        $this->seed(ReferenceDataSeeder::class);
        $admin=User::create(['name'=>'Admin','role_id'=>1,'email'=>'pilot-admin@example.test','password'=>'pw']);
        $lab=User::create(['name'=>'Pilot','role_id'=>2,'email'=>'pilot@example.test','password'=>'pw']);
        $lab->givePermissionTo(['patients view','patients create','invoices create','medical reports update']);
        Subscription::create(['lab_id_fk'=>$lab->id,'plan_name'=>'Pilot','status'=>'active',
            'start_date'=>today(),'end_date'=>today()->addMonth()]);
        $url='/api/super-admin/labs/'.$lab->id.'/hybrid';
        $this->actingAs($lab)->postJson('/api/hybrid/bootstrap')->assertForbidden();
        $this->putJson($url,['enabled'=>true])->assertForbidden();
        $this->actingAs($admin)->putJson($url,['enabled'=>true])->assertOk();
        $method=PaymentMethod::create(['name'=>'Cash','lab_id_fk'=>$lab->id]);
        $test=Assay::create(['lab_id_fk'=>$lab->id,'result_type_id_fk'=>1,'name'=>'GLU','price'=>500,'for_customer_price'=>500,'unit'=>'mg/dL']);
        $patient=Patient::create(['creator_id'=>$lab->id,'user_id'=>$lab->id,'code'=>'TEST']);
        $data=$this->actingAs($lab)->postJson('/api/hybrid/bootstrap')->assertOk()->json();
        $op=['lab_id'=>$lab->id,'operator_id'=>$lab->id,'operation'=>(string)Str::uuid(),
            'name'=>'Pilot','code'=>'TEST','patient_id'=>$patient->id,'recorded'=>'2026-12-22T10:00:00Z',
            'paid'=>200,'currency'=>$data['currency'],'method'=>$method->id,
            'lines'=>[['id'=>$test->id,'name'=>'GLU','price'=>500,'unit'=>'mg/dL','result'=>'0.00']]];
        $push='/api/hybrid/push';
        $id=$this->postJson($push,$op)->assertOk()->json('invoice_id');
        $this->postJson($push,$op)->assertOk()->assertJsonPath('invoice_id',$id);
        $op['paid']=100;
        $this->postJson($push,$op)->assertStatus(409);
        $this->assertDatabaseCount('hybrid_receipts',1);
        $this->assertDatabaseCount('invoices',1);
        $this->assertDatabaseCount('invoice_paid_details',1);
        $this->assertDatabaseHas('invoice_test_rels',['invoice_id_fk'=>$id,'result'=>'0.00','is_done'=>false]);
    }
}
