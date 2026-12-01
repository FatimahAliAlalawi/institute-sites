<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** تقييم المدرب لمتدرب: اختبار شهري أو منتصف المدة أو تقييم فردي (درجة، ملف، تقييم مكتوب، نجوم) */
class ProgramAssessment extends Model
{
    public const KINDS = [
        'monthly' => 'اختبار شهري',
        'midterm' => 'اختبار منتصف المدة',
        'evaluation' => 'تقييم فردي',
    ];

    /** النجوم => المستوى */
    public const LEVELS = [1 => 'ضعيف', 2 => 'مقبول', 3 => 'جيد', 4 => 'جيد جدًا', 5 => 'ممتاز'];

    protected $fillable = ['program_id', 'registration_id', 'kind', 'title', 'score', 'max_score', 'rating', 'comment', 'path', 'original_name', 'admin_id', 'admin_name'];

    protected $casts = ['score' => 'float', 'max_score' => 'float', 'rating' => 'integer'];

    public function program()
    {
        return $this->belongsTo(Program::class);
    }

    public function registration()
    {
        return $this->belongsTo(Registration::class);
    }

    public function getKindLabelAttribute(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    public function getLevelLabelAttribute(): ?string
    {
        return $this->rating ? (self::LEVELS[$this->rating] ?? null) : null;
    }

    /** الدرجة مثل «18 / 20» */
    public function getScoreLabelAttribute(): ?string
    {
        if ($this->score === null) {
            return null;
        }
        $f = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');

        return $f($this->score).($this->max_score ? ' / '.$f($this->max_score) : '');
    }

    public function getStarsAttribute(): string
    {
        return $this->rating ? str_repeat('★', $this->rating).str_repeat('☆', 5 - $this->rating) : '';
    }
}
