<?php

namespace App\Services;

use App\Models\StockTransfer;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class StockTransferService
{
    public function __construct(
        protected StockService $stockService
    ) {}

    // ─── Create a draft transfer ──────────────────────────────────

    public function createDraft(array $data): StockTransfer
    {
        return StockTransfer::create([
            'company_id'        => $data['company_id'],
            'from_warehouse_id' => $data['from_warehouse_id'],
            'to_warehouse_id'   => $data['to_warehouse_id'],
            'created_by'        => Auth::id(),
            'transfer_number'   => $this->generateTransferNumber($data['company_id']),
            'status'            => 'draft',
            'transfer_date'     => $data['transfer_date'],
            'notes'             => $data['notes'] ?? null,
        ]);
    }

    // ─── Send transfer (dispatch from source warehouse) ───────────
    // Validates stock is available, then marks as in_transit.
    // Stock is NOT moved yet — it moves when completed.

    public function send(StockTransfer $transfer): StockTransfer
    {
        if ($transfer->status !== 'draft') {
            throw new \Exception("Only draft transfers can be sent");
        }

        $transfer->loadMissing('items.product');

        // Validate all items have sufficient stock
        $items = $transfer->items->map(fn($i) => [
            'product_id'   => $i->product_id,
            'product_name' => $i->product->name,
            'qty'          => $i->qty,
        ])->toArray();

        $this->stockService->validateSufficientStock($transfer->from_warehouse_id, $items);

        $transfer->update(['status' => 'in_transit']);

        return $transfer->fresh();
    }

    // ─── Complete transfer (goods arrive at destination) ──────────
    // Actually moves stock: OUT from source, IN to destination.
    // No accounting journal needed — internal movement only.

    public function complete(StockTransfer $transfer): StockTransfer
    {
        if ($transfer->status !== 'in_transit') {
            throw new \Exception("Only in_transit transfers can be completed");
        }

        DB::transaction(function () use ($transfer) {
            $transfer->loadMissing('items.product');

            foreach ($transfer->items as $item) {
                $this->stockService->transferStock(
                    productId:       $item->product_id,
                    fromWarehouseId: $transfer->from_warehouse_id,
                    toWarehouseId:   $transfer->to_warehouse_id,
                    qty:             $item->qty,
                    costPrice:       $item->cost_price,
                    transferId:      $transfer->id,
                    companyId:       $transfer->company_id,
                );
            }

            $transfer->update([
                'status'       => 'completed',
                'completed_at' => now(),
            ]);
        });

        return $transfer->fresh();
    }

    // ─── Cancel transfer ──────────────────────────────────────────

    public function cancel(StockTransfer $transfer, string $reason): StockTransfer
    {
        if (!$transfer->isCancellable()) {
            throw new \Exception("Transfer cannot be cancelled at status: {$transfer->status}");
        }

        $transfer->update([
            'status'        => 'cancelled',
            'cancel_reason' => $reason,
        ]);

        return $transfer->fresh();
    }

    // ─── Helper ───────────────────────────────────────────────────

    private function generateTransferNumber(int $companyId): string
    {
        $year   = now()->format('Y');
        $prefix = "TRF-{$year}-";

        $last = StockTransfer::where('company_id', $companyId)
            ->where('transfer_number', 'like', "{$prefix}%")
            ->orderByDesc('transfer_number')
            ->value('transfer_number');

        $nextNumber = $last
            ? (int) str($last)->afterLast('-')->toString() + 1
            : 1;

        return $prefix . str_pad($nextNumber, 4, '0', STR_PAD_LEFT);
    }
}