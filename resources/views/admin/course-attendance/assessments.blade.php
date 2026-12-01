@extends('layouts.admin')

@section('title', 'تقييم المتدربين: '.$program->title)

@section('actions')
    <a href="{{ route('admin.course-attendance.show', $program) }}" class="btn"><i class="fa-solid fa-clipboard-check"></i> التحضير</a>
    <a href="{{ route('admin.course-attendance.tests', $program) }}" class="btn"><i class="fa-solid fa-file-pen"></i> الاختبار القبلي والبعدي</a>
    <a href="{{ route('admin.course-attendance.files', $program) }}" class="btn"><i class="fa-solid fa-folder-open"></i> الخطط والتقارير</a>
@endsection

@php
    $kinds = \App\Models\ProgramAssessment::KINDS;
    $levels = \App\Models\ProgramAssessment::LEVELS;
    $sub = $program->subscriptionState();
@endphp

@section('content')
    <div class="card" style="display:flex;gap:22px;flex-wrap:wrap;align-items:center">
        <div><div class="sub">المتدربون</div><b>{{ $trainees->count() }}</b></div>
        @foreach ($kinds as $k => $label)
            <div><div class="sub">{{ $label }}</div><b>{{ $assessments->flatten()->where('kind', $k)->count() }}</b></div>
        @endforeach
        @if ($sub)
            <div><div class="sub">الاشتراك ({{ $sub['label'] }})</div><b>{{ $sub['state'] === 'ended' ? 'انتهى' : 'باقي '.$sub['days_left'].' يوم' }}</b>@if ($sub['cycle'])<span class="sub"> — الدورة {{ $sub['cycle'] }}</span>@endif</div>
        @endif
    </div>

    <p class="sub">لكل متدرب: اختبار شهري، اختبار منتصف المدة، أو تقييم فردي. اكتب الدرجة أو ارفع ورقة الاختبار أو اكتب التقييم أو اختر النجوم (أو كلها). المتدرب يشوف الدرجة والنجوم والتقييم المكتوب في رابطه الخاص، والملفات للإدارة والمدرب فقط.</p>

    @if ($errors->any())
        <div class="alert alert-error">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    @forelse ($trainees as $t)
        @php($list = $assessments->get($t->id, collect()))
        <div class="card" id="t{{ $t->id }}">
            <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center">
                <div>
                    <b style="font-size:16px">{{ $t->name }}</b>
                    <span class="sub" dir="ltr">{{ $t->phone }}</span>
                </div>
                <div style="display:flex;gap:6px;flex-wrap:wrap">
                    @foreach ($kinds as $k => $label)
                        @php($n = $list->where('kind', $k)->count())
                        <span class="badge {{ $n ? 'b-on' : 'b-off' }}">{{ $label }}: {{ $n }}</span>
                    @endforeach
                </div>
            </div>

            @if ($list->isNotEmpty())
                <div class="table-wrap" style="margin-top:10px"><table>
                    <tr><th>النوع</th><th>العنوان</th><th>الدرجة</th><th>المستوى</th><th>التقييم المكتوب</th><th>الملف</th><th>بواسطة</th><th></th></tr>
                    @foreach ($list as $a)
                        <tr>
                            <td>{{ $a->kind_label }}</td>
                            <td>{{ $a->title ?: '—' }}</td>
                            <td dir="ltr" style="text-align:right">{{ $a->score_label ?? '—' }}</td>
                            <td>@if ($a->rating)<span style="color:#e3a008;letter-spacing:1px">{{ $a->stars }}</span> <span class="sub">{{ $a->level_label }}</span>@else — @endif</td>
                            <td style="max-width:320px;white-space:pre-line">{{ $a->comment ?: '—' }}</td>
                            <td>@if ($a->path)<a href="{{ route('admin.course-attendance.assessments.download', [$program, $a]) }}"><i class="fa-solid fa-file-arrow-down"></i> {{ \Illuminate\Support\Str::limit($a->original_name, 24) }}</a>@else — @endif</td>
                            <td class="sub">{{ $a->admin_name }}<br>{{ $a->created_at->format('Y-m-d') }}</td>
                            <td>
                                @if (! $admin?->isTrainerOnly() || $a->admin_id === $admin->id)
                                    <form method="post" action="{{ route('admin.course-attendance.assessments.destroy', [$program, $a]) }}" data-confirm="حذف هذا التقييم؟">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-danger" title="حذف"><i class="fa-regular fa-trash-can"></i></button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </table></div>
            @endif

            <details style="margin-top:10px" @if ($open === $t->id && $errors->any()) open @endif>
                <summary class="btn btn-sm" style="display:inline-flex"><i class="fa-solid fa-plus"></i>&nbsp;إضافة اختبار أو تقييم</summary>
                <form method="post" enctype="multipart/form-data" action="{{ route('admin.course-attendance.assessments.store', $program) }}" style="margin-top:12px">
                    @csrf
                    <input type="hidden" name="registration_id" value="{{ $t->id }}">
                    <div class="form-grid">
                        <div class="field">
                            <label>النوع</label>
                            <select name="kind" required>
                                @foreach ($kinds as $k => $label)
                                    <option value="{{ $k }}" @selected(old('registration_id') == $t->id && old('kind') === $k)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="field">
                            <label>العنوان (اختياري)</label>
                            <input type="text" name="title" maxlength="120" placeholder="مثل: الشهر الأول" value="{{ old('registration_id') == $t->id ? old('title') : '' }}">
                        </div>
                        <div class="field">
                            <label>الدرجة</label>
                            <div style="display:flex;gap:6px;align-items:center">
                                <input type="number" name="score" step="0.25" min="0" max="1000" style="width:110px" value="{{ old('registration_id') == $t->id ? old('score') : '' }}">
                                <span>من</span>
                                <input type="number" name="max_score" step="0.25" min="1" max="1000" style="width:110px" value="{{ old('registration_id') == $t->id ? old('max_score', 100) : 100 }}">
                            </div>
                        </div>
                        <div class="field">
                            <label>التقييم بالنجوم / المستوى</label>
                            <select name="rating">
                                <option value="">—</option>
                                @foreach ($levels as $n => $label)
                                    <option value="{{ $n }}" @selected(old('registration_id') == $t->id && (int) old('rating') === $n)>{{ str_repeat('★', $n) }} {{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="field">
                            <label>ورقة الاختبار / ملف (اختياري)</label>
                            <input type="file" name="file">
                        </div>
                    </div>
                    <div class="field">
                        <label>التقييم المكتوب</label>
                        <textarea name="comment" rows="3" placeholder="نقاط القوة، ما يحتاج تحسين، توصية المدرب...">{{ old('registration_id') == $t->id ? old('comment') : '' }}</textarea>
                    </div>
                    <button class="btn btn-primary"><i class="fa-regular fa-floppy-disk"></i> حفظ التقييم</button>
                </form>
            </details>
        </div>
    @empty
        <div class="card"><div class="empty">لا يوجد متدربون مقبولون في هذه الدورة بعد.</div></div>
    @endforelse

    @if ($open)
        <script>document.getElementById('t{{ $open }}')?.scrollIntoView({block: 'start'});</script>
    @endif
@endsection
