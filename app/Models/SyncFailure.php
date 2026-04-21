<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SyncFailure extends Model
{
    use HasFactory;

    protected $table = 'sync_failures';

    protected $fillable = [
        'branch_id',
        'sync_outbox_id',
        'entity_type',
        'entity_uuid',
        'error_code',
        'error_message',
        'payload',
        'failed_at',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'failed_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function outbox(): BelongsTo
    {
        return $this->belongsTo(SyncOutbox::class, 'sync_outbox_id');
    }
}
