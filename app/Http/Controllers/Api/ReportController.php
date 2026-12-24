<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Reports\BuyingNeeds;
use App\Services\Reports\ReportService;
use App\Services\Reports\StockAnalysis;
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

    public function buyingNeeds(Request $request, BuyingNeeds $needs): JsonResponse
    {
        return response()->json(['data' => $needs->list($this->filter($request, 'supplier'))]);
    }

    public function abc(StockAnalysis $analysis): JsonResponse
    {
        return response()->json($analysis->abc());
    }

    public function ageing(StockAnalysis $analysis): JsonResponse
    {
        return response()->json($analysis->ageing());
    }

    public function valueByMonth(StockAnalysis $analysis): JsonResponse
    {
        return response()->json(['data' => $analysis->valueByMonth()]);
    }
}
