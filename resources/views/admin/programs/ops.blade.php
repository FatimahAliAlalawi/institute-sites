@extends('layouts.admin')

@section('title', 'تشغيل الدورة: '.$program->title)

@section('actions')
    @if ($currentAdmin->allows('course_attendance'))
        <a href="{{ route('admin.course-attendance.show', $program) }}" class="btn"><i class="fa-solid fa-clipboard-check"></i> التحضير</a>
        <a href="{{ route('admin.course-attendance.tests', $program) }}" class="btn"><i class="fa-solid fa-file-pen"></i> الاختبار القبلي والبعدي</a>
        <a href="{{ route('admin.course-attendance.assessments', $program) }}" class="btn"><i class="fa-solid fa-star-half-stroke"></i> تقييم المتدربين</a>
    @endif
    @if ($currentAdmin->allows('registrations'))<a href="{{ route('admin.registrations.index', ['program' => $program->id]) }}" class="btn"><i class="fa-solid fa-user-plus"></i> طلبات الدورة</a>@endif
    @if ($full)<a href="{{ route('admin.programs.edit', $program) }}" class="btn"><i class="fa-regular fa-pen-to-square"></i> بيانات الدورة</a>@endif
@endsection

@php
    $steps = \App\Models\Program::OPS_STEPS;
    $traineeSteps = \App\Models\Program::TRAINEE_STEPS;
    $total = $trainees->count();
    $staff = \App\Models\Admin::where('is_active', true)->get();
    $today = now()->startOfDay();
    $can = fn ($step) => $full || in_array($step, $mine, true);
    $phase = fn ($offset) => match (true) {
        $offset === null => 'عند كل تسجيل',
        $offset === 0 => 'يوم الدورة',
        $offset === -1 => 'قبل الدورة بيوم',
        default => 'قبل الدورة بـ '.abs($offset).' أيام',
    };
@endphp

