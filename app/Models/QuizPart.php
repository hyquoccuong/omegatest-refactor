<?php

namespace App\Models;

use Awobaz\Compoships\Compoships;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Part trong 1 section của đề thi mẫu. `index` là số thứ tự trong quiz (KHÔNG phải
 * PK); `section_index` trỏ sang QuizSection.index cùng quiz_id (khoá ghép — Compoships).
 *
 * @property int $id
 * @property int $quiz_id
 * @property int $index
 * @property int $section_index
 * @property string $name
 * @property bool $shuffle_questions
 * @property int|null $time_limit
 * @property bool $hidden
 * @property float|null $max_grade
 * @property string|null $direction
 */
#[Fillable([
    'quiz_id', 'index', 'section_index', 'name', 'shuffle_questions', 'time_limit', 'hidden', 'max_grade', 'direction',
])]
class QuizPart extends Model
{
    use Compoships;

    protected function casts(): array
    {
        return [
            'shuffle_questions' => 'boolean',
            'hidden' => 'boolean',
            'max_grade' => 'decimal:7',
        ];
    }

    /** @return BelongsTo<Quiz, $this> */
    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    /**
     * Section chứa part này, định vị qua [quiz_id, section_index]=[quiz_id, index].
     *
     * @return BelongsTo<QuizSection, $this>
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(QuizSection::class, ['quiz_id', 'section_index'], ['quiz_id', 'index']);
    }

    /**
     * Các slot thuộc part này, định vị qua [quiz_id, index]=[quiz_id, part_index].
     *
     * @return HasMany<QuizSlot, $this>
     */
    public function slots(): HasMany
    {
        return $this->hasMany(QuizSlot::class, ['quiz_id', 'part_index'], ['quiz_id', 'index'])
            ->orderBy('slot');
    }
}
