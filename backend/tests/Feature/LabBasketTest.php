<?php

namespace Tests\Feature;

use App\Models\{DeviceResult, Invoice, InvoiceTestRel, LabDevice, Patient, Package, ResultType, Subscription, Test as Assay, User};
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

final class LabBasketTest extends TestCase
{
    use RefreshDatabase;
    private const API = '/api/lab-basket/';

    private function setupBasket(bool $city=false): array
    {
        $this->seed(ReferenceDataSeeder::class);
        $lab = User::forceCreate(($city ? ['id'=>1010354] : []) + ['role_id'=>2,'name'=>'Test','email'=>'basket@example.test','password'=>'pw']);
        config(['madina.lab_id'=>$lab->id]);
        Subscription::create(['lab_id_fk'=>$lab->id,'plan_name'=>'Test','status'=>'active','start_date'=>today(),'end_date'=>today()->addMonth()]);
        $lab->givePermissionTo(['devices view','devices edit','medical reports update']);
        $this->actingAs($lab);
        $person = User::create(['role_id'=>6,'name'=>'اختبار','email'=>'testpatient@example.test','password'=>'pw']);
        $patient = Patient::create(['creator_id'=>$lab->id,'user_id'=>$person->id,'code'=>'P-1']);
        $invoice = Invoice::create(['lab_id_fk'=>$lab->id,'patient_id_fk'=>$patient->id,'barcode'=>'000047','is_done'=>false]);
        $common = ['lab_id'=>$lab->id];
        $body = $common+['barcode'=>'000047','patient_id'=>$patient->id,'invoice_id'=>$invoice->id,
            'submission_id'=>(string)Str::uuid(),'reason'=>'Checked analyzer sample label'];
        $this->postJson(self::API.'profile')->assertOk()->assertJsonPath('lab_id',$lab->id);
        $this->postJson(self::API.'orders',$common+['q'=>'اختبار'])->assertJsonPath('orders.0.barcode','000047');
        $this->postJson(self::API.'orders',$common+['barcode'=>'47'])->assertJsonCount(0,'orders');
        $snapshot = [];
        foreach (['bioline_bc230'=>['GLU','mg/dL'],'genrui_fa50'=>['TSH','mIU/L'],'madina_dh3x'=>['CBC','panel']] as $adapter=>[$name,$unit]) {
            $d = LabDevice::create(['lab_id_fk'=>$lab->id,'name'=>$name,'api_token'=>LabDevice::generateApiToken(),
                'connection_config'=>['bridge_adapter'=>$adapter]]);
            $test = Assay::create(['lab_id_fk'=>$lab->id,'name'=>$name,'unit'=>$unit,'price'=>0,'interface_code'=>$name==='CBC'?'12345678':null,
                'result_type_id_fk'=>ResultType::where('result_type_name','Number')->value('id')]);
            $this->withHeader('X-Lab-Device-'.$d->id,$d->api_token);
            $snapshot[] = ['id'=>$test->id,'unit'=>$unit];
            $item = ['device_id'=>$d->id,'adapter'=>$adapter,'test_id'=>$test->id,'name'=>$name,'unit'=>$unit];
            $rows = $this->postJson(self::API.'sync',$common+$item)->assertOk()->json('mappings');
            $row = collect($rows)->firstWhere('name',$name);
            if ($name!=='CBC') {
                $this->putJson('/api/devices/'.$d->id.'/test-mappings',['key'=>$row['key'],'test_id'=>$test->id,'previous_id'=>null])->assertOk();
            } else {
                $this->postJson(self::API.'panel',$common+$item+['previous'=>'12345678','code'=>'12345678'])->assertOk();
            }
            if ($name==='GLU') {
                $raw='21/12/26;GLU;E;0.00;mg/dl;;NM;';
                $item['unit']='mg/dl';
                $item+=['raw'=>$raw,'sample'=>'','value'=>'0.00','line'=>2,'occurrence'=>1,
                    'batch_hash'=>str_repeat('a',64),'checksum_verified'=>true,
                    'client_id'=>hash('sha256',implode("\x1f",[...explode(';',rtrim($raw,';')),1]))];
            } elseif ($name==='TSH') {
                $item+=['raw'=>"MSH|^~\\&|Genius|FA50|||20261216120000||ORU^R01|M1|P|2.3.1\r"
                    ."OBR|1||S1||001|TSH|20261216120000||||||||\rOBX|1|ST||TSH|2.5|mIU/L|0.3-4.0|N|||||2.5|0-100\r",
                    'value'=>'2.5','flags'=>'N','reference_range'=>'0.3-4.0','sample'=>'S1','client_id'=>str_repeat('b',64)];
            } else {
                $p = json_decode(file_get_contents(base_path('../bridge/tests/madina_payload.json')),true);
                $lines=explode("\r",$p['raw_message']);
                $head=explode('|',$lines[0]);
                $head[6]='';
                $lines[0]=implode('|',$head);
                $item+=['raw'=>$p['raw_message'],'sample'=>$p['specimen_barcode'],'value'=>'21','client_id'=>hash('sha256',implode("\r",$lines))];
            }
            $body['items'][]=$item;
        }
        $package = Package::create(['lab_id_fk'=>$lab->id,'name'=>'Pack','price'=>0]);
        $rel = InvoiceTestRel::create(['invoice_id_fk'=>$invoice->id,'package_id_fk'=>$package->id,'package_tests'=>$snapshot,'is_done'=>false]);
        return [$body,$rel,$invoice,$lab];
    }

