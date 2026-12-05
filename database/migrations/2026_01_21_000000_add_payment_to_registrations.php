<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** طريقة الدفع عند التسجيل في البرنامج (كاش أو مدى في المعهد، أو تحويل بنكي مع صورة الإيصال) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('registrations', function (Blueprint $t) {
            if (! Schema::hasColumn('registrations', 'payment_method')) {
                $t->string('payment_method', 20)->nullable();
                $t->string('payment_receipt')->nullable();
                $t->string('payment_receipt_name')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('registrations', fn (Blueprint $t) => $t->dropColumn(['payment_method', 'payment_receipt', 'payment_receipt_name']));
    }
};
