<?php

namespace Tests\Feature;

use App\Models\{DeviceResult, Invoice, LabDevice, Patient, User};
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class Fa50WorklistTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $this->seed(ReferenceDataSeeder::class);
        $lab = User::create(['name'=>'مركز المدينه الطبي الحديث','email'=>'fa50-owner@example.test','password'=>'test-password','role_id'=>2]);
        config(['madina.lab_id'=>(string) $lab->id]);
        $other = User::create(['name'=>'Other lab','email'=>'fa50-other@example.test','password'=>'test-password','role_id'=>2]);
        $device = LabDevice::create(['lab_id_fk'=>$lab->id,'name'=>'FA50','api_token'=>str_repeat('a',64),
            'connection_type'=>'tcp','device_type'=>'immunoassay','connection_config'=>['bridge_adapter'=>'genrui_fa50','automatic_invoice_apply'=>false]]);
        $person = $this->patient($lab,'Same Name','one');
        $same = $this->patient($lab,'Same Name','two');
        $new = $this->patient($lab,'New Person','new');
        $foreign = $this->patient($other,'Private Person','foreign');
        $invoice = $this->invoice($lab,$person,'000047');
        $second = $this->invoice($lab,$same,'000048');
        $this->invoice($other,$foreign,'000099');
        $this->invoice($lab,$person,'000049')->update(['is_done'=>true]);
        $wrong = LabDevice::create(['lab_id_fk'=>$lab->id,'name'=>'Other','api_token'=>str_repeat('b',64),
            'connection_config'=>['bridge_adapter'=>'dxh500']]);
        return [$device,$person,$invoice,$second,$new,$wrong,$other];
    }
    private function patient(User $lab,string $name,string $code): Patient
    {
        $user=User::create(['name'=>$name,'email'=>$code.'-fa50@example.test','password'=>'test-password','role_id'=>6]);
        return Patient::create(['user_id'=>$user->id,'creator_id'=>$lab->id,'code'=>$code]);
    }
    private function invoice(User $lab, Patient $patient,string $barcode): Invoice
    {
        return Invoice::create(['lab_id_fk'=>$lab->id,'patient_id_fk'=>$patient->id,'barcode'=>$barcode,'is_done'=>false,'is_signed'=>false,'sent_to_patient'=>false]);
    }
    private function reading(string $name,string $value,string $unit,string $id): array
    {
        $raw="MSH|^~\\&|Genius|FA50|||20261216120000||ORU^R01|{$id}|P|2.3.1\r".
            "OBR|1||S{$id}||001|{$name}|20261216120000||||||||\rOBX|1|NM||{$name}|{$value}|{$unit}|0-10|N|||F|||0-100\r";
        return ['client_id'=>hash('sha256',$id),'raw_message'=>$raw,'parsed_results'=>[[
            'test_name'=>$name,'value'=>$value,'unit'=>$unit,'flags'=>'N','reference_range'=>'0-10']]];
    }
    private function payload(LabDevice $device,Patient $patient,Invoice $invoice): array
    {
        return ['device_id'=>$device->id,'lab_id'=>$device->lab_id_fk,'invoice_id'=>$invoice->id,'patient_id'=>$patient->id,
            'specimen_barcode'=>$invoice->barcode,'readings'=>[$this->reading('TSH','2.5','mIU/L','A'),$this->reading('FSH','5.39','mIU/mL','B')]];
    }
    public function test_worklist_is_token_and_tenant_scoped_and_new_patients_are_visible(): void
    {
        [$device,$person,$invoice,$second,$new,$wrong]=$this->fixture();
        $this->postJson('/api/device/fa50/worklist',[])->assertUnauthorized();
        $this->withHeader('X-Device-Token',$wrong->api_token)->postJson('/api/device/fa50/worklist',[])->assertForbidden();
        $this->withHeader('X-Device-Token',$device->api_token)->postJson('/api/device/fa50/worklist',[])
            ->assertOk()
            ->assertJsonFragment(['patient_id'=>$new->id,'invoice_id'=>null,'patient_name'=>'New Person'])
            ->assertJsonFragment(['barcode'=>'000047'])->assertJsonFragment(['barcode'=>'000048'])
            ->assertJsonMissing(['barcode'=>'000049'])->assertJsonMissing(['patient_name'=>'Private Person']);
        $rows=$this->postJson('/api/device/fa50/worklist',['q'=>'Same Name'])->assertOk()->json('rows');
        $this->assertCount(2,$rows);
        $this->assertNotSame($rows[0]['patient_id'],$rows[1]['patient_id']);
        $this->postJson('/api/device/fa50/worklist',['q'=>'000099'])->assertOk()->assertJsonCount(0,'rows');
    }
    public function test_batch_is_atomic_and_idempotent_and_does_not_apply_report(): void
    {
        [$device,$person,$invoice]=$this->fixture();
        $this->withHeader('X-Device-Token',$device->api_token);
        $p=$this->payload($device,$person,$invoice);
        $bad=$p;
        $bad['readings'][1]['parsed_results'][0]['value']='99';
        $this->postJson('/api/device/fa50/batch',$bad)->assertUnprocessable();
        $this->assertSame(0,DeviceResult::count());
        $good=$this->postJson('/api/device/fa50/batch',$p)->assertCreated()->assertJsonCount(2,'results')
            ->assertJsonPath('invoice_id',$invoice->id)->assertJsonPath('patient_id',$person->id);
        $this->assertSame(2,DeviceResult::where('invoice_id_fk',$invoice->id)->where('status','matched')->count());
        $this->assertSame($p['readings'][0]['raw_message'],DeviceResult::findOrFail($good->json('results.0.id'))->raw_message);
        $this->postJson('/api/device/fa50/batch',$p)->assertCreated()->assertJsonPath('results.0.duplicate',true);
        $this->assertSame(2,DeviceResult::count());
        $this->assertFalse((bool) $invoice->fresh()->is_done);
    }
    public function test_wrong_patient_closed_invoice_and_duplicate_barcode_are_blocked(): void
    {
        [$device,$person,$invoice,$second,$new]=$this->fixture();
        $this->withHeader('X-Device-Token',$device->api_token);
        $p=$this->payload($device,$person,$invoice);
        $this->postJson('/api/device/fa50/batch',array_replace($p,['patient_id'=>$new->id]))->assertUnprocessable();
        $this->postJson('/api/device/fa50/batch',array_replace($p,['invoice_id'=>$second->id]))->assertUnprocessable();
        $invoice->update(['is_signed'=>true]);
        $this->postJson('/api/device/fa50/batch',$p)->assertUnprocessable();
        $invoice->update(['is_signed'=>false]);
        $second->update(['barcode'=>$invoice->barcode]);
        $this->postJson('/api/device/fa50/batch',$p)->assertUnprocessable();
        $this->assertSame(0,DeviceResult::count());
    }
}
