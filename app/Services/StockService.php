<?php

namespace App\Services;

use App\Exceptions\InsufficientStockException;
use App\Models\ProductWarehouse;
use App\Repositories\Interfaces\StockRepositoryInterface;
use Illuminate\Support\Facades\Auth;

class StockService
{
    public function __construct(
        protected StockRepositoryInterface $stockRepository
    ) {}

    // ─── Reserve stock when invoice is confirmed ──────────────────
    // Stock is "held" for this customer but not physically removed yet.
    // Prevents the same item from being sold to two customers.

    public function reserveStock(
        int $productId,
        int $warehouseId,
        float $qty,
        string $productName
    ): void {
        $stock = $this->stockRepository->findStockForUpdate($productId, $warehouseId);

        if (!$stock->hasEnoughStock($qty)) {
            throw new InsufficientStockException($productName, $qty, $stock->available_qty);
        }

        $stock->increment('qty_reserved', $qty);
    }

    // ─── Release reservation when confirmed invoice is cancelled ──
    // Puts the stock back as "available" without changing qty_on_hand.

    public function releaseReservation(
        int $productId,
        int $warehouseId,
        float $qty
    ): void {
        $stock = $this->stockRepository->findStockForUpdate($productId, $warehouseId);

        $stock->decrement('qty_reserved', max(0, min($qty, $stock->qty_reserved)));
    }

    // ─── Decrease stock when invoice is paid ─────────────────────
    // Physically removes stock from warehouse and releases the reservation.
    // Creates a movement log entry.

    public function decreaseStock(
        int $productId,
        int $warehouseId,
        float $qty,
        float $costPrice,
        string $referenceType,
        int $referenceId,
        int $companyId,
        ?string $notes = null
    ): void {
        $stock = $this->stockRepository->findStockForUpdate($productId, $warehouseId);

        $qtyBefore = $stock->qty_on_hand;

        $stock->decrement('qty_on_hand', $qty);
        $stock->decrement('qty_reserved', min($qty, $stock->qty_reserved));

        $this->stockRepository->createMovement([
            'company_id'     => $companyId,
            'warehouse_id'   => $warehouseId,
            'product_id'     => $productId,
            'created_by'     => Auth::id(),
            'reference_type' => $referenceType,
            'reference_id'   => $referenceId,
            'type'           => 'out',
            'qty'            => $qty,
            'cost_price'     => $costPrice,
            'qty_before'     => $qtyBefore,
            'qty_after'      => $stock->fresh()->qty_on_hand,
            'notes'          => $notes,
        ]);
    }

    // ─── Increase stock when purchase is received ─────────────────
    // Adds stock to warehouse. Creates a movement log entry.
    // Uses upsertStock so it works even if product never existed in this warehouse.

    public function increaseStock(
        int $productId,
        int $warehouseId,
        float $qty,
        float $costPrice,
        string $referenceType,
        int $referenceId,
        int $companyId,
        ?string $notes = null
    ): void {
        $stock = $this->stockRepository->upsertStock($productId, $warehouseId);

        // Re-fetch with lock now that we know the record exists
        $stock = $this->stockRepository->findStockForUpdate($productId, $warehouseId);

        $qtyBefore = $stock->qty_on_hand;

        $stock->increment('qty_on_hand', $qty);

        $this->stockRepository->createMovement([
            'company_id'     => $companyId,
            'warehouse_id'   => $warehouseId,
            'product_id'     => $productId,
            'created_by'     => Auth::id(),
            'reference_type' => $referenceType,
            'reference_id'   => $referenceId,
            'type'           => 'in',
            'qty'            => $qty,
            'cost_price'     => $costPrice,
            'qty_before'     => $qtyBefore,
            'qty_after'      => $stock->fresh()->qty_on_hand,
            'notes'          => $notes,
        ]);
    }

    // ─── Transfer stock between warehouses ────────────────────────
    // Decreases from source, increases at destination.
    // Both movements reference the same stock_transfer.

    public function transferStock(
        int $productId,
        int $fromWarehouseId,
        int $toWarehouseId,
        float $qty,
        float $costPrice,
        int $transferId,
        int $companyId
    ): void {
        // OUT from source warehouse
        $this->decreaseStock(
            productId:     $productId,
            warehouseId:   $fromWarehouseId,
            qty:           $qty,
            costPrice:     $costPrice,
            referenceType: 'stock_transfer',
            referenceId:   $transferId,
            companyId:     $companyId,
            notes:         'Stock transfer out'
        );

        // IN to destination warehouse
        $this->increaseStock(
            productId:     $productId,
            warehouseId:   $toWarehouseId,
            qty:           $qty,
            costPrice:     $costPrice,
            referenceType: 'stock_transfer',
            referenceId:   $transferId,
            companyId:     $companyId,
            notes:         'Stock transfer in'
        );
    }

    // ─── Validate all items before confirming invoice ─────────────
    // Checks all items at once so we can return ALL insufficiencies,
    // not just the first one found.

    public function validateSufficientStock(int $warehouseId, array $items): void
    {
        $errors = [];

        foreach ($items as $item) {
            $stock = $this->stockRepository->findStock($item['product_id'], $warehouseId);

            $available = $stock ? $stock->available_qty : 0;

            if ($available < $item['qty']) {
                $errors[] = "'{$item['product_name']}': requested {$item['qty']}, available {$available}";
            }
        }

        if (!empty($errors)) {
            throw new InsufficientStockException(implode('; ', $errors), 0, 0);
        }
    }
}