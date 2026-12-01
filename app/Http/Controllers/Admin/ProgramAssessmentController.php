<?php

namespace App\Http\Controllers\Admin;

use App\Models\Program;
use App\Models\ProgramAssessment;
use App\Support\Uploader;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** تقييمات المدرب لكل متدرب: اختبار شهري، منتصف المدة، تقييم فردي — درجة وملف وتقييم مكتوب ونجوم */
class ProgramAssessmentController extends CourseAttendanceController
{
    public function assessments(Request $request, Program $program)
    {
        $this->authorizeProgram($request, $program);
        $trainees = $program->seatRegistrations()->orderBy('name')->get();
        $assessments = ProgramAssessment::where('program_id', $program->id)->latest('id')->get()->groupBy('registration_id');

        return view('admin.course-attendance.assessments', [
            'program' => $program,
            'trainees' => $trainees,
            'assessments' => $assessments,
            'admin' => $this->admin($request),
            'open' => (int) $request->query('t'),
        ]);
    }

    public function store(Request $request, Program $program)
    {
        $this->authorizeProgram($request, $program);
        $data = $request->validate([
            'registration_id' => ['required', Rule::in($program->seatRegistrations()->pluck('id')->all())],
            'kind' => ['required', Rule::in(array_keys(ProgramAssessment::KINDS))],
            'title' => 'nullable|string|max:120',
            'score' => 'nullable|numeric|min:0|max:1000',
            'max_score' => 'nullable|numeric|min:1|max:1000',
            'rating' => 'nullable|integer|min:1|max:5',
            'comment' => 'nullable|string|max:5000',
            'file' => 'nullable|file|max:20480|mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,jpg,jpeg,png,txt',
        ], [
            'file.mimes' => 'الملف لازم يكون PDF أو Word أو Excel أو PowerPoint أو صورة.',
            'file.max' => 'حجم الملف أكبر من 20 ميجا.',
            'registration_id.in' => 'المتدرب ليس من متدربي هذه الدورة.',
        ]);
        if ($data['score'] === null && ! $data['rating'] && trim((string) $data['comment']) === '' && ! $request->hasFile('file')) {
            return back()->withInput()->withErrors(['score' => 'اكتب درجة أو اختر تقييمًا أو اكتب ملاحظة أو ارفع ملفًا.']);
        }
        if ($data['score'] !== null && $data['max_score'] !== null && (float) $data['score'] > (float) $data['max_score']) {
            return back()->withInput()->withErrors(['score' => 'الدرجة أكبر من الدرجة الكاملة.']);
        }

        $admin = $this->admin($request);
        $file = $request->file('file');
        ProgramAssessment::create([
            'program_id' => $program->id,
            'registration_id' => $data['registration_id'],
            'kind' => $data['kind'],
            'title' => trim((string) $data['title']) ?: null,
            'score' => $data['score'],
            'max_score' => $data['score'] !== null ? ($data['max_score'] ?? 100) : null,
            'rating' => $data['rating'] ?: null,
            'comment' => trim((string) $data['comment']) ?: null,
            'original_name' => $file ? mb_substr($file->getClientOriginalName(), 0, 200) : null,
            'path' => $file ? Uploader::storePrivate($file, 'assessments/'.$program->id) : null,
            'admin_id' => $admin?->id,
            'admin_name' => $admin?->name,
        ]);

        return redirect()->route('admin.course-attendance.assessments', [$program, 't' => $data['registration_id']])
            ->with('status', 'تم حفظ '.ProgramAssessment::KINDS[$data['kind']].'.');
    }

    public function download(Request $request, Program $program, ProgramAssessment $assessment)
    {
        $this->authorizeProgram($request, $program);
        abort_unless($assessment->program_id === $program->id, 404);
        $path = $assessment->path ? Uploader::privatePath($assessment->path) : null;
        abort_unless($path, 404);

        return response()->download($path, $assessment->original_name ?: basename($path));
    }

    public function destroy(Request $request, Program $program, ProgramAssessment $assessment)
    {
        $this->authorizeProgram($request, $program);
        abort_unless($assessment->program_id === $program->id, 404);
        $admin = $this->admin($request);
        abort_if($admin?->isTrainerOnly() && $assessment->admin_id !== $admin->id, 403);
        Uploader::delete($assessment->path);
        $assessment->delete();

        return back()->with('status', 'تم الحذف.');
    }
}
