<?php

namespace App\Modules\Results\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int|null $parent_id
 * @property string $code
 * @property string $name
 * @property string $level
 * @property string|null $geometry_id
 * @property array<string, mixed>|null $source
 */
class ResultArea extends Model
{
    protected $fillable = ['code', 'parent_id', 'name', 'level', 'geometry_id', 'source'];

    protected function casts(): array
    {
        return ['source' => 'array'];
    }

    /** @return BelongsTo<ResultArea, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }
}
