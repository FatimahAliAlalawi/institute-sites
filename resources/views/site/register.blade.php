@extends('layouts.site')

@section('title', \App\Support\FormBuilder::text('registration', 'title'))

@section('content')
    @include('partials.page-head', ['title' => \App\Support\FormBuilder::text('registration', 'title'), 'subtitle' => \App\Support\FormBuilder::text('registration', 'intro')])

    <section class="section">
        <div class="container" style="max-width:820px">
            @if (session('success'))
                <div class="form-card center">
                    <div style="font-size:60px;color:#16794a"><i class="fa-regular fa-circle-check"></i></div>
                    <h2 style="color:var(--primary)">تم استلام طلبك بنجاح</h2>
                    <p class="muted prose">{{ \App\Support\FormBuilder::text('registration', 'success') }}</p>
                    <a href="{{ route('programs.index') }}" class="btn btn-outline">تصفّح البرامج</a>
                </div>
            @else
                <div class="form-card">
                    @if ($errors->any())
                        <div class="alert alert-error">يرجى تصحيح الحقول المظللة ثم الإرسال مرة أخرى.</div>
                    @endif
                    <form class="form" method="post" action="{{ route('register.store') }}" enctype="multipart/form-data">
                        @csrf
                        <div class="hp" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
                        <div class="fields-grid">
                            @foreach ($fields as $field)
                                @include('partials.form-field', ['field' => $field, 'default' => $field->key === 'city' ? 'الأحساء' : null])
                            @endforeach
                        </div>

                        @php($fees = $programs->mapWithKeys(fn ($p) => [$p->id => \App\Http\Controllers\Site\RegistrationController::fee($p)])->filter(fn ($f) => $f > 0))
                        @if ($fees->isNotEmpty())
                            <div id="pay-box" class="pay-box" style="display:none;margin:18px 0;padding:16px;border:1px solid #e6e3ef;border-radius:14px;background:#faf9fd">
                                <label style="font-weight:700;display:block;margin-bottom:8px">طريقة الدفع <span class="req">*</span> <span class="muted" id="pay-fee" style="font-weight:400"></span></label>
                                <div class="checks" style="display:flex;gap:10px;flex-wrap:wrap">
                                    @foreach (\App\Models\Registration::PAYMENT_METHODS as $k => [$label, $icon])
                                        <label style="display:flex;align-items:center;gap:8px;padding:10px 14px;border:1px solid #ddd;border-radius:10px;background:#fff;cursor:pointer">
                                            <input type="radio" name="payment_method" value="{{ $k }}" @checked(old('payment_method') === $k)>
                                            <i class="fa-solid {{ $icon }}"></i> {{ $label }}
                                        </label>
                                    @endforeach
                                </div>
                                @error('payment_method')<div class="error">{{ $message }}</div>@enderror
                                <p class="muted" id="pay-onsite" style="margin:10px 0 0;display:none">تدفع في المعهد عند الحضور، ويتأكد تسجيلك بعد الدفع وإصدار الفاتورة.</p>
                                <div id="pay-transfer" style="display:none;margin-top:12px">
                                    @if (setting('bank_iban') || setting('bank_account_no'))
                                        <div class="bank-box" style="margin-bottom:12px">
                                            <dl>
                                                @if (setting('bank_name'))<dt>البنك</dt><dd>{{ setting('bank_name') }}</dd>@endif
                                                @if (setting('bank_account_name'))<dt>اسم الحساب</dt><dd>{{ setting('bank_account_name') }}</dd>@endif
                                                @if (setting('bank_iban'))<dt>رقم الآيبان</dt><dd dir="ltr" style="text-align:right">{{ setting('bank_iban') }}</dd>@endif
                                                @if (setting('bank_account_no'))<dt>رقم الحساب</dt><dd dir="ltr" style="text-align:right">{{ setting('bank_account_no') }}</dd>@endif
                                            </dl>
                                        </div>
                                    @endif
                                    <label for="payment_receipt">صورة إيصال التحويل <span class="req">*</span></label>
                                    <input type="file" id="payment_receipt" name="payment_receipt" accept="image/*,application/pdf">
                                    @error('payment_receipt')<div class="error">{{ $message }}</div>@enderror
                                </div>
                            </div>
                            <script>
                                (function () {
                                    var fees = @json($fees), box = document.getElementById('pay-box');
                                    var sel = document.querySelector('[name="program_id"]');
                                    function radios() { return document.querySelectorAll('[name="payment_method"]'); }
                                    function sync() {
                                        var pid = sel ? sel.value : '{{ $selected }}';
                                        var fee = fees[pid];
                                        box.style.display = fee ? '' : 'none';
                                        document.getElementById('pay-fee').textContent = fee ? '— الرسوم ' + Number(fee).toLocaleString('ar-SA') + ' ر.س' : '';
                                        radios().forEach(function (r) { r.required = !!fee; });
                                        var m = (document.querySelector('[name="payment_method"]:checked') || {}).value;
                                        document.getElementById('pay-transfer').style.display = m === 'transfer' ? '' : 'none';
                                        document.getElementById('pay-onsite').style.display = (m === 'cash' || m === 'mada') ? '' : 'none';
                                        document.getElementById('payment_receipt').required = !!fee && m === 'transfer';
                                    }
                                    if (sel) sel.addEventListener('change', sync);
                                    radios().forEach(function (r) { r.addEventListener('change', sync); });
                                    sync();
                                })();
                            </script>
                        @endif
                        <button type="submit" class="btn btn-primary btn-block">{{ \App\Support\FormBuilder::text('registration', 'submit') }}</button>
                    </form>
                </div>
            @endif
        </div>
    </section>
@endsection
