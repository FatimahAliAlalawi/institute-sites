<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * رحلة المتدرب:
 * - مدة الاشتراك لكل دورة (شهر، شهرين، 6 أشهر، أو مستمرة تتجدد كل شهرين) لعدّاد الاشتراك.
 * - ملف المؤسسة المرفوع لكل دورة.
 * - بيانات ملف المؤسسة للمتدرب: الاسم بالإنجليزي والجنسية.
 * - المؤجّلون: وقت التأجيل والدورات التي عُرضت عليهم.
 * - تقييمات المدرب لكل متدرب (شهري، منتصف المدة، تقييم فردي).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('programs', function (Blueprint $t) {
            if (! Schema::hasColumn('programs', 'subscription')) {
                $t->string('subscription', 20)->nullable();
            }
            if (! Schema::hasColumn('programs', 'tvtc_file')) {
                $t->string('tvtc_file')->nullable();
                $t->string('tvtc_file_name')->nullable();
                $t->timestamp('tvtc_uploaded_at')->nullable();
                $t->string('tvtc_uploaded_by')->nullable();
            }
        });

        Schema::table('registrations', function (Blueprint $t) {
            if (! Schema::hasColumn('registrations', 'name_en')) {
                $t->string('name_en', 190)->nullable();
            }
            if (! Schema::hasColumn('registrations', 'nationality')) {
                $t->string('nationality', 80)->nullable();
            }
            if (! Schema::hasColumn('registrations', 'postponed_at')) {
                $t->timestamp('postponed_at')->nullable();
            }
            if (! Schema::hasColumn('registrations', 'postpone_offers')) {
                $t->text('postpone_offers')->nullable();
            }
        });

        if (! Schema::hasTable('program_assessments')) {
            Schema::create('program_assessments', function (Blueprint $t) {
                $t->id();
                $t->foreignId('program_id')->constrained()->cascadeOnDelete();
                $t->foreignId('registration_id')->constrained()->cascadeOnDelete();
                $t->string('kind', 20);
                $t->string('title', 120)->nullable();
                $t->decimal('score', 6, 2)->nullable();
                $t->decimal('max_score', 6, 2)->nullable();
                $t->unsignedTinyInteger('rating')->nullable();
                $t->text('comment')->nullable();
                $t->string('path')->nullable();
                $t->string('original_name', 200)->nullable();
                $t->unsignedBigInteger('admin_id')->nullable();
                $t->string('admin_name')->nullable();
                $t->timestamps();
                $t->index(['program_id', 'registration_id']);
            });
        }

        // المسؤولون عن الخطوات الجديدة: نفس مسؤولي الخطوات التي انفصلت عنها
        if (Schema::hasTable('settings')) {
            $row = DB::table('settings')->where('key', 'ops_assignees')->first();
            $map = $row ? (json_decode((string) $row->value, true) ?: []) : [];
            if ($map) {
                $map += [
                    'group' => $map['invoice_sent'] ?? '',
                    'profile' => $map['invoice_sent'] ?? '',
                    'bags' => $map['room'] ?? '',
                ];
                DB::table('settings')->where('key', 'ops_assignees')->update(['value' => json_encode($map, JSON_UNESCAPED_UNICODE)]);
                \Illuminate\Support\Facades\Cache::forget('site_settings');
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('program_assessments');
        Schema::table('registrations', fn (Blueprint $t) => $t->dropColumn(['name_en', 'nationality', 'postponed_at', 'postpone_offers']));
        Schema::table('programs', fn (Blueprint $t) => $t->dropColumn(['subscription', 'tvtc_file', 'tvtc_file_name', 'tvtc_uploaded_at', 'tvtc_uploaded_by']));
    }
};
