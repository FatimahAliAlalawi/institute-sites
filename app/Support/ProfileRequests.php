<?php

namespace App\Support;

use App\Models\Registration;

/**
 * رسالة «أكمل بياناتك» تُرسل تلقائيًا بالإيميل يوم بداية الدورة (للمقبولين)، مرة واحدة لكل متدرب.
 * من ليس عنده بريد تظهر رسالته جاهزة للواتساب بضغطة في «تشغيل الدورة» وصفحة الطلب.
 */
class ProfileRequests
{
    public static function send(Registration $r): bool
    {
        if ($r->profile_done_at || $r->stepDone('profile') || ! filled($r->email) || ! $r->program
            || ! in_array($r->status, Registration::SEAT_STATUSES, true) || ! MailSettings::configured()
            || ! static::due($r)) {
            return false;
        }
        try {
            TraineeMessages::email('profile', $r, $r->program);
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
        $steps = $r->steps ?? [];
        $steps['profile'] = ['at' => now()->format('Y-m-d H:i'), 'by' => 'إيميل تلقائي'];
        $r->forceFill(['steps' => $steps])->save();

        return true;
    }

    /** وقت الإرسال: من يوم بداية الدورة (ومن 7 صباحًا في يوم البداية) */
    public static function due(Registration $r): bool
    {
        $start = $r->program?->start_date;
        if (! $start) {
            return false;
        }

        return $start->lt(now()->startOfDay()) || ($start->isToday() && now()->hour >= 7);
    }

    /** لكل متدرب بدأت دورته ولم تصله الرسالة (خلال 30 يومًا من البداية) */
    public static function sweep(): int
    {
        $n = 0;
        Registration::with('program')->whereIn('status', Registration::SEAT_STATUSES)
            ->whereNull('profile_done_at')->whereNotNull('email')->where('email', '!=', '')
            ->whereHas('program', fn ($q) => $q->whereDate('start_date', '<=', now()->toDateString())->whereDate('start_date', '>=', now()->subDays(30)->toDateString()))
            ->limit(100)->get()
            ->each(function (Registration $r) use (&$n) {
                $n += static::send($r) ? 1 : 0;
            });

        return $n;
    }
}
