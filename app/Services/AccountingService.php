<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PurchaseReceipt;
use App\Repositories\Interfaces\JournalRepositoryInterface;
use Illuminate\Support\Facades\Auth;

class AccountingService
{
    public function __construct(
        protected JournalRepositoryInterface $journalRepository
    ) {}

    // ─── Invoice confirmed: AR ↑ Revenue ↑ ───────────────────────

    public function createInvoiceJournal(Invoice $invoice): void
    {
        $ar      = $this->getAccount($invoice->company_id, '1200'); // Accounts Receivable
        $revenue = $this->getAccount($invoice->company_id, '4000'); // Sales Revenue

        $this->journalRepository->createWithLines(
            journalData: [
                'company_id'     => $invoice->company_id,
                'created_by'     => Auth::id(),
                'reference_type' => 'invoice',
                'reference_id'   => $invoice->id,
                'journal_number' => $this->journalRepository->generateJournalNumber($invoice->company_id),
                'date'           => $invoice->invoice_date,
                'description'    => "Sales Invoice {$invoice->invoice_number}",
                'status'         => 'posted',
            ],
            lines: [
                ['account_id' => $ar->id,      'debit'  => $invoice->total, 'credit' => 0,              'description' => "AR - {$invoice->contact->name}"],
                ['account_id' => $revenue->id,  'debit'  => 0,              'credit' => $invoice->total, 'description' => "Revenue - {$invoice->invoice_number}"],
            ]
        );
    }

    // ─── Invoice confirmed: COGS ↑ Inventory ↓ ───────────────────
    // Separate journal for COGS so reports can distinguish revenue from cost.

    public function createInvoiceCogsJournal(Invoice $invoice): void
    {
        $invoice->loadMissing('items');

        $totalCogs = $invoice->items->sum(fn($i) => $i->qty * $i->cost_price);

        // Only create COGS journal if there's actual cost (service-only invoices may have 0)
        if ($totalCogs <= 0) return;

        $cogs      = $this->getAccount($invoice->company_id, '5000'); // COGS
        $inventory = $this->getAccount($invoice->company_id, '1300'); // Inventory

        $this->journalRepository->createWithLines(
            journalData: [
                'company_id'     => $invoice->company_id,
                'created_by'     => Auth::id(),
                'reference_type' => 'invoice',
                'reference_id'   => $invoice->id,
                'journal_number' => $this->journalRepository->generateJournalNumber($invoice->company_id),
                'date'           => $invoice->invoice_date,
                'description'    => "COGS - {$invoice->invoice_number}",
                'status'         => 'posted',
            ],
            lines: [
                ['account_id' => $cogs->id,      'debit'  => $totalCogs, 'credit' => 0,          'description' => "COGS - {$invoice->invoice_number}"],
                ['account_id' => $inventory->id,  'debit'  => 0,          'credit' => $totalCogs, 'description' => "Inventory out - {$invoice->invoice_number}"],
            ]
        );
    }

    // ─── Invoice cancelled: reverse all invoice journals ─────────
    // Never delete original journals — create reversals instead.

    public function reverseInvoiceJournals(Invoice $invoice): void
    {
        $originals = $this->journalRepository->getByReference('invoice', $invoice->id);

        foreach ($originals as $original) {
            $original->loadMissing('lines');

            $this->journalRepository->createWithLines(
                journalData: [
                    'company_id'     => $invoice->company_id,
                    'created_by'     => Auth::id(),
                    'reference_type' => 'invoice_cancel',
                    'reference_id'   => $invoice->id,
                    'journal_number' => $this->journalRepository->generateJournalNumber($invoice->company_id),
                    'date'           => now()->toDateString(),
                    'description'    => "Reversal: {$original->description}",
                    'status'         => 'posted',
                ],
                lines: $original->lines->map(fn($line) => [
                    'account_id'  => $line->account_id,
                    'debit'       => $line->credit, // flip!
                    'credit'      => $line->debit,  // flip!
                    'description' => "Reversal: {$line->description}",
                ])->toArray()
            );
        }
    }

    // ─── Customer payment received: Cash ↑ AR ↓ ─────────────────

