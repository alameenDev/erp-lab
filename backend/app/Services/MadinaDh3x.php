<?php

namespace App\Services;

use App\Models\User;
use InvalidArgumentException;

/** The pilot's receive-only profile. Never infer a histogram from numerical results. */
final class MadinaDh3x
{
    public const ADAPTER = 'madina_dh3x';
    public const NAMES = [
        'مختبر المدينة الطبي الحديث', 'مختبر المدينه الطبي الحديث',
        'مركز المدينة الطبي الحديث', 'مركز المدينه الطبي الحديث',
    ];

    private const TESTS = [
        '6690-2'=>'WBC', '736-9'=>'LYM%', '20482-6'=>'GRAN%', '32155-4'=>'MID%',
        '731-0'=>'LYM#', '19023-1'=>'GRAN#', '32154-7'=>'MID#', '789-8'=>'RBC',
        '718-7'=>'HGB', '4544-3'=>'HCT', '787-2'=>'MCV', '785-6'=>'MCH', '786-4'=>'MCHC',
        '788-0'=>'RDW-CV', '21000-5'=>'RDW-SD', '777-3'=>'PLT', '32623-1'=>'MPV',
        '32207-3'=>'PDW', '11003'=>'PCT', '48386-7'=>'P-LCR', '34167-7'=>'P-LCC',
    ];
    private const IMAGES = ['12003'=>'WBC', '12053'=>'RBC', '12103'=>'PLT'];
    /**
     * Interpretive flags that only describe an abnormal count or RBC size (e.g. 13301
     * Erythrocytosis, 15199-3 Microcytes). They are common in real patients, so they are kept
     * as review messages and do not hold the draft. Suspect/sample-quality flags (clumps,
     * abnormal distribution, 13001 = T, anything unknown) still hold the result.
     */
    private const CLINICAL_FLAGS = [
        'leucocytosis', 'leukocytosis', 'leucopenia', 'leukopenia', 'neutrophilia', 'neutropenia',
        'lymphocytosis', 'lymphopenia', 'monocytosis', 'eosinophilia', 'basophilia',
        'erythrocytosis', 'anemia', 'anaemia', 'microcytosis', 'macrocytosis', 'microcytes', 'macrocytes',
        'anisocytosis', 'hypochromia', 'thrombocytosis', 'thrombocytopenia',
    ];
    private const DETAILS = ['02001','02002','02003','30525-0','09001','03001',
        '12001','12004','12002','12051','12052','12101','12102'];

    public static function measurementNames(): array
    {
        return array_values(self::TESTS);
    }

    public static function ownerId(): ?int
    {
        $id = config('madina.lab_id');
        $owners = User::where('role_id', 2);
        if ($id !== null && $id !== '') {
            return ctype_digit((string) $id) && $owners->whereKey((int) $id)->exists() ? (int) $id : null;
        }
        // A saved FA50 device pins the lab across renames. Never grant a second lab by reusing the name.
        $pinned = \App\Models\LabDevice::where('connection_config->bridge_adapter', GenruiFa50::ADAPTER)
            ->distinct()->limit(2)->pluck('lab_id_fk');
        if ($pinned->isNotEmpty()) {
            return $pinned->count() === 1 && $owners->whereKey($pinned->first())->exists() ? (int) $pinned->first() : null;
        }
        // Arabic spelling variants only (the account may be named مختبر or مركز); duplicate names require an explicit ID.
        $ids = $owners->whereIn('name', self::NAMES)
            ->limit(2)->pluck('id');
        return $ids->count() === 1 ? (int) $ids->first() : null;
    }

    public static function permits(int $labId): bool
    {
        return $labId > 0 && self::ownerId() === $labId;
    }

    public static function supportsPng(): bool
    {
        return function_exists('imagecreatefromstring') && defined('IMG_PNG') && (imagetypes() & IMG_PNG) !== 0;
    }

