<?php

namespace App\Support;

use App\Models\Program;
use App\Models\Registration;
use Illuminate\Support\Carbon;

/**
 * إضافة متدربي دورة دفعة واحدة من ملف Excel (نفس نموذج المؤسسة بأعمدته الـ 15، أو أي ملف فيه «الاسم» و«الجوال»).
 * المتدرب يُضاف للدورة كـ «مقبول» فيظهر مباشرة في التحضير وتشغيل الدورة.
 * التكرار: نفس الهوية أو الجوال في الدورة = تحديث البيانات الفارغة/الجديدة بدل إضافة سطر جديد.
 */
class TraineeSheetImport
{
    /** يتعرف على الأعمدة من عناوينها (الإنجليزي أولًا لأن عنوانه يبدأ بنفس كلمات العربي) */
    public static function columns(array $headers): array
    {
        $cols = [];
        foreach ($headers as $i => $h) {
            $h = preg_replace('/\s+/u', ' ', trim(str_replace(['أ', 'إ', 'آ'], 'ا', (string) $h)));
            $en = str_contains($h, 'انجليزي') || str_contains($h, 'الإنجليزية') || str_contains($h, 'English');
            $key = match (true) {
                str_contains($h, 'الهوية') || str_contains($h, 'الاقامة') || str_contains($h, 'السجل') => 'national_id',
                str_contains($h, 'الاسم الاول') => $en ? 'en1' : 'ar1',
                str_contains($h, 'الاسم الثاني') => $en ? 'en2' : 'ar2',
                str_contains($h, 'الاسم الثالث') => $en ? 'en3' : 'ar3',
                str_contains($h, 'الاسم الاخير') || str_contains($h, 'اسم العائلة') => $en ? 'en4' : 'ar4',
                $en && str_contains($h, 'الاسم') => 'name_en',
                str_contains($h, 'الاسم') => 'name',
                str_contains($h, 'الميلاد') => 'birth_date',
                str_contains($h, 'النوع') || str_contains($h, 'الجنس') && ! str_contains($h, 'الجنسية') => 'gender',
                str_contains($h, 'الجنسية') => 'nationality',
                str_contains($h, 'المؤهل') => 'qualification',
                str_contains($h, 'البريد') || str_contains(strtolower($h), 'email') => 'email',
                str_contains($h, 'الجوال') || str_contains($h, 'الهاتف') || str_contains($h, 'واتس') => 'phone',
                default => null,
            };
            if ($key && ! isset($cols[$key])) {
                $cols[$key] = $i;
            }
        }

        return $cols;
    }

