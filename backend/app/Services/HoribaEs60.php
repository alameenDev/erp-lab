<?php

namespace App\Services;

/** Capture-derived HORIBA adapter. The source sends values and sex, not units or reference limits. */
class HoribaEs60
{
    public const CODES = ['WBC','LYM%','MON%','GRA%','LYM#','MON#','GRA#','RBC','HGB','HCT','MCV','MCH','MCHC','RDW','PLT','MPV','THT','PDW'];
    private const PROFILE = [
        'WBC' => ['804-5', '10³/mm³', '4.1', '10.5', '4.1', '11.1'],
        'LYM%' => ['736-9', '%', '16.0', '43.3', '16.0', '46.0'],
        'MON%' => ['744-3', '%', '2.8', '10.2', '2.3', '8.5'],
        'GRA%' => ['14773-6', '%', '48.5', '80.3', '48.7', '81.2'],
        'LYM#' => ['731-0', '10³/mm³', '1.00', '3.10', '1.20', '3.70'],
        'MON#' => ['742-7', '10³/mm³', '0.10', '0.70', '0.10', '0.60'],
        'GRA#' => ['20482-6', '10³/mm³', '2.30', '7.70', '2.30', '8.20'],
        'RBC' => ['789-9', '10⁶/mm³', '4.30', '5.80', '3.90', '5.20'],
        'HGB' => ['717-9', 'g/dL', '13.1', '16.7', '12.0', '15.1'],
        'HCT' => ['4544-3', '%', '39.9', '51.0', '36.4', '46.0'],
        'MCV' => ['787-2', 'µm³', '83', '98', '83', '96'],
        'MCH' => ['785-6', 'pg', '27.0', '32.2', '26.4', '32.3'],
        'MCHC' => ['786-4', 'g/dL', '31.8', '33.7', '31.8', '34.2'],
        'RDW' => ['788-0', '%', '11.9', '14.8', '11.9', '14.4'],
        'PLT' => ['777-3', '10³/mm³', '150', '399', '168', '418'],
        'MPV' => ['776-5', 'µm³', '6.8', '10.1', '7.0', '10.5'],
        'THT' => ['X-PCT', '%', '0.150', '0.500', '0.150', '0.500'],
        'PDW' => ['X-PDW', '%', '11.0', '18.0', '11.0', '18.0'],
    ];

    public static function validate(array $data): bool
    {
        $lines = preg_split('/\r\n|\r|\n/', $data['raw_message'], -1, PREG_SPLIT_NO_EMPTY);
        $records = array_map(fn ($line) => explode('|', $line), $lines);
        $h = $records[0] ?? []; $l = end($records);
        if (($h[0] ?? '') !== 'H' || ($h[1] ?? '') !== '\\^&' || ($h[4] ?? '') !== 'SAT' || ($h[12] ?? '') !== 'E 1394-97' || ($l[0] ?? '') !== 'L' || ($l[2] ?? '') !== 'N') return false;
        $orders = array_values(array_filter($records, fn ($r) => $r[0] === 'O'));
        $patients = array_values(array_filter($records, fn ($r) => $r[0] === 'P'));
        if (count($orders) !== 1 || count($patients) > 1 || trim(explode('^', $orders[0][2] ?? '')[0]) !== $data['specimen_barcode']) return false;
        $sex = strtoupper(trim($patients[0][8] ?? ''));
        $raw = [];
        foreach ($records as $r) {
            if ($r[0] !== 'R') continue;
            $parts = explode('^', $r[2] ?? ''); $code = $parts[3] ?? ''; $profile = self::PROFILE[$code] ?? null;
            if (!$profile || isset($raw[$code]) || ($parts[4] ?? '') !== $profile[0] || ($r[8] ?? '') !== 'F' || !is_numeric($r[3] ?? null) || !is_finite((float)$r[3])) return false;
            $raw[$code] = $r[3];
        }
        if (count($raw) !== 18 || count($data['parsed_results']) !== 18) return false;
        $meta = $data['instrument_metadata'];
        if (($meta['analyzer_sex'] ?? '') !== $sex || ($meta['reference_profile'] ?? '') !== 'horiba-es60-screenshots-v1' || !is_bool($meta['ranges_confirmed'] ?? null)) return false;
        $use = $meta['ranges_confirmed'] && in_array($sex, ['M','F'], true);
        $seen = [];
        foreach ($data['parsed_results'] as $o) {
            $code = $o['test_code']; $p = self::PROFILE[$code] ?? null;
            if (!$p || isset($seen[$code]) || !isset($raw[$code]) || $raw[$code] !== $o['value'] || $raw[$code] !== $o['raw_value'] || $o['research_only'] || ($o['unit'] ?? '') !== $p[1] || ($o['result_status'] ?? '') !== 'F') return false;
            $low = $p[$sex === 'M' ? 2 : 4]; $high = $p[$sex === 'M' ? 3 : 5];
            $ref = $use ? $low.' - '.$high : '';
            $flag = $use ? ((float)$o['value'] < (float)$low ? 'L' : ((float)$o['value'] > (float)$high ? 'H' : '')) : '';
            if (($o['reference_range'] ?? '') !== $ref || ($o['flags'] ?? '') !== $flag) return false;
            $seen[$code] = true;
        }
        return true;
    }

    /** Reference limits must not be applied to unverified demographics, children or unknown age. */
    public static function canUseAdultLimits($patient, string $sex, $date): bool
    {
        if (!$patient || !$patient->dob || !$date || !in_array($sex, ['M','F'], true)) return false;
        $gender = mb_strtolower(trim((string) ($patient->gender?->gender_type ?? '')));
        $actual = in_array($gender, ['male','m','ذكر','الذكر'], true) ? 'M' : (in_array($gender, ['female','f','أنثى','انثى','الأنثى'], true) ? 'F' : '');
        return $actual === $sex && $patient->dob->lte($date) && $patient->dob->diffInYears($date) >= 18;
    }
}
