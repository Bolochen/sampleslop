<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductWarehouse extends Model
{
    protected $fillable = [
        'product_id',
        'warehouse_id',
        'qty_on_hand',
        'qty_reserved',
    ];

    protected $casts = [
        'qty_on_hand'   => 'decimal:4',
        'qty_reserved'  => 'decimal:4',
    ];

    // ─── Relationships ────────────────────────────────────────────

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    // ─── Helpers ──────────────────────────────────────────────────

    // Stock available to sell: on hand minus already reserved by confirmed invoices
    public function getAvailableQtyAttribute(): float
    {
        return max(0, $this->qty_on_hand - $this->qty_reserved);
    }

    public function hasEnoughStock(float $qty): bool
    {
        return $this->available_qty >= $qty;
    }
}
