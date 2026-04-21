<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockBalance extends Model
{
    use HasFactory, HasUuid;

    protected $fillable = [
        'uuid',
        'branch_id',
        'product_id',
        'quantity',
        'origin_instance_id',
        'version',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
            'synced_at' => 'datetime',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
