<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    protected $fillable = [
        'company_id',
        'warehouse_id',
        'product_id',
        'created_by',
        'reference_type',
        'reference_id',
        'type',
        'qty',
        'cost_price',
        'qty_before',
        'qty_after',
        'notes',
    ];

    protected $casts = [
        'qty'        => 'decimal:4',
        'cost_price' => 'decimal:2',
        'qty_before' => 'decimal:4',
        'qty_after'  => 'decimal:4',
    ];

    // ─── Relationships ────────────────────────────────────────────

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // Polymorphic-style: get the source document
    // e.g. $movement->reference → Invoice or PurchaseReceipt
    public function reference()
    {
        $map = [
            'invoice'           => Invoice::class,
            'invoice_cancel'    => Invoice::class,
            'purchase_receipt'  => PurchaseReceipt::class,
            'stock_transfer'    => StockTransfer::class,
            'adjustment'        => null,
        ];

        $modelClass = $map[$this->reference_type] ?? null;

        if (!$modelClass) return null;

        return $modelClass::find($this->reference_id);
    }

    // ─── Helpers ──────────────────────────────────────────────────

    public function isIn(): bool
    {
        return $this->type === 'in';
    }

    public function isOut(): bool
    {
        return $this->type === 'out';
    }
}
