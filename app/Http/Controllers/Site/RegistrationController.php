<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\FormField;
use App\Models\Program;
use App\Models\Registration;
use App\Support\FormBuilder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RegistrationController extends Controller
{
    /** رسوم البرنامج الحالية (سعر العرض إن كان ساريًا) */
    public static function fee(Program $p): float
    {
        return (float) ($p->has_offer ? $p->sale_price : $p->price);
    }

    public function create(Request $request)
    {
        return view('site.register', [
            'fields' => FormField::for('registration'),
            'programs' => Program::active()->where('registration_open', true)->ordered()->get(),
            'selected' => (int) $request->query('program'),
        ]);
    }

    public function store(Request $request)
    {
        // حقل مخفي لصدّ البرامج الآلية (spam)
        if (filled($request->input('website'))) {
            return redirect()->route('register')->with('success', true);
        }

        [$data, $extra] = FormBuilder::validate($request, 'registration', [
            'program_id' => [Rule::exists('programs', 'id')->where('is_active', true)->where('registration_open', true)],
        ]);

        // الدفع: للبرامج المدفوعة فقط — كاش أو مدى في المعهد، أو تحويل مع صورة الإيصال
        $program = ! empty($data['program_id']) ? Program::find($data['program_id']) : null;
        $payment = [];
        if ($program && static::fee($program) > 0) {
            $pay = $request->validate([
                'payment_method' => ['required', Rule::in(array_keys(Registration::PAYMENT_METHODS))],
                'payment_receipt' => ['required_if:payment_method,transfer', 'nullable', 'file', 'mimes:jpg,jpeg,png,webp,heic,pdf', 'max:5120'],
            ], [
                'payment_method.required' => 'اختر طريقة الدفع.',
                'payment_receipt.required_if' => 'أرفق صورة إيصال التحويل.',
                'payment_receipt.mimes' => 'الإيصال لازم يكون صورة أو PDF.',
                'payment_receipt.max' => 'حجم الإيصال أكبر من 5 ميجا.',
            ]);
            $payment['payment_method'] = $pay['payment_method'];
            if ($pay['payment_method'] === 'transfer' && $request->hasFile('payment_receipt')) {
                $file = $request->file('payment_receipt');
                $payment['payment_receipt_name'] = mb_substr($file->getClientOriginalName(), 0, 200);
                $payment['payment_receipt'] = \App\Support\Uploader::storePrivate($file, 'registration-receipts');
            }
        }

        $columns = ['program_id', 'name', 'phone', 'national_id', 'email', 'city', 'gender', 'qualification', 'employment_status', 'notes'];
        $data['name'] = trim((string) ($data['name'] ?? ''));
        Registration::create(array_intersect_key($data, array_flip($columns)) + [
            'extra' => $extra ?: null,
            'status' => 'new',
            'source' => 'الموقع',
            'follow_up_at' => now()->toDateString(),
            'ip' => $request->ip(),
        ] + $payment);

        return redirect()->route('register')->with('success', true);
    }
}
