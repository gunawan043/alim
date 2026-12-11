<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $user_id
 * @property string $source
 * @property string $status
 * @property ?string $reason
 * @property Carbon $requested_at
 * @property Carbon $scheduled_for
 * @property ?Carbon $processed_at
 */
class AccountDeletionRequest extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public const SOURCE_APP = 'app';

    public const SOURCE_WEB = 'web';

    protected $fillable = [
        'user_id',
        'source',
        'status',
        'reason',
        'ip_address',
        'requested_at',
        'scheduled_for',
        'processed_at',
    ];

    protected $casts = [
        'requested_at' => 'datetime',
        'scheduled_for' => 'datetime',
        'processed_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
