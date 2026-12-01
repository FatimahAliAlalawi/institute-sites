<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Program;
use App\Models\Registration;
use App\Models\Setting;
use App\Support\MailSettings;
use App\Support\TraineeMessages;
use App\Support\TvtcExport;
use App\Support\Uploader;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** تشغيل الدورة: خطوات «آلية التسجيل» بالمسؤولين والمواعيد، وما نُفّذ لكل متدرب */
class OpsController extends Controller
{
    public function show(Request $request, Program $program)
    {
        [, $full, $mine] = $this->access($request, $program);
        $trainees = $program->registrations()->whereIn('status', Registration::SEAT_STATUSES)->orderBy('name')->get();
        $postponed = $this->postponed($program);

        return view('admin.programs.ops', compact('program', 'trainees', 'full', 'mine', 'postponed'));
    }

    /** المؤجّلون الذين ينتظرون دورة من نفس تصنيف هذه الدورة (أو بلا دورة محددة) */
    protected function postponed(Program $program)
    {
        if ($program->start_date && $program->start_date->lt(now()->subDays(14)->startOfDay())) {
            return collect();
        }

        return Registration::with('program')->where('status', 'postponed')
            ->where(fn ($q) => $q->whereNull('program_id')
                ->orWhereHas('program', fn ($p) => $p->where('category', $program->category)->whereKeyNot($program->id)))
            ->orderBy('postponed_at')->get();
    }

    /**
     * من يفتح الصفحة: صاحب صلاحية البرامج يعدّل كل شيء، والموظف المسند له خطوة يعدّل خطواته فقط.
     *
     * @return array{0: ?Admin, 1: bool, 2: array<int,string>}
     */
    protected function access(Request $request, Program $program): array
    {
        $admin = Admin::with('role')->find($request->session()->get('admin_id'));
        $full = (bool) $admin?->allows('programs');
        $mine = $admin ? array_values(array_filter(array_keys(Program::OPS_STEPS), fn ($s) => \App\Support\TaskBoard::matches($admin, $program->opsAssignees($s)))) : [];
        abort_unless($full || $mine, 403, 'ما لك مهام في هذه الدورة.');

        return [$admin, $full, $mine];
    }

    public function update(Request $request, Program $program)
    {
        $request->validate([
            'assignees' => 'array',
            'assignees.*' => 'nullable|string|max:190',
            'done' => 'array',
            'steps' => 'array',
            'group_link' => 'nullable|url|max:255',
        ]);

        [$admin, $full, $mine] = $this->access($request, $program);
        $by = $admin?->name ?: $admin?->username;
        $stamp = ['at' => now()->format('Y-m-d H:i'), 'by' => $by];

        $ops = $program->ops ?? [];

        // المسؤولون (للإدارة فقط)
        $assignees = $ops['assignees'] ?? [];
        foreach ($full ? array_keys(Program::OPS_STEPS) : [] as $step) {
            $assignees[$step] = trim((string) $request->input("assignees.$step", ''));
        }
        $ops['assignees'] = $assignees;
        if ($full && $request->boolean('save_default')) {
            Setting::put(['ops_assignees' => json_encode($assignees, JSON_UNESCAPED_UNICODE)]);
        }

        // خطوات الدورة (مرة واحدة)
        $done = $ops['done'] ?? [];
        foreach (Program::OPS_STEPS as $step => [, , $kind]) {
            if ($kind !== 'course' || (! $full && ! in_array($step, $mine, true))) {
                continue;
            }
            if ($request->boolean("done.$step")) {
                $done[$step] ??= $stamp;
            } else {
                unset($done[$step]);
            }
        }
        $ops['done'] = $done;

        $program->forceFill(['ops' => $ops, 'group_link' => $full ? ($request->input('group_link') ?: null) : $program->group_link])->save();

        // خطوات كل متدرب
        $checked = (array) $request->input('steps', []);
        $invoices = (array) $request->input('invoice', []);
        $canInvoice = $full || in_array('invoice', $mine, true);
        $trainees = $program->registrations()->whereIn('status', Registration::SEAT_STATUSES)->get();
        foreach ($trainees as $t) {
            $steps = $t->steps ?? [];
            // إنشاء الفاتورة = كتابة رقمها
            if ($canInvoice && array_key_exists($t->id, $invoices)) {
                $no = mb_substr(trim((string) $invoices[$t->id]), 0, 60);
                if ($no !== (string) $t->invoice_no) {
                    $t->invoice_no = $no !== '' ? $no : null;
                    if ($no !== '') {
                        $steps['invoice'] = $stamp;
                    } else {
                        unset($steps['invoice']);
                    }
                }
            }
            foreach (array_merge(Program::TRAINEE_STEPS, array_keys(Program::AFTER_STEPS)) as $step) {
                if ($step === 'invoice' || (! $full && ! in_array($step, $mine, true))) {
                    continue;
                }
                if (! empty($checked[$t->id][$step])) {
                    $steps[$step] ??= $stamp;
                } else {
                    unset($steps[$step]);
                }
            }
            $t->forceFill(['steps' => $steps ?: null])->save();
        }

        return back()->with('status', 'تم حفظ تشغيل الدورة.');
    }

