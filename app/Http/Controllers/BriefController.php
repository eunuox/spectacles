<?php

namespace App\Http\Controllers;

use App\Application\Actions\Briefs\GenerateBriefAction;
use App\Application\Actions\Briefs\UpdateBriefAction;
use App\Application\Actions\Briefs\ValidateBriefAction;
use App\Http\Requests\Briefs\UpdateBriefRequest;
use App\Models\Analysis;
use App\Models\Brief;
use Illuminate\Http\JsonResponse;

final class BriefController extends Controller
{
    public function store(
        Analysis $analysis,
        GenerateBriefAction $generateBrief,
    ): JsonResponse {
        $brief = $generateBrief->execute($analysis);

        return response()->json([
            'message' => 'Project brief generated successfully.',
            'data' => $brief,
        ], 201);
    }

    public function update(
        UpdateBriefRequest $request,
        Brief $brief,
        UpdateBriefAction $updateBrief,
    ): JsonResponse {
        $updated = $updateBrief->execute(
            $brief,
            $request->validated('content')
        );

        return response()->json([
            'message' => 'Project brief updated successfully.',
            'data' => $updated,
        ]);
    }

    public function validate(
        Brief $brief,
        ValidateBriefAction $validateBrief,
    ): JsonResponse {
        return response()->json([
            'message' => 'Brief validation completed.',
            'data' => $validateBrief->execute($brief),
        ]);
    }
}
