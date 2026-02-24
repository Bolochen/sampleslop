<?php

namespace App\Http\Controllers;

use App\Repositories\Interfaces\PurchaseOrderRepositoryInterface;
use App\Services\PurchaseOrderService;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PurchaseOrderController extends Controller
{
    public function __construct(
        protected PurchaseOrderRepositoryInterface $purchaseOrderRepository,
        protected PurchaseOrderService             $purchaseOrderService,
        protected PaymentService                   $paymentService,
    ) {}

    // GET /api/purchase-orders
    public function index(Request $request): JsonResponse
    {
        $filters = $request->only([
            'status', 'contact_id', 'date_from', 'date_to', 'search', 'per_page'
        ]);

        $orders = $this->purchaseOrderRepository->allByCompany($this->companyId(), $filters);

        return $this->success($orders);
    }

    // POST /api/purchase-orders
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'warehouse_id'  => 'required|exists:warehouses,id',
            'contact_id'    => 'required|exists:contacts,id',
            'order_date'    => 'required|date',
            'expected_date' => 'nullable|date|after_or_equal:order_date',
            'notes'         => 'nullable|string',
            'items'         => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.qty'        => 'required|numeric|min:0.0001',
            'items.*.unit_cost'  => 'required|numeric|min:0',
        ]);

        $po = $this->purchaseOrderService->createDraft([
            ...$data,
            'company_id' => $this->companyId(),
        ]);

        $this->purchaseOrderService->syncItems($po, $data['items']);

        return $this->created(
            $this->purchaseOrderRepository->findWithItemsOrFail($po->id)
        );
    }

    // GET /api/purchase-orders/{id}
    public function show(int $id): JsonResponse
    {
        $po = $this->purchaseOrderRepository->findWithItemsOrFail($id);

        return $this->success($po);
    }

    // POST /api/purchase-orders/{id}/send
    // Mark PO as sent to supplier
    public function send(int $id): JsonResponse
    {
        $po = $this->purchaseOrderRepository->findWithItemsOrFail($id);

        if ($po->status !== 'draft') {
            return $this->error("Only draft purchase orders can be sent", 422);
        }

        $this->purchaseOrderRepository->update($po, ['status' => 'sent']);

        return $this->success($po->fresh(), 'Purchase order sent to supplier');
    }

    // POST /api/purchase-orders/{id}/receive
    // Record goods received — can be partial
    public function receive(Request $request, int $id): JsonResponse
    {
        $po = $this->purchaseOrderRepository->findWithItemsOrFail($id);

        $data = $request->validate([
            'received_date' => 'required|date',
            'items'         => 'required|array|min:1',
            'items.*.purchase_order_item_id' => 'required|exists:purchase_order_items,id',
            'items.*.qty_received'           => 'required|numeric|min:0.0001',
            'items.*.unit_cost'              => 'nullable|numeric|min:0',
        ]);

        $receipt = $this->purchaseOrderService->receiveGoods(
            $po,
            $data['items'],
            $data['received_date']
        );

        return $this->created($receipt, 'Goods received — stock updated');
    }

    // POST /api/purchase-orders/{id}/payments
    public function pay(Request $request, int $id): JsonResponse
    {
        $po = $this->purchaseOrderRepository->findWithItemsOrFail($id);

        $data = $request->validate([
            'amount'           => 'required|numeric|min:0.01',
            'payment_date'     => 'required|date',
            'method'           => 'required|in:cash,bank_transfer,cheque,other',
            'reference_number' => 'nullable|string|max:100',
            'notes'            => 'nullable|string',
        ]);

        $payment = $this->paymentService->payPurchaseOrder($po, $data);

        return $this->created($payment, 'Payment to supplier recorded');
    }

    // POST /api/purchase-orders/{id}/cancel
    public function cancel(Request $request, int $id): JsonResponse
    {
        $request->validate(['reason' => 'required|string|max:500']);

        $po = $this->purchaseOrderRepository->findWithItemsOrFail($id);
        $po = $this->purchaseOrderService->cancel($po, $request->reason);

        return $this->success($po, 'Purchase order cancelled');
    }
}