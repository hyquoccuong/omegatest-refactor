<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Đáp án của câu hỏi (multiplechoice/shortanswer).
 *
 * @property int $id
 * @property int $question_id
 * @property string $content
 * @property string|null $feedback
 * @property float $fraction
 */
#[Fillable(['question_id', 'content', 'feedback', 'fraction'])]
class QuestionAnswer extends Model
{
    // Port 1:1 từ app/QuestionAnswer.php (omegatest-prod).
    const TITLE_ANSWER = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'K', 'L', 'M', 'N', 'O', 'P', 'Q'];

    protected function casts(): array
    {
        return [
            'fraction' => 'decimal:7',
        ];
    }

    /** @return BelongsTo<Question, $this> */
    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }
}
