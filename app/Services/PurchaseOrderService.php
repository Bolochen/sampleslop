<?php

namespace App\Services;

use App\Exceptions\PurchaseOrderNotCancellableException;
use App\Exceptions\PurchaseOrderNotReceivableException;
use App\Models\PurchaseOrder;
use App\Models\PurchaseReceipt;
use App\Repositories\Interfaces\PurchaseOrderRepositoryInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PurchaseOrderService
{
    public function __construct(
        protected PurchaseOrderRepositoryInterface $purchaseOrderRepository,
        protected StockService                     $stockService,
        protected AccountingService                $accountingService,
    ) {}

    // ─── Create draft PO ──────────────────────────────────────────

    public function createDraft(array $data): PurchaseOrder
    {
        $poNumber = $this->purchaseOrderRepository->generatePoNumber($data['company_id']);

        $po = $this->purchaseOrderRepository->create([
            'company_id'      => $data['company_id'],
            'warehouse_id'    => $data['warehouse_id'],
            'contact_id'      => $data['contact_id'],
            'created_by'      => Auth::id(),
            'po_number'       => $poNumber,
            'status'          => 'draft',
            'order_date'      => $data['order_date'],
            'expected_date'   => $data['expected_date'] ?? null,
            'notes'           => $data['notes'] ?? null,
            'subtotal'        => 0,
            'discount_amount' => 0,
            'tax_amount'      => 0,
            'total'           => 0,
        ]);

        return $po;
    }

    // ─── Sync line items on a draft PO ───────────────────────────

    public function syncItems(PurchaseOrder $po, array $items): PurchaseOrder
    {
        if (!in_array($po->status, ['draft', 'sent'])) {
            throw new \Exception("Cannot edit items on a {$po->status} purchase order");
        }

        $po->items()->delete();

        $subtotal = 0;

        foreach ($items as $item) {
            $lineSubtotal = $item['unit_cost'] * $item['qty'];
            $subtotal    += $lineSubtotal;

            $po->items()->create([
                'product_id'   => $item['product_id'],
                'qty'          => $item['qty'],
                'qty_received' => 0,
                'unit_cost'    => $item['unit_cost'],
                'subtotal'     => $lineSubtotal,
            ]);
        }

        $taxAmount = $subtotal * ($items[0]['tax_rate'] ?? 0) / 100;

        $this->purchaseOrderRepository->update($po, [
            'subtotal'        => $subtotal,
            'discount_amount' => $data['discount_amount'] ?? 0,
            'tax_amount'      => $taxAmount,
            'total'           => $subtotal - ($data['discount_amount'] ?? 0) + $taxAmount,
        ]);

        return $po->fresh('items');
    }

    // ─── Receive goods against a PO ───────────────────────────────
    // Can be partial — not all items need to arrive at once.
    // Each receipt: increases stock + creates Inventory/AP journal.

    public function receiveGoods(PurchaseOrder $po, array $receivedItems, string $receivedDate): PurchaseReceipt
    {
        if (!in_array($po->status, ['sent', 'partial'])) {
            throw new PurchaseOrderNotReceivableException(
                "PO status is {$po->status}. Only sent or partial orders can be received."
            );
        }

        $receipt = null;

        DB::transaction(function () use ($po, $receivedItems, $receivedDate, &$receipt) {
            $po->loadMissing('items.product');

            // Create the receipt header
            $receipt = PurchaseReceipt::create([
                'purchase_order_id' => $po->id,
                'warehouse_id'      => $po->warehouse_id,
                'created_by'        => Auth::id(),
                'receipt_number'    => 'REC-' . now()->format('Y') . '-' . str_pad(PurchaseReceipt::count() + 1, 4, '0', STR_PAD_LEFT),
                'received_date'     => $receivedDate,
            ]);

            foreach ($receivedItems as $receivedItem) {
                $poItem = $po->items->firstWhere('id', $receivedItem['purchase_order_item_id']);

                if (!$poItem) continue;

                $qtyToReceive = $receivedItem['qty_received'];
                $unitCost     = $receivedItem['unit_cost'] ?? $poItem->unit_cost;

                // Create receipt line
                $receipt->items()->create([
                    'purchase_order_item_id' => $poItem->id,
                    'product_id'             => $poItem->product_id,
                    'qty_received'           => $qtyToReceive,
                    'unit_cost'              => $unitCost,
                ]);

                // Update qty_received on PO item
                $poItem->increment('qty_received', $qtyToReceive);

                // Increase physical stock
                $this->stockService->increaseStock(
                    productId:     $poItem->product_id,
                    warehouseId:   $po->warehouse_id,
                    qty:           $qtyToReceive,
                    costPrice:     $unitCost,
                    referenceType: 'purchase_receipt',
                    referenceId:   $receipt->id,
                    companyId:     $po->company_id,
                );
            }

            // Update PO status: partial if some items still outstanding, received if all done
            $po->refresh();
            $newStatus = $po->isFullyReceived() ? 'received' : 'partial';
            $this->purchaseOrderRepository->update($po, ['status' => $newStatus]);

            // Create accounting journal: Inventory ↑ AP ↑
            $receipt->load('items');
            $this->accountingService->createPurchaseReceiptJournal($receipt);
        });

        return $receipt->load('items.product');
    }

    // ─── Cancel PO ────────────────────────────────────────────────
    // Only cancellable if draft/sent and no payments made.

    public function cancel(PurchaseOrder $po, string $reason): PurchaseOrder
    {
        if (!$po->isCancellable()) {
            $detail = $po->paid_amount > 0
                ? "has payments recorded"
                : "status is {$po->status}";

            throw new PurchaseOrderNotCancellableException($detail);
        }

        $this->purchaseOrderRepository->update($po, [
            'status'        => 'cancelled',
            'cancel_reason' => $reason,
        ]);

        return $po->fresh();
    }
}