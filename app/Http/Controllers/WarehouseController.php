<?php

namespace App\Http\Controllers;

use App\Repositories\Interfaces\WarehouseRepositoryInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WarehouseController extends Controller
{
    public function __construct(
        protected WarehouseRepositoryInterface $warehouseRepository
    ) {}

    // GET /api/warehouses
    public function index(): JsonResponse
    {
        $warehouses = $this->warehouseRepository->allByCompany($this->companyId());

        return $this->success($warehouses);
    }

    // POST /api/warehouses
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name'    => 'required|string|max:255',
            'code'    => 'required|string|max:20|unique:warehouses,code',
            'address' => 'nullable|string',
            'phone'   => 'nullable|string|max:20',
        ]);

        $warehouse = $this->warehouseRepository->create([
            ...$data,
            'company_id' => $this->companyId(),
        ]);

        return $this->created($warehouse);
    }

    // GET /api/warehouses/{id}
    public function show(int $id): JsonResponse
    {
        $warehouse = $this->warehouseRepository->findByIdOrFail($id);

        return $this->success($warehouse);
    }

    // PUT /api/warehouses/{id}
    public function update(Request $request, int $id): JsonResponse
    {
        $warehouse = $this->warehouseRepository->findByIdOrFail($id);

        $data = $request->validate([
            'name'      => 'sometimes|string|max:255',
            'address'   => 'nullable|string',
            'phone'     => 'nullable|string|max:20',
            'is_active' => 'sometimes|boolean',
        ]);

        $warehouse = $this->warehouseRepository->update($warehouse, $data);

        return $this->success($warehouse);
    }

    // DELETE /api/warehouses/{id}
    public function destroy(int $id): JsonResponse
    {
        $warehouse = $this->warehouseRepository->findByIdOrFail($id);

        // Guard: can't delete if it has stock movements
        if ($warehouse->stockMovements()->exists()) {
            return $this->error('Cannot delete warehouse with existing stock movements', 422);
        }

        $this->warehouseRepository->delete($warehouse);

        return $this->success(null, 'Warehouse deleted');
    }
}