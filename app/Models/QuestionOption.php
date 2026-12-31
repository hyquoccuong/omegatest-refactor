<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bảng key-value đa năng cho tuỳ chọn của câu hỏi — giữ nguyên như code gốc (quyết
 * định đã chốt, không chuẩn hoá thành cột thật): shuffle_answer, answer_numbering,
 * single, background, tolerance_numerical...
 *
 * @property int $id
 * @property int $question_id
 * @property string $name
 * @property string|null $value
 */
#[Fillable(['question_id', 'name', 'value'])]
class QuestionOption extends Model
{
    /** @return BelongsTo<Question, $this> */
    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }
}
