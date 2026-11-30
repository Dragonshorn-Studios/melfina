<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Owner console navigation state for one entity: whether it is starred
 * and when the owner last opened it. `item_type` is a short slug rather
 * than a class name so the owner-facing URLs and stored rows stay stable.
 *
 * @property string $item_type
 * @property int $item_id
 * @property Carbon|null $starred_at
 * @property Carbon|null $last_viewed_at
 */
#[Fillable(['user_id', 'item_type', 'item_id', 'starred_at', 'last_viewed_at'])]
class ConsoleNavigationItem extends Model
{
    protected function casts(): array
    {
        return [
            'starred_at' => 'datetime',
            'last_viewed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
