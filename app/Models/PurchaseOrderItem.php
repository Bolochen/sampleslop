<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrderItem extends Model
{
    protected $fillable = [
        'purchase_order_id',
        'product_id',
        'qty',
        'qty_received',
        'unit_cost',
        'subtotal',
    ];

    protected $casts = [
        'qty'          => 'decimal:4',
        'qty_received' => 'decimal:4',
        'unit_cost'    => 'decimal:2',
        'subtotal'     => 'decimal:2',
    ];

    // ─── Relationships ────────────────────────────────────────────

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function receiptItems(): HasMany
    {
        return $this->hasMany(PurchaseReceiptItem::class);
    }

    // ─── Helpers ──────────────────────────────────────────────────

    public function getRemainingQtyAttribute(): float
    {
        return $this->qty - $this->qty_received;
    }

    public function isFullyReceived(): bool
    {
        return $this->qty_received >= $this->qty;
    }
}
