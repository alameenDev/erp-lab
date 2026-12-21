<?php

namespace Tests\Feature;

use App\Models\{DeviceResult, Invoice, InvoiceTestRel, LabDevice, Patient, Package, ResultType, Subscription, Test as Assay, User};
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class Bc230Test extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $this->seed(ReferenceDataSeeder::class);
        $lab = User::create(['role_id'=>2,'name'=>'Test','email'=>'lab@example.test','password'=>'password']);
        Subscription::create(['lab_id_fk'=>$lab->id,'plan_name'=>'Test','status'=>'active','start_date'=>today(),'end_date'=>today()->addMonth()]);
        $lab->givePermissionTo(['devices create','devices edit','devices view','medical reports update']);
        $this->actingAs($lab)->getJson('/api/devices/options')->assertJsonFragment(['id'=>'bioline_bc230']);
        $device = $this->postJson('/api/devices/create', ['name'=>'BC230','connection_config'=>['bridge_adapter'=>'bioline_bc230']])
            ->assertCreated()->assertJsonPath('device.connection_type','serial')->json();
        $this->withHeader('X-Device-Token',$device['api_token']);
        $person = User::create(['role_id'=>6,'name'=>'Example','email'=>'patient@example.test','password'=>'password']);
        $patient = Patient::create(['creator_id'=>$lab->id,'user_id'=>$person->id,'code'=>'P-1']);
        $invoice = Invoice::create(['lab_id_fk'=>$lab->id,'patient_id_fk'=>$patient->id,'barcode'=>'000047','is_done'=>false]);
        $id = $device['device']['id'];
        $url = "/api/devices/$id/test-mappings";
        $maps = collect($this->getJson($url)->assertJsonCount(11,'rows')->json('rows'));
        $p = ['device_id'=>$id,'lab_id'=>$lab->id,'barcode'=>'000047','patient_id'=>$patient->id,
            'invoice_id'=>$invoice->id,'operator'=>'tester','source'=>'device','reason'=>'',
            'submission_id'=>(string) \Illuminate\Support\Str::uuid()];
        $rels = [];
        foreach (['GLU'=>'0.00','TG'=>'42.10'] as $name=>$value) {
            $test = Assay::create(['lab_id_fk'=>$lab->id,'name'=>$name,'unit'=>'mg/dL','price'=>0,
                'result_type_id_fk'=>ResultType::where('result_type_name','Number')->value('id')]);
            $rels[] = InvoiceTestRel::create(['invoice_id_fk'=>$invoice->id,'test_id_fk'=>$test->id,'is_done'=>false]);
            $this->putJson($url,['key'=>$maps->firstWhere('name',$name)['key'],'test_id'=>$test->id,'previous_id'=>null])->assertOk();
            $p['readings'][] = $this->line("21/12/26 ; $name ; E ; $value ;mg/dl;000047 ;NM;", $test->id, count($rels)+1);
        }
        return [$p,$invoice,$rels,$lab,$url];
    }

    private function line(string $raw, int $test, int $number): array
    {
        $fields = array_map('trim',explode(';',rtrim($raw,';')));
        return ['raw'=>$raw,'test_id'=>$test,'line'=>$number,'occurrence'=>1,'checksum_verified'=>true,
            'batch_hash'=>str_repeat('b',64),'client_id'=>hash('sha256',implode("\x1f",[...$fields,1]))];
    }

    public function test_pid_batch_exact_order_preview_retry_and_review(): void
    {
        [$p,$invoice,$rels] = $this->fixture();
        $this->postJson('/api/device/bc230/orders',$p)->assertOk()->assertJsonPath('orders.0.barcode','000047');
        $this->postJson('/api/device/bc230/orders',array_replace($p,['barcode'=>'47']))->assertJsonCount(0,'orders');
        $this->postJson('/api/device/bc230/preview',$p)->assertOk()->assertJsonCount(2,'rows');
        $this->assertDatabaseCount('device_results',0);
        $id = $this->postJson('/api/device/bc230/batch',$p)->assertOk()->assertJsonCount(2,'results')->json('results.0.id');
        $this->postJson('/api/device/bc230/batch',$p)->assertOk()->assertJsonPath('results.0.id',$id);
        $this->postJson('/api/device/bc230/receipt',$p)->assertOk()->assertJsonPath('state','stored');
        $this->postJson('/api/device/bc230/batch',array_replace($p,['operator'=>'changed']))->assertConflict();
        $this->postJson('/api/device/bc230/batch',array_replace($p,['submission_id'=>(string)\Illuminate\Support\Str::uuid()]))->assertConflict();
        $this->assertDatabaseCount('device_results',2);
        $this->assertNull($rels[0]->fresh()->result);
        $this->getJson('/api/device-results')->assertJsonPath('data.0.mapped_test.name','TG');
        $this->postJson("/api/device-results/$id/apply",['mapped_test_id'=>$rels[0]->test_id_fk])->assertOk();
        $this->assertSame('0.00',$rels[0]->fresh()->result);
        $this->assertFalse($invoice->fresh()->is_done);
        $this->postJson("/api/device-results/$id/apply",['mapped_test_id'=>$rels[0]->test_id_fk])->assertConflict();
    }

    public function test_manual_assignment_keeps_pid_and_fills_only_selected_package_item(): void
    {
        [$p,$invoice,$rels,$lab] = $this->fixture();
        $p['readings'] = [$this->line('21/12/26;GLU;E;90.50;mg/dl;;HI;', $rels[0]->test_id_fk, 2)];
        $this->postJson('/api/device/bc230/batch',$p)->assertUnprocessable();
        $p['source']='manual';
        $package=Package::create(['lab_id_fk'=>$lab->id,'name'=>'Test pack','price'=>0]);
        $testId=$rels[0]->test_id_fk;
        $rels[0]->update(['test_id_fk'=>null,'package_id_fk'=>$package->id,'package_tests'=>[['id'=>$testId],['id'=>2345,'result'=>'1.0']]]);
        $id=$this->postJson('/api/device/bc230/batch',$p)->assertOk()->json('results.0.id');
        $this->assertSame('', DeviceResult::find($id)->instrument_metadata['orders'][0]['pid']);
        $this->postJson("/api/device-results/$id/apply",['mapped_test_id'=>$testId])->assertOk();
        $this->assertSame(['90.50','1.0'],array_column($rels[0]->fresh()->package_tests,'result'));
        $this->assertNull($rels[1]->fresh()->result);
        $p['submission_id']=(string)\Illuminate\Support\Str::uuid();
        $p['readings']=[$this->line('21/12/26;TG;E;42.1;mg/dl;S1;NM;', $rels[1]->test_id_fk, 3)];
        $this->postJson('/api/device/bc230/batch',$p)->assertUnprocessable();
        $p['reason']='Verified specimen label';
        $this->postJson('/api/device/bc230/batch',$p)->assertOk();
        $this->assertSame('S1', DeviceResult::latest('id')->first()->instrument_metadata['orders'][0]['pid']);
    }

    public function test_no_partial_import_closed_orders_or_stale_mapping(): void
    {
        [$p,$invoice,$rels,$lab,$url] = $this->fixture();
        foreach (['DELETED;E;3;mg/dl;000047','TG;E;3;mg/dl;SECOND','TG;E;3;g/L;000047','TG;E;bad;mg/dl;000047'] as $invalid) {
            $bad = $p;
            $bad['readings'][1]=$this->line('21/12/26;'.$invalid.';LO;', $rels[1]->test_id_fk, 3);
            $this->assertContains($this->postJson('/api/device/bc230/batch',$bad)->status(),[409,422]);
        }
        $bad = $p;
        $bad['source']='manual';
        $bad['readings'][1]=$this->line('21/12/26;TG;E;3;mg/dl;;NM;', $rels[1]->test_id_fk, 3);
        $this->postJson('/api/device/bc230/batch',$bad)->assertUnprocessable();
        $invoice->update(['is_done'=>true]);
        $this->postJson('/api/device/bc230/batch',$p)->assertUnprocessable();
        $invoice->update(['is_done'=>false]);
        $rels[1]->update(['result'=>'0']);
        $this->postJson('/api/device/bc230/batch',$p)->assertUnprocessable();
        $rels[1]->update(['result'=>null]);
        $key = collect($this->getJson($url)->json('rows'))->firstWhere('name','TG')['key'];
        $this->putJson($url,['key'=>$key,'previous_id'=>$rels[1]->test_id_fk,'test_id'=>null])->assertOk();
        $this->postJson('/api/device/bc230/batch',$p)->assertConflict();
        $this->assertDatabaseCount('device_results',0);
    }

    public function test_device_scopes_mapping_discovery_and_worklist(): void
    {
        [$p,$invoice,$rels,$lab,$url] = $this->fixture();
        $this->postJson('/api/device/bc230/sync',[])->assertOk()->assertJsonCount(11,'mappings');
        $this->postJson('/api/device/bc230/sync',$p+['sources'=>[['name'=>'New','unit'=>'U/L']]])->assertJsonCount(12,'mappings');
        $this->getJson($url)->assertJsonFragment(['name'=>'New']);
        $this->postJson('/api/device/results',$p)->assertConflict();
        $other=User::create(['role_id'=>2,'name'=>'Other','email'=>'other@example.test','password'=>'password']);
        Subscription::create(['lab_id_fk'=>$other->id,'plan_name'=>'Test','status'=>'active','start_date'=>today(),'end_date'=>today()->addMonth()]);
        $other->givePermissionTo(['devices edit']);
        $this->actingAs($other)->getJson($url)->assertNotFound();
        $token = str_repeat('b',64);
        $second=LabDevice::create(['lab_id_fk'=>$other->id,'name'=>'BC','api_token'=>$token,'connection_config'=>['bridge_adapter'=>'bioline_bc230']]);
        $this->withHeader('X-Device-Token',$token)->postJson('/api/device/bc230/batch',$p)->assertConflict();
        $p['device_id']=$second->id;
        $p['lab_id']=$other->id;
        $this->postJson('/api/device/bc230/orders',$p)->assertJsonCount(0,'orders');
        $this->postJson('/api/device/bc230/batch',$p)->assertUnprocessable();
        $this->postJson('/api/device/bc230/sync',[])->assertJsonCount(11,'mappings');
        Subscription::where('lab_id_fk',$other->id)->update(['status'=>'suspended']);
        $this->postJson('/api/device/bc230/orders',$p)->assertForbidden();
    }
}
