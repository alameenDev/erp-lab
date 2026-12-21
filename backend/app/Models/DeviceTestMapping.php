<?php

namespace App\Models;

use App\Services\AccountAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** An observed analyzer assay is independent of both the local shortcut and the invoice barcode. */
class DeviceTestMapping extends Model
{
    protected $fillable = ['device_id', 'source_key', 'source_name', 'unit', 'test_id', 'last_seen_at'];
    protected $casts = ['test_id'=>'integer', 'device_id'=>'integer'];

    private const PRESETS = ['FSH'=>'mIU/mL', 'PRL'=>'ng/mL', 'TSH'=>'mIU/L',
        'β-HCG'=>'IU/L', '25-OH Vit-D'=>'ng/mL', 'HbA1c'=>'%'];

    // Preserve SI prefixes. Only the litre symbol in these two observed spellings is interchangeable.
    public static function bcUnit(string $unit): string
    {
        $unit = trim($unit);
        return ['mg/dl'=>'mg/dL', 'g/dl'=>'g/dL'][$unit] ?? $unit;
    }

    public static function catalog(LabDevice $device): Builder
    {
        return Test::whereIn('lab_id_fk', app(AccountAccess::class)->tenantUserIds($device->lab))
            ->where('is_special_test', false)->whereIn('result_type_id_fk',
                ResultType::whereIn('result_type_name', ['Number', 'Range Number'])->select('id'));
    }

    public static function normalize(string $name): string
    {
        return mb_convert_case(trim(\Normalizer::normalize($name)), MB_CASE_FOLD, 'UTF-8');
    }

    public static function keyFor(string $name, string $unit): string
    {
        return hash('sha256', self::normalize($name)."\0".trim($unit));
    }

    /** Display the same discovery code as FA50 PRO, never use this truncated hash as the target ID. */
    public static function code(string $name): string
    {
        $value = 0;
        foreach (str_split(hash('sha256', 'genrui-fa50:v1:'.self::normalize($name))) as $digit) {
            $value = ($value * 16 + hexdec($digit)) % 10000000000000;
        }
        return '50'.str_pad((string) $value, 13, '0', STR_PAD_LEFT);
    }

    public static function sources(LabDevice $device)
    {
        $rows = self::where('device_id', $device->id)->orderByDesc('last_seen_at')->get()->keyBy('source_key');
        $bc = $device->bridgeSettings()['adapter'] === \App\Services\BiolineBc230::ADAPTER;
        $presets = $bc ? \App\Services\BiolineBc230::PRESETS : self::PRESETS;
        foreach ($presets as $name => $unit) {
            $key = self::keyFor($name, $unit);
            if (!isset($rows[$key])) {
                $rows[$key] = new self(['device_id'=>$device->id, 'source_key'=>$key,
                    'source_name'=>$name, 'unit'=>$unit, 'test_id'=>null]);
            }
        }
        return $rows;
    }
}
