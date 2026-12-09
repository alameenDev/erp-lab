<?php
namespace Tests\Feature;
use App\Models\{User,Patient,Invoice,InvoiceTestRel,Test as LabTest,LabSetting,AiVisualReport};
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
class AiVisualReportTest extends TestCase {
    use DatabaseMigrations;
    private User $lab;
    private Invoice $invoice;
    private InvoiceTestRel $row;
    private LabSetting $settings;
    protected function setUp(): void {
        parent::setUp(); $this->seed(ReferenceDataSeeder::class);
        $this->lab=User::create(['name'=>'Test Lab','email'=>'lab@example.test','password'=>'secret-password-123','role_id'=>2]);
        $this->lab->givePermissionTo(['invoices print']);
        $u=User::create(['name'=>'PRIVATE-PATIENT','email'=>'private@example.test','phone_number'=>'07701234567','password'=>'secret-password-123','role_id'=>3]);
        $p=Patient::create(['user_id'=>$u->id,'creator_id'=>$this->lab->id,'code'=>'PRIVATE-CODE','age'=>30,'age_unit_id_fk'=>1]);
        $this->invoice=Invoice::create(['lab_id_fk'=>$this->lab->id,'patient_id_fk'=>$p->id,'barcode'=>'PRIVATE-BARCODE','total'=>987654]);
        $this->settings=LabSetting::create(['lab_id_fk'=>$this->lab->id,'ai_config'=>['enabled'=>true,'base_url'=>'https://ai.example.test/v1','api_key'=>'PRIVATE-API-KEY','model'=>'test-model']]);
        $t=LabTest::create(['name'=>'Glucose','unit'=>'mg/dL','lab_id_fk'=>$this->lab->id]);
        $this->row=InvoiceTestRel::create(['invoice_id_fk'=>$this->invoice->id,'test_id_fk'=>$t->id,'result'=>'0','is_done'=>true,'comment'=>'Recorded comment']);
        $this->actingAs($this->lab);
        Http::preventStrayRequests();
        $this->fake();
    }
    private function url(): string { return '/api/invoices/'.$this->invoice->id.'/ai-visual-report'; }
    private function fake(?string $raw=null,string $finish='stop'): void {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        Http::fake(function($r)use($raw,$finish){
            $ctx=json_decode($r['messages'][1]['content'],true)['clinical_context'];
            $sections=array_map(fn($a)=>['key'=>$a['key'],'explanation'=>'شرح تجريبي دون تشخيص.','follow_up'=>'ناقش النتيجة مع الطبيب.'],array_values(array_filter($ctx['report']['analyses'],fn($a)=>$a['readable_result'])));
            return Http::response(['choices'=>[['finish_reason'=>$finish,'message'=>['content'=>$raw??json_encode(['overview'=>'ملخص للمراجعة.','sections'=>$sections,'design'=>'navy'],JSON_UNESCAPED_UNICODE)]]]]);
        });
    }
    private function payload(): array { return ['source_hash'=>$this->getJson($this->url())->assertOk()->json('source_hash'),'language'=>'ar','audience'=>'patient']; }
    public function test_private_snapshot_and_provider_context_preserve_values_without_identifiers_or_unreleased_results(): void {
        $t=LabTest::create(['name'=>'Draft','lab_id_fk'=>$this->lab->id]);
        InvoiceTestRel::create(['invoice_id_fk'=>$this->invoice->id,'test_id_fk'=>$t->id,'result'=>'PRIVATE-DRAFT','is_done'=>false]);
        $before=$this->row->fresh()->getAttributes();
        $s=$this->getJson($this->url())->assertOk()->assertJsonPath('context.report.analyses.0.value','0')->assertJsonPath('context.report.pending',1);
        $this->assertTrue($s->headers->hasCacheControlDirective('no-store'));
        $this->assertStringNotContainsString('PRIVATE-API-KEY',$s->getContent());
        $this->postJson($this->url(),$this->payload())->assertOk();
        Http::assertSent(function($r){
            $this->assertFalse($r['store']);
            foreach(['PRIVATE-PATIENT','PRIVATE-CODE','PRIVATE-BARCODE','PRIVATE-DRAFT','07701234567','987654','private@example.test','PRIVATE-API-KEY']as$x)$this->assertStringNotContainsString($x,json_encode($r->data()));
            return true;
        });
        $this->assertSame($before,$this->row->fresh()->getAttributes());
        $this->assertFalse((bool)$this->invoice->fresh()->is_printed);
        $this->assertDatabaseHas('activity_log',['audit_invoice_id'=>$this->invoice->id,'description'=>'توليد مسودة تقرير بصري']);
    }
    public function test_review_cache_and_changes_are_bound_to_current_report(): void {
        $payload=$this->payload();$r=$this->postJson($this->url(),$payload)->assertOk();$id=$r->json('id');
        $this->postJson($this->url(),$payload)->assertOk()->assertJsonPath('id',$id);Http::assertSentCount(1);
        $this->assertStringNotContainsString('ملخص',AiVisualReport::findOrFail($id)->getRawOriginal('content'));
        $this->postJson($this->url().'/'.$id.'/verify')->assertUnprocessable();
        $this->postJson($this->url().'/'.$id.'/review',['reviewed'=>true])->assertOk();
        $this->assertDatabaseHas('activity_log',['audit_invoice_id'=>$this->invoice->id,'description'=>'مراجعة التقرير البصري']);
        $this->postJson($this->url().'/'.$id.'/verify')->assertOk();
        $this->row->update(['result'=>'9']);
        $this->postJson($this->url().'/'.$id.'/verify')->assertStatus(409);
        $this->postJson($this->url(),$payload)->assertStatus(409);
        $this->getJson($this->url())->assertOk()->assertJsonCount(0,'reports');
    }
    public function test_hidden_units_ranges_and_comments_stay_out_of_explanations(): void {
        LabTest::findOrFail($this->row->test_id_fk)->update(['show_unit'=>false,'show_reference_range'=>false]);
        $this->row->update(['sub_tests'=>[['name'=>'Field','value'=>'<5','unit'=>'PRIVATE-UNIT','reference_range'=>'PRIVATE-RANGE','comment'=>'PRIVATE-COMMENT']], 'comment'=>'PRIVATE-COMMENT']);
        $this->settings->update(['print_table_config'=>['show_comments'=>false]]);
        $s=$this->getJson($this->url())->assertOk();
        $this->assertNull($s->json('context.report.analyses.0.unit'));
        $this->assertNull($s->json('context.report.analyses.0.comment'));
        $this->postJson($this->url(),$this->payload())->assertOk();
        Http::assertSent(function($r){foreach(['PRIVATE-UNIT','PRIVATE-RANGE','PRIVATE-COMMENT']as$x)$this->assertStringNotContainsString($x,json_encode($r->data()));return true;});
    }
    public function test_missing_permission_foreign_tenant_and_portal_accounts_cannot_generate(): void {
        $this->lab->revokePermissionTo('invoices print');$this->getJson($this->url())->assertForbidden();
        $this->lab->givePermissionTo('invoices print');
        $other=User::create(['name'=>'Other','email'=>'other@example.test','password'=>'secret-password-123','role_id'=>2]);
        $other->givePermissionTo('invoices print');$this->actingAs($other);$this->getJson($this->url())->assertNotFound();
        $other->referral_portal_only=true;$other->save();$this->getJson($this->url())->assertForbidden();Http::assertNothingSent();
    }
    public function test_invalid_or_incomplete_provider_output_is_not_saved(): void {
        $payload=$this->payload();
        $this->fake('{"overview":"Incomplete","sections":[],"design":"teal"}');
        $this->postJson($this->url(),$payload)->assertUnprocessable();
        $this->fake(null,'length');$this->postJson($this->url(),$payload)->assertUnprocessable();
        $this->assertDatabaseCount('ai_visual_reports',0);
    }
    public function test_settings_change_invalidates_review_and_disabled_provider_is_clear(): void {
        $payload=$this->payload();$id=$this->postJson($this->url(),$payload)->assertOk()->json('id');
        $this->postJson($this->url().'/'.$id.'/review',['reviewed'=>true])->assertOk();
        $this->settings->update(['print_table_config'=>['show_comments'=>false]]);
        $this->postJson($this->url().'/'.$id.'/verify')->assertStatus(409);
        $this->settings->update(['ai_config'=>['enabled'=>false]]);
        $this->postJson($this->url(),$this->payload())->assertUnprocessable();
    }
    public function test_result_changed_during_generation_never_creates_a_stale_report(): void {
        $payload=$this->payload();
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        Http::fake(function(){ $this->row->update(['result'=>'10']);return Http::response(['choices'=>[['finish_reason'=>'stop','message'=>['content'=>json_encode(['overview'=>'Summary','sections'=>[['key'=>'analysis-0','explanation'=>'Explanation','follow_up'=>'Follow up']],'design'=>'teal'])]]]]); });
        $this->postJson($this->url(),$payload)->assertStatus(409);$this->assertDatabaseCount('ai_visual_reports',0);
    }
    public function test_provider_rejecting_openai_only_options_is_retried_with_portable_request(): void {
        $payload=$this->payload();
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        Http::fake(function($r){
            if(array_key_exists('store',$r->data()))return Http::response(['error'=>['message'=>'Unrecognized request argument supplied: store']],400);
            $this->assertLessThanOrEqual(8000,$r['max_tokens']);
            return Http::response(['choices'=>[['finish_reason'=>'stop','message'=>['content'=>json_encode(['overview'=>'Summary','sections'=>[['key'=>'analysis-0','explanation'=>'Explanation','follow_up'=>'Follow up']],'design'=>'teal'])]]]]);
        });
        $this->postJson($this->url(),$payload)->assertOk();
        Http::assertSentCount(2);
        $this->assertDatabaseCount('ai_visual_reports',1);
    }
    public function test_provider_failure_reason_is_shown_without_secrets(): void {
        $payload=$this->payload();
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        Http::fake(fn()=>Http::response(['error'=>['message'=>'Incorrect API key provided: sk-PRIVATEKEY123456']],401));
        $r=$this->postJson($this->url(),$payload)->assertUnprocessable();
        $this->assertStringContainsString('401',$r->json('message'));
        $this->assertStringContainsString('Incorrect API key',$r->json('message'));
        $this->assertStringNotContainsString('PRIVATEKEY',$r->getContent());
        Http::assertSentCount(1);
        $this->assertDatabaseCount('ai_visual_reports',0);
    }
    public function test_wrapped_or_reordered_sections_are_accepted_but_missing_ones_are_not(): void {
        $t=LabTest::create(['name'=>'Urea','unit'=>'mg/dL','lab_id_fk'=>$this->lab->id]);
        InvoiceTestRel::create(['invoice_id_fk'=>$this->invoice->id,'test_id_fk'=>$t->id,'result'=>'30','is_done'=>true]);
        $payload=$this->payload();
        $sections=[['key'=>'analysis-1','explanation'=>'Second','follow_up'=>'Ask'],['key'=>'analysis-0','explanation'=>'First','follow_up'=>'Ask'],['key'=>'unknown','explanation'=>'Ignored','follow_up'=>'Ignored']];
        $this->fake("Here is the JSON:\n```json\n".json_encode(['overview'=>'Summary','sections'=>$sections,'design'=>'minimal'])."\n```");
        $r=$this->postJson($this->url(),$payload)->assertOk();
        $this->assertSame(['analysis-0','analysis-1'],array_column($r->json('content.sections'),'key'));
        $this->assertSame('First',$r->json('content.sections.0.explanation'));
        $this->fake(json_encode(['overview'=>'Summary','sections'=>[$sections[0]],'design'=>'teal']));
        $this->postJson($this->url(),$payload+['regenerate'=>true])->assertUnprocessable();
        $this->assertDatabaseCount('ai_visual_reports',1);
    }
}
