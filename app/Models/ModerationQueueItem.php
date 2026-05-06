<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ModerationQueueItem extends Model
{
    protected $fillable = [
        'queueable_type',
        'queueable_id',
        'queue_type',
        'status',
        'assigned_to_user_id',
    ];

    public function queueable(): MorphTo
    {
        return $this->morphTo();
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_user_id');
    }
}