    /** إرسال رسالة بالإيميل لكل متدرب لم تُنفّذ له الخطوة بعد */
    public function email(Request $request, Program $program)
    {
        [, $full, $mine] = $this->access($request, $program);
        $type = $request->validate(['type' => ['required', Rule::in(array_diff(array_keys(TraineeMessages::TYPES), TraineeMessages::SPECIAL))]])['type'];
        abort_unless($full || in_array($type, $mine, true), 403);

        if (! TraineeMessages::available($type, $program)) {
            return back()->withErrors(['type' => 'الاختبار مغلق. افتحه أولًا من «الاختبار القبلي والبعدي» ثم أرسل الرابط.']);
        }
        if (! MailSettings::configured()) {
            return back()->withErrors(['type' => 'إعدادات البريد غير مكتملة: الإعدادات ← البريد الإلكتروني.']);
        }

        $sent = 0;
        $noEmail = 0;
        $failed = 0;
        foreach ($program->seatRegistrations()->get() as $t) {
            if ($t->stepDone($type) && $type !== 'attendance') {
                continue;
            }
            if (! filled($t->email)) {
                $noEmail++;
                continue;
            }
            try {
                TraineeMessages::email($type, $t, $program);
                $steps = $t->steps ?? [];
                $steps[$type] = ['at' => now()->format('Y-m-d H:i'), 'by' => 'إيميل'];
                $t->forceFill(['steps' => $steps])->save();
                $sent++;
            } catch (\Throwable $e) {
                report($e);
                $failed++;
            }
        }

        $msg = 'أُرسلت «'.TraineeMessages::TYPES[$type][0].'» بالإيميل إلى '.$sent.' متدرب.';
        if ($noEmail) {
            $msg .= ' '.$noEmail.' بدون بريد: أرسل لهم واتساب.';
        }
        if ($failed) {
            $msg .= ' تعذّر الإرسال لـ '.$failed.'، راجع إعدادات البريد.';
        }

        return back()->with('status', $msg);
    }

    /** تأشير الخطوة عند فتح رسالة واتساب جاهزة من الصفحة */
    public function mark(Request $request, Program $program)
    {
        $data = $request->validate([
            'registration_id' => 'required|integer',
            'type' => ['required', Rule::in(array_diff(array_keys(TraineeMessages::TYPES), TraineeMessages::SPECIAL))],
        ]);
        [$admin, $full, $mine] = $this->access($request, $program);
        abort_unless($full || in_array($data['type'], $mine, true), 403);
        $t = $program->seatRegistrations()->findOrFail($data['registration_id']);
        $steps = $t->steps ?? [];
        $steps[$data['type']] = ['at' => now()->format('Y-m-d H:i'), 'by' => ($admin?->name ?: 'موظف').' (واتساب)'];
        $t->forceFill(['steps' => $steps])->save();

        return response()->json(['ok' => true]);
    }

