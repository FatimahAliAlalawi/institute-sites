<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** طلب تسجيل = سطر في قائمة المتابعة: من أول سؤال للمهتم إلى إكمال الدورة */
class Registration extends Model
{
    public const STATUSES = [
        'new' => 'جديد (سأل)',
        'contacted' => 'تم التواصل (أرسلنا العرض)',
        'no_reply' => 'لم يرد',
        'accepted' => 'مقبول (سجّل ودفع)',
        'completed' => 'أكمل الدورة',
        'postponed' => 'مؤجّل (يرغب بدورة قادمة)',
        'withdrawn' => 'اعتذر / انسحب',
        'rejected' => 'غير مقبول',
    ];

    /** حالات تحتاج متابعة من خدمة العملاء */
    public const OPEN_STATUSES = ['new', 'contacted', 'no_reply'];

    /** حالات تحجز مقعدًا في الدورة */
    public const SEAT_STATUSES = ['accepted', 'completed'];

    public const SOURCES = ['الموقع', 'نموذج Google', 'ملف Excel', 'واتساب', 'إعلان ممول', 'إنستغرام', 'سناب شات', 'إكس', 'صديق أو معرفة', 'اتصال هاتفي', 'زيارة للمعهد', 'متدرب سابق', 'أخرى'];

    public const ATTENDANCE = [
        'confirmed' => 'أكّد الحضور',
        'declined' => 'اعتذر عن الحضور',
        'no_answer' => 'لم يرد على التذكير',
    ];

    public const QUALIFICATIONS = ['ثانوي أو أقل', 'دبلوم', 'بكالوريوس', 'دراسات عليا'];

    /** طريقة الدفع عند التسجيل => [الاسم، الأيقونة] */
    public const PAYMENT_METHODS = [
        'cash' => ['كاش (في المعهد)', 'fa-money-bill-wave'],
        'mada' => ['مدى (في المعهد)', 'fa-credit-card'],
        'transfer' => ['تحويل بنكي', 'fa-building-columns'],
    ];

    /** المؤهل كما في ملف المؤسسة العامة للتدريب التقني والمهني */
    public const TVTC_QUALIFICATIONS = ['بكالوريوس', 'دبلوم', 'تعليم ثانوي', 'أقل من ابتدائي'];

    public const EMPLOYMENT = ['باحث عن عمل', 'موظف قطاع خاص', 'موظف قطاع حكومي', 'موظف قطاع غير ربحي', 'طالب'];

    protected $fillable = [
        'program_id', 'name', 'phone', 'email', 'city', 'gender', 'qualification',
        'employment_status', 'notes', 'status', 'admin_notes', 'ip', 'extra',
        'source', 'follow_up_at', 'invoice_no', 'attendance', 'coupon_code', 'steps', 'import_key',
        'national_id', 'birth_date', 'profile_done_at', 'name_en', 'nationality', 'postponed_at', 'postpone_offers',
        'payment_method', 'payment_receipt', 'payment_receipt_name',
    ];

    protected $casts = ['extra' => 'array', 'follow_up_at' => 'date', 'steps' => 'array', 'birth_date' => 'date', 'profile_done_at' => 'datetime', 'postponed_at' => 'datetime', 'postpone_offers' => 'array'];

    /** رابط إكمال البيانات بعد الدفع */
    public function profileUrl(): string
    {
        return route('profile.complete', $this->ensureTestToken());
    }

    /** هل نُفّذت خطوة من خطوات آلية التسجيل لهذا المتدرب؟ */
    public function stepDone(string $step): bool
    {
        if ($step === 'invoice' && filled($this->invoice_no)) {
            return true;
        }

        return ! empty($this->steps[$step]);
    }

    /** الجوال بصيغة 05XXXXXXXX إن أمكن (يقبل الأرقام العربية و 966) */
    public static function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', strtr($phone, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']));
        if (str_starts_with($digits, '009665')) {
            $digits = '0'.substr($digits, 5);
        } elseif (str_starts_with($digits, '9665')) {
            $digits = '0'.substr($digits, 3);
        } elseif (str_starts_with($digits, '5') && strlen($digits) === 9) {
            $digits = '0'.$digits;
        }

        return $digits ?: trim($phone);
    }

    /** رمز سري لرابط اختبار المتدرب (يُنشأ عند أول حاجة) */
    public function ensureTestToken(): string
    {
        if (! $this->test_token) {
            $this->forceFill(['test_token' => \Illuminate\Support\Str::random(40)])->save();
        }

        return $this->test_token;
    }

    public function program()
    {
        return $this->belongsTo(Program::class);
    }

    public function getPaymentLabelAttribute(): ?string
    {
        return $this->payment_method ? (self::PAYMENT_METHODS[$this->payment_method][0] ?? $this->payment_method) : null;
    }

    public function assessments()
    {
        return $this->hasMany(ProgramAssessment::class)->latest('id');
    }

    /**
     * يقسم الاسم إلى 4 أجزاء (الأول، الثاني، الثالث، الأخير) مع ضم «عبد/أبو/بن» لما بعدها.
     *
     * @return array{0:string,1:string,2:string,3:string}
     */
    public static function nameParts(?string $name): array
    {
        $words = preg_split('/\s+/u', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY);
        $parts = [];
        $glue = ['عبد', 'عبدال', 'أبو', 'ابو', 'أبا', 'بن', 'ابن', 'آل', 'ال', 'Abd', 'abd', 'Abdul', 'abdul', 'Al', 'al', 'El', 'el', 'Bin', 'bin', 'Abu', 'abu'];
        for ($i = 0; $i < count($words); $i++) {
            $w = $words[$i];
            while (in_array($w, $glue, true) && isset($words[$i + 1])) {
                $w .= ' '.$words[++$i];
            }
            $parts[] = $w;
        }
        $n = count($parts);
        if ($n === 0) {
            return ['', '', '', ''];
        }
        if ($n === 1) {
            return [$parts[0], '', '', ''];
        }
        if ($n === 2) {
            return [$parts[0], '', '', $parts[1]];
        }
        if ($n === 3) {
            return [$parts[0], $parts[1], '', $parts[2]];
        }

        return [$parts[0], $parts[1], implode(' ', array_slice($parts, 2, $n - 3)), $parts[$n - 1]];
    }

    /** المؤهل بصيغة ملف المؤسسة */
    public function getTvtcQualificationAttribute(): string
    {
        return match ($this->qualification) {
            'ثانوي أو أقل' => 'تعليم ثانوي',
            'دراسات عليا' => 'بكالوريوس',
            null, '' => '',
            default => $this->qualification,
        };
    }

    /** الجنسية، والافتراضي سعودي لمن هويته تبدأ بـ 1 */
    public function getNationalityLabelAttribute(): string
    {
        return (string) ($this->nationality ?: (str_starts_with((string) $this->national_id, '1') ? 'سعودي' : ''));
    }

    /** متابعات مستحقة اليوم أو متأخرة */
    public function scopeDueFollowUp(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN_STATUSES)
            ->whereNotNull('follow_up_at')
            ->where('follow_up_at', '<=', now()->toDateString());
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function getAttendanceLabelAttribute(): ?string
    {
        return $this->attendance ? (self::ATTENDANCE[$this->attendance] ?? $this->attendance) : null;
    }

    public function getIsOverdueAttribute(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true)
            && $this->follow_up_at !== null && $this->follow_up_at->lt(now()->startOfDay());
    }

    public function getWhatsappLinkAttribute(): string
    {
        return 'https://wa.me/'.preg_replace('/^0/', '966', preg_replace('/\D/', '', (string) $this->phone));
    }
}
