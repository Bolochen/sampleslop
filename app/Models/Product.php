<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    protected $fillable = [
        'company_id',
        'category_id',
        'unit_id',
        'name',
        'sku',
        'barcode',
        'type',
        'cost_price',
        'sell_price',
        'description',
        'is_active',
    ];

    protected $casts = [
        'cost_price' => 'decimal:2',
        'sell_price' => 'decimal:2',
        'is_active'  => 'boolean',
    ];

    // ─── Relationships ────────────────────────────────────────────

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function productWarehouses(): HasMany
    {
        return $this->hasMany(ProductWarehouse::class);
    }

    // Warehouses that stock this product (via pivot)
    public function warehouses(): BelongsToMany
    {
        return $this->belongsToMany(Warehouse::class, 'product_warehouses')
            ->withPivot(['qty_on_hand', 'qty_reserved'])
            ->withTimestamps();
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function invoiceItems(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function purchaseOrderItems(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    // ─── Helpers ──────────────────────────────────────────────────

    public function isGoods(): bool
    {
        return $this->type === 'goods';
    }

    public function isService(): bool
    {
        return $this->type === 'service';
    }

    // Get available stock in a specific warehouse
    // available = qty_on_hand - qty_reserved
    public function availableQty(int $warehouseId): float
    {
        $pw = $this->productWarehouses()
            ->where('warehouse_id', $warehouseId)
            ->first();

        if (!$pw) return 0;

        return max(0, $pw->qty_on_hand - $pw->qty_reserved);
    }
}
