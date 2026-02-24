<?php

namespace App\Http\Controllers;

use App\Services\ReportService;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function __construct(
        protected ReportService $reportService
    ) {}

    // GET /api/dashboard
    public function index(): JsonResponse
    {
        $summary = $this->reportService->getDashboardSummary($this->companyId());

        return $this->success($summary);
    }
}