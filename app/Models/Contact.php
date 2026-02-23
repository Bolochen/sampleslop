<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Contact extends Model
{
    protected $fillable = [
        'company_id',
        'type',
        'name',
        'email',
        'phone',
        'address',
        'tax_number',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    // ─── Relationships ────────────────────────────────────────────

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    // ─── Helpers ──────────────────────────────────────────────────

    public function isCustomer(): bool
    {
        return in_array($this->type, ['customer', 'both']);
    }

    public function isSupplier(): bool
    {
        return in_array($this->type, ['supplier', 'both']);
    }

    // Total unpaid invoices (Accounts Receivable)
    public function getOutstandingReceivableAttribute(): float
    {
        return $this->invoices()
            ->whereIn('status', ['confirmed', 'paid'])
            ->selectRaw('SUM(total - paid_amount) as outstanding')
            ->value('outstanding') ?? 0;
    }

    // Total unpaid purchase orders (Accounts Payable)
    public function getOutstandingPayableAttribute(): float
    {
        return $this->purchaseOrders()
            ->whereIn('status', ['received', 'partial'])
            ->selectRaw('SUM(total - paid_amount) as outstanding')
            ->value('outstanding') ?? 0;
    }
}
