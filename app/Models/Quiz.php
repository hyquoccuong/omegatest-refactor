<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Cấu trúc đề thi MẪU (template) — KHÁC quiz_attempt/quiz_final (đã có golden-master
 * ở tests/Legacy/). Đây là nơi admin định nghĩa: bao nhiêu section, mỗi section bao
 * nhiêu part, mỗi part bao nhiêu slot (câu hỏi cố định hay random theo category).
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string|null $password
 * @property string|null $description
 * @property int $max_attempt
 * @property float|null $max_grade
 * @property float|null $sum_grades
 * @property int $time_limit
 * @property bool $shuffle_questions
 * @property bool $shuffle_answers
 * @property bool $hidden
 * @property int $type
 * @property bool $status
 * @property int $question_numbering
 * @property float $margin_limit
 * @property int $type_template
 * @property int $category_id
 * @property int|null $band_score_id
 */
#[Fillable([
    'code', 'name', 'password', 'description', 'max_attempt', 'max_grade', 'sum_grades',
    'time_limit', 'shuffle_questions', 'shuffle_answers', 'hidden', 'type', 'status',
    'question_numbering', 'margin_limit', 'type_template', 'category_id', 'band_score_id',
    'created_by', 'updated_by',
])]
class Quiz extends Model
{
    // Port 1:1 từ app/Quiz.php (omegatest-prod).
    const QUIZ_TYPE_NOMAL = 0; // ma trận: slot random theo category/topic

    const QUIZ_TYPE_STATIC = 1; // đề tĩnh: toàn bộ slot static

    const QUIZ_TYPE_INSTANE = 2; // mã đề: clone từ quiz_finals (QuizAttempt::generate())

    protected function casts(): array
    {
        return [
            'shuffle_questions' => 'boolean',
            'shuffle_answers' => 'boolean',
            'hidden' => 'boolean',
            'status' => 'boolean',
            'max_grade' => 'decimal:7',
            'sum_grades' => 'decimal:7',
            'margin_limit' => 'decimal:7',
        ];
    }

    /** @return HasMany<QuizSection, $this> */
    public function sections(): HasMany
    {
        return $this->hasMany(QuizSection::class)->orderBy('index');
    }

    /** @return HasMany<QuizPart, $this> */
    public function parts(): HasMany
    {
        return $this->hasMany(QuizPart::class)->orderBy('index');
    }

    /** @return HasMany<QuizSlot, $this> */
    public function slots(): HasMany
    {
        return $this->hasMany(QuizSlot::class)->orderBy('slot');
    }
}