    public function createInvoicePaymentJournal(Payment $payment, Invoice $invoice): void
    {
        $cash = $this->getAccount($invoice->company_id, '1000'); // Cash
        $ar   = $this->getAccount($invoice->company_id, '1200'); // AR

        $this->journalRepository->createWithLines(
            journalData: [
                'company_id'     => $invoice->company_id,
                'created_by'     => Auth::id(),
                'reference_type' => 'payment',
                'reference_id'   => $payment->id,
                'journal_number' => $this->journalRepository->generateJournalNumber($invoice->company_id),
                'date'           => $payment->payment_date,
                'description'    => "Payment received - {$invoice->invoice_number}",
                'status'         => 'posted',
            ],
            lines: [
                ['account_id' => $cash->id, 'debit'  => $payment->amount, 'credit' => 0,               'description' => "Payment from {$invoice->contact->name}"],
                ['account_id' => $ar->id,   'debit'  => 0,                'credit' => $payment->amount, 'description' => "AR settlement - {$invoice->invoice_number}"],
            ]
        );
    }

    // ─── Purchase received: Inventory ↑ AP ↑ ────────────────────

    public function createPurchaseReceiptJournal(PurchaseReceipt $receipt): void
    {
        $receipt->loadMissing(['items', 'purchaseOrder.contact']);

        $totalCost = $receipt->total_cost;

        if ($totalCost <= 0) return;

        $inventory = $this->getAccount($receipt->purchaseOrder->company_id, '1300'); // Inventory
        $ap        = $this->getAccount($receipt->purchaseOrder->company_id, '2000'); // Accounts Payable

        $this->journalRepository->createWithLines(
            journalData: [
                'company_id'     => $receipt->purchaseOrder->company_id,
                'created_by'     => Auth::id(),
                'reference_type' => 'purchase_receipt',
                'reference_id'   => $receipt->id,
                'journal_number' => $this->journalRepository->generateJournalNumber($receipt->purchaseOrder->company_id),
                'date'           => $receipt->received_date,
                'description'    => "Purchase Receipt {$receipt->receipt_number}",
                'status'         => 'posted',
            ],
            lines: [
                ['account_id' => $inventory->id, 'debit'  => $totalCost, 'credit' => 0,          'description' => "Inventory in - {$receipt->receipt_number}"],
                ['account_id' => $ap->id,         'debit'  => 0,          'credit' => $totalCost, 'description' => "AP - {$receipt->purchaseOrder->contact->name}"],
            ]
        );
    }

    // ─── Supplier payment made: AP ↓ Cash ↓ ─────────────────────

    public function createPurchasePaymentJournal(Payment $payment, $purchaseOrder): void
    {
        $ap   = $this->getAccount($purchaseOrder->company_id, '2000'); // AP
        $cash = $this->getAccount($purchaseOrder->company_id, '1000'); // Cash

        $this->journalRepository->createWithLines(
            journalData: [
                'company_id'     => $purchaseOrder->company_id,
                'created_by'     => Auth::id(),
                'reference_type' => 'payment',
                'reference_id'   => $payment->id,
                'journal_number' => $this->journalRepository->generateJournalNumber($purchaseOrder->company_id),
                'date'           => $payment->payment_date,
                'description'    => "Payment to supplier - {$purchaseOrder->po_number}",
                'status'         => 'posted',
            ],
            lines: [
                ['account_id' => $ap->id,   'debit'  => $payment->amount, 'credit' => 0,               'description' => "AP settlement - {$purchaseOrder->po_number}"],
                ['account_id' => $cash->id,  'debit'  => 0,                'credit' => $payment->amount, 'description' => "Payment to {$purchaseOrder->contact->name}"],
            ]
        );
    }

    // ─── Helper: resolve account by code ─────────────────────────
    // Looks up system accounts by their code (e.g. '1000', '1200').
    // These are always present because AccountSeeder seeds them on company creation.

    private function getAccount(int $companyId, string $code): Account
    {
        return Account::where('company_id', $companyId)
            ->where('code', $code)
            ->firstOrFail();
    }
}