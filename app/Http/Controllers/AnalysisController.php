<?php

namespace App\Http\Controllers;

use App\Application\Actions\Analysis\CreateAnalysisAction;
use App\Application\Actions\Analysis\RetrieveAnalysisAction;
use App\Application\DTOs\Analysis\AnalysisInputData;
use App\Http\Requests\Analysis\StoreAnalysisRequest;
use Illuminate\Http\JsonResponse;

final class AnalysisController extends Controller
{
    public function store(
        StoreAnalysisRequest $request,
        CreateAnalysisAction $createAnalysis,
    ): JsonResponse {
        $analysis = $createAnalysis->execute(
            new AnalysisInputData(
                sourceRequest: $request->validated('source_request')
            )
        );

        return response()->json([
            'message' => 'Analysis completed successfully.',
            'data' => $analysis,
        ], 201);
    }

    public function show(
        int $analysis,
        RetrieveAnalysisAction $retrieveAnalysis,
    ): JsonResponse {
        $result = $retrieveAnalysis->execute($analysis);

        return response()->json([
            'data' => $result,
        ]);
    }
}