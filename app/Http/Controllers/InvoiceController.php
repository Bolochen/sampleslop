<?php

namespace App\Http\Controllers;

use App\Repositories\Interfaces\InvoiceRepositoryInterface;
use App\Services\InvoiceService;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InvoiceController extends Controller
{
    public function __construct(
        protected InvoiceRepositoryInterface $invoiceRepository,
        protected InvoiceService             $invoiceService,
        protected PaymentService             $paymentService,
    ) {}

    // GET /api/invoices
    public function index(Request $request): JsonResponse
    {
        $filters = $request->only([
            'status', 'contact_id', 'warehouse_id',
            'date_from', 'date_to', 'search', 'per_page'
        ]);

        $invoices = $this->invoiceRepository->allByCompany($this->companyId(), $filters);

        return $this->success($invoices);
    }

    // POST /api/invoices  — create draft
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'warehouse_id'  => 'required|exists:warehouses,id',
            'contact_id'    => 'required|exists:contacts,id',
            'invoice_date'  => 'required|date',
            'due_date'      => 'nullable|date|after_or_equal:invoice_date',
            'notes'         => 'nullable|string',
            'items'         => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.qty'        => 'required|numeric|min:0.0001',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.cost_price' => 'required|numeric|min:0',
            'items.*.discount'   => 'nullable|numeric|min:0',
        ]);

        $invoice = $this->invoiceService->createDraft([
            ...$data,
            'company_id' => $this->companyId(),
        ]);

        $this->invoiceService->syncItems($invoice, $data['items']);

        return $this->created(
            $this->invoiceRepository->findWithItemsOrFail($invoice->id)
        );
    }

    // GET /api/invoices/{id}
    public function show(int $id): JsonResponse
    {
        $invoice = $this->invoiceRepository->findWithItemsOrFail($id);

        return $this->success($invoice);
    }

    // PUT /api/invoices/{id}  — update draft only
    public function update(Request $request, int $id): JsonResponse
    {
        $invoice = $this->invoiceRepository->findWithItemsOrFail($id);

        $data = $request->validate([
            'contact_id'   => 'sometimes|exists:contacts,id',
            'invoice_date' => 'sometimes|date',
            'due_date'     => 'nullable|date',
            'notes'        => 'nullable|string',
            'items'        => 'sometimes|array|min:1',
            'items.*.product_id' => 'required_with:items|exists:products,id',
            'items.*.qty'        => 'required_with:items|numeric|min:0.0001',
            'items.*.unit_price' => 'required_with:items|numeric|min:0',
            'items.*.cost_price' => 'required_with:items|numeric|min:0',
            'items.*.discount'   => 'nullable|numeric|min:0',
        ]);

        if (isset($data['items'])) {
            $this->invoiceService->syncItems($invoice, $data['items']);
        }

        $this->invoiceRepository->update($invoice, collect($data)->except('items')->toArray());

        return $this->success(
            $this->invoiceRepository->findWithItemsOrFail($id)
        );
    }

    // POST /api/invoices/{id}/confirm
    // Validates stock, reserves qty, creates AR+Revenue journals
    public function confirm(int $id): JsonResponse
    {
        $invoice = $this->invoiceRepository->findWithItemsOrFail($id);
        $invoice = $this->invoiceService->confirm($invoice);

        return $this->success($invoice, 'Invoice confirmed — stock reserved');
    }

    // POST /api/invoices/{id}/payments
    // Record a payment against this invoice
    public function pay(Request $request, int $id): JsonResponse
    {
        $invoice = $this->invoiceRepository->findWithItemsOrFail($id);

        $data = $request->validate([
            'amount'           => 'required|numeric|min:0.01',
            'payment_date'     => 'required|date',
            'method'           => 'required|in:cash,bank_transfer,cheque,other',
            'reference_number' => 'nullable|string|max:100',
            'notes'            => 'nullable|string',
        ]);

        $payment = $this->paymentService->payInvoice($invoice, $data);

        return $this->created($payment, 'Payment recorded');
    }

    // POST /api/invoices/{id}/cancel
    public function cancel(Request $request, int $id): JsonResponse
    {
        $request->validate(['reason' => 'required|string|max:500']);

        $invoice = $this->invoiceRepository->findWithItemsOrFail($id);
        $invoice = $this->invoiceService->cancel($invoice, $request->reason);

        return $this->success($invoice, 'Invoice cancelled and reversed');
    }
}