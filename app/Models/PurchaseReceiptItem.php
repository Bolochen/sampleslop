<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseReceiptItem extends Model
{
    protected $fillable = [
        'purchase_receipt_id',
        'purchase_order_item_id',
        'product_id',
        'qty_received',
        'unit_cost',
    ];

    protected $casts = [
        'qty_received' => 'decimal:4',
        'unit_cost'    => 'decimal:2',
    ];

    // ─── Relationships ────────────────────────────────────────────

    public function purchaseReceipt(): BelongsTo
    {
        return $this->belongsTo(PurchaseReceipt::class);
    }

    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    // ─── Helpers ──────────────────────────────────────────────────

    public function getSubtotalAttribute(): float
    {
        return $this->qty_received * $this->unit_cost;
    }
}