    public function test_one_invoice_three_devices_package_draft_and_receipt(): void
    {
        [$data,$rel,$invoice] = $this->setupBasket();
        $proof=$this->postJson(self::API.'preview',$data)->assertOk()->assertJsonCount(3,'rows')->json('proof');
        $this->assertDatabaseCount('device_results',0);
        $data+=['proof'=>$proof,'confirmed'=>true];
        $receipt=$this->postJson(self::API.'send',$data)->assertOk()->assertJsonCount(3,'results')->json();
        $this->postJson(self::API.'send',$data)->assertExactJson($receipt);
        $this->postJson(self::API.'receipt',['lab_id'=>$data['lab_id'],'submission_id'=>$data['submission_id']])->assertExactJson($receipt);
        $values=$rel->fresh()->package_tests;
        $this->assertSame('0.00',$values[0]['result']);
        $this->assertSame('2.5',$values[1]['result']);
        $this->assertCount(21,$values[2]['sub_tests']);
        $this->assertCount(3,$values[2]['content']['dh3x_histograms']);
        $this->assertSame(3,DeviceResult::where('status','applied')->where('invoice_id_fk',$invoice->id)->count());
        $this->assertFalse($invoice->fresh()->is_done);
        $data['submission_id']=(string)Str::uuid();
        $this->postJson(self::API.'preview',$data)->assertStatus(409);
    }

    public function test_operator_review_identity_and_all_or_nothing(): void
    {
        [$data,$rel,$invoice,$lab]=$this->setupBasket();
        $before=$rel->package_tests;
        $this->postJson(self::API.'send',$data)->assertConflict();
        $this->postJson(self::API.'preview',array_replace($data,['reason'=>'']))->assertUnprocessable();
        $this->postJson(self::API.'preview',array_replace($data,['patient_id'=>999]))->assertUnprocessable();
        $this->postJson(self::API.'orders',['lab_id'=>$lab->id+1])->assertForbidden();
        $bad=$data;
        $bad['items'][2]['raw']=str_replace('^PNG^','^BROKEN^',$bad['items'][2]['raw']);
        $this->postJson(self::API.'preview',$bad)->assertUnprocessable();
        $proof=$this->postJson(self::API.'preview',$data)->assertOk()->json('proof');
        $data+=['confirmed'=>true,'proof'=>$proof];
        $this->postJson(self::API.'send',array_replace($data,['reason'=>'changed']))->assertConflict();
        $invoice->update(['is_signed'=>true]);
        $this->postJson(self::API.'send',$data)->assertUnprocessable();
        $invoice->update(['is_signed'=>false]);
        $this->withHeader('X-Lab-Device-'.$data['items'][1]['device_id'],str_repeat('f',64))
            ->postJson(self::API.'send',$data)->assertUnauthorized();
        $lab->revokePermissionTo('medical reports update');
        $this->postJson(self::API.'send',$data)->assertForbidden();
        $this->assertDatabaseCount('device_results',0);
        $this->assertSame($before,$rel->fresh()->package_tests);
    }

