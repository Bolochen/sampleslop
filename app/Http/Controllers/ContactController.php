<?php

namespace App\Http\Controllers;

use App\Repositories\Interfaces\ContactRepositoryInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ContactController extends Controller
{
    public function __construct(
        protected ContactRepositoryInterface $contactRepository
    ) {}

    // GET /api/contacts
    public function index(Request $request): JsonResponse
    {
        $filters = $request->only(['search', 'type', 'is_active', 'per_page']);

        $contacts = $this->contactRepository->allByCompany($this->companyId(), $filters);

        return $this->success($contacts);
    }

    // GET /api/contacts/customers  — quick list for invoice form dropdown
    public function customers(): JsonResponse
    {
        return $this->success(
            $this->contactRepository->getCustomers($this->companyId())
        );
    }

    // GET /api/contacts/suppliers  — quick list for PO form dropdown
    public function suppliers(): JsonResponse
    {
        return $this->success(
            $this->contactRepository->getSuppliers($this->companyId())
        );
    }

    // POST /api/contacts
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type'       => 'required|in:customer,supplier,both',
            'name'       => 'required|string|max:255',
            'email'      => 'nullable|email|max:255',
            'phone'      => 'nullable|string|max:20',
            'address'    => 'nullable|string',
            'tax_number' => 'nullable|string|max:50',
        ]);

        $contact = $this->contactRepository->create([
            ...$data,
            'company_id' => $this->companyId(),
        ]);

        return $this->created($contact);
    }

    // GET /api/contacts/{id}
    public function show(int $id): JsonResponse
    {
        $contact = $this->contactRepository->findByIdOrFail($id);

        return $this->success([
            'contact'              => $contact,
            'outstanding_receivable' => $contact->outstanding_receivable,
            'outstanding_payable'    => $contact->outstanding_payable,
        ]);
    }

    // PUT /api/contacts/{id}
    public function update(Request $request, int $id): JsonResponse
    {
        $contact = $this->contactRepository->findByIdOrFail($id);

        $data = $request->validate([
            'name'       => 'sometimes|string|max:255',
            'email'      => 'nullable|email|max:255',
            'phone'      => 'nullable|string|max:20',
            'address'    => 'nullable|string',
            'tax_number' => 'nullable|string|max:50',
            'is_active'  => 'sometimes|boolean',
        ]);

        $contact = $this->contactRepository->update($contact, $data);

        return $this->success($contact);
    }
}