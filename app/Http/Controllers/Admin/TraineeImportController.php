<?php

namespace App\Http\Controllers\Admin;

use App\Models\Program;
use App\Support\SheetReader;
use App\Support\TraineeSheetImport;
use App\Support\TvtcExport;
use Illuminate\Http\Request;

/** إضافة متدربي الدورة دفعة واحدة من Excel (نموذج المؤسسة) — يظهرون مباشرة في التحضير */
class TraineeImportController extends CourseAttendanceController
{
    /** النموذج: نفس أعمدة المؤسسة، وفيه متدربو الدورة الحاليون (عدّل وأضف ثم ارفعه) */
    public function template(Request $request, Program $program)
    {
        $this->authorizeProgram($request, $program);
        abort_unless(class_exists(\ZipArchive::class), 500, 'إضافة ZipArchive غير مفعلة في PHP على الاستضافة.');
        $path = TvtcExport::build($program, $program->seatRegistrations()->orderBy('name')->get());

        return response()->download($path, 'trainees-'.$program->id.'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }

    public function import(Request $request, Program $program)
    {
        $this->authorizeProgram($request, $program);
        $request->validate(['file' => 'required|file|max:10240'], [], ['file' => 'ملف المتدربين']);
        try {
            $rows = SheetReader::fromUpload($request->file('file'));
            if (count($rows) < 2) {
                throw new \RuntimeException('الملف فاضي أو فيه صف العناوين فقط.');
            }
            $admin = $this->admin($request);
            $r = TraineeSheetImport::import($program, $rows, $admin?->name ?: 'موظف');
        } catch (\Throwable $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }

        $msg = 'تم: '.$r['added'].' متدرب جديد في الدورة، '.$r['updated'].' تحديث'.($r['skipped'] ? '، '.$r['skipped'].' صف ناقص' : '').($r['full'] ? '، '.$r['full'].' لم يُضف لاكتمال المقاعد' : '').'.';

        return redirect()->route('admin.course-attendance.show', $program)
            ->with('status', $msg)->with('import_problems', array_slice($r['problems'], 0, 30));
    }
}
