<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceItem extends Model
{
    protected $fillable = [
        'invoice_id',
        'product_id',
        'qty',
        'unit_price',
        'cost_price',
        'discount',
        'subtotal',
    ];

    protected $casts = [
        'qty'        => 'decimal:4',
        'unit_price' => 'decimal:2',
        'cost_price' => 'decimal:2',
        'discount'   => 'decimal:2',
        'subtotal'   => 'decimal:2',
    ];

    // ─── Relationships ────────────────────────────────────────────

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    // ─── Helpers ──────────────────────────────────────────────────

    // Gross profit for this line item
    public function getProfitAttribute(): float
    {
        return $this->subtotal - ($this->cost_price * $this->qty);
    }

    public function getProfitMarginAttribute(): float
    {
        if ($this->subtotal == 0) return 0;

        return round(($this->profit / $this->subtotal) * 100, 2);
    }
}
