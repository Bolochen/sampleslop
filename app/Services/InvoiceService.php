<?php

namespace App\Services;

use App\Exceptions\InvoiceNotCancellableException;
use App\Exceptions\InvoiceNotConfirmableException;
use App\Exceptions\InvoiceNotEditableException;
use App\Models\Invoice;
use App\Repositories\Interfaces\InvoiceRepositoryInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class InvoiceService
{
    public function __construct(
        protected InvoiceRepositoryInterface $invoiceRepository,
        protected StockService               $stockService,
        protected AccountingService          $accountingService,
    ) {}

    // ─── Create draft invoice ─────────────────────────────────────

    public function createDraft(array $data): Invoice
    {
        $invoiceNumber = $this->invoiceRepository->generateInvoiceNumber($data['company_id']);

        $invoice = $this->invoiceRepository->create([
            'company_id'      => $data['company_id'],
            'warehouse_id'    => $data['warehouse_id'],
            'contact_id'      => $data['contact_id'],
            'created_by'      => Auth::id(),
            'invoice_number'  => $invoiceNumber,
            'status'          => 'draft',
            'invoice_date'    => $data['invoice_date'],
            'due_date'        => $data['due_date'] ?? null,
            'notes'           => $data['notes'] ?? null,
            'subtotal'        => 0,
            'discount_amount' => 0,
            'tax_amount'      => 0,
            'total'           => 0,
        ]);

        return $invoice;
    }

    // ─── Add / update items on draft ─────────────────────────────

    public function syncItems(Invoice $invoice, array $items): Invoice
    {
        if (!$invoice->isEditable()) {
            throw new InvoiceNotEditableException();
        }

        // Remove existing items and replace with new ones
        $invoice->items()->delete();

        $subtotal = 0;

        foreach ($items as $item) {
            $lineSubtotal = ($item['unit_price'] - ($item['discount'] ?? 0)) * $item['qty'];
            $subtotal    += $lineSubtotal;

            $invoice->items()->create([
                'product_id' => $item['product_id'],
                'qty'        => $item['qty'],
                'unit_price' => $item['unit_price'],
                'cost_price' => $item['cost_price'], // snapshot from product at time of adding
                'discount'   => $item['discount'] ?? 0,
                'subtotal'   => $lineSubtotal,
            ]);
        }

        $taxAmount = $subtotal * ($data['tax_rate'] ?? 0) / 100;

        $this->invoiceRepository->update($invoice, [
            'subtotal'        => $subtotal,
            'discount_amount' => $data['discount_amount'] ?? 0,
            'tax_amount'      => $taxAmount,
            'total'           => $subtotal - ($data['discount_amount'] ?? 0) + $taxAmount,
        ]);

        return $invoice->fresh('items');
    }

    // ─── Confirm invoice ──────────────────────────────────────────
    // Validates stock, reserves qty, creates AR+Revenue journals.
    // All wrapped in a DB transaction — all or nothing.

    public function confirm(Invoice $invoice): Invoice
    {
        if ($invoice->status !== 'draft') {
            throw new InvoiceNotConfirmableException("Invoice is already {$invoice->status}");
        }

        if ($invoice->items()->count() === 0) {
            throw new InvoiceNotConfirmableException("Invoice has no items");
        }

        DB::transaction(function () use ($invoice) {
            $invoice->loadMissing('items.product');

            // 1. Validate stock for all goods items at once
            $goodsItems = $invoice->items
                ->filter(fn($i) => $i->product->isGoods())
                ->map(fn($i) => [
                    'product_id'   => $i->product_id,
                    'product_name' => $i->product->name,
                    'qty'          => $i->qty,
                ])
                ->values()
                ->toArray();

            if (!empty($goodsItems)) {
                $this->stockService->validateSufficientStock($invoice->warehouse_id, $goodsItems);
            }

            // 2. Reserve stock for each goods item
            foreach ($invoice->items->filter(fn($i) => $i->product->isGoods()) as $item) {
                $this->stockService->reserveStock(
                    productId:   $item->product_id,
                    warehouseId: $invoice->warehouse_id,
                    qty:         $item->qty,
                    productName: $item->product->name
                );
            }

            // 3. Update invoice status
            $this->invoiceRepository->update($invoice, ['status' => 'confirmed']);

            // 4. Create accounting journals
            $this->accountingService->createInvoiceJournal($invoice);
            $this->accountingService->createInvoiceCogsJournal($invoice);
        });

        return $invoice->fresh();
    }

    // ─── Mark invoice as paid ─────────────────────────────────────
    // Decreases actual stock (qty_on_hand), releases reservation.
    // Payment journal is created in PaymentService.

    public function markPaid(Invoice $invoice): Invoice
    {
        if ($invoice->status !== 'confirmed') {
            throw new \Exception("Only confirmed invoices can be marked as paid");
        }

        DB::transaction(function () use ($invoice) {
            $invoice->loadMissing('items.product');

            // Physically remove stock — goods items only
            foreach ($invoice->items->filter(fn($i) => $i->product->isGoods()) as $item) {
                $this->stockService->decreaseStock(
                    productId:     $item->product_id,
                    warehouseId:   $invoice->warehouse_id,
                    qty:           $item->qty,
                    costPrice:     $item->cost_price,
                    referenceType: 'invoice',
                    referenceId:   $invoice->id,
                    companyId:     $invoice->company_id,
                );
            }

            $this->invoiceRepository->update($invoice, ['status' => 'paid']);
        });

        return $invoice->fresh();
    }

    // ─── Cancel invoice ───────────────────────────────────────────
    // Reverses everything: releases reservation OR reverses stock,
    // and reverses all accounting journals.

    public function cancel(Invoice $invoice, string $reason): Invoice
    {
        if (!$invoice->isCancellable()) {
            $reason = $invoice->paid_amount > 0
                ? "invoice has payments recorded"
                : "invoice status is {$invoice->status}";

            throw new InvoiceNotCancellableException($reason);
        }

        DB::transaction(function () use ($invoice, $reason) {
            $invoice->loadMissing('items.product');

            $wasConfirmed = $invoice->wasConfirmed();

            if ($wasConfirmed) {
                foreach ($invoice->items->filter(fn($i) => $i->product->isGoods()) as $item) {
                    // If paid: reverse the physical stock decrease
                    if ($invoice->status === 'paid') {
                        $this->stockService->increaseStock(
                            productId:     $item->product_id,
                            warehouseId:   $invoice->warehouse_id,
                            qty:           $item->qty,
                            costPrice:     $item->cost_price,
                            referenceType: 'invoice_cancel',
                            referenceId:   $invoice->id,
                            companyId:     $invoice->company_id,
                        );
                    } else {
                        // If confirmed but not yet paid: just release the reservation
                        $this->stockService->releaseReservation(
                            productId:   $item->product_id,
                            warehouseId: $invoice->warehouse_id,
                            qty:         $item->qty,
                        );
                    }
                }

                // Reverse all accounting journals
                $this->accountingService->reverseInvoiceJournals($invoice);
            }

            $this->invoiceRepository->update($invoice, [
                'status'        => 'cancelled',
                'cancel_reason' => $reason,
                'cancelled_by'  => Auth::id(),
                'cancelled_at'  => now(),
            ]);
        });

        return $invoice->fresh();
    }
}