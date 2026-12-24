<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Notification lue par un membre dans l'application mobile.
 * (App\Models\Notification est celle du personnel, dans l'application web.)
 */
class MemberNotification extends Model
{
    protected $fillable = [
        'user_id', 'type', 'title', 'body', 'data', 'dedupe_key',
        'read_at', 'pushed_at', 'push_attempts',
    ];

    protected $casts = [
        'data' => 'array',
        'read_at' => 'datetime',
        'pushed_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
