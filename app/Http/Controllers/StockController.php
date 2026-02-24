<?php

namespace App\Http\Controllers;

use App\Repositories\Interfaces\StockRepositoryInterface;
use App\Services\StockTransferService;
use App\Models\StockTransfer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StockController extends Controller
{
    public function __construct(
        protected StockRepositoryInterface $stockRepository,
        protected StockTransferService     $stockTransferService,
    ) {}

    // GET /api/stock?warehouse_id=1&product_id=5
    // View current stock levels with filters
    public function index(Request $request): JsonResponse
    {
        $query = \App\Models\ProductWarehouse::with(['product.category', 'warehouse'])
            ->whereHas('product', fn($q) => $q->where('company_id', $this->companyId()));

        if ($request->warehouse_id) {
            $query->where('warehouse_id', $request->warehouse_id);
        }

        if ($request->product_id) {
            $query->where('product_id', $request->product_id);
        }

        $stock = $query->paginate($request->per_page ?? 20);

        return $this->success($stock);
    }

    // GET /api/stock/{productId}/movements?warehouse_id=1
    // Audit log for a specific product in a warehouse
    public function movements(Request $request, int $productId): JsonResponse
    {
        $request->validate(['warehouse_id' => 'required|integer|exists:warehouses,id']);

        $movements = $this->stockRepository->getMovementsByProduct(
            $productId,
            $request->warehouse_id
        );

        return $this->success($movements);
    }

    // POST /api/stock/transfers
    public function createTransfer(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from_warehouse_id' => 'required|exists:warehouses,id',
            'to_warehouse_id'   => 'required|exists:warehouses,id|different:from_warehouse_id',
            'transfer_date'     => 'required|date',
            'notes'             => 'nullable|string',
            'items'             => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.qty'        => 'required|numeric|min:0.0001',
        ]);

        $transfer = $this->stockTransferService->createDraft([
            ...$data,
            'company_id' => $this->companyId(),
        ]);

        foreach ($data['items'] as $item) {
            $transfer->items()->create($item);
        }

        return $this->created($transfer->load('items.product'));
    }

    // POST /api/stock/transfers/{id}/send
    public function sendTransfer(int $id): JsonResponse
    {
        $transfer = StockTransfer::findOrFail($id);
        $transfer = $this->stockTransferService->send($transfer);

        return $this->success($transfer, 'Transfer dispatched');
    }

    // POST /api/stock/transfers/{id}/complete
    public function completeTransfer(int $id): JsonResponse
    {
        $transfer = StockTransfer::findOrFail($id);
        $transfer = $this->stockTransferService->complete($transfer);

        return $this->success($transfer, 'Transfer completed — stock moved');
    }

    // POST /api/stock/transfers/{id}/cancel
    public function cancelTransfer(Request $request, int $id): JsonResponse
    {
        $request->validate(['reason' => 'required|string']);

        $transfer = StockTransfer::findOrFail($id);
        $transfer = $this->stockTransferService->cancel($transfer, $request->reason);

        return $this->success($transfer, 'Transfer cancelled');
    }
}