    /** ملف المؤسسة: نفس قالب المؤسسة وترتيب أعمدتها، لكل متدربي الدورة */
    public function tvtcExport(Request $request, Program $program)
    {
        [, $full, $mine] = $this->access($request, $program);
        abort_unless($full || in_array('tvtc', $mine, true), 403);
        abort_unless(class_exists(\ZipArchive::class), 500, 'إضافة ZipArchive غير مفعلة في PHP على الاستضافة.');
        $trainees = $program->seatRegistrations()->orderBy('name')->get();
        $path = TvtcExport::build($program, $trainees);
        $name = 'trainee-registration-'.$program->id.'-'.now()->format('Y-m-d').'.xlsx';

        return response()->download($path, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }

    /** رفع ملف المؤسسة (بعد الإضافة أو كما أرسلته المؤسسة) */
    public function tvtcUpload(Request $request, Program $program)
    {
        [$admin, $full, $mine] = $this->access($request, $program);
        abort_unless($full || in_array('tvtc', $mine, true), 403);
        $request->validate(['tvtc_file' => 'required|file|max:20480|mimes:xlsx,xls,csv,pdf,jpg,jpeg,png'], [
            'tvtc_file.mimes' => 'الملف لازم يكون Excel أو PDF أو صورة.',
            'tvtc_file.max' => 'حجم الملف أكبر من 20 ميجا.',
        ], ['tvtc_file' => 'ملف المؤسسة']);
        $file = $request->file('tvtc_file');
        Uploader::delete($program->tvtc_file);
        $program->forceFill([
            'tvtc_file_name' => mb_substr($file->getClientOriginalName(), 0, 200),
            'tvtc_file' => Uploader::storePrivate($file, 'tvtc'),
            'tvtc_uploaded_at' => now(),
            'tvtc_uploaded_by' => $admin?->name ?: $admin?->username,
        ])->save();

        return back()->with('status', 'تم رفع ملف المؤسسة.');
    }

    public function tvtcDownload(Request $request, Program $program)
    {
        $this->access($request, $program);
        $path = $program->tvtc_file ? Uploader::privatePath($program->tvtc_file) : null;
        abort_unless($path, 404);

        return response()->download($path, $program->tvtc_file_name ?: basename($path));
    }

    /** إرسال تذكير المؤجّلين بالإيميل (لمن لم يُذكَّر بهذه الدورة) */
    public function postponedEmail(Request $request, Program $program)
    {
        $this->access($request, $program);
        if (! MailSettings::configured()) {
            return back()->withErrors(['type' => 'إعدادات البريد غير مكتملة: الإعدادات ← البريد الإلكتروني.']);
        }
        $sent = 0;
        $noEmail = 0;
        foreach ($this->postponed($program) as $r) {
            if (isset($r->postpone_offers[$program->id])) {
                continue;
            }
            if (! filled($r->email)) {
                $noEmail++;
                continue;
            }
            try {
                MailSettings::apply();
                \Illuminate\Support\Facades\Mail::to($r->email, $r->name)->send(new \App\Mail\TraineeMessage(
                    TraineeMessages::subject('postponed', $program), TraineeMessages::render('postponed', $r, $program)));
                $this->offer($r, $program, 'إيميل');
                $sent++;
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return back()->with('status', 'أُرسل تذكير الدورة الجديدة بالإيميل إلى '.$sent.' مؤجّل.'.($noEmail ? ' '.$noEmail.' بدون بريد: أرسل لهم واتساب.' : ''));
    }

    /** تأشير تذكير المؤجّل عند فتح رسالة واتساب الجاهزة */
    public function postponedMark(Request $request, Program $program)
    {
        [$admin] = $this->access($request, $program);
        $id = (int) $request->validate(['registration_id' => 'required|integer'])['registration_id'];
        $r = $this->postponed($program)->firstWhere('id', $id);
        abort_unless($r, 404);
        $this->offer($r, $program, ($admin?->name ?: 'موظف').' (واتساب)');

        return response()->json(['ok' => true]);
    }

    protected function offer(Registration $r, Program $program, string $by): void
    {
        $offers = $r->postpone_offers ?? [];
        $offers[$program->id] = ['at' => now()->format('Y-m-d H:i'), 'by' => $by];
        $r->forceFill(['postpone_offers' => $offers])->save();
    }
}
