<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReminderContact extends Model
{
    protected $fillable = [
        'lease_reminder_id',
        'user_id',
        'channel',
    ];

    public function reminder(): BelongsTo
    {
        return $this->belongsTo(LeaseReminder::class, 'lease_reminder_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
