<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Chủ đề câu hỏi (cây cha-con qua `parent_id`, 0 = gốc).
 *
 * @property int $id
 * @property string $name
 * @property int $parent_id
 * @property int $publisher_id
 * @property string $code
 * @property int $sort
 * @property int $mode
 * @property bool $status
 */
#[Fillable(['name', 'parent_id', 'publisher_id', 'code', 'sort', 'mode', 'status'])]
class Topic extends Model
{
    protected function casts(): array
    {
        return [
            'status' => 'boolean',
        ];
    }

    /** @return HasMany<Topic, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /** @return HasMany<Question, $this> */
    public function questions(): HasMany
    {
        return $this->hasMany(Question::class, 'topic_id');
    }
}
