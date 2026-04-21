<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SyncCheckpoint extends Model
{
    use HasFactory;

    protected $table = 'sync_checkpoints';

    protected $fillable = [
        'branch_id',
        'direction',
        'channel',
        'cursor',
        'checkpointed_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'checkpointed_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