    /**
     * @return array{added:int,updated:int,skipped:int,full:int,total:int,problems:array<int,string>}
     */
    public static function import(Program $program, array $rows, string $by): array
    {
        $cols = static::columns($rows[0] ?? []);
        $hasName = isset($cols['name']) || isset($cols['ar1']);
        if (! $hasName || (! isset($cols['phone']) && ! isset($cols['national_id']))) {
            throw new \RuntimeException('ما عرفنا أعمدة الملف. استخدم النموذج المنزّل من هذه الصفحة (أو ملف فيه عمود «الاسم» وعمود «رقم الجوال» أو «رقم الهوية»).');
        }

        $get = fn (array $r, string $k) => isset($cols[$k]) ? trim((string) ($r[$cols[$k]] ?? '')) : '';
        $result = ['added' => 0, 'updated' => 0, 'skipped' => 0, 'full' => 0, 'total' => 0, 'problems' => []];
        $existing = $program->registrations()->get();
        $seats = $program->seatRegistrations()->count();

        foreach (array_slice($rows, 1) as $n => $r) {
            $line = $n + 2;
            $name = $get($r, 'name') ?: trim(implode(' ', array_filter([$get($r, 'ar1'), $get($r, 'ar2'), $get($r, 'ar3'), $get($r, 'ar4')])));
            $nameEn = $get($r, 'name_en') ?: trim(implode(' ', array_filter([$get($r, 'en1'), $get($r, 'en2'), $get($r, 'en3'), $get($r, 'en4')])));
            $nid = preg_replace('/\D/', '', FormBuilder::latinDigits($get($r, 'national_id')));
            $phoneRaw = $get($r, 'phone');
            $phone = $phoneRaw !== '' ? Registration::normalizePhone($phoneRaw) : '';
            if ($name === '' && $nid === '' && $phone === '') {
                continue;
            }
            $result['total']++;
            if ($name === '' || ($nid === '' && $phone === '')) {
                $result['skipped']++;
                $result['problems'][] = 'الصف '.$line.': ناقص '.($name === '' ? 'الاسم' : 'الجوال أو الهوية').'.';
                continue;
            }

            $data = array_filter([
                'name' => preg_replace('/\s+/u', ' ', $name),
                'name_en' => $nameEn !== '' ? ucwords(strtolower(preg_replace('/\s+/u', ' ', $nameEn))) : null,
                'national_id' => $nid ?: null,
                'phone' => $phone ?: null,
                'email' => ($e = mb_strtolower($get($r, 'email'))) && filter_var($e, FILTER_VALIDATE_EMAIL) ? $e : null,
                'birth_date' => static::date($get($r, 'birth_date')),
                'gender' => static::gender($get($r, 'gender')),
                'nationality' => $get($r, 'nationality') ?: null,
                'qualification' => static::qualification($get($r, 'qualification')),
            ], fn ($v) => $v !== null && $v !== '');

            // نفس المتدرب في الدورة (بالهوية أو الجوال)، وإلا مهتم سابق بدون دورة
            $reg = $existing->first(fn ($x) => ($nid && $x->national_id === $nid) || ($phone && $x->phone === $phone))
                ?? Registration::whereNull('program_id')->whereIn('status', Registration::OPEN_STATUSES)
                    ->where(fn ($q) => $q->when($nid, fn ($w) => $w->orWhere('national_id', $nid))->when($phone, fn ($w) => $w->orWhere('phone', $phone)))
                    ->first();

            $becomesSeat = ! $reg || ! in_array($reg->status, Registration::SEAT_STATUSES, true);
            if ($becomesSeat && $program->seats && $seats >= $program->seats) {
                $result['full']++;
                $result['problems'][] = 'الصف '.$line.' ('.$name.'): المقاعد مكتملة ('.$program->seats.').';
                continue;
            }

            $reg ??= new Registration(['source' => 'ملف Excel']);
            $reg->forceFill($data + ['program_id' => $program->id]);
            if ($becomesSeat) {
                $reg->status = 'accepted';
                $reg->follow_up_at = null;
                $seats++;
            }
            if (! $reg->profile_done_at && ! TvtcExport::missing($reg)) {
                $reg->profile_done_at = now();
            }
            $wasNew = ! $reg->exists;
            $reg->admin_notes = trim(($reg->admin_notes ? $reg->admin_notes."\n" : '').($wasNew ? 'أُضيف' : 'حُدّث').' من ملف Excel للدورة بواسطة '.$by.' — '.now()->format('Y-m-d H:i'));
            $reg->save();
            if ($wasNew) {
                $existing->push($reg);
                $result['added']++;
            } else {
                $result['updated']++;
            }
        }
        $program->closeIfFull();

        return $result;
    }

    /** يقبل رقم Excel التسلسلي أو m/d/Y (صيغة المؤسسة) أو d/m/Y إذا اليوم أكبر من 12 أو Y-m-d */
    public static function date(string $v): ?string
    {
        $v = trim(FormBuilder::latinDigits($v));
        if ($v === '') {
            return null;
        }
        try {
            if (is_numeric($v) && (float) $v > 1000 && (float) $v < 80000) {
                return Carbon::create(1899, 12, 30)->addDays((int) $v)->toDateString();
            }
            if (preg_match('#^(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})#', $v, $m)) {
                return Carbon::create((int) $m[1], (int) $m[2], (int) $m[3])->toDateString();
            }
            if (preg_match('#^(\d{1,2})[-/.](\d{1,2})[-/.](\d{4})#', $v, $m)) {
                [$a, $b] = [(int) $m[1], (int) $m[2]];
                [$month, $day] = $a > 12 ? [$b, $a] : [$a, $b];

                return checkdate($month, $day, (int) $m[3]) ? Carbon::create((int) $m[3], $month, $day)->toDateString() : null;
            }
        } catch (\Throwable) {
        }

        return null;
    }

    protected static function gender(string $v): ?string
    {
        $v = mb_strtolower(trim($v));

        return match (true) {
            in_array($v, ['ذكر', 'm', 'male', 'ذ'], true) => 'ذكر',
            in_array($v, ['انثى', 'أنثى', 'f', 'female', 'ا', 'أ'], true) => 'أنثى',
            default => null,
        };
    }

    protected static function qualification(string $v): ?string
    {
        $v = trim($v);

        return match (true) {
            $v === '' => null,
            str_contains($v, 'ثانوي') => 'تعليم ثانوي',
            str_contains($v, 'ماجستير') || str_contains($v, 'دكتوراه') || str_contains($v, 'عليا') => 'بكالوريوس',
            default => $v,
        };
    }
}