@section('content')
    <div class="card" style="display:flex;gap:22px;flex-wrap:wrap;align-items:center">
        <div><div class="sub">تاريخ البدء</div><b>{{ $program->start_date?->translatedFormat('l j F Y') ?? 'غير محدد' }}</b></div>
        @if ($program->schedule_days)<div><div class="sub">الأيام</div><b>{{ $program->schedule_days }}</b></div>@endif
        @if ($program->schedule_time)<div><div class="sub">الوقت</div><b>{{ $program->schedule_time }}</b></div>@endif
        @if ($program->trainer_name)<div><div class="sub">المدرب</div><b>{{ $program->trainer_name }}</b></div>@endif
        <div><div class="sub">المتدربون</div><b>{{ $total }}{{ $program->seats ? ' من '.$program->seats : '' }}</b></div>
        @if ($sub = $program->subscriptionState())
            <div style="min-width:220px">
                <div class="sub">الاشتراك: {{ $sub['label'] }}@if ($sub['cycle']) — الدورة {{ $sub['cycle'] }}@endif</div>
                <b style="color:{{ ['upcoming' => '#1a56db', 'active' => '#16794a', 'ending' => '#b54708', 'ended' => '#b42318'][$sub['state']] }}">
                    {{ match ($sub['state']) { 'upcoming' => 'يبدأ '.$sub['start']->format('Y-m-d'), 'ended' => 'انتهى '.$sub['end']->format('Y-m-d'), default => 'باقي '.$sub['days_left'].' يوم (ينتهي '.$sub['end']->format('Y-m-d').')' } }}
                </b>
                <div style="height:6px;background:#eee;border-radius:9px;margin-top:4px"><div style="height:6px;border-radius:9px;width:{{ $sub['pct'] }}%;background:{{ $sub['state'] === 'ending' || $sub['state'] === 'ended' ? '#d92d20' : '#16794a' }}"></div></div>
            </div>
        @elseif ($full)
            <div class="sub">مدة الاشتراك غير محددة — <a href="{{ route('admin.programs.edit', $program) }}">حدّدها من بيانات الدورة</a></div>
        @endif
        @unless ($program->start_date)<div class="alert alert-error" style="margin:0">أضف تاريخ البدء في بيانات الدورة لتظهر مواعيد الخطوات.</div>@endunless
    </div>

    <form method="post" action="{{ route('admin.programs.ops.update', $program) }}">
        @csrf
        @unless ($full)
            <div class="alert alert-success">تقدر تؤشّر خطواتك وترسل رسائلها. توزيع المسؤولين وبيانات الدورة للإدارة.</div>
        @endunless

        <div class="card">
            <h2>آلية التسجيل — من لحظة التسجيل حتى يوم الدورة</h2>
            <div class="table-wrap">
                <table>
                    <tr><th>#</th><th>الخطوة</th><th>متى</th><th>المسؤول</th><th>الإنجاز</th></tr>
                    @php($lastPhase = '__')
                    @foreach ($steps as $key => [$title, $detail, $kind, $offset])
                        @php($due = $program->opsDue($key))
                        @php($doneCount = $kind === 'trainee' ? ($key === 'register' ? $total : $trainees->filter(fn ($t) => $t->stepDone($key))->count()) : null)
                        @php($complete = $kind === 'course' ? (bool) $program->opsCourseDone($key) : ($total > 0 && $doneCount === $total))
                        @php($late = $due && $due->lt($today) && ! $complete && ($kind === 'course' || $total > 0))
                        @if ($phase($offset) !== $lastPhase)
                            <tr><td colspan="5" style="background:#f6f5fb;font-weight:700">
                                {{ $offset === null ? '⏱ ' : ($offset === 0 ? '🌟 ' : ($offset === -1 ? '🌙 ' : '⏰ ')) }}{{ $phase($offset) }}
                                @if ($due)<span class="sub">— {{ $due->translatedFormat('l j F') }}</span>@endif
                            </td></tr>
                            @php($lastPhase = $phase($offset))
                        @endif
                        <tr @if ($late) style="background:#fdecec" @elseif (! $full && $can($key)) style="background:#f2fbf5" @endif>
                            <td><b>{{ str_pad($loop->iteration, 2, '0', STR_PAD_LEFT) }}</b></td>
                            <td><b>{{ $title }}</b><div class="sub">{{ $detail }}</div></td>
                            <td class="sub" style="white-space:nowrap">{{ $due ? $due->format('Y-m-d') : 'مع كل متدرب' }}@if ($late)<div style="color:#b42318;font-weight:700">متأخرة</div>@endif</td>
                            <td>
                                @if ($full)
                                    <input type="text" name="assignees[{{ $key }}]" value="{{ old("assignees.$key", $program->opsAssignees($key)) }}" placeholder="اسم المسؤول" style="min-width:170px">
                                @else
                                    <b>{{ $program->opsAssignees($key) ?: '—' }}</b>
                                @endif
                                @php($linked = $staff->filter(fn ($a) => \App\Support\TaskBoard::matches($a, $program->opsAssignees($key))))
                                <div class="sub">@if ($linked->isNotEmpty())<i class="fa-solid fa-link"></i> {{ $linked->pluck('name')->join('، ') }}@elseif ($program->opsAssignees($key))<span style="color:#b54708">غير مربوط بحساب</span>@endif</div>
                            </td>
                            <td style="white-space:nowrap">
                                @if ($kind === 'course')
                                    @php($d = $program->opsCourseDone($key))
                                    <label style="display:flex;gap:6px;align-items:center"><input type="checkbox" name="done[{{ $key }}]" value="1" @checked($d) @disabled(! $can($key))> تم</label>
                                    @if ($d)<div class="sub">{{ $d['by'] ?? '' }} — {{ $d['at'] ?? '' }}</div>@endif
                                @elseif ($total === 0)
                                    <span class="sub">لا متدربين بعد</span>
                                @else
                                    <span class="badge {{ $complete ? 'b-on' : 'b-new' }}">{{ $doneCount }} من {{ $total }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </table>
            </div>
            @if ($full)
            <div class="form-grid" style="margin-top:14px">
                <div class="field">
                    <label for="group_link">رابط مجموعة الدورة (واتساب)</label>
                    <input type="url" id="group_link" name="group_link" value="{{ old('group_link', $program->group_link) }}" dir="ltr" placeholder="https://chat.whatsapp.com/...">
                    <div class="hint">يُرسل في خطوة «الإضافة لمجموعة الدورة».</div>
                </div>
                <div class="field checks" style="align-self:end">
                    <label><input type="checkbox" name="save_default" value="1"> احفظ أسماء المسؤولين كافتراضي لكل الدورات</label>
                    <div class="hint">اكتب الأسماء كما في حسابات الموظفين حتى تظهر المهمة في «مهامي» عند كل موظف. «غير مربوط بحساب» يعني ما فيه حساب بهذا الاسم.</div>
                </div>
            </div>
            @endif
        </div>

        <div class="card">
            <h2>متابعة كل متدرب وإرسال الرسائل</h2>
            @if ($trainees->isEmpty())
                <div class="empty">لا يوجد متدربون مقبولون في هذه الدورة بعد. المتدرب يظهر هنا لما تكون حالته «مقبول (سجّل ودفع)»، أو @if ($currentAdmin->allows('course_attendance'))<a href="{{ route('admin.course-attendance.show', $program) }}#import">أضفهم دفعة واحدة من Excel</a>@else أضفهم من Excel في صفحة التحضير @endif.</div>
            @else
                @php($msgTypes = \App\Support\TraineeMessages::TYPES)
                @php($cols = array_merge(array_combine($traineeSteps, array_map(fn ($s) => $steps[$s][0], $traineeSteps)), \App\Models\Program::AFTER_STEPS))
                <p class="sub" style="margin-top:0">
                    <i class="fa-brands fa-whatsapp" style="color:#128C7E"></i> يفتح واتساب والرسالة مكتوبة جاهزة، وتنحفظ الخطوة كمنفّذة.
                    @if (\App\Support\MailSettings::configured())
                        · <i class="fa-regular fa-envelope"></i> أزرار الإيميل أسفل الجدول ترسل لكل من لم تصله الرسالة.
                    @else
                        · لتفعيل الإرسال بالإيميل: <a href="{{ route('admin.settings.edit') }}#mail">الإعدادات ← البريد الإلكتروني</a>.
                    @endif
                </p>
                <div class="table-wrap">
                    <table>
                        <tr>
                            <th>المتدرب</th>
                            @foreach ($cols as $s => $label)
                                <th style="text-align:center;font-size:12px">{{ isset($steps[$s]) ? str_pad(array_search($s, array_keys($steps)) + 1, 2, '0', STR_PAD_LEFT) : '+' }}<br>{{ $label }}</th>
                            @endforeach
                        </tr>
                        @foreach ($trainees as $t)
                            <tr>
                                <td>
                                    @if ($currentAdmin->allows('registrations'))<a href="{{ route('admin.registrations.show', $t) }}"><b>{{ $t->name }}</b></a>@else<b>{{ $t->name }}</b>@endif
                                    <div class="sub" dir="ltr" style="text-align:right">{{ $t->phone }} @if ($t->invoice_no)· {{ $t->invoice_no }}@endif</div>
                                    @if ($t->payment_method)<div class="sub"><i class="fa-solid {{ \App\Models\Registration::PAYMENT_METHODS[$t->payment_method][1] ?? 'fa-money-bill' }}"></i> {{ $t->payment_label }}@if ($t->payment_receipt && $currentAdmin->allows('registrations')) · <a href="{{ route('admin.registrations.receipt', $t) }}" target="_blank" rel="noopener">الإيصال</a>@endif</div>@endif
                                    @unless ($t->email)<div class="sub" style="color:#b54708">بدون بريد</div>@endunless
                                    @php($miss = \App\Support\TvtcExport::missing($t))
                                    @if ($miss)<div class="sub" style="color:#b54708" title="ناقص لملف المؤسسة: {{ implode('، ', $miss) }}">البيانات ناقصة ({{ count($miss) }})</div>@endif
                                    @php($att = \App\Models\ProgramAttendance::summaryFor($t, $program))
                                    @if ($att['cert'] !== 'ok')<span class="badge {{ \App\Models\ProgramAttendance::CERT_LABELS[$att['cert']][1] }}" title="غياب {{ $att['missed'] }} من {{ $att['total'] }}">{{ \App\Models\ProgramAttendance::CERT_LABELS[$att['cert']][0] }}</span>@endif
                                </td>
                                @foreach ($cols as $s => $label)
                                    <td style="text-align:center;white-space:nowrap">
                                        @if ($s === 'invoice')
                                            <input type="text" name="invoice[{{ $t->id }}]" value="{{ $t->invoice_no }}" placeholder="رقم الفاتورة" maxlength="60" dir="ltr" style="width:110px;padding:4px 6px" @disabled(! $can('invoice')) title="{{ $t->steps['invoice']['by'] ?? '' }} {{ $t->steps['invoice']['at'] ?? '' }}">
                                        @else
                                        <input type="checkbox" id="cb-{{ $t->id }}-{{ $s }}" name="steps[{{ $t->id }}][{{ $s }}]" value="1" @checked($t->stepDone($s)) @disabled(! $can($s)) title="{{ $t->steps[$s]['by'] ?? '' }} {{ $t->steps[$s]['at'] ?? '' }}">
                                        @if (isset($msgTypes[$s]) && $can($s) && \App\Support\TraineeMessages::available($s, $program))
                                            <a href="{{ \App\Support\TraineeMessages::whatsappUrl($t, \App\Support\TraineeMessages::render($s, $t, $program)) }}" target="_blank" rel="noopener" class="wa-send" data-reg="{{ $t->id }}" data-type="{{ $s }}" title="إرسال «{{ $msgTypes[$s][0] }}» واتساب" style="color:#128C7E;margin-inline-start:4px"><i class="fa-brands fa-whatsapp"></i></a>
                                        @endif
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </table>
                </div>
                <p class="sub">مرّر المؤشر على أي علامة لترى من نفّذها ومتى. «إنشاء الفاتورة» = اكتب رقم الفاتورة في خانته واحفظ. «إكمال البيانات» يُرسل تلقائيًا بالإيميل يوم بداية الدورة، وواتساب بضغطة على <i class="fa-brands fa-whatsapp"></i>. أي نقص في الرسائل (رابط المجموعة، الأيام، الوقت) يظهر «—»، فأكمله في بيانات الدورة قبل الإرسال.</p>
            @endif
        </div>

        <div class="form-foot sticky-foot">
            <button type="submit" class="btn btn-primary"><i class="fa-regular fa-floppy-disk"></i> حفظ</button>
        </div>
    </form>

    @if ($trainees->isNotEmpty() && \App\Support\MailSettings::configured())
        <div class="card">
            <h2><i class="fa-regular fa-envelope"></i> إرسال بالإيميل</h2>
            <p class="sub" style="margin-top:0">يرسل الرسالة لكل متدرب عنده بريد ولم تُنفّذ له الخطوة بعد، ويؤشّرها تلقائيًا. «تقرير الحضور» يُرسل للجميع في كل مرة.</p>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                @foreach (\App\Support\TraineeMessages::TYPES as $type => [$label])
                    @continue(in_array($type, \App\Support\TraineeMessages::SPECIAL, true) || ! \App\Support\TraineeMessages::available($type, $program) || ! $can($type))
                    <form method="post" action="{{ route('admin.programs.ops.email', $program) }}" onsubmit="return confirm('إرسال «{{ $label }}» بالإيميل؟')">
                        @csrf
                        <input type="hidden" name="type" value="{{ $type }}">
                        <button class="btn btn-sm">{{ $label }}</button>
                    </form>
                @endforeach
            </div>
        </div>
    @endif

    @if ($trainees->isNotEmpty() || $program->tvtc_file)
        @php($canTvtc = $can('tvtc'))
        @php($incomplete = $trainees->filter(fn ($t) => \App\Support\TvtcExport::missing($t)))
        <div class="card" id="tvtc">
            <h2><i class="fa-solid fa-building-columns"></i> ملف المؤسسة العامة للتدريب التقني والمهني</h2>
            <p class="sub" style="margin-top:0">يُصدَّر بنفس قالب المؤسسة وترتيب أعمدتها (رقم الهوية، الاسم الأول… الأخير، تاريخ الميلاد m/d/Y، النوع، الجنسية، المؤهل، البريد، الجوال، الاسم بالإنجليزي). بيانات المتدرب تأتي من رابط «إكمال البيانات».</p>
            @if ($incomplete->isNotEmpty())
                <div class="alert alert-error">
                    <b>{{ $incomplete->count() }} من {{ $trainees->count() }} بياناتهم ناقصة</b> — أرسل لهم «رابط إكمال البيانات» قبل التصدير:
                    <ul style="margin:6px 0 0;padding-inline-start:1.2em">
                        @foreach ($incomplete as $t)
                            <li>{{ $t->name ?: $t->phone }}: <span class="sub">{{ implode('، ', \App\Support\TvtcExport::missing($t)) }}</span>
                                <a href="{{ \App\Support\TraineeMessages::whatsappUrl($t, \App\Support\TraineeMessages::render('profile', $t, $program)) }}" target="_blank" rel="noopener" style="color:#128C7E" title="إرسال رابط إكمال البيانات واتساب"><i class="fa-brands fa-whatsapp"></i></a></li>
                        @endforeach
                    </ul>
                </div>
            @endif
            <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:end">
                @if ($canTvtc && $trainees->isNotEmpty())
                    <a href="{{ route('admin.programs.ops.tvtc', $program) }}" class="btn btn-primary"><i class="fa-solid fa-file-excel"></i> تصدير ملف المؤسسة ({{ $trainees->count() }})</a>
                @endif
                @if ($program->tvtc_file)
                    <a href="{{ route('admin.programs.ops.tvtc-file.download', $program) }}" class="btn"><i class="fa-solid fa-file-arrow-down"></i> {{ $program->tvtc_file_name }}</a>
                    <span class="sub">رُفع {{ $program->tvtc_uploaded_at?->format('Y-m-d H:i') }} — {{ $program->tvtc_uploaded_by }}</span>
                @endif
            </div>
            @if ($canTvtc)
                <form method="post" enctype="multipart/form-data" action="{{ route('admin.programs.ops.tvtc-file', $program) }}" style="display:flex;gap:8px;flex-wrap:wrap;align-items:end;margin-top:12px">
                    @csrf
                    <div class="field" style="margin:0"><label for="tvtc_file">{{ $program->tvtc_file ? 'استبدال ملف المؤسسة المرفوع' : 'رفع ملف المؤسسة (بعد الإضافة أو ملف المؤسسة المعتمد)' }}</label>
                        <input type="file" id="tvtc_file" name="tvtc_file" accept=".xlsx,.xls,.csv,.pdf,.jpg,.jpeg,.png" required></div>
                    <button class="btn"><i class="fa-solid fa-upload"></i> رفع</button>
                </form>
            @endif
        </div>
    @endif

    @if ($postponed->isNotEmpty())
        <div class="card" id="postponed">
            <h2><i class="fa-regular fa-clock"></i> مؤجّلون ينتظرون دورة من نفس التصنيف ({{ $postponed->count() }})</h2>
            <p class="sub" style="margin-top:0">متدربون أجّلوا تسجيلهم في دورة من تصنيف «{{ $program->category_label }}». ذكّرهم بهذه الدورة برسالة جاهزة، ولما يوافق أحدهم افتح طلبه وانقله لهذه الدورة واكتب رقم الفاتورة.</p>
            <div class="table-wrap"><table>
                <tr><th>الاسم</th><th>الجوال</th><th>أجّل من</th><th>تاريخ التأجيل</th><th>التذكير بهذه الدورة</th><th></th></tr>
                @foreach ($postponed as $r)
                    @php($offer = $r->postpone_offers[$program->id] ?? null)
                    <tr>
                        <td>@if ($currentAdmin->allows('registrations'))<a href="{{ route('admin.registrations.show', $r) }}"><b>{{ $r->name ?: '—' }}</b></a>@else<b>{{ $r->name ?: '—' }}</b>@endif</td>
                        <td dir="ltr" style="text-align:right">{{ $r->phone }}</td>
                        <td>{{ $r->program?->title ?? 'بدون دورة محددة' }}</td>
                        <td class="sub">{{ $r->postponed_at?->format('Y-m-d') ?? '—' }}</td>
                        <td id="po-{{ $r->id }}">@if ($offer)<span class="badge b-on">تم</span> <span class="sub">{{ $offer['by'] }} — {{ $offer['at'] }}</span>@else<span class="badge b-new">لم يُذكَّر</span>@endif</td>
                        <td><a href="{{ \App\Support\TraineeMessages::whatsappUrl($r, \App\Support\TraineeMessages::render('postponed', $r, $program)) }}" target="_blank" rel="noopener" class="btn btn-sm po-send" data-reg="{{ $r->id }}" style="color:#128C7E"><i class="fa-brands fa-whatsapp"></i> تذكير</a></td>
                    </tr>
                @endforeach
            </table></div>
            @if (\App\Support\MailSettings::configured())
                <form method="post" action="{{ route('admin.programs.ops.postponed-email', $program) }}" style="margin-top:10px" onsubmit="return confirm('إرسال تذكير هذه الدورة بالإيميل لكل مؤجّل لم يُذكَّر بها؟')">
                    @csrf
                    <button class="btn btn-sm"><i class="fa-regular fa-envelope"></i> إرسال التذكير بالإيميل لمن لم يُذكَّر</button>
                </form>
            @endif
        </div>
    @endif

    <script>
        document.querySelectorAll('.po-send').forEach(function (a) {
            a.addEventListener('click', function () {
                var fd = new FormData();
                fd.append('_token', '{{ csrf_token() }}');
                fd.append('registration_id', a.dataset.reg);
                fetch('{{ route('admin.programs.ops.postponed-mark', $program) }}', {method: 'POST', body: fd, headers: {'Accept': 'application/json'}});
                var cell = document.getElementById('po-' + a.dataset.reg);
                if (cell) cell.innerHTML = '<span class="badge b-on">تم</span>';
            });
        });
        document.querySelectorAll('.wa-send').forEach(function (a) {
            a.addEventListener('click', function () {
                var cb = document.getElementById('cb-' + a.dataset.reg + '-' + a.dataset.type);
                if (cb) cb.checked = true;
                var fd = new FormData();
                fd.append('_token', '{{ csrf_token() }}');
                fd.append('registration_id', a.dataset.reg);
                fd.append('type', a.dataset.type);
                fetch('{{ route('admin.programs.ops.mark', $program) }}', {method: 'POST', body: fd, headers: {'Accept': 'application/json'}});
            });
        });
    </script>
@endsection
