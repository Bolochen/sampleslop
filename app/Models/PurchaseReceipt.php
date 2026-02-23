<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseReceipt extends Model
{
    protected $fillable = [
        'purchase_order_id',
        'warehouse_id',
        'created_by',
        'receipt_number',
        'received_date',
        'notes',
    ];

    protected $casts = [
        'received_date' => 'date',
    ];

    // ─── Relationships ────────────────────────────────────────────

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseReceiptItem::class);
    }

    public function journals(): HasMany
    {
        return $this->hasMany(Journal::class, 'reference_id')
            ->where('reference_type', 'purchase_receipt');
    }

    // ─── Helpers ──────────────────────────────────────────────────

    public function getTotalCostAttribute(): float
    {
        return $this->items->sum(fn($i) => $i->qty_received * $i->unit_cost);
    }
}
