<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PurchaseOrder;
use App\Repositories\Interfaces\InvoiceRepositoryInterface;
use App\Repositories\Interfaces\PurchaseOrderRepositoryInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PaymentService
{
    public function __construct(
        protected InvoiceRepositoryInterface      $invoiceRepository,
        protected PurchaseOrderRepositoryInterface $purchaseOrderRepository,
        protected AccountingService               $accountingService,
        protected InvoiceService                  $invoiceService,
    ) {}

    // ─── Record payment for an invoice (customer pays us) ─────────

    public function payInvoice(Invoice $invoice, array $data): Payment
    {
        if (!in_array($invoice->status, ['confirmed'])) {
            throw new \Exception("Only confirmed invoices can be paid");
        }

        $payment = null;

        DB::transaction(function () use ($invoice, $data, &$payment) {
            $amount = $data['amount'];

            // Guard: can't overpay
            if ($amount > $invoice->remaining_amount) {
                throw new \Exception(
                    "Payment amount ({$amount}) exceeds remaining balance ({$invoice->remaining_amount})"
                );
            }

            // Create payment record
            $payment = Payment::create([
                'company_id'       => $invoice->company_id,
                'contact_id'       => $invoice->contact_id,
                'created_by'       => Auth::id(),
                'reference_type'   => 'invoice',
                'reference_id'     => $invoice->id,
                'payment_number'   => $this->generatePaymentNumber($invoice->company_id),
                'payment_date'     => $data['payment_date'],
                'amount'           => $amount,
                'method'           => $data['method'],
                'reference_number' => $data['reference_number'] ?? null,
                'notes'            => $data['notes'] ?? null,
            ]);

            // Update paid_amount on invoice
            $newPaidAmount = $invoice->paid_amount + $amount;
            $this->invoiceRepository->update($invoice, ['paid_amount' => $newPaidAmount]);

            $invoice->refresh();

            // If fully paid: physically move stock and update status
            if ($invoice->isFullyPaid()) {
                $this->invoiceService->markPaid($invoice);
            }

            // Create accounting journal: Cash ↑ AR ↓
            $this->accountingService->createInvoicePaymentJournal($payment, $invoice->fresh());
        });

        return $payment;
    }

    // ─── Record payment for a purchase order (we pay supplier) ───

    public function payPurchaseOrder(PurchaseOrder $po, array $data): Payment
    {
        if (!in_array($po->status, ['received', 'partial'])) {
            throw new \Exception("Can only pay for received purchase orders");
        }

        $payment = null;

        DB::transaction(function () use ($po, $data, &$payment) {
            $amount = $data['amount'];

            if ($amount > $po->remaining_amount) {
                throw new \Exception(
                    "Payment amount ({$amount}) exceeds remaining balance ({$po->remaining_amount})"
                );
            }

            $payment = Payment::create([
                'company_id'       => $po->company_id,
                'contact_id'       => $po->contact_id,
                'created_by'       => Auth::id(),
                'reference_type'   => 'purchase_order',
                'reference_id'     => $po->id,
                'payment_number'   => $this->generatePaymentNumber($po->company_id),
                'payment_date'     => $data['payment_date'],
                'amount'           => $amount,
                'method'           => $data['method'],
                'reference_number' => $data['reference_number'] ?? null,
                'notes'            => $data['notes'] ?? null,
            ]);

            $newPaidAmount = $po->paid_amount + $amount;
            $this->purchaseOrderRepository->update($po, ['paid_amount' => $newPaidAmount]);

            // Create accounting journal: AP ↓ Cash ↓
            $this->accountingService->createPurchasePaymentJournal($payment, $po->fresh());
        });

        return $payment;
    }

    // ─── Helper ───────────────────────────────────────────────────

    private function generatePaymentNumber(int $companyId): string
    {
        $year   = now()->format('Y');
        $prefix = "PAY-{$year}-";

        $last = Payment::where('company_id', $companyId)
            ->where('payment_number', 'like', "{$prefix}%")
            ->orderByDesc('payment_number')
            ->value('payment_number');

        $nextNumber = $last
            ? (int) str($last)->afterLast('-')->toString() + 1
            : 1;

        return $prefix . str_pad($nextNumber, 4, '0', STR_PAD_LEFT);
    }
}