    private const MANUAL = '/api/manual-results/';

    private function ingest(array $row, int $http=200)
    {
        $device = LabDevice::findOrFail($row['device_id']);
        return $this->postJson('/api/device/manual-results',[
            'lab_id'=>$device->lab_id_fk,'device_id'=>$device->id,'adapter'=>$row['adapter'],'items'=>[$row],
        ],['X-Device-Token'=>$device->api_token])->assertStatus($http);
    }

    /** Same frame with another sample ID and optional extra analyzer rows. */
    private function panelItem(array $item, string $sample, string $extra = ''): array
    {
        $item['sample']=$sample;
        $item['raw']=preg_replace('/(OBR\|[^|]*\|[^|]*\|)[^|]*/','${1}'.$sample,$item['raw']).$extra;
        $lines=explode("\r",$item['raw']);
        $head=explode('|',$lines[0]);
        $head[6]='';
        $lines[0]=implode('|',$head);
        $item['client_id']=hash('sha256',implode("\r",$lines));
        return $item;
    }

    private const PLATELETS = "OBX|28|IS|13502^Thrombopenia^99MRC||T||||||F\r";
    private const QUALITY = "OBX|29|IS|13401^PLT Abnormal Distribution^99MRC||T||||||F\r";

    public function test_city_barcode_import_preserves_quality_flags_without_releasing_report(): void
    {
        [$body,$rel,$invoice]=$this->setupBasket(true);
        $this->putJson(self::MANUAL.'settings',['enabled'=>true,'barcode_drafts'=>false])
            ->assertOk()->assertJsonPath('barcode_drafts',true);
        $panel=$this->panelItem($body['items'][2],'000047',self::PLATELETS.self::QUALITY);
        $this->ingest($panel);
        $this->ingest($panel);
        $this->assertDatabaseCount('device_results',1);
        $this->assertContains('PLT Abnormal Distribution: T',$rel->fresh()->package_tests[2]['content']['review_messages']);
        $row=$body['items'][1];
        $row['sample']='000047';
        $row['flags']='HH';
        $row['raw']=str_replace(['||S1|','|N|'],['||000047|','|HH|'],$row['raw']);
        $row['client_id']=hash('sha256',$row['raw']);
        $this->ingest($row);
        $this->assertSame('2.5',$rel->fresh()->package_tests[1]['result']);
        $this->assertFalse((bool)$invoice->fresh()->is_done);
        $this->assertFalse((bool)$invoice->fresh()->is_signed);
        $this->postJson(self::MANUAL.'options',$body)->assertOk()->assertJsonPath('manual_version',2);
    }

