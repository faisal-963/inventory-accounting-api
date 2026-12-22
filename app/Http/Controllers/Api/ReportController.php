<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Reports\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports)
    {
    }

    public function valuation(Request $request): JsonResponse
    {
        return response()->json($this->reports->valuation($this->filter($request, 'warehouse')));
    }

    public function lowStock(): JsonResponse
    {
        return response()->json(['data' => $this->reports->lowStock()]);
    }

    public function trialBalance(): JsonResponse
    {
        return response()->json($this->reports->trialBalance());
    }
}
