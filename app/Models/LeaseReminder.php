<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeaseReminder extends Model
{
    protected $fillable = [
        'lease_id',
        'reminder_on',
        'status',
        'priority',
        'notes',
        'completed_at',
        'completed_by',
        'last_contact_at',
    ];

    protected function casts(): array
    {
        return [
            'reminder_on' => 'date',
            'completed_at' => 'datetime',
            'last_contact_at' => 'datetime',
        ];
    }

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(ReminderContact::class);
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }
}