    public function test_quality_alert_is_selectable_but_needs_sample_review(): void
    {
        [$body,$rel]=$this->setupBasket();
        $api=self::MANUAL;
        // An exact barcode must not turn a quality alert into an automatic draft.
        $this->putJson($api.'settings',['enabled'=>true,'barcode_drafts'=>true])->assertOk();
        $this->ingest($this->panelItem($body['items'][2],'000047',self::PLATELETS.self::QUALITY))
            ->assertJsonPath('receipts.0.held',false);
        $this->assertDatabaseCount('device_results',0);
        $rows=$this->postJson($api.'options',$body)->assertOk()->assertJsonCount(1,'rows')->assertJsonCount(0,'held_panels')
            ->assertJsonPath('rows.0.alerts',['PLT Abnormal Distribution: T'])
            ->assertJsonPath('rows.0.flags','Thrombopenia: T • PLT Abnormal Distribution: T')->json('rows');
        $body['items']=$rows;
        $body['confirmed']=true;
        $this->postJson($api.'apply',$body)->assertUnprocessable();
        $this->postJson($api.'apply',$body+['alerts_reviewed'=>false])->assertUnprocessable();
        $this->assertDatabaseCount('device_results',0);
        $this->postJson($api.'apply',$body+['alerts_reviewed'=>true])->assertOk();
        $saved=DeviceResult::firstOrFail();
        $this->assertStringContainsString('PLT Abnormal Distribution: T',$saved->instrument_metadata['assignment_reason']);
        $this->assertNotNull($saved->instrument_metadata['applied_by']);
        $content=$rel->fresh()->package_tests[2]['content'];
        $this->assertContains('PLT Abnormal Distribution: T',$content['review_messages']);
        $this->assertStringNotContainsString('Abnormal Distribution',$content['html']);
        // The patient's public copy contains the values but not the analyzer alert.
        $this->mock(\App\Services\ReportReadiness::class,fn($m)=>$m->shouldReceive('isReady')->andReturn(true));
        $public=$this->getJson('/api/invoices/public/'.$body['invoice_id'])->assertOk()->getContent();
        $this->assertStringContainsString('dh3x_histograms',$public);
        $this->assertStringNotContainsString('Abnormal Distribution',$public);
        $this->assertStringNotContainsString('Thrombopenia',$public);
    }

    public function test_descriptive_platelet_flag_needs_no_extra_step(): void
    {
        [$body]=$this->setupBasket();
        $this->putJson(self::MANUAL.'settings',['enabled'=>true])->assertOk();
        $this->ingest($this->panelItem($body['items'][2],'000047',self::PLATELETS));
        $body['items']=$this->postJson(self::MANUAL.'options',$body)->assertJsonPath('rows.0.alerts',[])->json('rows');
        $this->postJson(self::MANUAL.'apply',$body+['confirmed'=>true])->assertOk();
    }

    public function test_previously_held_alert_is_released_but_damaged_result_stays_held(): void
    {
        [$body]=$this->setupBasket();
        $api=self::MANUAL;
        $this->putJson($api.'settings',['enabled'=>true])->assertOk();
        $this->ingest($this->panelItem($body['items'][2],'47',self::QUALITY));
        $this->ingest($this->panelItem($body['items'][2],'000047',self::QUALITY));
        $damaged=$this->panelItem($body['items'][2],'000047');
        $damaged['raw']=str_replace('^PNG^','^BROKEN^',$damaged['raw']);
        $this->ingest($this->panelItem($damaged,'000047'))->assertJsonPath('receipts.0.held',true);
        \DB::table('manual_device_readings')->whereNull('hold')->update(['hold'=>'old rule','source_key'=>null]);
        $this->postJson($api.'options',$body)->assertOk()->assertJsonCount(1,'rows')->assertJsonPath('rows.0.sample','000047')
            ->assertJsonCount(1,'held_panels');
        $this->assertDatabaseHas('manual_device_readings',['sample'=>'47','hold'=>'old rule']);
    }

    public function test_autosaved_blank_editor_does_not_block_a_late_cbc(): void
    {
        foreach ([null,[],'','{"html":"<p><\/p>","text":null}',['html'=>'<p></p>','text'=>null],['html'=>'<p>&nbsp;<br></p>'],'<p> </p>'] as $blank) {
            $this->assertTrue(\App\Services\LabBasket::blankContent($blank),json_encode($blank));
        }
        foreach ([['html'=>'<p>0</p>'],['html'=>'','text'=>'5'],['html'=>'<p><img src="x"></p>'],['html'=>'<table><tr><td></td></tr></table>'],
            ['bridge_cbc'=>true],'12.5','typed',['html'=>['x']]] as $filled) {
            $this->assertFalse(\App\Services\LabBasket::blankContent($filled),json_encode($filled));
        }
        [$body,$rel,$invoice]=$this->setupBasket();
        $rel->delete();
        $direct=InvoiceTestRel::create(['invoice_id_fk'=>$invoice->id,'test_id_fk'=>$body['items'][2]['test_id'],
            'content'=>['html'=>'<p>قيمة يدوية</p>','text'=>null],'is_done'=>false]);
        $this->putJson(self::MANUAL.'settings',['enabled'=>true])->assertOk();
        $this->ingest($this->panelItem($body['items'][2],'000047'));
        $body['items']=$this->postJson(self::MANUAL.'options',$body)->assertJsonCount(1,'rows')->json('rows');
        $body['confirmed']=true;
        $this->postJson(self::MANUAL.'apply',$body)->assertUnprocessable();
        $direct->update(['content'=>['html'=>'<p></p>','text'=>null]]);
        $this->postJson(self::MANUAL.'apply',$body)->assertOk();
        $this->assertCount(21,$direct->fresh()->sub_tests);
    }

