<?php

namespace Tests\Feature;

use App\Models\{DeviceResult, Invoice, InvoiceTestRel, LabDevice, Patient, Test as LabTest, TestGroup, Package, User};
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BridgeResultsTest extends TestCase
{
    use RefreshDatabase;

    private function device(): LabDevice
    {
        $this->seed(ReferenceDataSeeder::class);
        $owner = User::create(['name' => 'Lab', 'email' => 'bridge@example.test', 'password' => 'test-password', 'role_id' => 2]);
        return LabDevice::create(['lab_id_fk' => $owner->id, 'name' => 'DxH', 'api_token' => str_repeat('a', 64)]);
    }

    private function payload(LabDevice $device): array
    {
        $raw = "H|\\!~|||DxH 500!01\rP|1||!\rO|1|TEST-123!\rR|1|!!!@PCT|0.205 ! R |%||0 to 9.999|A\rL|1|N\r";
        return ['delivery_id' => hash('sha256', $raw), 'device_id' => $device->id,
            'specimen_barcode' => 'TEST-123', 'raw_message' => $raw,
            'parsed_results' => [['test_code' => '@PCT', 'value' => '0.205', 'unit' => '%', 'flags' => 'R',
                'reference_range' => '0 to 9.999', 'research_only' => false, 'raw_value' => '0.205 ! R ']],
            'instrument_metadata' => ['adapter' => 'dxh500', 'warnings' => ['Lyse Expired'],
                'comments' => [['scope' => 'sample', 'code' => '', 'text' => 'Lyse Expired']], 'orders' => []]];
    }


    public function test_fa50_interface_code_applies_device_fields_only_to_current_draft(): void
    {
        [$device,$invoice,$test,$rel,$p] = $this->fa50Fixture();
        $test->update(['unit'=>'old', 'interface_code'=>'507046886858959']);
        $this->postJson('/api/device/results',$p)->assertCreated()->assertJsonPath('applied',true);
        $this->assertSame('2.5', (string)$rel->fresh()->result);
        $this->assertFalse((bool)$rel->fresh()->is_done);
        $this->assertSame('old', $test->fresh()->unit);
        $this->getJson('/api/invoices/'.$invoice->id)->assertOk()
            ->assertJsonPath('tests.0.unit','mIU/L')
            ->assertJsonPath('tests.0.test_reference_ranges.0.from','0.3')
            ->assertJsonPath('tests.0.test_reference_ranges.0.to','4.0');
        $rel->update(['result'=>'3.7']);
        $this->postJson('/api/device/results',$p)->assertCreated()->assertJsonPath('duplicate',true);
        $this->assertSame('3.7', (string)$rel->fresh()->result);
    }

    public function test_fa50_retry_after_code_setup_applies_without_device_mapping(): void
    {
        [$device,$invoice,$test,$rel,$p] = $this->fa50Fixture();
        $this->postJson('/api/device/results',$p)->assertCreated()->assertJsonPath('applied',false);
        $test->update(['interface_code'=>'507046886858959']);
        $this->postJson('/api/device/results',$p)->assertCreated()->assertJsonPath('applied',true);
        $this->assertSame('2.5', (string)$rel->fresh()->result);
    }

    private function textFrame(array $p, string $value, string $status = ''): array
    {
        $p['raw_message'] = explode('OBX|', $p['raw_message'])[0]
            ."OBX|0|ST||TSH|{$value}|mIU/L|0.3-4.2|N|||{$status}||{$value}|0.1-100|||";
        $p['parsed_results'][0]['value'] = $value;
        $p['parsed_results'][0]['reference_range'] = '0.3-4.2';
        return $p;
    }

    public function test_fa50_numeric_text_echo_only_fills_an_unapproved_draft(): void
    {
        [$device,$invoice,$test,$rel,$p] = $this->fa50Fixture();
        $test->update(['interface_code'=>'507046886858959','unit'=>'Mlu/mL']);
        $first = $this->textFrame($p, '1.98');
        $this->postJson('/api/device/results',$first)->assertCreated()->assertJsonPath('applied',true);
        $this->assertFalse((bool)$rel->fresh()->is_done);
        $this->assertSame('mIU/L',$rel->fresh()->fa50_reading['unit']);
        $this->assertSame('4.2',$rel->fresh()->fa50_reading['test_reference_ranges'][0]['to']);
        $this->postJson('/api/device/results',$this->textFrame($p,'1.97'))->assertCreated()->assertJsonPath('applied',false);
        $this->assertSame('1.98',(string)$rel->fresh()->result);
    }

    public function test_fa50_old_text_readings_require_selection_when_conflicting(): void
    {
        [$device,$invoice,$test,$rel,$p] = $this->fa50Fixture();
        $first = $this->textFrame($p, '1.98');
        $this->postJson('/api/device/results',$first)->assertCreated();
        $id = $this->postJson('/api/device/results',$this->textFrame($p,'1.97'))->assertCreated()->json('id');
        $old = DeviceResult::findOrFail($id);
        $metadata = $old->instrument_metadata;
        unset($metadata['review_required']);
        $metadata['warnings'] = ['النتيجة غير رقمية أو غير نهائية. راجع الجهاز قبل الإدخال اليدوي.'];
        $old->update(['instrument_metadata'=>$metadata]);
        $test->update(['interface_code'=>'507046886858959','unit'=>'old']);
        $this->postJson('/api/device/results',$first)->assertCreated()->assertJsonPath('applied',false);
        $this->getJson('/api/device-results')->assertOk()->assertJsonFragment(['review_required'=>true]);
        $this->postJson("/api/device-results/$id/apply",['mapped_test_id'=>$test->id])->assertOk();
        $this->assertSame('1.97',(string)$rel->fresh()->result);
        $this->assertFalse((bool)$rel->fresh()->is_done);
    }

    public function test_fa50_preliminary_or_non_numeric_text_stays_in_inbox(): void
    {
        [$device,$invoice,$test,$rel,$p] = $this->fa50Fixture();
        $test->update(['interface_code'=>'507046886858959']);
        foreach ([$this->textFrame($p,'1.98','P'), $this->textFrame($p,'Error')] as $payload) {
            $id = $this->postJson('/api/device/results',$payload)->assertCreated()->assertJsonPath('applied',false)->json('id');
            $this->postJson("/api/device-results/$id/apply",['mapped_test_id'=>$test->id])->assertUnprocessable();
        }
        $this->assertNull($rel->fresh()->result);
    }

    private function fa50Fixture(): array
    {
        [$device,$invoice,$test,$rel] = $this->cbcFixture();
        config(['madina.lab_id'=>null]);
        $owner = $device->lab;
        $owner->update(['name'=>'مركز المدينه الطبي الحديث']);
        $owner->givePermissionTo(['devices view','devices edit','devices create','medical reports update']);
        $this->actingAs($owner);
        $this->getJson('/api/devices/options')->assertOk()->assertJsonFragment(['id'=>'genrui_fa50']);
        $this->putJson('/api/devices/update', ['id'=>$device->id,'name'=>'FA50','connection_type'=>'tcp',
            'device_type'=>'immunoassay','connection_config'=>['bridge_adapter'=>'genrui_fa50']])->assertOk();
        $this->postJson('/api/device/bridge/heartbeat')->assertOk()->assertJsonPath('fa50_mapping', true)
            ->assertJsonPath('automatic_invoice_apply', false);
        $invoice->update(['barcode'=>'000047']);
        $test->update(['name'=>'Thyrotropin','shortcut'=>'T01','unit'=>'mIU/L','result_type_id_fk'=>\App\Models\ResultType::where('result_type_name','Number')->value('id'),'interface_code'=>null]);
        $raw = "MSH|^~\\&|Genius|FA50|||20261216120000||ORU^R01|M1|P|2.3.1\r"
            ."OBR|1||S1||001|TSH|20261216120000||||||||\rOBX|1|NM||TSH|2.5|mIU/L|0.3-4.0|N|||F|||0-100\r";
        $p = ['specimen_barcode'=>'000047', 'raw_message'=>$raw, 'device_id'=>$device->id,
            'parsed_results'=>[['test_code'=>'507046886858959','test_name'=>'TSH','value'=>'2.5','unit'=>'mIU/L',
                'flags'=>'N','reference_range'=>'0.3-4.0']]];
        return [$device,$invoice,$test,$rel,$p,"/api/devices/{$device->id}/test-mappings"];
    }

    public function test_fa50_discovers_before_mapping_and_reuses_inbox_without_overwriting(): void
    {
        [$device,$invoice,$test,$rel,$p,$maps] = $this->fa50Fixture();
        $this->getJson($maps)->assertOk()->assertJsonCount(6,'rows')->assertJsonFragment(['code'=>'507046886858959']);
        $p['raw_message'] = str_replace('TSH','TSH-NEW',$p['raw_message']);
        unset($p['parsed_results'][0]['test_name']); // older PRO supplies only the technician's local shortcut
        $p['parsed_results'][0]['test_code'] = 'T01';
        $id = $this->postJson('/api/device/results',$p)->assertCreated()->assertJsonPath('invoice_matched',true)->json('id');
        $this->assertSame($p['raw_message'],DeviceResult::find($id)->raw_message);
        $url = "/api/device-results/$id/apply";
        $apply = ['mapped_test_id'=>$test->id];
        $this->postJson($url,$apply)->assertStatus(409);
        $key = $this->getJson($maps)->assertJsonCount(7,'rows')->assertJsonPath('rows.0.name','TSH-NEW')->json('rows.0.key');
        $link = ['key'=>$key,'test_id'=>$test->id,'previous_id'=>null];
        $this->putJson($maps,$link)->assertOk();
        $this->getJson('/api/device-results')->assertOk()->assertJsonPath('data.0.mapped_test.name','Thyrotropin');
        $this->postJson($url,$apply+['replace_existing'=>true])->assertUnprocessable();
        $rel->update(['result'=>'0']);
        $this->postJson($url,$apply)->assertUnprocessable();
        $this->assertSame('0',$rel->fresh()->result);
        $rel->update(['result'=>null]);
        $invoice->update(['is_signed'=>true]);
        $this->postJson($url,$apply)->assertUnprocessable();
        $invoice->update(['is_signed'=>false]);
        $invoice->forceFill(['report_sent_at'=>now()])->save();
        $this->postJson($url,$apply)->assertUnprocessable();
        $invoice->forceFill(['report_sent_at'=>null])->save();
        $this->postJson($url,$apply)->assertOk();
        $this->assertSame('2.5',$rel->fresh()->result);
        $this->assertFalse($rel->fresh()->is_done);
        $this->postJson($url,$apply)->assertUnprocessable();
        $p['raw_message'] = str_replace('|M1|','|M2|',$p['raw_message']);
        $this->postJson('/api/device/results',$p)->assertCreated()->assertJsonPath('duplicate',true);
        $p['specimen_barcode']='47';
        $this->postJson('/api/device/results',$p)->assertStatus(409);
        $this->assertDatabaseCount('device_results',1);
        $this->putJson($maps,['key'=>$key,'test_id'=>null,'previous_id'=>$test->id])->assertOk();
        $this->getJson('/api/device-results')->assertJsonPath('data.0.mapped_test.name','Thyrotropin');
    }

    public function test_fa50_rejects_cross_lab_wrong_unit_stale_mapping_and_mismatched_source(): void
    {
        [$device,$invoice,$test,$rel,$p,$maps] = $this->fa50Fixture();
        $other = User::create(['name'=>'Other','email'=>'else@example.test','password'=>'test-password','role_id'=>2]);
        $other->givePermissionTo(['devices view','devices edit','devices create']);
        $foreign = LabTest::create(['lab_id_fk'=>$other->id,'name'=>'Foreign','unit'=>'mIU/L','result_type_id_fk'=>\App\Models\ResultType::where('result_type_name','Number')->value('id')]);
        $rows = $this->getJson($maps)->assertJsonMissing(['name'=>'Foreign'])->json('rows');
        $key = collect($rows)->firstWhere('name','TSH')['key'];
        $link = ['key'=>$key,'previous_id'=>null];
        $this->putJson($maps,$link+['test_id'=>$foreign->id])->assertUnprocessable();
        $test->update(['unit'=>'IU/L']);
        $this->putJson($maps,$link+['test_id'=>$test->id])->assertUnprocessable();
        $test->update(['unit'=>'mIU/L']);
        $this->putJson($maps,$link+['test_id'=>$test->id])->assertOk();
        $this->putJson($maps,$link+['test_id'=>null])->assertStatus(409);
        $device->lab->update(['name'=>'Renamed center']);
        $new = $this->postJson('/api/devices/create',['name'=>'FA50 2','device_type'=>'immunoassay',
            'connection_type'=>'tcp','connection_config'=>['bridge_adapter'=>'genrui_fa50']])->assertCreated()->json('device.id');
        $this->getJson("/api/devices/$new/test-mappings")->assertJsonCount(6,'rows')->assertJsonMissing(['test_id'=>$test->id]);
        $bad=$p;
        $bad['parsed_results'][0]['value']='2.6';
        $this->postJson('/api/device/results',$bad)->assertUnprocessable();
        $bad=$p;
        $bad['parsed_results'][0]['test_name']='Other';
        $this->postJson('/api/device/results',$bad)->assertUnprocessable();
        $bad=$p;
        $bad['raw_message']=str_replace('|||F|||','|||P|||',$p['raw_message']);
        $id=$this->postJson('/api/device/results',$bad)->assertCreated()->json('id');
        $this->postJson("/api/device-results/$id/apply",['mapped_test_id'=>$test->id])->assertUnprocessable();
        $this->assertNull($rel->fresh()->result);
        $this->actingAs($other)->getJson($maps)->assertNotFound();
        $this->getJson('/api/devices/options')->assertJsonMissing(['id'=>'genrui_fa50']);
        $this->postJson('/api/devices/create',['name'=>'FA50','connection_config'=>['bridge_adapter'=>'genrui_fa50']])->assertForbidden();
    }

    public function test_fa50_only_fills_the_mapped_item_in_a_package_or_group(): void
    {
        [$device,$invoice,$test,$rel,$p,$maps] = $this->fa50Fixture();
        $key = collect($this->getJson($maps)->json('rows'))->firstWhere('name','TSH')['key'];
        $this->putJson($maps,['key'=>$key,'test_id'=>$test->id,'previous_id'=>null])->assertOk();
        $package = Package::create(['lab_id_fk'=>$device->lab_id_fk,'name'=>'Package','price'=>0]);
        $group = TestGroup::create(['lab_id_fk'=>$device->lab_id_fk,'group_name'=>'Test group']);
        foreach (['package'=>$package,'test_group'=>$group] as $kind=>$model) {
            $field = $kind.'_tests';
            $rel->update(array_merge(['test_id_fk'=>null,'package_id_fk'=>null,'package_tests'=>null],
                [$kind.'_id_fk'=>$model->id,$field=>[['test_id_fk'=>$test->id,'unit'=>'mIU/L'],['id'=>1234,'result'=>'1.3']]]));
            $p['raw_message'] = str_replace('S1|','S1-new|',$p['raw_message']);
            $id=$this->postJson('/api/device/results',$p)->assertCreated()->json('id');
            $this->postJson("/api/device-results/$id/apply",['mapped_test_id'=>$test->id])->assertOk();
            $this->assertSame(['2.5','1.3'],array_column($rel->fresh()->$field,'result'));
            $p['raw_message'] = str_replace('S1-new|','S2|',$p['raw_message']);
        }
    }

    private function madinaFixture(): array
    {
        [$device, $invoice, $test, $rel] = $this->cbcFixture();
        config(['madina.lab_id' => null]);
        $device->lab->update(['name'=>'مختبر المدينه الطبي الحديث']);
        $device->update(['connection_config'=>['bridge_adapter'=>'madina_dh3x']]);
        $payload = json_decode(file_get_contents(base_path('../bridge/tests/madina_payload.json')), true);
        $payload['device_id'] = $device->id;
        $invoice->update(['barcode'=>$payload['specimen_barcode']]);
        return [$device, $invoice, $test, $rel, $payload];
    }

    public function test_madina_verifies_original_images_and_protects_them_on_edit_and_replay(): void
    {
        [$device, $invoice, $test, $rel, $p] = $this->madinaFixture();
        $url = '/api/device/bridge/results';
        $this->postJson('/api/device/bridge/heartbeat')->assertOk()->assertJsonPath('madina_histograms', true);
        $bad = $p; $bad['specimen_barcode'] = '14';
        $this->postJson($url, $bad)->assertUnprocessable();
        $bad = $p; $bad['parsed_results'][0]['value'] = '42';
        $this->postJson($url, $bad)->assertUnprocessable();
        $p['instrument_metadata']['dh3x_histograms'] = ['WBC'=>'forged'];
        $reply = $this->postJson($url, $p)->assertCreated()->assertJsonPath('histogram_count', 3)
            ->assertJsonPath('held', false)->assertJsonPath('status', 'applied');
        $saved = DeviceResult::findOrFail($reply->json('id'));
        $this->assertSame($p['raw_message'], $saved->raw_message);
        $this->assertSame('000014', $saved->specimen_barcode);
        $this->assertCount(21, $rel->fresh()->sub_tests);
        $this->assertFalse($invoice->fresh()->is_done);
        $images = $rel->fresh()->content['dh3x_histograms'];
        foreach (['WBC', 'RBC', 'PLT'] as $name) {
            $this->assertSame($images[$name], $saved->instrument_metadata['dh3x_histograms'][$name]);
            $this->assertStringContainsString($name.' Histogram. BMP^99MRC||^Image^PNG^Base64^'.explode(',', $images[$name])[1].'|', $p['raw_message']);
        }
        $p['raw_message'] = str_replace('20261215111000||ORU', '20261215115959||ORU', $p['raw_message']);
        $p['delivery_id'] = hash('sha256', $p['raw_message']);
        $this->postJson($url, $p)->assertOk()->assertJsonPath('duplicate', true)->assertJsonPath('id', $saved->id);
        $this->assertDatabaseCount('device_results', 1);
        $owner = $device->lab;
        $owner->givePermissionTo(['medical reports update', 'devices view']);
        $this->actingAs($owner)->getJson('/api/devices/options')->assertOk()
            ->assertJsonFragment(['id'=>'madina_dh3x']);
        $rel->refresh();
        $content = $rel->content;
        $content['dh3x_histograms'] = ['WBC'=>'fake'];
        $rows = $rel->sub_tests;
        $rows[0]['value'] = '8.00';
        $this->postJson('/api/invoices/update-result', ['id'=>$invoice->id, 'tests'=>[[
            'test_id_fk'=>$test->id, 'price'=>0, 'is_special_test'=>true, 'is_done'=>false,
            'sub_tests'=>$rows, 'content'=>$content,
        ]]])->assertOk()->assertJsonPath('tests.0.content.dh3x_histograms.WBC', $images['WBC']);
        $this->assertSame($images, $rel->fresh()->content['dh3x_histograms']);
        $this->assertSame('5.00', $saved->fresh()->parsed_results[0]['value']);
    }

    public function test_madina_held_flags_missing_corrupt_and_duplicate_images_never_fill_patient_report(): void
    {
        [$device, $invoice, $test, $rel, $p] = $this->madinaFixture();
        $raw = $p['raw_message'];
        $lines = explode("\r", $raw);
        $plt = $lines[count($lines)-2]."\r";
        $samples = [
            [$raw."OBX|28|IS|13001^Background/Aspiration Abn.^99MRC||T||||||F\r", 3],
            [str_replace($plt, '', $raw), 2],
            [$raw.$plt, 2],
            [str_replace($plt, str_replace('iVBOR', 'iVBOA', $plt), $raw), 2],
            [preg_replace('/\|\|5\.00\|/', '||**.*|', $raw, 1), 3],
        ];
        foreach ($samples as [$message, $count]) {
            $post = $p;
            if (str_contains($message, '**.*')) {
                $post['parsed_results'][0]['value'] = $post['parsed_results'][0]['raw_value'] = '**.*';
            }
            $post['raw_message'] = $message;
            $post['delivery_id'] = hash('sha256', $message);
            $id = $this->postJson('/api/device/bridge/results', $post)->assertCreated()
                ->assertJsonPath('status', 'matched')->assertJsonPath('held', true)
                ->assertJsonPath('histogram_count', $count)->json('id');
            $saved = DeviceResult::findOrFail($id);
            $this->assertNotEmpty($saved->instrument_metadata['warnings']);
            if (str_contains($message, '13001^')) {
                $this->assertStringContainsString('13001=T', implode(' ', $saved->instrument_metadata['warnings']));
            }
            $this->assertFalse(app(\App\Services\BridgeCbcService::class)->apply($saved, true)['applied']);
            $this->assertNull($rel->fresh()->sub_tests);
        }
    }

    public function test_madina_clinical_flags_fill_the_draft_and_stay_visible_but_suspect_flags_hold(): void
    {
        [$device, $invoice, $test, $rel, $p] = $this->madinaFixture();
        $flags = "OBX|28|IS|13301^Erythrocytosis^99MRC||T||||||F\rOBX|29|IS|15199-3^Microcytes^99MRC||T||||||F\r"
            ."OBX|30|IS|13101^Leucopenia^99MRC||F||||||F\r";
        $post = $p; $post['raw_message'] = $p['raw_message'].$flags; $post['delivery_id'] = hash('sha256', $post['raw_message']);
        $id = $this->postJson('/api/device/bridge/results', $post)->assertCreated()
            ->assertJsonPath('held', false)->assertJsonPath('status', 'applied')->json('id');
        $messages = $rel->fresh()->content['review_messages'];
        $this->assertContains('Erythrocytosis: T', $messages);
        $this->assertContains('Microcytes: T', $messages);
        $this->assertNotContains('Leucopenia: T', $messages, 'F means the flag is not raised');
        $this->assertSame([], DeviceResult::findOrFail($id)->instrument_metadata['warnings']);

        $rel->update(['sub_tests' => null, 'content' => null]);
        $suspect = $post; $suspect['raw_message'] .= "OBX|31|IS|14101^PLT Clump?^99MRC||T||||||F\r";
        $suspect['delivery_id'] = hash('sha256', $suspect['raw_message']);
        $this->postJson('/api/device/bridge/results', $suspect)->assertCreated()
            ->assertJsonPath('held', true)->assertJsonPath('status', 'matched');
        $this->assertNull($rel->fresh()->sub_tests);
    }

    public function test_madina_result_held_by_older_rules_is_rechecked_when_applied(): void
    {
        [$device, $invoice, $test, $rel, $p] = $this->madinaFixture();
        $device->update(['connection_config' => array_merge($device->connection_config ?? [], ['automatic_invoice_apply' => false])]);
        $post = $p; $post['raw_message'] = $p['raw_message']."OBX|28|IS|13301^Erythrocytosis^99MRC||T||||||F\r";
        $post['delivery_id'] = hash('sha256', $post['raw_message']);
        $saved = DeviceResult::findOrFail($this->postJson('/api/device/bridge/results', $post)->assertCreated()->json('id'));
        // As stored before this change: the flag held the result.
        $saved->update(['instrument_metadata' => array_merge($saved->instrument_metadata, ['dh3x_hold' => true,
            'warnings' => ['تنبيه أو حقل إضافي من الجهاز؛ تحقق من العينة قبل إعادة الإرسال.']])]);
        $rel->update(['sub_tests' => null, 'content' => null]);
        $this->assertTrue(app(\App\Services\BridgeCbcService::class)->apply($saved->fresh(), true)['applied']);
        $this->assertCount(21, $rel->fresh()->sub_tests);
        $this->assertFalse($saved->fresh()->instrument_metadata['dh3x_hold']);
    }

    public function test_madina_profile_is_found_when_the_account_is_named_markaz(): void
    {
        [$device] = $this->madinaFixture();
        $device->lab->update(['name' => 'مركز المدينه الطبي الحديث']);
        $this->assertSame((int) $device->lab_id_fk, \App\Services\MadinaDh3x::ownerId());
        $device->lab->update(['name' => 'مركز المدينة الطبي الحديث']);
        $this->assertSame((int) $device->lab_id_fk, \App\Services\MadinaDh3x::ownerId());
        User::create(['name' => 'مختبر المدينة الطبي الحديث', 'email' => 'madina-twin@example.test', 'password' => 'test-password', 'role_id' => 2]);
        $this->assertNull(\App\Services\MadinaDh3x::ownerId(), 'two matching accounts still need MADINA_DH3X_LAB_ID');
    }

    public function test_madina_lab_boundary_also_applies_to_device_setup_and_legacy_api(): void
    {
        [$device, $invoice, $test, $rel, $p] = $this->madinaFixture();
        $other = User::create(['name'=>'Other', 'email'=>'other-madina@example.test', 'password'=>'test-password', 'role_id'=>2]);
        $other->givePermissionTo(['devices view','devices create']);
        $this->actingAs($other)->getJson('/api/devices/options')->assertOk()->assertJsonMissing(['id'=>'madina_dh3x']);
        $this->postJson('/api/devices/create', ['name'=>'X','connection_config'=>['bridge_adapter'=>'madina_dh3x']])->assertForbidden();
        $this->postJson('/api/device/results', $p)->assertStatus(409);
        config(['madina.lab_id'=>$other->id]);
        $this->postJson('/api/device/bridge/heartbeat')->assertForbidden();
        $this->postJson('/api/device/bridge/results', $p)->assertForbidden();
        $this->assertDatabaseCount('device_results', 0);
    }

    public function test_madina_package_and_group_snapshots_keep_original_images(): void
    {
        [$device, $invoice, $test, $rel, $p] = $this->madinaFixture();
        $package = Package::create(['lab_id_fk'=>$device->lab_id_fk,'name'=>'Package','price'=>0]);
        $group = TestGroup::create(['lab_id_fk'=>$device->lab_id_fk, 'group_name'=>'CBC group']);
        foreach (['package'=>$package,'test_group'=>$group] as $key=>$model) {
            $field = $key.'_tests';
            $model->tests()->attach($test->id);
            $rel->update(array_merge(['test_id_fk'=>null,'package_id_fk'=>null,'package_tests'=>null],
                [$key.'_id_fk'=>$model->id,$field=>[['id'=>$test->id,'name'=>'CBC']]]));
            $p['raw_message'] = str_replace('TEST-01','TEST-02',$p['raw_message']);
            $p['delivery_id'] = hash('sha256',$p['raw_message']);
            $this->postJson('/api/device/bridge/results',$p)->assertCreated()->assertJsonPath('status','applied');
            $items = $rel->fresh()->$field;
            $this->assertCount(3,$items[0]['content']['dh3x_histograms']);
            $this->assertCount(21,$items[0]['sub_tests']);
            $p['raw_message'] = str_replace('TEST-02','TEST-03',$p['raw_message']);
        }
    }

    public function test_bm850_obr4_import_is_scoped_complete_preliminary_and_idempotent(): void
    {
        [$device, $invoice, $test, $rel] = $this->cbcFixture();
        $device->update(['connection_config'=>['bridge_adapter'=>'bm850']]);
        $payload = json_decode(file_get_contents(base_path('../bridge/tests/bm850_payload.json')), true);
        $payload['device_id'] = $device->id;
        $invoice->update(['barcode'=>$payload['specimen_barcode']]);
        $this->postJson('/api/device/bridge/heartbeat')->assertOk()->assertJsonPath('adapters.0', 'bm850');
        $bad = $payload; $bad['specimen_barcode'] = 'TEST-SEQ';
        $this->postJson('/api/device/bridge/results', $bad)->assertUnprocessable();
        $bad = $payload; $bad['parsed_results'][0]['value'] = '99';
        $this->postJson('/api/device/bridge/results', $bad)->assertUnprocessable();
        $first = $this->postJson('/api/device/bridge/results', $payload)->assertCreated()->assertJsonPath('status', 'applied');
        $rel->refresh();
        $this->assertCount(22, $rel->sub_tests);
        $this->assertSame('WBC', $rel->sub_tests[0]['name']);
        $this->assertSame('5.5', $rel->sub_tests[0]['value']);
        $this->assertSame('10*9/L', $rel->sub_tests[0]['unit']);
        $this->assertFalse($rel->is_done);
        $this->assertFalse($invoice->fresh()->is_done);
        $saved = DeviceResult::findOrFail($first->json('id'));
        $this->assertSame('P', $saved->parsed_results[0]['result_status']);
        $this->assertCount(80, $saved->instrument_metadata['orders'][0]['histograms']['WBC']['values']['WBC']);
        $this->assertContains('Instrument marked results P (preliminary); review before report approval.', $rel->content['review_messages']);
        $payload['raw_message'] = str_replace('20261005175539', '20261005185539', $payload['raw_message']);
        $payload['delivery_id'] = hash('sha256', $payload['raw_message']);
        $this->postJson('/api/device/bridge/results', $payload)->assertOk()->assertJsonPath('duplicate', true);
        $this->assertDatabaseCount('device_results', 1);
        $device->update(['connection_config'=>['bridge_adapter'=>'np21h']]);
        $payload['raw_message'] = str_replace('BM-TEST-1', 'BM-TEST-2', $payload['raw_message']);
        $payload['delivery_id'] = hash('sha256', $payload['raw_message']);
        $this->postJson('/api/device/bridge/results', $payload)->assertStatus(409);
    }

    public function test_authenticated_durable_idempotent_receipt_preserves_raw_and_warnings(): void
    {
        $device = $this->device(); $payload = $this->payload($device);
        $this->postJson('/api/device/bridge/results', $payload)->assertUnauthorized();
        $this->withHeader('X-Device-Token', $device->api_token);
        $this->postJson('/api/device/bridge/heartbeat')->assertOk()->assertJsonPath('protocol', 'labbridge-v1');
        $first = $this->postJson('/api/device/bridge/results', $payload)->assertCreated()
            ->assertJsonPath('stored', true)->assertJsonPath('duplicate', false);
        $this->postJson('/api/device/bridge/results', $payload)->assertOk()
            ->assertJsonPath('duplicate', true)->assertJsonPath('id', $first->json('id'));
        $this->assertDatabaseCount('device_results', 1);
        $saved = DeviceResult::first();
        $this->assertSame($payload['raw_message'], $saved->raw_message);
        $this->assertSame('0.205 ! R ', $saved->parsed_results[0]['raw_value']);
        $this->assertTrue($saved->parsed_results[0]['research_only']);
        $this->assertTrue($saved->instrument_metadata['review_required']);
        $this->assertSame('Lyse Expired', $saved->instrument_metadata['comments'][0]['text']);
        $payload['parsed_results'][0]['value'] = '99';
        $this->postJson('/api/device/bridge/results', $payload)->assertStatus(409);
        $this->assertDatabaseCount('device_results', 1);
    }

    public function test_full_python_capture_keeps_all_27_results_and_comments(): void
    {
        $device = $this->device();
        $payload = json_decode(file_get_contents(base_path('../bridge/tests/capture_payload.json')), true);
        $payload['device_id'] = $device->id;
        $this->withHeader('X-Device-Token', $device->api_token)
            ->postJson('/api/device/bridge/results', $payload)->assertCreated()->assertJsonPath('stored', true);
        $saved = DeviceResult::first();
        $this->assertCount(27, $saved->parsed_results);
        $this->assertCount(8, $saved->instrument_metadata['comments']);
        $this->assertSame('11.57', $saved->parsed_results[2]['value']);
        $this->assertSame('Rl', $saved->parsed_results[2]['flags']);
        $this->assertSame('12 to 16.5', $saved->parsed_results[2]['reference_range']);
        $this->assertSame($payload['raw_message'], $saved->raw_message);
    }

    public function test_wrong_destination_and_hash_are_rejected(): void
    {
        $device = $this->device(); $payload = $this->payload($device);
        $this->withHeader('X-Device-Token', $device->api_token);
        $payload['device_id']++;
        $this->postJson('/api/device/bridge/results', $payload)->assertStatus(409);
        $payload['device_id'] = $device->id; $payload['delivery_id'] = str_repeat('b', 64);
        $this->postJson('/api/device/bridge/results', $payload)->assertUnprocessable();
        $this->assertDatabaseCount('device_results', 0);
    }

    public function test_matching_is_tenant_scoped_and_does_not_release_invoice(): void
    {
        $device = $this->device(); $payload = $this->payload($device);
        $other = User::create(['name'=>'Other', 'email'=>'other-bridge@example.test', 'password'=>'test-password', 'role_id'=>2]);
        $person = User::create(['name'=>'Patient', 'email'=>'bridge-patient@example.test', 'password'=>'test-password', 'role_id'=>6]);
        $patient = Patient::create(['user_id'=>$person->id, 'creator_id'=>$device->lab_id_fk, 'code'=>'P-1']);
        Invoice::create(['lab_id_fk'=>$other->id,'patient_id_fk'=>$patient->id,'barcode'=>'TEST-123']);
        $this->withHeader('X-Device-Token',$device->api_token);
        $this->postJson('/api/device/bridge/results',$payload)->assertCreated()->assertJsonPath('invoice_matched',false);
        $own = Invoice::create(['lab_id_fk'=>$device->lab_id_fk,'patient_id_fk'=>$patient->id,'barcode'=>'TEST-456','is_done'=>false]);
        $payload['raw_message'] = str_replace('TEST-123','TEST-456',$payload['raw_message']);
        $payload['specimen_barcode']='TEST-456'; $payload['delivery_id']=hash('sha256',$payload['raw_message']);
        $r=$this->postJson('/api/device/bridge/results',$payload)->assertCreated()->assertJsonPath('invoice_matched',true);
        $this->assertFalse((bool)$own->fresh()->is_done);
        $owner=User::find($device->lab_id_fk);$owner->givePermissionTo('medical reports update');$this->actingAs($owner);
        $this->postJson('/api/device-results/'.$r->json('id').'/apply')->assertUnprocessable();
    }

    private function cbcFixture(): array
    {
        $device = $this->device();
        $person = User::create(['name'=>'Test patient', 'email'=>'cbc@example.test', 'password'=>'test-password', 'role_id'=>6]);
        $patient = Patient::create(['user_id'=>$person->id, 'creator_id'=>$device->lab_id_fk, 'code'=>'CBC-1']);
        $invoice = Invoice::create(['lab_id_fk'=>$device->lab_id_fk, 'patient_id_fk'=>$patient->id,
            'barcode'=>'TEST-SAMPLE', 'is_done'=>false]);
        $test = LabTest::create(['lab_id_fk'=>$device->lab_id_fk, 'name'=>'CBC', 'shortcut'=>'CBC',
            'interface_code'=>'12345678', 'price'=>0]);
        $rel = InvoiceTestRel::create(['invoice_id_fk'=>$invoice->id, 'test_id_fk'=>$test->id, 'is_done'=>false]);
        $payload = json_decode(file_get_contents(base_path('../bridge/tests/capture_payload.json')), true);
        $payload['device_id'] = $device->id;
        $invoice->update(['barcode'=>$payload['specimen_barcode']]);
        $this->withHeader('X-Device-Token', $device->api_token);
        return [$device, $invoice, $test, $rel, $payload];
    }

    public function test_staff_can_replace_cbc_from_a_selected_delivery_without_changing_raw_results(): void
    {
        [$device, $invoice, $test, $rel, $payload] = $this->cbcFixture();
        $first = $this->postJson('/api/device/bridge/results', $payload)->assertCreated();
        $source = DeviceResult::findOrFail($first->json('id'));
        $original = $source->parsed_results;
        $oldRows = $rel->fresh()->sub_tests;
        $next = $source->replicate(['delivery_id', 'delivery_hash']);
        $next->delivery_id = hash('sha256', 'replacement-delivery');
        $next->delivery_hash = hash('sha256', 'replacement-content');
        $next->status = 'matched';
        $values = $original;
        foreach ($values as &$value) if ($value['test_code'] === 'WBC') $value['value'] = '12.34';
        unset($value);
        $next->parsed_results = $values;
        $next->save();
        $owner = User::findOrFail($device->lab_id_fk);
        $owner->givePermissionTo('medical reports update');
        $this->actingAs($owner);
        $this->postJson('/api/device-results/'.$next->id.'/apply')->assertUnprocessable();
        $this->assertSame($oldRows, $rel->fresh()->sub_tests);
        $this->postJson('/api/device-results/'.$next->id.'/apply', ['replace_existing' => true])->assertOk();
        $this->assertSame('12.34', collect($rel->fresh()->sub_tests)->firstWhere('name', 'WBC')['value']);
        $this->assertSame($next->id, $rel->fresh()->content['device_result_id']);
        $this->assertFalse((bool) $rel->fresh()->is_done);
        $this->assertSame($original, $source->fresh()->parsed_results);
        $this->assertSame($oldRows, $next->fresh()->instrument_metadata['cbc_replacements'][0]['previous_result']['sub_tests']);
        $invoice->update(['is_signed' => true]);
        $this->postJson('/api/device-results/'.$source->id.'/apply', ['replace_existing' => true])->assertUnprocessable();
        $this->assertSame($next->id, $rel->fresh()->content['device_result_id']);
        $invoice->update(['is_signed' => false, 'sent_to_patient' => true]);
        $this->postJson('/api/device-results/'.$source->id.'/apply', ['replace_existing' => true])->assertUnprocessable();
    }

    public function test_manual_cbc_save_rebuilds_html_and_preserves_instrument_message(): void
    {
        [$device, $invoice, $test, $rel, $payload] = $this->cbcFixture();
        $received = $this->postJson('/api/device/bridge/results', $payload)->assertCreated();
        $source = DeviceResult::findOrFail($received->json('id'));
        $original = $source->parsed_results;
        $rel->refresh();
        $rows = $rel->sub_tests;
        foreach ($rows as &$row) if ($row['name'] === 'WBC') $row['value'] = '12.34';
        unset($row);
        $owner = User::findOrFail($device->lab_id_fk);
        $owner->givePermissionTo('medical reports update');
        $this->actingAs($owner);
        $this->postJson('/api/invoices/update-result', [
            'id' => $invoice->id, 'tests' => [[
                'test_id_fk' => $test->id, 'price' => 0, 'is_special_test' => true,
                'is_done' => false, 'sub_tests' => $rows, 'content' => $rel->content,
            ]],
        ])->assertOk();
        $this->assertStringContainsString('12.34', $rel->fresh()->content['html']);
        $this->assertSame($rows, $rel->fresh()->sub_tests);
        $this->assertSame($original, $source->fresh()->parsed_results);
        $this->assertFalse((bool) $invoice->fresh()->is_done);
    }

    public function test_cbc_previous_result_visibility_round_trips_in_each_container_without_changing_results(): void
    {
        [$device, $invoice, $test, $rel, $payload] = $this->cbcFixture();
        $received = $this->postJson('/api/device/bridge/results', $payload)->assertCreated();
        $source = DeviceResult::findOrFail($received->json('id'));
        $original = $source->parsed_results;
        $rel->refresh();
        $cbc = ['id'=>$test->id,'test_id_fk'=>$test->id,'name'=>'CBC','price'=>0,'is_special_test'=>true,
            'is_done'=>false,'sub_tests'=>$rel->sub_tests,'content'=>$rel->content];
        $group = TestGroup::create(['lab_id_fk'=>$device->lab_id_fk,'group_name'=>'History group']);
        $group->tests()->attach($test->id);
        $package = Package::create(['lab_id_fk'=>$device->lab_id_fk,'name'=>'History package','price'=>0]);
        $package->tests()->attach($test->id);
        $owner = User::findOrFail($device->lab_id_fk);
        $owner->givePermissionTo('medical reports update');
        $this->actingAs($owner);
        foreach (['tests'=>null,'test_groups'=>$group->id,'packages'=>$package->id] as $field=>$containerId) {
            foreach ([true, false] as $visible) {
                $item = array_merge($cbc, ['last_result'=>$visible]);
                $key = $field === 'test_groups' ? 'test_group_id_fk' : 'package_id_fk';
                $data = $field === 'tests' ? [$item] : [[$key=>$containerId,'price'=>0,'tests'=>[$item]]];
                $this->postJson('/api/invoices/update-result', ['id'=>$invoice->id,$field=>$data])->assertOk();
                $response = $this->getJson('/api/invoices/'.$invoice->id)->assertOk();
                $path = $field === 'tests' ? 'tests.0' : $field.'.0.tests.0';
                $this->assertSame($visible, (bool) $response->json($path.'.last_result'));
                $this->assertSame($cbc['sub_tests'], $response->json($path.'.sub_tests'));
                $this->assertStringNotContainsString('Last Result', $response->json($path.'.content.html'));
                $this->assertFalse((bool) $invoice->fresh()->is_done);
            }
        }
        $this->assertSame($original, $source->fresh()->parsed_results);
    }

    public function test_cbc_edit_preparation_supports_containers_and_escapes_values(): void
    {
        $cbc = ['content' => ['bridge_cbc' => true, 'device_result_id' => 123, 'html' => 'old'],
            'sub_tests' => [['name' => 'WBC', 'value' => '<script>alert(1)</script>', 'unit' => '', 'reference_range' => '']]];
        $service = app(\App\Services\BridgeCbcService::class);
        foreach ([[$cbc], [['tests' => [$cbc]]]] as $input) {
            $output = $service->prepareEditedTests($input);
            $saved = $output[0]['tests'][0] ?? $output[0];
            $this->assertStringContainsString('&lt;script&gt;', $saved['content']['html']);
            $this->assertStringNotContainsString('<script>', $saved['content']['html']);
            $this->assertSame(123, $saved['content']['device_result_id']);
        }
        $normal = [['content' => ['html' => 'ordinary template'], 'sub_tests' => []]];
        $this->assertSame($normal, $service->prepareEditedTests($normal));
    }

    public function test_cbc_barcode_import_preserves_all_clinical_rows_and_does_not_release_report(): void
    {
        [$device, $invoice, $test, $rel, $payload] = $this->cbcFixture();
        $first = $this->postJson('/api/device/bridge/results', $payload)->assertCreated()->assertJsonPath('status', 'applied');
        $rel->refresh();
        $this->assertCount(21, $rel->sub_tests);
        $this->assertSame(['name','type','value','unit','reference_range'], array_keys($rel->sub_tests[0]));
        $this->assertSame('11.57', $rel->sub_tests[2]['value']);
        $this->assertSame('g/dL', $rel->sub_tests[2]['unit']);
        $this->assertSame('12 to 16.5', $rel->sub_tests[2]['reference_range']);
        $this->assertSame(4, substr_count($rel->content['html'], '<th '));
        $this->assertStringNotContainsString('@PCT', $rel->content['html']);
        $this->assertContains('Lyse Expired', $rel->content['review_messages']);
        $this->assertFalse($rel->is_done);
        $this->assertFalse($invoice->fresh()->is_done);
        $this->assertFalse((bool) $invoice->fresh()->sent_to_patient);
        $saved = DeviceResult::find($first->json('id'));
        $this->assertCount(27, $saved->parsed_results);
        $this->assertCount(8, $saved->instrument_metadata['comments']);
        $this->postJson('/api/device/bridge/results', $payload)->assertOk()->assertJsonPath('duplicate', true);
        $this->assertDatabaseCount('device_results', 1);
        $this->assertSame($rel->sub_tests, $rel->fresh()->sub_tests);
    }

    public function test_cbc_requires_exact_barcode_and_interface_code_and_does_not_overwrite(): void
    {
        [$device, $invoice, $test, $rel, $payload] = $this->cbcFixture();
        $test->update(['interface_code'=>'OTHER']);
        $response = $this->postJson('/api/device/bridge/results', $payload)->assertCreated()->assertJsonPath('status','matched');
        $this->assertNull($rel->fresh()->sub_tests);
        $owner = User::find($device->lab_id_fk);
        $owner->givePermissionTo('medical reports update');
        $this->actingAs($owner);
        $test->update(['interface_code'=>'12345678']);
        $rel->update(['result'=>'previous result']);
        $this->postJson('/api/device-results/'.$response->json('id').'/apply')->assertUnprocessable();
        $this->assertSame('previous result', $rel->fresh()->result);
        $rel->update(['result'=>null]);
        $invoice->update(['is_signed'=>true]);
        $this->postJson('/api/device-results/'.$response->json('id').'/apply')->assertUnprocessable();
        $invoice->update(['is_signed'=>false, 'barcode'=>'another-barcode']);
        $this->postJson('/api/device-results/'.$response->json('id').'/apply')->assertUnprocessable();
        $this->assertNull($rel->fresh()->sub_tests);
        $invoice->update(['barcode'=>$payload['specimen_barcode']]);
        $this->postJson('/api/device-results/'.$response->json('id').'/apply')->assertOk()->assertJsonPath('applied_count',21);
        $this->postJson('/api/device-results/'.$response->json('id').'/apply')->assertOk()->assertJsonPath('duplicate',true);
    }

    public function test_empty_cbc_reopens_completed_unsigned_invoice_and_preserves_package_siblings(): void
    {
        [$device, $invoice, $test, $rel, $payload] = $this->cbcFixture();
        $package = Package::create(['lab_id_fk'=>$device->lab_id_fk,'name'=>'Surgery','price'=>0]);
        $package->tests()->attach($test->id);
        $rel->update(['test_id_fk'=>null,'package_id_fk'=>$package->id,'is_done'=>true,
            'package_tests'=>[['id'=>$test->id,'name'=>'CBC','result'=>null,'is_done'=>true],
                ['name'=>'Blood Group','result'=>'A+','is_done'=>true]]]);
        $invoice->update(['is_done'=>true,'result_date'=>'2026-10-05','result_doc'=>'old.pdf']);
        $response = $this->postJson('/api/device/bridge/results',$payload)->assertCreated()->assertJsonPath('status','applied');
        $stored = $rel->fresh();
        $this->assertFalse((bool)$stored->is_done);
        $this->assertFalse($stored->package_tests[0]['is_done']);
        $this->assertCount(21,$stored->package_tests[0]['sub_tests']);
        $this->assertSame(['name'=>'Blood Group','result'=>'A+','is_done'=>true],$stored->package_tests[1]);
        $this->assertFalse($invoice->fresh()->is_done);
        $this->assertNull($invoice->fresh()->result_doc);
        $this->assertNull($invoice->fresh()->result_date);
        $metadata = DeviceResult::find($response->json('id'))->instrument_metadata;
        $this->assertTrue($metadata['cbc_previous_invoice_state']['invoice_is_done']);
        $this->assertSame('old.pdf',$metadata['cbc_previous_invoice_state']['result_doc']);
    }

    public function test_completed_invoice_is_not_reopened_for_existing_results_or_released_reports(): void
    {
        [$device, $invoice, $test, $rel, $payload] = $this->cbcFixture();
        $invoice->update(['is_done'=>true,'result_doc'=>'keep.pdf']);
        $rel->update(['is_done'=>true,'result'=>'existing']);
        $response = $this->postJson('/api/device/bridge/results',$payload)->assertCreated()->assertJsonPath('status','matched');
        $this->assertTrue($invoice->fresh()->is_done);
        $this->assertSame('keep.pdf',$invoice->fresh()->result_doc);
        $owner = User::find($device->lab_id_fk);
        $owner->givePermissionTo('medical reports update');
        $this->actingAs($owner);
        $rel->update(['result'=>null]);
        foreach (['is_signed','sent_to_patient'] as $flag) {
            $invoice->update([$flag=>true]);
            $this->postJson('/api/device-results/'.$response->json('id').'/apply')->assertUnprocessable();
            $this->assertTrue($invoice->fresh()->is_done);
            $this->assertNull($rel->fresh()->sub_tests);
            $invoice->update([$flag=>false]);
        }
        $this->postJson('/api/device-results/'.$response->json('id').'/apply')->assertOk();
        $this->assertFalse($invoice->fresh()->is_done);
        $this->assertFalse((bool)$rel->fresh()->is_done);
    }

    public function test_cbc_ambiguous_invoice_or_panel_is_held(): void
    {
        [$device, $invoice, $test, $rel, $payload] = $this->cbcFixture();
        $second = Invoice::create(['lab_id_fk'=>$device->lab_id_fk,'patient_id_fk'=>$invoice->patient_id_fk,'barcode'=>$invoice->barcode]);
        $response = $this->postJson('/api/device/bridge/results', $payload)->assertCreated()->assertJsonPath('invoice_matched',false);
        $source = DeviceResult::find($response->json('id'));
        $this->assertNull($rel->fresh()->sub_tests);
        $second->delete();
        $duplicatePanel = LabTest::create(['lab_id_fk'=>$device->lab_id_fk,'name'=>'CBC duplicate mapping',
            'interface_code'=>'12345678','price'=>0]);
        InvoiceTestRel::create(['invoice_id_fk'=>$invoice->id,'test_id_fk'=>$duplicatePanel->id]);
        $outcome = app(\App\Services\BridgeCbcService::class)->apply($source);
        $this->assertFalse($outcome['applied']);
        $this->assertNull($rel->fresh()->sub_tests);
    }

    public function test_cbc_inside_group_and_package_keeps_other_results(): void
    {
        [$device, $invoice, $test, $rel, $payload] = $this->cbcFixture();
        $group = TestGroup::create(['lab_id_fk'=>$device->lab_id_fk,'group_name'=>'Haematology']);
        $group->tests()->attach($test->id);
        $other = LabTest::create(['lab_id_fk'=>$device->lab_id_fk,'name'=>'Other','price'=>0]);
        $items = [
            ['id'=>$test->id,'name'=>'CBC','result'=>null],
            ['id'=>$other->id,'name'=>'Other','result'=>'unchanged'],
        ];
        $rel->update(['test_id_fk'=>null,'test_group_id_fk'=>$group->id,'test_group_tests'=>$items]);
        $response = $this->postJson('/api/device/bridge/results',$payload)->assertCreated()->assertJsonPath('status','applied');
        $stored = $rel->fresh()->test_group_tests;
        $this->assertCount(21,$stored[0]['sub_tests']);
        $this->assertSame('unchanged',$stored[1]['result']);
        $this->assertFalse($stored[0]['is_done']);
        // Apply a different saved transmission to a package containing the CBC test.
        $package = Package::create(['lab_id_fk'=>$device->lab_id_fk,'name'=>'Package','price'=>0]);
        $package->tests()->attach($test->id);
        $rel->update(['test_group_id_fk'=>null,'test_group_tests'=>null,'package_id_fk'=>$package->id,'package_tests'=>$items]);
        $payload['raw_message'] .= "\r";
        $payload['delivery_id'] = hash('sha256',$payload['raw_message']);
        $this->postJson('/api/device/bridge/results',$payload)->assertCreated()->assertJsonPath('status','applied');
        $stored = $rel->fresh()->package_tests;
        $this->assertCount(21,$stored[0]['sub_tests']);
        $this->assertSame('unchanged',$stored[1]['result']);
    }

    public function test_cbc_in_package_group_is_found_when_direct_tests_are_already_saved(): void
    {
        [$device, $invoice, $test, $rel, $payload] = $this->cbcFixture();
        $group = TestGroup::create(['lab_id_fk'=>$device->lab_id_fk,'group_name'=>'Haematology']);
        $group->tests()->attach($test->id);
        $package = Package::create(['lab_id_fk'=>$device->lab_id_fk,'name'=>'Checkup','price'=>0]);
        $package->testGroups()->attach($group->id);
        $other = LabTest::create(['lab_id_fk'=>$device->lab_id_fk,'name'=>'Other','price'=>0]);
        $package->tests()->attach($other->id);
        $rel->update(['test_id_fk'=>null,'package_id_fk'=>$package->id,
            'package_tests'=>json_encode([['id'=>$other->id,'name'=>'Other','result'=>'unchanged']])]);
        $this->postJson('/api/device/bridge/results',$payload)->assertCreated()->assertJsonPath('status','applied');
        $stored = $rel->fresh()->package_tests;
        $this->assertCount(2,$stored);
        $this->assertSame('unchanged',$stored[0]['result']);
        $this->assertSame($test->id,$stored[1]['id']);
        $this->assertCount(21,$stored[1]['sub_tests']);
        $this->assertSame($group->id,$stored[1]['test_group_id_fk']);
        $this->assertFalse($stored[1]['is_done']);
        // A fresh delivery must find the existing snapshot, not append another CBC.
        $payload['raw_message'] .= "\r";
        $payload['delivery_id'] = hash('sha256',$payload['raw_message']);
        $this->postJson('/api/device/bridge/results',$payload)->assertCreated()->assertJsonPath('status','matched');
        $this->assertCount(2,$rel->fresh()->package_tests);
    }

    public function test_cbc_unknown_or_repeated_codes_are_held_and_html_is_escaped(): void
    {
        [$device, $invoice, $test, $rel, $payload] = $this->cbcFixture();
        $payload['parsed_results'][] = $payload['parsed_results'][0];
        $r = $this->postJson('/api/device/bridge/results',$payload)->assertCreated();
        $this->assertNull($rel->fresh()->sub_tests);
        $source = DeviceResult::find($r->json('id'));
        array_pop($payload['parsed_results']);
        $payload['parsed_results'][0]['value'] = '<img src=x onerror=alert(1)>';
        $source->update(['parsed_results'=>$payload['parsed_results']]);
        $outcome = app(\App\Services\BridgeCbcService::class)->apply($source);
        $this->assertTrue($outcome['applied']);
        $this->assertStringNotContainsString('<img', $rel->fresh()->content['html']);
        $this->assertStringContainsString('&lt;img', $rel->fresh()->content['html']);
    }
    public function test_np21_full_panel_and_transport_time_retransmission(): void
    {
        [$device, $invoice, $test, $rel] = $this->cbcFixture();
        $device->update(['connection_config' => ['bridge_adapter' => 'np21h']]);
        $payload = json_decode(file_get_contents(base_path('../bridge/tests/np21_payload.json')), true);
        $payload['device_id'] = $device->id;
        $invoice->update(['barcode' => $payload['specimen_barcode']]);
        $first = $this->postJson('/api/device/bridge/results', $payload)->assertCreated()->assertJsonPath('status', 'applied');
        $rows = $rel->fresh()->sub_tests;
        $this->assertCount(21, $rows);
        $this->assertSame('GRAN%', $rows[2]['name']);
        $this->assertSame('PCT', $rows[18]['name']);
        $this->assertSame('0.326', $rows[18]['value']);
        $this->assertSame('10*9/L', $rows[20]['unit']);
        $html = $rel->fresh()->content['html'];
        $this->assertStringContainsString('Complete Blood Count (CBC)', $html);
        $this->assertStringNotContainsString('Age', $html);
        $this->assertSame(4, substr_count($html, '<th '));
        $this->assertFalse($rel->fresh()->is_done);
        $this->postJson('/api/device/bridge/results', $payload)->assertOk()->assertJsonPath('duplicate', true);
        $payload['raw_message'] = str_replace('20261003183702', '20261003185702', $payload['raw_message']);
        $payload['delivery_id'] = hash('sha256', $payload['raw_message']);
        $payload['instrument_metadata']['orders'][0]['message_time'] = '20261003185702';
        $this->postJson('/api/device/bridge/results', $payload)->assertOk()
            ->assertJsonPath('duplicate', true)->assertJsonPath('id', $first->json('id'))
            ->assertJsonPath('delivery_id', $payload['delivery_id']);
        $this->assertDatabaseCount('device_results', 1);
        $payload['parsed_results'][0]['value'] = '99';
        $this->postJson('/api/device/bridge/results', $payload)->assertStatus(409);
    }

    public function test_np21_missing_parameter_is_held_without_overwriting_invoice(): void
    {
        [$device, $invoice, $test, $rel] = $this->cbcFixture();
        $device->update(['connection_config' => ['bridge_adapter' => 'np21h']]);
        $payload = json_decode(file_get_contents(base_path('../bridge/tests/np21_payload.json')), true);
        $payload['device_id'] = $device->id;
        $invoice->update(['barcode' => $payload['specimen_barcode']]);
        array_pop($payload['parsed_results']);
        $this->postJson('/api/device/bridge/results', $payload)->assertCreated()->assertJsonPath('status', 'matched');
        $this->assertNull($rel->fresh()->sub_tests);
    }


    public function test_device_options_and_management_are_scoped_and_admin_must_select_lab(): void
    {
        $device = $this->device();
        $owner = User::findOrFail($device->lab_id_fk);
        $owner->givePermissionTo(['devices view', 'devices create', 'devices edit']);
        $other = User::create(['name'=>'Capital Lab', 'email'=>'capital@example.test', 'password'=>'test-password', 'role_id'=>2]);
        $otherDevice = LabDevice::create(['name'=>'NP-21H', 'lab_id_fk'=>$other->id, 'api_token'=>str_repeat('b',64),
            'connection_config'=>['bridge_adapter'=>'np21h', 'cbc_interface_code'=>'CAPITAL-CBC', 'automatic_invoice_apply'=>false]]);
        $this->actingAs($owner)->getJson('/api/devices/options')->assertOk()
            ->assertJsonCount(1, 'labs')->assertJsonPath('labs.0.id', $owner->id)->assertJsonPath('can_select_lab', false);
        $this->getJson('/api/devices')->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.bridge_settings.adapter', 'dxh500');
        $this->postJson('/api/devices/create', ['name'=>'Wrong lab', 'lab_id_fk'=>$other->id])->assertForbidden();
        $this->putJson('/api/devices/update', ['id'=>$otherDevice->id, 'name'=>'Tampered'])->assertForbidden();
        $this->postJson('/api/devices/regenerate-token', ['id'=>$otherDevice->id])->assertForbidden();
        $this->putJson('/api/devices/update', ['id'=>$device->id, 'name'=>'DxH', 'lab_id_fk'=>$other->id])->assertUnprocessable();
        $created = $this->postJson('/api/devices/create', ['name'=>'Local NP', 'connection_type'=>'tcp',
            'connection_config'=>['bridge_adapter'=>'np21h','cbc_interface_code'=>'LOCAL-CBC','automatic_invoice_apply'=>false,'port'=>5600]])
            ->assertCreated()->assertJsonPath('device.lab_id_fk', $owner->id);
        $this->putJson('/api/devices/update', ['id'=>$created->json('device.id'), 'name'=>'Local NP updated',
            'connection_config'=>['ip'=>'192.168.1.80']])->assertOk()
            ->assertJsonPath('connection_config.bridge_adapter', 'np21h')
            ->assertJsonPath('connection_config.cbc_interface_code', 'LOCAL-CBC')
            ->assertJsonPath('connection_config.automatic_invoice_apply', false);
        $this->putJson('/api/devices/update', ['id'=>$device->id,'name'=>'Invalid',
            'connection_config'=>['bridge_adapter'=>'unknown']])->assertUnprocessable();
        $admin = User::create(['name'=>'Admin', 'email'=>'devices-admin@example.test', 'password'=>'test-password', 'role_id'=>1]);
        $admin->givePermissionTo(['devices view', 'devices create', 'devices edit']);
        $this->actingAs($admin)->getJson('/api/devices/options')->assertOk()
            ->assertJsonCount(2, 'labs')->assertJsonPath('can_select_lab', true);
        $this->postJson('/api/devices/create', ['name'=>'Missing owner'])->assertUnprocessable();
        $this->postJson('/api/devices/create', ['name'=>'Not a lab','lab_id_fk'=>$admin->id])->assertUnprocessable();
        $this->postJson('/api/devices/create', ['name'=>'Capital NP','lab_id_fk'=>$other->id,
            'connection_config'=>['bridge_adapter'=>'np21h']])->assertCreated()->assertJsonPath('device.lab_id_fk',$other->id);
        $this->putJson('/api/devices/update', ['id'=>$device->id, 'name'=>'Move', 'lab_id_fk'=>$other->id])->assertUnprocessable();
        $this->assertSame('dxh500', $device->fresh()->bridgeSettings()['adapter']);
        $this->assertSame('np21h', $otherDevice->fresh()->bridgeSettings()['adapter']);
        $this->assertSame(str_repeat('b',64), $otherDevice->fresh()->api_token);
    }

    public function test_inbox_only_and_custom_cbc_mapping_can_be_applied_manually(): void
    {
        [$device, $invoice, $test, $rel, $payload] = $this->cbcFixture();
        $device->update(['connection_config'=>['cbc_interface_code'=>'FURAT-CBC','automatic_invoice_apply'=>false]]);
        $test->update(['interface_code'=>'FURAT-CBC']);
        $this->postJson('/api/device/bridge/heartbeat')->assertOk()
            ->assertJsonPath('adapters', ['dxh500'])->assertJsonPath('lab_id', $device->lab_id_fk)
            ->assertJsonPath('cbc_interface_code', 'FURAT-CBC')->assertJsonPath('automatic_invoice_apply', false);
        $response = $this->postJson('/api/device/bridge/results', $payload)->assertCreated()->assertJsonPath('status','matched');
        $this->assertNull($rel->fresh()->sub_tests);
        $owner = User::findOrFail($device->lab_id_fk); $owner->givePermissionTo('medical reports update');
        $this->actingAs($owner)->postJson('/api/device-results/'.$response->json('id').'/apply')->assertOk()->assertJsonPath('applied_count',21);
        $this->assertSame('FURAT-CBC', DeviceResult::find($response->json('id'))->instrument_metadata['cbc_interface_code']);
        $this->assertFalse($rel->fresh()->is_done);
    }

    public function test_same_barcode_in_two_labs_uses_each_device_model_and_invoice(): void
    {
        [$furatDevice, $furatInvoice, $furatTest, $furatRel, $dxh] = $this->cbcFixture();
        $capital = User::create(['name'=>'Capital', 'email'=>'capital-sample@example.test', 'password'=>'test-password', 'role_id'=>2]);
        $capitalDevice = LabDevice::create(['lab_id_fk'=>$capital->id, 'name'=>'NP-21H', 'api_token'=>str_repeat('b',64),
            'connection_config'=>['bridge_adapter'=>'np21h', 'cbc_interface_code'=>'CAPITAL-CBC']]);
        $capitalTest = LabTest::create(['lab_id_fk'=>$capital->id,'name'=>'CBC','interface_code'=>'CAPITAL-CBC','price'=>0]);
        $capitalInvoice = Invoice::create(['lab_id_fk'=>$capital->id,'patient_id_fk'=>$furatInvoice->patient_id_fk,
            'barcode'=>$furatInvoice->barcode,'is_done'=>false]);
        $capitalRel = InvoiceTestRel::create(['invoice_id_fk'=>$capitalInvoice->id,'test_id_fk'=>$capitalTest->id,'is_done'=>false]);
        $np = json_decode(file_get_contents(base_path('../bridge/tests/np21_payload.json')), true);
        $np['raw_message'] = str_replace('TEST-123', $furatInvoice->barcode, $np['raw_message']);
        $np['specimen_barcode'] = $furatInvoice->barcode;
        $np['delivery_id'] = hash('sha256', $np['raw_message']);
        $np['device_id'] = $furatDevice->id;
        // Even a valid device token must not import an unconfigured analyzer model.
        $this->postJson('/api/device/bridge/results', $np)->assertStatus(409);
        $this->assertDatabaseCount('device_results', 0);
        $this->postJson('/api/device/bridge/results', $dxh)->assertCreated()->assertJsonPath('status','applied');
        $furatRows = $furatRel->fresh()->sub_tests;
        $this->assertNull($capitalRel->fresh()->sub_tests);
        $np['device_id'] = $capitalDevice->id;
        $this->withHeader('X-Device-Token',$capitalDevice->api_token)->postJson('/api/device/bridge/heartbeat')
            ->assertOk()->assertJsonPath('adapters',['np21h'])->assertJsonPath('lab_id',$capital->id);
        $response = $this->postJson('/api/device/bridge/results', $np)->assertCreated()->assertJsonPath('status','applied');
        $this->assertSame($capitalInvoice->id, DeviceResult::find($response->json('id'))->invoice_id_fk);
        $this->assertSame('GRAN%', $capitalRel->fresh()->sub_tests[2]['name']);
        $this->assertSame('HGB', $furatRows[2]['name']);
        $this->assertSame($furatRows, $furatRel->fresh()->sub_tests);
        $this->postJson('/api/device/bridge/results', $np)->assertOk()->assertJsonPath('duplicate', true);
        $this->assertDatabaseCount('device_results', 2);
        $dxh['device_id'] = $capitalDevice->id;
        $this->postJson('/api/device/bridge/results', $dxh)->assertStatus(409);
        $this->assertFalse($capitalInvoice->fresh()->is_done);
    }

}
