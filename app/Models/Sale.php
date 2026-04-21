<?php

namespace App\Models;

use App\Enums\SaleStatus;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sale extends Model
{
    use HasFactory, HasUuid;

    protected $fillable = [
        'uuid',
        'branch_id',
        'terminal_id',
        'cashier_id',
        'shift_id',
        'receipt_number',
        'subtotal',
        'discount_total',
        'tax_total',
        'grand_total',
        'payment_total',
        'change_total',
        'item_count',
        'sold_at',
        'status',
        'voided_at',
        'voided_by',
        'void_reason',
        'manager_override_by',
        'manager_override_note',
        'source',
        'payload',
        'origin_instance_id',
        'version',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'grand_total' => 'decimal:2',
            'payment_total' => 'decimal:2',
            'change_total' => 'decimal:2',
            'sold_at' => 'datetime',
            'status' => SaleStatus::class,
            'voided_at' => 'datetime',
            'payload' => 'array',
            'synced_at' => 'datetime',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function terminal(): BelongsTo
    {
        return $this->belongsTo(Terminal::class);
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function managerOverrideBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_override_by');
    }
}