    public function test_manual_queue_is_opt_in_atomic_and_preserves_panel_and_originals(): void
    {
        [$body,$rel,$invoice,$lab]=$this->setupBasket();
        $api=self::MANUAL;
        $this->getJson($api.'profile')->assertJsonPath('enabled',false);
        $this->ingest($body['items'][0],409);
        $this->putJson($api.'settings',['enabled'=>true])->assertOk();
        $this->postJson(self::API.'preview',$body)->assertStatus(409);
        foreach ($body['items'] as $row) {
            $receipt=$this->ingest($row)->assertJsonPath('receipts.0.held',false)->json();
            $this->ingest($row)->assertExactJson($receipt);
        }
        $this->assertDatabaseCount('manual_device_readings',3);
        $this->assertDatabaseCount('device_results',0);
        $rows=$this->postJson($api.'options',$body)->assertOk()->assertJsonCount(3,'rows')->json('rows');
        $this->assertSame(['0.00','2.5','21'],array_column($rows,'value'));
        $this->assertArrayNotHasKey('payload',$rows[0]);
        $body['items']=$rows;
        $this->postJson($api.'apply',$body)->assertStatus(422);
        $body['confirmed']=true;
        $wrong=$body;
        $wrong['items'][1]['value']='999';
        $this->postJson($api.'apply',$wrong)->assertStatus(409);
        $this->assertDatabaseCount('device_results',0);
        $this->postJson($api.'apply',$body)->assertOk()->assertJsonPath('applied',3);
        $this->postJson($api.'apply',$body)->assertStatus(409);
        $this->postJson($api.'options',$body)->assertOk()->assertJsonCount(0,'rows');
        $this->assertDatabaseHas('manual_device_readings',['invoice_id'=>$invoice->id,'applied_by'=>$lab->id,'operator'=>$lab->name]);
        $this->assertCount(3,$rel->fresh()->package_tests[2]['content']['dh3x_histograms']);
        $this->assertSame('0.00',$rel->fresh()->package_tests[0]['result']);
        $this->postJson('/api/invoices/update-result',['id'=>$invoice->id,'manual_version'=>0])->assertStatus(409);
    }

    public function test_manual_mapping_reclassifies_unassigned_readings_and_rechecks_scope(): void
    {
        [$body,$rel,$invoice,$lab]=$this->setupBasket();
        $api=self::MANUAL;
        $this->putJson($api.'settings',['enabled'=>true])->assertOk();
        $row=$body['items'][1];
        $row['raw']=str_replace('|S1||001|','||||',$row['raw']);
        $row['sample']='';
        $this->ingest($row)->assertJsonPath('receipts.0.held',false);
        $key=\App\Models\DeviceTestMapping::keyFor('TSH','mIU/L');
        $map=['key'=>$key,'device_id'=>$row['device_id'],'previous_id'=>$row['test_id'],'test_id'=>null];
        $this->putJson($api.'mapping',$map)->assertOk();
        $this->getJson($api.'inbox')->assertOk()->assertJsonPath('rows.0.status','Unmapped');
        $this->postJson($api.'options',$body)->assertJsonCount(0,'rows');
        $this->putJson($api.'mapping',array_replace($map,['previous_id'=>null,'test_id'=>$row['test_id']]))->assertOk();
        $this->postJson($api.'options',$body)->assertJsonCount(1,'rows');
        config(['madina.lab_id'=>$lab->id+1]);
        $this->getJson($api.'profile')->assertJsonPath('available',false);
        $this->getJson($api.'inbox')->assertForbidden();
        $this->ingest($row,403);
    }