    /** Return only complete, decodable and bounded PNGs, preserving their original bytes. */
    private static function png(string $field): ?string
    {
        $ed = explode('^', $field);
        if (count($ed) !== 5 || array_slice($ed, 1, 3) !== ['Image', 'PNG', 'Base64']) return null;
        $bytes = base64_decode($ed[4], true);
        if (!$bytes || base64_encode($bytes) !== $ed[4] || !str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) return null;
        $size = strlen($bytes);
        $end = false;
        for ($i = 8; $i + 12 <= $size; $i += $length + 12) {
            $length = unpack('N', substr($bytes, $i, 4))[1];
            if ($length > $size - $i - 12) return null;
            $type = substr($bytes, $i + 4, 4);
            if ($i === 8 && ($type !== 'IHDR' || $length !== 13)) return null;
            if (hash('crc32b', substr($bytes, $i+4, $length+4), true) !== substr($bytes, $i+8+$length, 4)) return null;
            if ($type === 'IEND') {
                $end = $length === 0 && $i+12 === $size;
                break;
            }
            if (!in_array($type, ['IHDR','sBIT','pHYs','IDAT','PLTE','tRNS','sRGB','gAMA','cHRM','bKGD','tIME'], true)) return null;
        }
        $info = $end ? @getimagesizefromstring($bytes) : false;
        if (!$info || $info[2] !== IMAGETYPE_PNG || min($info[0], $info[1]) < 1 ||
            max($info[0], $info[1]) > 1024 || !@imagecreatefromstring($bytes)) return null;

        return 'data:image/png;base64,'.$ed[4];
    }

