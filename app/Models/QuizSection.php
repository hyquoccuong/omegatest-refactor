<?php

namespace App\Models;

use Awobaz\Compoships\Compoships;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Section trong đề thi mẫu (quiz template). `index` là số thứ tự trong quiz, KHÔNG
 * phải PK — xem docblock migration 2026_01_01_000001_create_quiz_template_tables.
 *
 * @property int $id
 * @property int $quiz_id
 * @property int $index
 * @property int|null $type
 * @property string $name
 * @property string|null $intro
 * @property bool $display_intro
 * @property int $time_limit
 * @property float|null $max_grade
 * @property int $criteria_id
 */
#[Fillable([
    'quiz_id', 'index', 'type', 'name', 'intro', 'display_intro', 'time_limit', 'max_grade', 'criteria_id',
])]
class QuizSection extends Model
{
    use Compoships;

    protected function casts(): array
    {
        return [
            'display_intro' => 'boolean',
            'max_grade' => 'decimal:7',
        ];
    }

    /** @return BelongsTo<Quiz, $this> */
    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    /**
     * Các part thuộc section này, định vị qua [quiz_id, index]=[quiz_id, section_index].
     *
     * @return HasMany<QuizPart, $this>
     */
    public function parts(): HasMany
    {
        return $this->hasMany(QuizPart::class, ['quiz_id', 'section_index'], ['quiz_id', 'index'])
            ->orderBy('index');
    }
}
