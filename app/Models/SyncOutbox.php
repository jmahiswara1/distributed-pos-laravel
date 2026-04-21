<?php

namespace App\Models;

use App\Enums\SyncStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SyncOutbox extends Model
{
    use HasFactory;

    protected $table = 'sync_outbox';

    protected $fillable = [
        'branch_id',
        'entity_type',
        'entity_uuid',
        'action',
        'payload',
        'status',
        'attempts',
        'available_at',
        'last_attempt_at',
        'synced_at',
        'last_error',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'status' => SyncStatus::class,
            'available_at' => 'datetime',
            'last_attempt_at' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function failures(): HasMany
    {
        return $this->hasMany(SyncFailure::class);
    }
}
