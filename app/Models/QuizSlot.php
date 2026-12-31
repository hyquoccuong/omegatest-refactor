<?php

namespace App\Models;

use Awobaz\Compoships\Compoships;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Slot (ô câu hỏi) trong 1 part của đề thi mẫu.
 *
 * `entity_id` đa nghĩa theo `type` — port y hệt hành vi gốc, KHÔNG tách thành 2 cột
 * riêng vì sẽ phá vỡ tương thích 1:1 với dữ liệu cũ:
 *  - type=static: entity_id = Question.id (câu hỏi cố định)
 *  - type=random: entity_id = QuestionCategory.id (random trong danh mục này)
 *
 * Dữ liệu thật: 387/387 slot hiện có đều type=static (tính năng random giữ để dùng
 * sau theo quyết định đã chốt trong README, không drop).
 *
 * @property int $id
 * @property int $quiz_id
 * @property int $part_index
 * @property int $entity_id
 * @property int $slot
 * @property int $topic
 * @property int $level
 * @property string $type
 * @property string $random_type
 * @property float|null $max_mark
 */
#[Fillable(['quiz_id', 'part_index', 'entity_id', 'slot', 'topic', 'level', 'type', 'random_type', 'max_mark'])]
class QuizSlot extends Model
{
    use Compoships;

    const TYPE_STATIC = 'static';

    const TYPE_RANDOM = 'random';

    const RANDOM_TYPE_SINGLE = 'single';

    const RANDOM_TYPE_GROUP = 'group';

    protected function casts(): array
    {
        return [
            'max_mark' => 'decimal:7',
        ];
    }

    /** @return BelongsTo<Quiz, $this> */
    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    /**
     * Part chứa slot này, định vị qua [quiz_id, part_index]=[quiz_id, index].
     *
     * @return BelongsTo<QuizPart, $this>
     */
    public function part(): BelongsTo
    {
        return $this->belongsTo(QuizPart::class, ['quiz_id', 'part_index'], ['quiz_id', 'index']);
    }

    /**
     * Câu hỏi tĩnh (chỉ có ý nghĩa khi type=static) — không khai báo FK cứng vì entity_id đa nghĩa.
     *
     * @return BelongsTo<Question, $this>
     */
    public function staticQuestion(): BelongsTo
    {
        return $this->belongsTo(Question::class, 'entity_id');
    }
}