    public function test_only_same_fa50_order_can_offer_related_results_and_pending_order_is_fifo(): void
    {
        [$body,$rel,$invoice,$lab]=$this->setupBasket();
        $api=self::MANUAL;
        $this->putJson($api.'settings',['enabled'=>true])->assertOk();
        $tsh=$body['items'][1];
        $tsh['raw']=str_replace('|TSH|202612','||202612',$tsh['raw'])."OBX|2|NM||T3|1.9|mIU/L|0-0|N|||F\r";
        $other=array_replace($tsh,['name'=>'T3','value'=>'1.9','reference_range'=>'','client_id'=>str_repeat('c',64)]);
        $this->ingest($tsh)->assertJsonPath('receipts.0.held',false);
        $this->ingest($other)->assertJsonPath('receipts.0.held',false);
        $again=array_replace($tsh,['value'=>'4.8','raw'=>str_replace('2.5','4.8',$tsh['raw']),'client_id'=>str_repeat('d',64)]);
        $this->ingest($again)->assertJsonPath('receipts.0.held',false);
        $list=$this->getJson($api.'inbox')->assertOk()->json('rows');
        $this->assertNotEmpty($list[0]['related']);
        $this->assertSame($list[0]['related'],$list[1]['related']);
        $this->assertNotSame($list[0]['related'],$list[2]['related']);
        $pending=$this->postJson($api.'options',$body)->assertOk()->json('rows');
        $this->assertSame(['2.5','4.8'],array_column($pending,'value'));
        $body['items']=[$pending[1]];
        $body['confirmed']=true;
        $this->postJson($api.'apply',$body)->assertOk();
        $this->assertSame('4.8',$rel->fresh()->package_tests[1]['result']);
        $body['items']=[$pending[0]];
        $this->postJson($api.'apply',$body)->assertStatus(422);
        $this->assertDatabaseHas('manual_device_readings',['id'=>$pending[0]['id'],'invoice_id'=>null]);
    }
    public function test_hybrid_barcode_keeps_unmatched_and_protects_package_drafts(): void
    {
        [$body,$rel,$invoice]=$this->setupBasket();
        $this->putJson(self::MANUAL.'settings',['enabled'=>true,'barcode_drafts'=>true])
            ->assertOk()->assertJsonPath('barcode_drafts',true);
        $row=$body['items'][1];
        $row['sample']='47';
        $row['raw']=str_replace('||S1|','||47|',$row['raw']);
        $this->ingest($row);
        $this->assertDatabaseCount('device_results',0);
        $row['sample']='000047';
        $row['raw']=str_replace(['||47|','|M1|'],['||000047|','|M2|'],$row['raw']);
        $row['client_id']=hash('sha256',$row['raw']);
        $this->ingest($row);
        $this->ingest($row);
        $this->assertDatabaseHas('manual_device_readings',['invoice_id'=>$invoice->id,'operator'=>'Auto · Barcode']);
        $row['raw']=str_replace(['2.5','|M2|'],['3.5','|M3|'],$row['raw']);
        $row['client_id']=hash('sha256',$row['raw']);
        $row['value']='3.5';
        $this->ingest($row);
        $this->assertDatabaseCount('device_results',1);
        $this->assertSame('2.5',$rel->fresh()->package_tests[1]['result']);
        $this->assertFalse((bool)$invoice->fresh()->is_done);
        $this->assertDatabaseHas('manual_device_readings',['sample'=>'47','invoice_id'=>null]);
        $this->assertDatabaseHas('manual_device_readings',['value'=>'3.5','invoice_id'=>null]);
    }
}
