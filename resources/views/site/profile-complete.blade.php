@extends('layouts.site')

@section('title', 'إكمال بيانات التسجيل')

@push('head')
    <meta name="robots" content="noindex">
@endpush

@php($r = $registration)

@section('content')
    @include('partials.page-head', ['title' => 'إكمال بيانات التسجيل', 'subtitle' => $r->program?->title])

    <section class="section">
        <div class="container" style="max-width:760px">
            @if (session('saved'))
                <div class="form-card center" style="margin-bottom:20px">
                    <div style="font-size:60px;color:#16794a"><i class="fa-regular fa-circle-check"></i></div>
                    <h2 style="color:var(--primary)">تم حفظ بياناتك</h2>
                    <p class="muted">شكرًا {{ explode(' ', $r->name)[0] }}. بياناتك تُستخدم في الشهادة والتسجيل في المؤسسة العامة للتدريب التقني والمهني. إذا احتجت تعديلها افتح نفس الرابط.</p>
                </div>
            @endif
            @if ($sub = $r->program?->subscriptionState())
                <div class="form-card" style="margin-bottom:20px">
                    <h3 style="margin-top:0;color:var(--primary)"><i class="fa-regular fa-hourglass-half"></i> مدة اشتراكك: {{ $sub['label'] }}</h3>
                    @if ($sub['state'] === 'upcoming')
                        <p style="margin:0">يبدأ اشتراكك مع بداية الدورة {{ $sub['start']->translatedFormat('l j F Y') }}.</p>
                    @elseif ($sub['state'] === 'ended')
                        <p style="margin:0;color:#b42318">انتهى اشتراكك في {{ $sub['end']->translatedFormat('j F Y') }}. للتجديد تواصل معنا.</p>
                    @else
                        <div style="display:flex;align-items:baseline;gap:10px;flex-wrap:wrap">
                            <span style="font-size:42px;font-weight:800;color:{{ $sub['state'] === 'ending' ? '#b54708' : 'var(--primary)' }}">{{ $sub['days_left'] }}</span>
                            <span>يوم متبقي — ينتهي {{ $sub['end']->translatedFormat('l j F Y') }}@if ($sub['cycle']) (الدورة {{ $sub['cycle'] }}، تتجدد كل شهرين)@endif</span>
                        </div>
                        <div style="height:8px;background:#eee;border-radius:9px;margin-top:8px"><div style="height:8px;border-radius:9px;width:{{ $sub['pct'] }}%;background:{{ $sub['state'] === 'ending' ? '#d92d20' : 'var(--primary)' }}"></div></div>
                    @endif
                </div>
            @endif

            @if ($assessments->isNotEmpty())
                <div class="form-card" style="margin-bottom:20px">
                    <h3 style="margin-top:0;color:var(--primary)"><i class="fa-regular fa-star"></i> تقييماتك من المدرب</h3>
                    @foreach ($assessments as $a)
                        <div style="padding:10px 0;border-top:1px solid #eee">
                            <b>{{ $a->kind_label }}</b>@if ($a->title) — {{ $a->title }}@endif
                            <span class="muted" style="font-size:13px">({{ $a->created_at->format('Y-m-d') }})</span>
                            <div style="display:flex;gap:16px;flex-wrap:wrap;margin-top:4px">
                                @if ($a->score_label)<span>الدرجة: <b dir="ltr">{{ $a->score_label }}</b></span>@endif
                                @if ($a->rating)<span><span style="color:#e3a008;letter-spacing:1px">{{ $a->stars }}</span> {{ $a->level_label }}</span>@endif
                            </div>
                            @if ($a->comment)<div style="white-space:pre-line;margin-top:4px">{{ $a->comment }}</div>@endif
                        </div>
                    @endforeach
                </div>
            @endif

            <div class="form-card">
                <p style="margin-top:0">
                    @if ($r->profile_done_at && ! session('saved'))
                        بياناتك مكتملة. تقدر تعدّلها هنا إذا فيه خطأ.
                    @else
                        تم تسجيلك في الدورة. فضلًا أكمل بياناتك كما في الهوية، لأنها تُكتب في الشهادة وتُرفع للمؤسسة العامة للتدريب التقني والمهني.
                    @endif
                </p>
                @if ($errors->any())
                    <div class="alert alert-error">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
                @endif
                <form class="form" method="post" action="{{ route('profile.complete.store', $token) }}">
                    @csrf
                    <div class="fields-grid">
                        <div class="w-full">
                            <label for="f-name">الاسم الرباعي كما في الهوية <span class="req">*</span></label>
                            <input type="text" id="f-name" name="name" value="{{ old('name', $r->name) }}" maxlength="190" required autocomplete="name">
                        </div>
                        <div class="w-full">
                            <label for="f-name-en">الاسم الرباعي بالإنجليزي كما في الهوية / الجواز <span class="req">*</span></label>
                            <input type="text" id="f-name-en" name="name_en" value="{{ old('name_en', $r->name_en) }}" maxlength="190" required dir="ltr" placeholder="First Second Third Last" autocomplete="off">
                        </div>
                        <div>
                            <label for="f-nid">رقم الهوية / الإقامة <span class="req">*</span></label>
                            <input type="text" id="f-nid" name="national_id" value="{{ old('national_id', $r->national_id) }}" inputmode="numeric" maxlength="10" dir="ltr" required>
                        </div>
                        <div>
                            <label for="f-birth">تاريخ الميلاد (ميلادي) <span class="req">*</span></label>
                            <input type="date" id="f-birth" name="birth_date" value="{{ old('birth_date', $r->birth_date?->toDateString()) }}" required>
                        </div>
                        <div>
                            <label>الجنس <span class="req">*</span></label>
                            <div class="checks">
                                @foreach (['ذكر', 'أنثى'] as $g)
                                    <label><input type="radio" name="gender" value="{{ $g }}" @checked(old('gender', $r->gender) === $g) required> {{ $g }}</label>
                                @endforeach
                            </div>
                        </div>
                        <div>
                            <label for="f-nat">الجنسية <span class="req">*</span></label>
                            @php($nat = old('nationality', $r->nationality_label))
                            <select id="f-nat" name="nationality" required>
                                <option value="">اختر</option>
                                @foreach ($nationalities as $n)
                                    <option value="{{ $n }}" @selected($nat === $n)>{{ $n }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="f-qual">المؤهل <span class="req">*</span></label>
                            @php($qual = old('qualification', $r->tvtc_qualification))
                            <select id="f-qual" name="qualification" required>
                                <option value="">اختر</option>
                                @foreach (\App\Models\Registration::TVTC_QUALIFICATIONS as $q)
                                    <option value="{{ $q }}" @selected($qual === $q)>{{ $q }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="f-phone">رقم الجوال للتواصل <span class="req">*</span></label>
                            <input type="tel" id="f-phone" name="phone" value="{{ old('phone', $r->phone) }}" dir="ltr" required autocomplete="tel">
                        </div>
                        <div class="w-full">
                            <label for="f-email">البريد الإلكتروني <span class="req">*</span></label>
                            <input type="email" id="f-email" name="email" value="{{ old('email', $r->email) }}" dir="ltr" required autocomplete="email">
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block">حفظ البيانات</button>
                </form>
            </div>
        </div>
    </section>
@endsection
