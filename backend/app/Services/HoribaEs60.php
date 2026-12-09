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


    // Transcribed from the supplied Child printout. Not a universal pediatric reference.
    private const CHILD = [
        'WBC' => ['4.3','11.9'], 'LYM%' => ['40.0','65.0'],
        'MON%' => ['0.0','7.0'], 'GRA%' => ['30.0','60.0'],
        'LYM#' => ['1.90','7.10'], 'MON#' => ['0.00','1.30'],
        'GRA#' => ['1.30','10.30'], 'RBC' => ['4.20','5.30'],
        'HGB' => ['11.6','14.8'], 'HCT' => ['35.0','46.0'],
        'MCV' => ['76','88'], 'MCH' => ['23.0','35.0'],
        'MCHC' => ['30.0','36.0'], 'RDW' => ['11.0','16.0'],
        'PLT' => ['203','484'], 'MPV' => ['6.0','11.0'],
        'THT' => ['0.150','0.500'], 'PDW' => ['11.0','18.0'],
    ];

    public static function researchOnly(string $code): bool
    {
        return in_array($code, ['THT', 'PDW'], true);
    }

    public static function expandedApproved($deviceId): bool
    {
        return in_array((string) $deviceId, array_map('trim', explode(',', (string) config('horiba.approved_expanded_device_ids', ''))), true);
    }

    /** Select the approved age group at the invoice date. Estimated DOBs are
     * accepted only when the recorded age/unit corroborates the group and the
     * recorded demographics have not changed since the invoice day.
     */
    public static function selectProfile($patient, string $sex, $date, bool $expandedApproved): ?string
    {
        if (!$patient || !$patient->dob || !$date) return null;
        $birth = new \DateTimeImmutable($patient->dob->format('Y-m-d'));
        $at = new \DateTimeImmutable($date->format('Y-m-d'));
        if ($at <= $birth) return null;
        $years = $birth->diff($at)->y;
        if ($years > 120) return null;
        if ($patient->dob_is_estimated) {
            $age = $patient->age ?? null;
            $unit = strtolower(trim((string) ($patient->ageUnit?->unit_name ?? '')));
            if (!is_int($age) || $age < 0) return null;
            // A recorded age is not necessarily the age of a historical sample.
            $updated = $patient->updated_at ?? null;
            if (!$updated || $updated->format('Y-m-d') > $at->format('Y-m-d')) return null;
            $recordedGroup = match ($unit) {
                'year', 'years' => $age >= 1 && $age <= 120 ? ($age < 11 ? 'child' : 'older') : null,
                'month', 'months' => $age >= 1 && $age < 1452 ? ($age < 132 ? 'child' : 'older') : null,
                // For age in days, use the corroborating calendar DOB rather than guessing leap years.
                'day', 'days' => $age >= 1 && $age < 3650 ? 'child' : null,
                default => null,
            };
            if ($recordedGroup !== ($years < 11 ? 'child' : 'older')) return null;
            // Guard age-group and approval boundaries when demographics are approximate.
            if ($years < 18 && !$expandedApproved) return null;
            if ($unit === 'year' || $unit === 'years') {
                if (abs($age - $years) > 1 || ($age < 18) !== ($years < 18)) return null;
            } elseif ($unit === 'month' || $unit === 'months') {
                if (abs($age - ($years * 12 + $birth->diff($at)->m)) > 1 || ($age < 216) !== ($years < 18)) return null;
            } elseif (abs($age - $birth->diff($at)->days) > 1) {
                return null;
            }
        }
        $gender = mb_strtolower(trim((string) ($patient->gender?->gender_type ?? '')));
        $actual = in_array($gender, ['male','m','ذكر','الذكر'], true) ? 'M' : (in_array($gender, ['female','f','أنثى','انثى','الأنثى'], true) ? 'F' : '');
        $sex = strtoupper(trim($sex));
        if (!in_array($sex, ['', 'U', 'M', 'F'], true)) return null;
        if (in_array($sex, ['M','F'], true) && $actual !== '' && $sex !== $actual) return null;
        if ($years < 18 && !$expandedApproved) return null;
        if ($years < 11) return 'child';
        if ($actual === '') return null;
        return $actual === 'M' ? 'male' : 'female';
    }

    public static function referenceRange(string $code, string $profile): string
    {
        if (!isset(self::PROFILE[$code])) return '';
        if ($profile === 'child') return implode(' - ', self::CHILD[$code]);
        if (!in_array($profile, ['male','female'], true)) return '';
        $p = self::PROFILE[$code];
        return $profile === 'male' ? $p[2].' - '.$p[3] : $p[4].' - '.$p[5];
    }

    /** Read analyzer-origin flags independently of the legacy bridge's calculated flags. */
    public static function sourceFlags(string $raw): array
    {
        $flags = [];
        foreach (preg_split('/\r\n|\r|\n/', $raw, -1, PREG_SPLIT_NO_EMPTY) as $line) {
            $r = explode('|', $line);
            if ($r[0] !== 'R') continue;
            $code = explode('^', $r[2] ?? '')[3] ?? '';
            if (in_array($code, self::CODES, true) && trim($r[6] ?? '') !== '') {
                $flags[] = 'HORIBA instrument: '.$code.': '.trim($r[6]);
            }
        }
        return $flags;
    }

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
