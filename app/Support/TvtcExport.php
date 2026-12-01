<?php

namespace App\Support;

use App\Models\Program;
use App\Models\Registration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use ZipArchive;

/**
 * ملف المؤسسة العامة للتدريب التقني والمهني: نفس قالب المؤسسة (trainee-registration.xlsx)
 * وبنفس ترتيب الأعمدة الـ 15، مع إبقاء قوائم الجنسية والمؤهل كما هي.
 */
class TvtcExport
{
    public const TEMPLATE = 'templates/tvtc-trainees.xlsx';

    public const COLUMNS = [
        'رقم الهوية', 'الاسم الاول', 'الاسم الثاني', 'الاسم الثالث', 'الاسم الاخير', 'تاريخ الميلاد (m/d/Y)', 'النوع ( ذكر / انثى)',
        'الجنسية', 'المؤهل', 'البريد الالكتروني', 'رقم الجوال',
        'الاسم الاول باللغة الإنجليزية', 'الاسم الثاني باللغة الإنجليزية', 'الاسم الثالث باللغة الإنجليزية', 'الاسم الاخير باللغة الإنجليزية',
    ];

    /** صف المتدرب بنفس ترتيب أعمدة المؤسسة */
    public static function row(Registration $r): array
    {
        [$a1, $a2, $a3, $a4] = Registration::nameParts($r->name);
        [$e1, $e2, $e3, $e4] = Registration::nameParts($r->name_en);

        return [
            (string) $r->national_id, $a1, $a2, $a3, $a4,
            $r->birth_date?->format('m/d/Y') ?? '',
            match ($r->gender) { 'ذكر' => 'ذكر', 'أنثى', 'انثى' => 'انثى', default => '' },
            $r->nationality_label, $r->tvtc_qualification, (string) $r->email, (string) $r->phone,
            $e1, $e2, $e3, $e4,
        ];
    }

    /** ما ينقص المتدرب حتى يكتمل سطره في ملف المؤسسة */
    public static function missing(Registration $r): array
    {
        $row = static::row($r);
        $need = [0 => 'الهوية', 1 => 'الاسم', 4 => 'الاسم الأخير', 5 => 'الميلاد', 6 => 'الجنس', 7 => 'الجنسية', 8 => 'المؤهل', 10 => 'الجوال', 11 => 'الاسم بالإنجليزي', 14 => 'الاسم الأخير بالإنجليزي'];

        return array_values(array_filter($need, fn ($label, $i) => trim((string) $row[$i]) === '', ARRAY_FILTER_USE_BOTH));
    }

    /** يبني الملف ويرجع مساره المؤقت */
    public static function build(Program $program, Collection $trainees): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'tvtc').'.xlsx';
        copy(resource_path(self::TEMPLATE), $tmp);

        $zip = new ZipArchive;
        if ($zip->open($tmp) !== true) {
            throw new \RuntimeException('تعذّر فتح قالب ملف المؤسسة.');
        }
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');

        // تنسيقات خلايا القالب: A,H,I,K نص | B-E نص الاسم | F تاريخ | J بريد
        $styles = ['4', '3', '3', '3', '3', '5', '4', '4', '4', '2', '4', '3', '3', '3', '3'];
        $rows = '';
        $n = 1;
        foreach ($trainees as $r) {
            $n++;
            $cells = '';
            foreach (static::row($r) as $i => $v) {
                $ref = chr(65 + $i).$n;
                $v = trim((string) $v);
                $cells .= $v === ''
                    ? '<c r="'.$ref.'" s="'.$styles[$i].'"/>'
                    : '<c r="'.$ref.'" s="'.$styles[$i].'" t="inlineStr"><is><t>'.htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</t></is></c>';
            }
            $rows .= '<row r="'.$n.'" spans="1:15">'.$cells.'</row>';
        }

        // نُبقي صف العناوين ونستبدل صف النموذج الفارغ بالبيانات
        $xml = preg_replace('#<row r="2"[^>]*>.*?</row>#s', '', $xml, 1);
        $xml = preg_replace_callback('#<row r="1"[^>]*>.*?</row>#s', fn ($m) => $m[0].$rows, $xml, 1);
        $xml = preg_replace('#<dimension ref="[^"]*"/>#', '<dimension ref="A1:O'.max(2, $n).'"/>', $xml, 1);
        // قائمة الجنس في القالب «ذكر,انثى» للصف الثاني و«m,f» للباقي؛ نوحّدها على عنوان العمود
        $xml = str_replace('<formula1>"m,f"</formula1>', '<formula1>"ذكر,انثى"</formula1>', $xml);
        $xml = str_replace(['tabSelected="1" topLeftCell="C1"'], ['tabSelected="1"'], $xml);

        $zip->addFromString('xl/worksheets/sheet1.xml', $xml);
        $zip->close();

        return $tmp;
    }

    /** قائمة الجنسيات من القالب نفسه (لنموذج إكمال البيانات) */
    public static function nationalities(): array
    {
        return Cache::rememberForever('tvtc_nationalities_v1', function () {
            $list = static::lookup('xl/worksheets/sheet2.xml');
            // السعودي أولًا
            usort($list, fn ($a, $b) => ($b === 'سعودي') <=> ($a === 'سعودي'));

            return $list ?: ['سعودي'];
        });
    }

    protected static function lookup(string $sheet): array
    {
        $zip = new ZipArchive;
        if (! class_exists(ZipArchive::class) || $zip->open(resource_path(self::TEMPLATE)) !== true) {
            return [];
        }
        $shared = [];
        $ss = @simplexml_load_string((string) $zip->getFromName('xl/sharedStrings.xml'));
        foreach ($ss?->si ?? [] as $si) {
            $t = (string) ($si->t ?? '');
            foreach ($si->r ?? [] as $run) {
                $t .= (string) $run->t;
            }
            $shared[] = $t;
        }
        $x = @simplexml_load_string((string) $zip->getFromName($sheet));
        $zip->close();
        $out = [];
        foreach ($x?->sheetData->row ?? [] as $row) {
            foreach ($row->c as $c) {
                if (! str_starts_with((string) $c['r'], 'A') || (string) $c['r'] === 'A1') {
                    continue;
                }
                $v = (string) $c->v;
                $v = (string) $c['t'] === 's' ? ($shared[(int) $v] ?? '') : $v;
                if (trim($v) !== '') {
                    $out[] = trim($v);
                }
            }
        }

        return array_values(array_unique($out));
    }
}
