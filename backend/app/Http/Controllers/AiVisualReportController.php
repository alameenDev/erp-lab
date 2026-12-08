<?php
namespace App\Http\Controllers;
use App\Models\{Invoice, User, LabSetting, AiVisualReport};
use App\Services\{InventoryService, PatientAiContext};
use App\Services\VisualReport\ReportNarrative;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AiVisualReportController extends Controller {
    private function invoice(int $id): Invoice {
        $user = auth()->user();
        abort_unless($user->hasAnyPermission(['invoices print','medical reports results view','medical reports update']),403);
        $query = Invoice::query();
        if ((int)$user->role_id !== 1) $query->whereIn('lab_id_fk',$this->getTenantUserIds());
        return $query->findOrFail($id);
    }
    private function snapshot(Invoice $invoice): array {
        $owner = User::findOrFail($invoice->lab_id_fk);
        $labId = app(InventoryService::class)->labId($owner);
        $settings = LabSetting::where('lab_id_fk',$labId)->firstOrFail();
        $document = app(InvoiceController::class)->patientResultData($invoice);
        $context = app(PatientAiContext::class)->fromReport($document);
        $comments = !in_array($settings->print_table_config['show_comments'] ?? true,[false,0,'0','false'],true);
        foreach ($context['report']['analyses'] as $i=>&$item) {
            $item['key'] = 'analysis-'.$i;
            if (!$comments) {
                $item['comment'] = null;
                foreach ($item['fields'] as &$part) $part['comment'] = null;
                unset($part);
            }
        }
        unset($item);
        // Only presentation fields; the API secret never leaves the server.
        $presentation = $settings->only(['lab_display_name','logo','primary_color','report_background','print_margins','print_black_white',
            'report_form_default','report_template','patient_header_config','print_table_config','show_last_result','previous_results_count','show_categories','show_test_names','show_status','secondary_color','font_family','tagline']);
        // Ignore output bookkeeping; include original custom HTML, history, comments and settings so any clinical/presentation change invalidates approval.
        unset($document['updated_at']);
        $fingerprint = $document;
        unset($fingerprint['public_with_background']);
        $hash = hash('sha256',json_encode([$fingerprint,$presentation,$context], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        return compact('labId','settings','document','context','presentation','hash');
    }
    private function response(array $data) { return response()->json($data)->header('Cache-Control','private, no-store'); }
    private function metadata(AiVisualReport $report): array {
        return ['id'=>$report->id,'content'=>$report->content,'language'=>$report->language,'audience'=>$report->audience,
            'reviewed_at'=>$report->reviewed_at?->toIso8601String(),'created_at'=>$report->created_at->toIso8601String()];
    }
    public function show(int $id) {
        $s = $this->snapshot($this->invoice($id));
        return $this->response(['source_hash'=>$s['hash'],'document'=>$s['document'],'context'=>$s['context'],'settings'=>$s['presentation'],
            'ai_enabled'=>!empty($s['settings']->ai_config['enabled']) && !empty($s['settings']->ai_config['api_key']),
            'reports'=>AiVisualReport::where('invoice_id',$id)->where('source_hash',$s['hash'])->latest()->limit(8)->get()->map(fn($r)=>$this->metadata($r))]);
    }
    public function generate(Request $r, int $id, ReportNarrative $service) {
        $v = $r->validate(['source_hash'=>'required|string|size:64','language'=>'required|in:ar,en','audience'=>'required|in:patient,clinician','regenerate'=>'sometimes|boolean']);
        $s = $this->snapshot($this->invoice($id));
        abort_unless(hash_equals($s['hash'],$v['source_hash']),409,'تغيّرت النتائج أو إعدادات التقرير. أعد فتح المعاينة.');
        abort_unless(count($s['context']['report']['analyses']) > 0,422,'لا توجد نتائج مكتملة لشرحها. احفظ النتائج وأكمل التحاليل أولاً.');
        if (!$r->boolean('regenerate')) {
            $existing = AiVisualReport::where('invoice_id',$id)->where('source_hash',$s['hash'])->where('language',$v['language'])->where('audience',$v['audience'])->latest()->first();
            if ($existing) return $this->response($this->metadata($existing));
        }
        $content = $service->generate($s['settings'],$s['context'],$v['language'],$v['audience']);
        $fresh = $this->snapshot($this->invoice($id));
        abort_unless(hash_equals($s['hash'],$fresh['hash']),409,'تغيّرت النتائج أثناء التوليد. أعد فتح التقرير.');
        $report = AiVisualReport::create(['id'=>(string)Str::uuid(),'invoice_id'=>$id,'lab_id'=>$s['labId'],'source_hash'=>$s['hash'],
            'language'=>$v['language'],'audience'=>$v['audience'],'content'=>$content,'created_by'=>auth()->id()]);
        ActivityLogController::registerActivity('توليد مسودة تقرير بصري للفاتورة '.$id);
        return $this->response($this->metadata($report));
    }
    public function review(Request $r, int $id, string $reportId) {
        $r->validate(['reviewed'=>'required|accepted']);
        [$report] = $this->current($id,$reportId);
        $report->update(['reviewed_by'=>auth()->id(),'reviewed_at'=>now()]);
        ActivityLogController::registerActivity('مراجعة التقرير البصري '.$reportId.' للفاتورة '.$id);
        return $this->response($this->metadata($report));
    }
    private function current(int $id, string $reportId): array {
        $s = $this->snapshot($this->invoice($id));
        $report = AiVisualReport::where('invoice_id',$id)->where('lab_id',$s['labId'])->findOrFail($reportId);
        abort_unless(hash_equals($report->source_hash,$s['hash']),409,'هذا الشرح قديم بعد تعديل النتائج أو الإعدادات. أعد توليده ومراجعته.');
        return [$report,$s];
    }
    public function verify(int $id,string $reportId) {
        [$report,$s] = $this->current($id,$reportId);
        abort_unless($report->reviewed_at,422,'راجع الشرح قبل إخراج التقرير.');
        return $this->response(['valid'=>true,'source_hash'=>$s['hash']]);
    }
}