    /** Re-parse the signed-in device's original frame. Discard all client-supplied metadata. */
    public static function verify(array $data, bool $manual = false): array
    {
        $raw = $data['raw_message'];
        $lines = explode("\r", $raw);
        $h = explode('|', $lines[0]);
        if (!str_ends_with($raw, "\r") || preg_match('/[\x00-\x0c\x0e-\x1f]/', $raw) ||
            array_slice($h, 0, 4) !== ['MSH', '^~\\&', 'DH3x', 'Dymind'] ||
            ($h[8] ?? '') !== 'ORU^R01' || ($h[11] ?? '') !== '2.3.1' ||
            !preg_match('/^[A-Za-z0-9_.:-]{1,100}$/D', $h[9] ?? '')) {
            throw new InvalidArgumentException('Invalid DH3x result header');
        }

        $order = null;
        $rows = $images = $details = $comments = $holds = $seen = [];
        $blocked = [];
        $obx = 0;
        foreach (array_slice($lines, 1) as $line) {
            if ($line === '') continue;
            $r = explode('|', $line);
            if ($r[0] === 'OBR') {
                $barcode = trim(explode('^', $r[3] ?? '')[0]);
                if ($order !== null || count($r) < 8 || explode('^', $r[4])[0] !== '01001' ||
                    (!$manual && $barcode === '') || strpbrk($barcode, '\\~&') !== false || $barcode !== $data['specimen_barcode']) {
                    throw new InvalidArgumentException('Invalid DH3x OBR-3 or multiple orders');
                }
                $order = ['accession'=>$barcode, 'sample_time'=>$r[6], 'analysis_time'=>$r[7],
                    'control_id'=>$h[9], 'message_time'=>$h[6]];
                continue;
            }
            if ($r[0] === 'NTE') {
                if (($r[3] ?? '') !== '') $comments[] = ['scope'=>'sample','code'=>'NTE','text'=>$r[3]];
                continue;
            }
            if (in_array($r[0], ['PID', 'PV1'], true) && !$order && !isset($seen[$r[0]])) {
                $seen[$r[0]] = true;
                continue;
            }
            if (!$order || $r[0] !== 'OBX' || count($r) < 12) throw new InvalidArgumentException('Unexpected DH3x segment');
            ++$obx;
            $ident = explode('^', $r[3]);
            $code = $ident[0];
            $name = $ident[1] ?? '';
            if (isset(self::TESTS[$code])) {
                if ($r[2] !== 'NM' || self::TESTS[$code] !== $name || isset($seen[$code])) {
                    throw new InvalidArgumentException('Invalid or duplicate DH3x test');
                }
                $seen[$code] = true;
                $rows[] = ['test_code'=>$name,'test_name'=>$name,'value'=>$r[5],'unit'=>$r[6],
                    'flags'=>$r[8],'reference_range'=>$r[7],'result_status'=>$r[11],
                    'research_only'=>false,'raw_value'=>$r[5]];
                if ($r[11] !== 'F' || !preg_match('/^[+-]?(?:\d+(?:\.\d*)?|\.\d+)$/D', $r[5])) {
                    $holds['values'] = 'قيم غير رقمية أو غير نهائية؛ راجع الجهاز وأعد إرسال النتيجة الصحيحة.';
                }
            } elseif (isset(self::IMAGES[$code])) {
                $kind = self::IMAGES[$code];
                $png = !isset($seen[$code]) && $r[2] === 'ED' && $r[11] === 'F' &&
                    in_array($name, [$kind.' Histogram. BMP', $kind.' Histogram. PNG'], true) ? self::png($r[5]) : null;
                $seen[$code] = true;
                if ($png) $images[$kind] = $png;
                else unset($images[$kind]);
            } elseif (in_array($code, self::DETAILS, true)) {
                $details[$code] = $r[5];
                if ($code === '09001' && $r[5] !== '') $comments[] = ['scope'=>'sample','code'=>$code,'text'=>$r[5]];
            } elseif ($code === '13001' && $r[2] === 'IS' && $r[5] === 'F') {
                $details[$code] = $r[5];
            } elseif ($r[2] === 'IS' && in_array($r[5], ['T', 'F'], true) && in_array(strtolower(trim($name)), self::CLINICAL_FLAGS, true)) {
                // Raised flags stay visible to the reviewer; F means "not raised".
                if ($r[5] === 'T') $comments[] = ['scope'=>'flag','code'=>substr($code, 0, 40),'text'=>mb_substr($name.': T', 0, 220)];
            } else {
                // The basket rejects the whole preview. Return a bounded locator, never
                // free text, patient identifiers, values or embedded image data.
                $id = preg_match('/^[0-9]{1,5}(?:-[0-9])?$/D', $code) ? $code : '?';
                $state = $r[2] === 'IS' && in_array($r[5], ['T','F'], true) ? '='.$r[5] : '';
                $blocked[] = "OBX#{$obx}:{$id}{$state}";
                $comments[] = ['scope'=>'sample','code'=>substr($code, 0, 40),'text'=>mb_substr($name.': '.$r[5], 0, 220)];
            }
        }
        if (!$order || !$rows || count($rows) !== count($data['parsed_results'])) {
            throw new InvalidArgumentException('Missing order or inconsistent observation count');
        }
        foreach ($rows as $i => $row) {
            foreach ($row as $key => $value) {
                if (($data['parsed_results'][$i][$key] ?? null) !== $value) throw new InvalidArgumentException('DH3x result differs from original');
            }
        }
        if ($blocked) {
            $extra = count($blocked) > 4 ? ' (+'.(count($blocked)-4).')' : '';
            $holds['flags'] = 'تنبيه أو حقل غير معرّف: '.implode(' / ', array_slice($blocked, 0, 4)).$extra
                .' — راجع تنبيهات العينة على الجهاز قبل الإرسال.';
        }
        if (count($rows) !== count(self::TESTS)) $holds['count'] = 'عدد حقول CBC غير مكتمل.';
        $missing = array_diff(array_values(self::IMAGES), array_keys($images));
        if ($missing) $holds['images'] = 'صورة ناقصة أو غير سليمة: '.implode(', ', $missing).' — أعد إرسال النتيجة كاملة من الجهاز.';
        if ($h[10] !== 'P') $holds['mode'] = 'رسالة اختبار وليست للإدخال في تقرير المريض.';
        $h[6] = ''; // Only ignore the resend timestamp. Keep the sample, control ID and every pixel.
        $lines[0] = implode('|', $h);
        $data['parsed_results'] = $rows;
        $data['instrument_metadata'] = ['adapter'=>self::ADAPTER, 'warnings'=>array_values($holds),
            'comments'=>$comments, 'orders'=>[$order + ['details'=>$details]],
            'dh3x_histograms'=>$images, 'dh3x_hold'=>!empty($holds),
            'dh3x_identity'=>hash('sha256', implode("\r", $lines))];

        return $data;
    }
}
