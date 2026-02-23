<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $fillable = [
        'company_id',
        'contact_id',
        'created_by',
        'reference_type',
        'reference_id',
        'payment_number',
        'payment_date',
        'amount',
        'method',
        'reference_number',
        'notes',
    ];

    protected $casts = [
        'payment_date' => 'date',
        'amount'       => 'decimal:2',
    ];

    // ─── Relationships ────────────────────────────────────────────

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // Get the source document (Invoice or PurchaseOrder)
    public function reference(): Invoice|PurchaseOrder|null
    {
        return match ($this->reference_type) {
            'invoice'        => Invoice::find($this->reference_id),
            'purchase_order' => PurchaseOrder::find($this->reference_id),
            default          => null,
        };
    }

    public function journals()
    {
        return $this->hasMany(Journal::class, 'reference_id')
            ->where('reference_type', 'payment');
    }

    // ─── Helpers ──────────────────────────────────────────────────

    public function isForInvoice(): bool
    {
        return $this->reference_type === 'invoice';
    }

    public function isForPurchase(): bool
    {
        return $this->reference_type === 'purchase_order';
    }
}
