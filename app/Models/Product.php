<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    use HasFactory, HasUuid;

    protected $fillable = [
        'uuid',
        'branch_id',
        'category_id',
        'sku',
        'name',
        'description',
        'unit',
        'cost_price',
        'base_price',
        'status',
        'track_stock',
        'metadata',
        'origin_instance_id',
        'version',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'cost_price' => 'decimal:2',
            'base_price' => 'decimal:2',
            'track_stock' => 'boolean',
            'metadata' => 'array',
            'synced_at' => 'datetime',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function barcodes(): HasMany
    {
        return $this->hasMany(Barcode::class);
    }

    public function prices(): HasMany
    {
        return $this->hasMany(Price::class);
    }

    public function stockBalances(): HasMany
    {
        return $this->hasMany(StockBalance::class);
    }
}
