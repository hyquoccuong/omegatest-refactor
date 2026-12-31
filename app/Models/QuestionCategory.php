<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Danh mục câu hỏi (cây cha-con qua `parent`, 0 = gốc).
 *
 * @property int $id
 * @property string $title
 * @property string|null $description
 * @property int $publisher_id
 * @property int $parent
 * @property string $code
 * @property int $mode
 * @property int $sort
 * @property bool $status
 */
#[Fillable(['title', 'description', 'publisher_id', 'parent', 'code', 'mode', 'sort', 'status'])]
class QuestionCategory extends Model
{
    protected function casts(): array
    {
        return [
            'status' => 'boolean',
        ];
    }

    /** @return HasMany<QuestionCategory, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent');
    }

    /** @return HasMany<Question, $this> */
    public function questions(): HasMany
    {
        return $this->hasMany(Question::class, 'category_id');
    }
}
