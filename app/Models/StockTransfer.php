<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockTransfer extends Model
{
    protected $fillable = [
        'company_id',
        'from_warehouse_id',
        'to_warehouse_id',
        'created_by',
        'transfer_number',
        'status',
        'transfer_date',
        'notes',
        'cancel_reason',
        'completed_at',
    ];

    protected $casts = [
        'transfer_date' => 'date',
        'completed_at'  => 'datetime',
    ];

    // ─── Relationships ────────────────────────────────────────────

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function fromWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'from_warehouse_id');
    }

    public function toWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'to_warehouse_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(StockTransferItem::class);
    }

    // ─── Helpers ──────────────────────────────────────────────────

    public function isCompletable(): bool
    {
        return $this->status === 'in_transit';
    }

    public function isCancellable(): bool
    {
        return in_array($this->status, ['draft', 'in_transit']);
    }
}
