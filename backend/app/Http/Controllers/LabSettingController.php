<?php

namespace App\Http\Controllers;

use App\Models\LabSetting;
use App\Models\User;
use App\Traits\SecureFileUpload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class LabSettingController extends Controller
{
    use SecureFileUpload;

    protected function settings() { return LabSetting::query(); }

    /** Lab-only values must not enter the separate referral print-settings table. */
    protected function patientPortalDefaults(): array
    {
        return ['show_patient_portal_invoice_amounts' => true];
    }

    /**
     * Get current lab's settings (creates default if none exists).
     */
    public function show()
    {
        $user = Auth::user();
        $labOwnerId = $this->resolveLabOwnerId($user);

        $setting = $this->settings()->firstOrCreate(
            ['lab_id_fk' => $labOwnerId],
            [
                'primary_color' => '#0d9488',
                'secondary_color' => '#14b8a6',
                'font_family' => 'Tajawal',
                'print_margins' => ['top' => 20, 'bottom' => 20, 'left' => 15, 'right' => 15],
                'report_template' => 'classic',
                'report_form_default' => true,
                'show_categories' => true,
                'show_tests_on_barcode' => true,
                'show_test_names' => true,
                'show_status' => true,
                'show_last_result' => false,
                'previous_results_count' => 1,
                'print_black_white' => false,
                ...$this->patientPortalDefaults(),
            ]
        );

        // Ensure print_margins always has a value
        if (! $setting->print_margins) {
            $setting->print_margins = ['top' => 20, 'bottom' => 20, 'left' => 15, 'right' => 15];
        }

        $setting->loyalty_config = array_replace(\App\Services\LoyaltyService::defaultConfig(), $setting->loyalty_config ?? []);

        // Never echo the AI provider's API key back to the client once
        // saved - only tell the UI whether one is already configured.
        if ($setting->ai_config) {
            $aiConfig = $setting->ai_config;
            $aiConfig['has_api_key'] = ! empty($aiConfig['api_key']);
            unset($aiConfig['api_key']);
            $setting->ai_config = $aiConfig;
        }

        return response()->json($setting);
    }

    /**
     * Update branding settings + logo upload.
     */
    public function update(Request $request)
    {
        $user = Auth::user();
        $labOwnerId = $this->resolveLabOwnerId($user);

        $this->authorizeSettingsMutation($user);

        $validated = $request->validate([
            'whatsapp_invoice_message' => 'nullable|string|max:3000',
            'whatsapp_result_message' => 'nullable|string|max:3000',
            'document_config' => 'nullable|array:invoice,thermal',
            'document_config.invoice' => 'sometimes|array:paper,orientation,margin,font_size,color,accent,show_barcode,show_qr,footer',
            'document_config.thermal' => 'sometimes|array:width,margin,font_size,show_barcode,show_qr,footer',
            'document_config.invoice.paper' => 'sometimes|in:A4,A5',
            'document_config.invoice.orientation' => 'sometimes|in:portrait,landscape',
            'document_config.thermal.width' => 'sometimes|integer|in:58,80',
            'document_config.invoice.margin' => 'sometimes|numeric|min:0|max:30',
            'document_config.invoice.font_size' => 'sometimes|integer|min:8|max:24',
            'document_config.invoice.show_barcode' => 'sometimes|boolean',
            'document_config.invoice.show_qr' => 'sometimes|boolean',
            'document_config.invoice.footer' => 'sometimes|nullable|string|max:500',
            'document_config.thermal.margin' => 'sometimes|numeric|min:0|max:10',
            'document_config.thermal.font_size' => 'sometimes|integer|min:8|max:24',
            'document_config.thermal.show_barcode' => 'sometimes|boolean',
            'document_config.thermal.show_qr' => 'sometimes|boolean',
            'document_config.thermal.footer' => 'sometimes|nullable|string|max:500',
            'document_config.invoice.color' => 'sometimes|regex:/^#[0-9a-fA-F]{6}$/',
            'document_config.invoice.accent' => 'sometimes|regex:/^#[0-9a-fA-F]{6}$/',
            // Loyalty program (magic-link portal)
            'loyalty_config' => 'nullable|array',
            'loyalty_config.enabled' => 'sometimes|boolean',
            'loyalty_config.require_otp' => 'sometimes|boolean',
            'loyalty_config.points_per_currency' => 'sometimes|numeric|min:0',
            'loyalty_config.welcome_bonus' => 'sometimes|integer|min:0',
            'loyalty_config.checkup_bonus' => 'sometimes|integer|min:0',
            'loyalty_config.review_bonus' => 'sometimes|integer|min:0',
            'loyalty_config.referral_bonus' => 'sometimes|integer|min:0',
            'loyalty_config.points_expiry_months' => 'sometimes|integer|min:1|max:60',
            'loyalty_config.tiers' => 'sometimes|array|min:1|max:10',
            'loyalty_config.tiers.*.key' => 'required_with:loyalty_config.tiers|string|max:40|distinct',
            'loyalty_config.tiers.*.label_ar' => 'sometimes|string',
            'loyalty_config.tiers.*.label_en' => 'sometimes|string',
            'loyalty_config.tiers.*.min_yearly_points' => 'required_with:loyalty_config.tiers|integer|min:0',
            'loyalty_config.tiers.*.multiplier' => 'required_with:loyalty_config.tiers|numeric|min:1',
            'loyalty_config.redemption_catalog' => 'sometimes|array',
            'loyalty_config.redemption_catalog.*.key' => 'required_with:loyalty_config.redemption_catalog|string|max:60|distinct',
            'loyalty_config.redemption_catalog.*.label_ar' => 'sometimes|string',
            'loyalty_config.redemption_catalog.*.discount_amount' => 'sometimes|integer|min:0|max:100000000',
            'loyalty_config.redemption_catalog.*.points' => 'required_with:loyalty_config.redemption_catalog|integer|min:1',
            // AI assistant (patient portal) - OpenAI-compatible chat completions endpoint
            'ai_config' => 'nullable|array',
            'ai_config.enabled' => 'sometimes|boolean',
            'ai_config.base_url' => 'nullable|string|max:255|url',
            'ai_config.api_key' => 'nullable|string|max:500',
            'ai_config.model' => 'nullable|string|max:100',
            'ai_config.promo_code_note' => 'nullable|string|max:1000',
            'primary_color' => 'nullable|string|max:20|regex:/^#[0-9a-fA-F]{3,8}$/',
            'secondary_color' => 'nullable|string|max:20|regex:/^#[0-9a-fA-F]{3,8}$/',
            'font_family' => 'nullable|string|in:Tajawal,Cairo,Amiri,Inter',
            'lab_display_name' => 'nullable|string|max:255',
            'tagline' => 'nullable|string|max:255',
            'currency_code' => $this->patientPortalDefaults() ? 'sometimes|required|string|in:IQD,YER,SAR,AED,EGP,JOD,KWD,QAR,BHD,OMR,SYP,TRY,ILS,SDG,LYD,MAD,TND,DZD,USD,EUR' : 'prohibited',
            'dial_code' => $this->patientPortalDefaults() ? 'sometimes|required|string|in:'.implode(',', array_keys(LabSetting::PHONE_LENGTHS)) : 'prohibited',
            'logo' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:5120',
            // Print settings
            'report_template' => 'sometimes|required|in:classic,modern',
            'report_form_default' => 'sometimes|required|boolean',
            'print_margins' => 'nullable|array',
            'print_margins.top' => 'nullable|numeric|min:0|max:100',
            'print_margins.bottom' => 'nullable|numeric|min:0|max:100',
            'print_margins.left' => 'nullable|numeric|min:0|max:100',
            'print_margins.right' => 'nullable|numeric|min:0|max:100',
            'show_categories' => 'nullable|boolean',
            'show_tests_on_barcode' => 'nullable|boolean',
            'show_test_names' => 'nullable|boolean',
            'show_status' => 'nullable|boolean',
            'show_last_result' => 'nullable|boolean',
            'previous_results_count' => 'sometimes|required|integer|min:1|max:10',
            'print_black_white' => 'nullable|boolean',
            'show_patient_portal_invoice_amounts' => $this->patientPortalDefaults() ? 'sometimes|required|boolean' : 'prohibited',
            'barcode_config' => 'nullable|array:label_width,label_height,name_size,info_size,number_size,barcode_height,sample_size,tests_size,version,width_mm,height_mm,dpi,format,quiet_modules,offset_x,offset_y,copies,show_category_dialog,custom_text,elements',
            'barcode_config.label_width' => 'nullable|numeric|min:1|max:10',
            'barcode_config.label_height' => 'nullable|numeric|min:0.5|max:10',
            'barcode_config.name_size' => 'nullable|integer|min:4|max:24',
            'barcode_config.info_size' => 'nullable|integer|min:4|max:24',
            'barcode_config.number_size' => 'nullable|integer|min:4|max:24',
            'barcode_config.barcode_height' => 'nullable|integer|min:20|max:100',
            'barcode_config.sample_size' => 'nullable|integer|min:4|max:24',
            'barcode_config.tests_size' => 'nullable|integer|min:4|max:24',
            'barcode_config.version' => 'sometimes|integer|in:2',
            'barcode_config.width_mm' => 'required_if:barcode_config.version,2|numeric|min:25|max:254',
            'barcode_config.height_mm' => 'required_if:barcode_config.version,2|numeric|min:12.7|max:254',
            'barcode_config.dpi' => 'required_if:barcode_config.version,2|integer|in:203,300,600',
            'barcode_config.format' => 'required_if:barcode_config.version,2|in:CODE128,CODE39',
            'barcode_config.quiet_modules' => 'required_if:barcode_config.version,2|integer|min:10|max:30',
            'barcode_config.offset_x' => 'sometimes|numeric|min:-10|max:10',
            'barcode_config.offset_y' => 'sometimes|numeric|min:-10|max:10',
            'barcode_config.copies' => 'sometimes|integer|min:1|max:20',
            'barcode_config.show_category_dialog' => 'sometimes|boolean',
            'barcode_config.custom_text' => 'nullable|string|max:120',
            'barcode_config.elements' => 'required_if:barcode_config.version,2|array:barcode,number,register_number,patient,age,gender,date,sample,tests,laboratory,groups,custom',
            'barcode_config.elements.*' => 'array:x,y,width,height,font,visible,align,bold,rotation',
            'barcode_config.elements.*.x' => 'required|numeric|min:0|max:254',
            'barcode_config.elements.*.y' => 'required|numeric|min:0|max:254',
            'barcode_config.elements.*.width' => 'required|numeric|min:1|max:254',
            'barcode_config.elements.*.height' => 'required|numeric|min:1|max:254',
            'barcode_config.elements.*.font' => 'required|numeric|min:4|max:32',
            'barcode_config.elements.*.visible' => 'required|boolean',
            'barcode_config.elements.*.align' => 'required|in:left,center,right',
            'barcode_config.elements.*.bold' => 'required|boolean',
            'barcode_config.elements.*.rotation' => 'required|integer|in:0,90,180,270',
            'barcode_config.elements.barcode' => 'required_if:barcode_config.version,2|array',
            'barcode_config.elements.barcode.visible' => 'required_if:barcode_config.version,2|in:1,true',
            'patient_header_config' => 'nullable|array',
            'patient_header_config.name_size' => 'nullable|integer|min:8|max:48',
            'patient_header_config.info_size' => 'nullable|integer|min:8|max:32',
            'patient_header_config.barcode_height' => 'nullable|integer|min:15|max:120',
            'patient_header_config.qr_size' => 'nullable|integer|min:30|max:200',
            'patient_header_config.line_height' => 'nullable|numeric|min:1|max:3',
            'print_table_config' => 'nullable|array',
            'print_table_config.header_font_size' => 'nullable|integer|min:6|max:32',
            'print_table_config.header_font_family' => 'nullable|string|max:64',
            'print_table_config.header_color' => 'nullable|string|max:20|regex:/^#[0-9a-fA-F]{3,8}$/',
            'print_table_config.header_bg_color' => 'nullable|string|max:20|regex:/^#[0-9a-fA-F]{3,8}$/',
            'print_table_config.header_font_weight' => 'nullable|string|in:normal,bold,600,700,800',
            'print_table_config.body_font_size' => 'nullable|integer|min:6|max:32',
            'print_table_config.body_font_family' => 'nullable|string|max:64',
            'print_table_config.body_color' => 'nullable|string|max:20|regex:/^#[0-9a-fA-F]{3,8}$/',
            'print_table_config.body_bg_color' => 'nullable|string|max:20|regex:/^#[0-9a-fA-F]{3,8}$/',
            'print_table_config.border_color' => 'nullable|string|max:20|regex:/^#[0-9a-fA-F]{3,8}$/',
            'print_table_config.cell_padding' => 'nullable|integer|min:0|max:40',
            'print_table_config.section_spacing' => 'nullable|integer|min:0|max:80',
            'print_table_config.cbc_previous_results_layout' => 'sometimes|required|in:inline,separate_page',
            'print_table_config.show_comments' => 'sometimes|required|boolean',
            'print_table_config.custom_column_widths' => 'sometimes|required|boolean',
            'print_table_config.column_widths' => 'sometimes|required|array:test,result,unit,reference,last_result,status',
            'print_table_config.column_widths.*' => 'required|integer|min:5|max:85',
            'report_background' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:10240',
        ]);

        $setting = $this->settings()->firstOrCreate(
            ['lab_id_fk' => $labOwnerId],
            ['primary_color' => '#0d9488', 'secondary_color' => '#14b8a6', 'font_family' => 'Tajawal', ...$this->patientPortalDefaults()]
        );

        // Keep the old file until the new settings row is saved successfully.
        $oldFiles = [];
        $uploadedFiles = [];
        foreach (['logo' => 'logos', 'report_background' => 'backgrounds'] as $field => $directory) {
            if (! $request->hasFile($field)) continue;
            $result = $this->secureUploadImage($request->file($field), $directory);
            if (! $result['success']) {
                foreach ($uploadedFiles as $path) $this->safeDeleteFile($path);
                return response()->json(['message' => $result['error']], 422);
            }
            $oldFiles[] = $setting->getRawOriginal($field);
            $uploadedFiles[] = $result['path'];
            $setting->$field = $result['path'];
        }

        // Update branding fields
        $brandingFields = ['primary_color', 'secondary_color', 'font_family'];
        foreach ($brandingFields as $field) {
            if (isset($validated[$field])) {
                $setting->$field = $validated[$field];
            }
        }

        // Update nullable string fields
        foreach (['lab_display_name', 'tagline', 'currency_code', 'dial_code'] as $field) {
            if (array_key_exists($field, $validated)) {
                $setting->$field = $validated[$field];
            }
        }

        // Update print settings
        if (array_key_exists('report_template', $validated)) {
            $setting->report_template = $validated['report_template'];
        }
        if (isset($validated['print_margins'])) {
            $setting->print_margins = $validated['print_margins'];
        }
        foreach (['report_form_default', 'show_categories', 'show_tests_on_barcode', 'show_test_names', 'show_status', 'show_last_result', 'print_black_white'] as $field) {
            if (array_key_exists($field, $request->all())) {
                $setting->$field = filter_var($request->$field, FILTER_VALIDATE_BOOLEAN);
            }
        }
        if ($this->patientPortalDefaults() && array_key_exists('show_patient_portal_invoice_amounts', $validated)) {
            $setting->show_patient_portal_invoice_amounts = filter_var($validated['show_patient_portal_invoice_amounts'], FILTER_VALIDATE_BOOLEAN);
        }

        if (array_key_exists('previous_results_count', $validated)) {
            $setting->previous_results_count = $validated['previous_results_count'];
        }

        // Update barcode config
        if (isset($validated['barcode_config'])) {
            $setting->barcode_config = $validated['barcode_config'];
        }

        // Update patient-header config (font sizes for the print/PDF/WhatsApp result header)
        if (isset($validated['patient_header_config'])) {
            $setting->patient_header_config = $validated['patient_header_config'];
        }

        // Update print-table config (font/colors/padding for the result tables)
        if (isset($validated['print_table_config'])) {
            if (array_key_exists('show_comments', $validated['print_table_config'])) {
                $validated['print_table_config']['show_comments'] = filter_var($validated['print_table_config']['show_comments'], FILTER_VALIDATE_BOOLEAN);
            }
            $setting->print_table_config = array_replace_recursive(
                $setting->print_table_config ?? [], $validated['print_table_config']
            );
        }

        foreach (['whatsapp_invoice_message', 'whatsapp_result_message'] as $field) {
            if (array_key_exists($field, $validated)) $setting->$field = $validated[$field];
        }
        if (isset($validated['document_config'])) {
            $setting->document_config = array_replace_recursive($setting->document_config ?? [], $validated['document_config']);
        }
        if (isset($validated['loyalty_config'])) {
            // tiers/redemption_catalog are whole-list replacements when sent (not merged item by item)
            $setting->loyalty_config = array_replace($setting->loyalty_config ?? [], $validated['loyalty_config']);
        }
        if (isset($validated['ai_config'])) {
            $existingAiConfig = $setting->ai_config ?? [];
            $newAiConfig = $validated['ai_config'];
            // The client never receives the real key back (see show()), so
            // an empty/omitted value here means "keep the current key",
            // not "clear it". Send an explicit empty string to actually clear it.
            if (! array_key_exists('api_key', $newAiConfig) || $newAiConfig['api_key'] === null) {
                unset($newAiConfig['api_key']);
            }
            $setting->ai_config = array_replace($existingAiConfig, $newAiConfig);
        }
        try {
            $setting->save();
        } catch (\Throwable $e) {
            foreach ($uploadedFiles as $path) $this->safeDeleteFile($path);
            throw $e;
        }
        foreach ($oldFiles as $path) if ($path) $this->safeDeleteFile($path);

        Log::info('Lab settings updated', ['lab_id' => $labOwnerId, 'user_id' => $user->id]);

        if ($setting->ai_config) {
            $maskedAiConfig = $setting->ai_config;
            $maskedAiConfig['has_api_key'] = ! empty($maskedAiConfig['api_key']);
            unset($maskedAiConfig['api_key']);
            $setting->ai_config = $maskedAiConfig;
        }

        return response()->json([
            'message' => 'Settings updated successfully',
            'setting' => $setting,
        ]);
    }

    /**
     * Public endpoint — for print templates and public result pages.
     */
    public function showPublic($labId)
    {
        $setting = $this->settings()->where('lab_id_fk', $labId)->first();

        if (! $setting) {
            return response()->json([
                'primary_color' => '#0d9488',
                'secondary_color' => '#14b8a6',
                'font_family' => 'Tajawal',
                'logo' => null,
                'lab_display_name' => null,
                'tagline' => null,
                'currency_code' => 'IQD',
                'dial_code' => '964',
                'print_margins' => ['top' => 20, 'bottom' => 20, 'left' => 15, 'right' => 15],
                'report_template' => 'classic',
                'report_form_default' => true,
                'show_categories' => true,
                'show_tests_on_barcode' => true,
                'show_test_names' => true,
                'show_status' => true,
                'show_last_result' => false,
                'previous_results_count' => 1,
                'print_black_white' => false,
                ...$this->patientPortalDefaults(),
                'barcode_config' => ['label_width' => 3, 'label_height' => 1.5, 'name_size' => 9, 'info_size' => 7, 'number_size' => 6, 'barcode_height' => 40, 'sample_size' => 8, 'tests_size' => 7],
                'report_background' => null,
            ]);
        }

        // Never expose AI provider credentials (or internal printer
        // preferences) via this public, unauthenticated endpoint.
        $setting->makeHidden(['ai_config', 'printer_config']);

        return response()->json($setting);
    }

    /**
     * Remove logo.
     */
    public function removeLogo()
    {
        $user = Auth::user();
        $labOwnerId = $this->resolveLabOwnerId($user);

        $this->authorizeSettingsMutation($user);

        $setting = $this->settings()->where('lab_id_fk', $labOwnerId)->first();
        if (! $setting || ! $setting->logo) {
            return response()->json(['message' => 'No logo to remove'], 404);
        }

        $this->safeDeleteFile($setting->getRawOriginal('logo'));
        $setting->update(['logo' => null]);

        return response()->json(['message' => 'Logo removed']);
    }

    /**
     * Delete the report background image from disk + DB.
     */
    public function removeBackground()
    {
        $user = Auth::user();
        $labOwnerId = $this->resolveLabOwnerId($user);

        $this->authorizeSettingsMutation($user);

        $setting = $this->settings()->where('lab_id_fk', $labOwnerId)->first();
        if (! $setting || ! $setting->getRawOriginal('report_background')) {
            return response()->json(['message' => 'No background to remove'], 404);
        }

        $this->safeDeleteFile($setting->getRawOriginal('report_background'));
        $setting->update(['report_background' => null]);

        return response()->json(['message' => 'Background removed', 'setting' => $setting->fresh()]);
    }

    /**
     * Reset all branding to defaults.
     */
    public function reset(Request $request)
    {
        $user = Auth::user();
        $labOwnerId = $this->resolveLabOwnerId($user);
        $request->validate(['section' => 'required|in:branding,print,all']);
        $section = $request->input('section', 'all'); // branding, print, or all

        $this->authorizeSettingsMutation($user);

        $setting = $this->settings()->where('lab_id_fk', $labOwnerId)->first();
        if (! $setting) {
            return response()->json(['message' => 'No settings to reset'], 404);
        }

        if ($section === 'branding') {
            if ($setting->getRawOriginal('logo')) {
                $this->safeDeleteFile($setting->getRawOriginal('logo'));
            }
            $setting->update([
                'logo' => null,
                'primary_color' => '#0d9488',
                'secondary_color' => '#14b8a6',
                'font_family' => 'Tajawal',
                'lab_display_name' => null,
                'tagline' => null,
            ]);
        } elseif ($section === 'print') {
            if ($setting->getRawOriginal('report_background')) {
                $this->safeDeleteFile($setting->getRawOriginal('report_background'));
            }
            $setting->update([
                'print_margins' => null,
                'report_template' => 'classic',
                'report_form_default' => true,
                'show_categories' => true,
                'show_tests_on_barcode' => true,
                'show_test_names' => true,
                'show_status' => true,
                'show_last_result' => false,
                'previous_results_count' => 1,
                'print_black_white' => false,
                ...$this->patientPortalDefaults(),
                'barcode_config' => null,
                'patient_header_config' => null,
                'print_table_config' => null,
                'document_config' => null,
                'report_background' => null,
            ]);
        } else {
            // Delete entire record
            if ($setting->getRawOriginal('logo')) {
                $this->safeDeleteFile($setting->getRawOriginal('logo'));
            }
            if ($setting->getRawOriginal('report_background')) {
                $this->safeDeleteFile($setting->getRawOriginal('report_background'));
            }
            $setting->delete();

            return response()->json([
                'message' => 'Settings deleted',
                'setting' => null,
            ]);
        }

        $setting->refresh();

        Log::info('Lab settings reset to defaults', ['lab_id' => $labOwnerId, 'user_id' => $user->id]);

        return response()->json([
            'message' => 'Settings reset to defaults',
            'setting' => $setting,
        ]);
    }

    protected function authorizeSettingsMutation(User $user): void
    {
        abort_unless(in_array((int) $user->role_id, [1, 2], true) || $user->can('lab settings edit'), 403);
    }

    protected function resolveLabOwnerId($user): int
    {
        return app(\App\Services\AccountAccess::class)->tenantId($user);
    }
}
