<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Câu hỏi trong ngân hàng đề.
 *
 * Hai khái niệm cha-con DỄ NHẦM, cố tình tách biệt đúng như code gốc:
 *  - `parent_id` : câu CHA trong 1 nhóm (vd câu `group` chứa nhiều câu con) — nội dung.
 *  - `revision_of`: câu PHIÊN BẢN TRƯỚC — mỗi lần sửa tạo bản ghi mới, không sửa đè.
 *
 * Phạm vi hiện tại: chỉ loại multiplechoice/group (xem TYPE_* dưới) — các loại khác
 * (matching, cloze, drag-drop, speaking_mindmap...) và bảng con tương ứng để đợt sau.
 *
 * @property int $id
 * @property int $parent_id
 * @property int|null $category_id
 * @property int|null $topic_id
 * @property int $level
 * @property string $type
 * @property string $name
 * @property string $content
 * @property string|null $feedback
 * @property float $fraction
 * @property int $status
 * @property bool $hidden
 * @property bool $used
 * @property int $revision_of
 * @property int|null $count_child
 * @property int $true_answer
 * @property int $total_answer
 * @property string|null $code
 * @property int $total_use
 * @property bool $deleted
 * @property string|null $media_path
 * @property int $quiz_type
 */
#[Fillable([
    'parent_id', 'category_id', 'topic_id', 'level', 'type', 'name', 'content', 'feedback',
    'fraction', 'status', 'hidden', 'used', 'revision_of', 'count_child', 'true_answer',
    'total_answer', 'code', 'total_use', 'deleted', 'media_path', 'quiz_type', 'created_by', 'updated_by',
])]
class Question extends Model
{
    // Port 1:1 từ app/Question.php (omegatest-prod) dòng 17-42.
    const TYPE_MULTIPLE_CHOICE = 'multiplechoice';

    const TYPE_SHORT_ANSWER = 'shortanswer';

    const TYPE_TRUE_FALSE = 'truefalse';

    const TYPE_MATCHING = 'matching';

    const TYPE_DD_TO_TEXT = 'ddtotext';

    const TYPE_DD_TO_IMAGE = 'ddtoimage';

    const TYPE_CLOZE = 'cloze';

    const TYPE_SORT_ITEM = 'sortitem';

    const TYPE_NUMERICAL = 'numerical';

    const TYPE_EQ = 'EQ';

    const TYPE_ESSAY = 'essay';

    const TYPE_SPEAKING = 'speaking';

    const TYPE_SPEAKING_MINDMAP = 'speaking_mindmap';

    const TYPE_FILE_SUBMISSION = 'filesubmission';

    const TYPE_FILL_TEXT = 'filltext';

    const TYPE_GROUP = 'group';

    const TYPE_GROUP_BREAK = 'group_break';

    const NEEDS_GRADING = [
        self::TYPE_ESSAY,
        self::TYPE_SPEAKING,
        self::TYPE_SPEAKING_MINDMAP,
        self::TYPE_FILE_SUBMISSION,
        self::TYPE_FILL_TEXT,
    ];

    protected function casts(): array
    {
        return [
            'hidden' => 'boolean',
            'used' => 'boolean',
            'deleted' => 'boolean',
            'fraction' => 'decimal:7',
        ];
    }

    /** @return BelongsTo<QuestionCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(QuestionCategory::class, 'category_id');
    }

    /** @return BelongsTo<Topic, $this> */
    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class, 'topic_id');
    }

    /** Câu cha trong nhóm (group) — KHÁC revision.
     * @return BelongsTo<Question, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** Các câu con trong nhóm (group), chỉ lấy chưa xoá — port y hệt Question::children() gốc.
     * @return HasMany<Question, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->where('deleted', false);
    }

    /** Bản ghi trước khi sửa (versioning) — KHÁC parent_id.
     * @return BelongsTo<Question, $this>
     */
    public function previousRevision(): BelongsTo
    {
        return $this->belongsTo(self::class, 'revision_of');
    }

    /** @return HasMany<QuestionAnswer, $this> */
    public function answers(): HasMany
    {
        return $this->hasMany(QuestionAnswer::class);
    }

    /** @return HasMany<QuestionOption, $this> */
    public function options(): HasMany
    {
        return $this->hasMany(QuestionOption::class);
    }
}
