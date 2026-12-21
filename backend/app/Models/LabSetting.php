<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LabSetting extends Model
{
    protected $table = 'lab_settings';

    public const PHONE_LENGTHS = [
        964 => 10,
        967 => 9,
        966 => 9,
        971 => 9,
        20 => 10,
        962 => 9,
        965 => 8,
        974 => 8,
        973 => 8,
        968 => 8,
        963 => 9,
        90 => 10,
        970 => 9,
        249 => 9,
        218 => 9,
        212 => 9,
        216 => 8,
        213 => 9,
    ];

    protected $attributes = ['currency_code' => 'IQD', 'dial_code' => '964', 'report_form_default' => true, 'report_template' => 'classic', 'previous_results_count' => 1];

    protected $fillable = [
        'lab_id_fk',
        'document_config',
        'loyalty_config',
        'printer_config',
        'ai_config',
        'whatsapp_invoice_message',
        'whatsapp_result_message',
        'logo',
        'primary_color',
        'secondary_color',
        'font_family',
        'lab_display_name',
        'tagline',
        'currency_code',
        'dial_code',
        'report_template',
        'report_form_default',
        'print_margins',
        'show_categories',
        'show_tests_on_barcode',
        'show_test_names',
        'show_status',
        'show_last_result',
        'previous_results_count',
        'print_black_white',
        'show_patient_portal_invoice_amounts',
        'barcode_config',
        'patient_header_config',
        'print_table_config',
        'report_background',
    ];

    protected function casts(): array
    {
        return [
            'print_margins' => 'json',
            'document_config' => 'array',
            'loyalty_config' => 'array',
            'printer_config' => 'array',
            'ai_config' => 'encrypted:array',
            'report_form_default' => 'boolean',
            'show_categories' => 'boolean',
            'show_tests_on_barcode' => 'boolean',
            'show_test_names' => 'boolean',
            'show_status' => 'boolean',
            'show_last_result' => 'boolean',
            'previous_results_count' => 'integer',
            'print_black_white' => 'boolean',
            'show_patient_portal_invoice_amounts' => 'boolean',
            'barcode_config' => 'json',
            'patient_header_config' => 'json',
            'print_table_config' => 'json',
        ];
    }

    public function lab()
    {
        return $this->belongsTo(User::class, 'lab_id_fk')->withTrashed();
    }

    /**
     * Convert relative path to full URL at read time.
     * If value already starts with http(s), return as-is (backwards compat).
     */
    protected function buildUrl(?string $value): ?string
    {
        if (! $value) {
            return null;
        }
        if (str_starts_with($value, 'http://') || str_starts_with($value, 'https://')) {
            return $value;
        }

        return rtrim(config('app.url'), '/').'/storage/'.ltrim($value, '/');
    }

    public function getLogoAttribute(?string $value): ?string
    {
        return $this->buildUrl($value);
    }

    public function getReportBackgroundAttribute(?string $value): ?string
    {
        return $this->buildUrl($value);
    }
}
