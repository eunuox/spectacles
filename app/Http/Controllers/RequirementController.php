<?php

namespace App\Http\Controllers;

use App\Application\Actions\Requirements\UpdateRequirementAction;
use App\Http\Requests\Requirements\UpdateRequirementRequest;
use App\Models\Requirement;
use Illuminate\Http\JsonResponse;

final class RequirementController extends Controller
{
    public function update(
        UpdateRequirementRequest $request,
        Requirement $requirement,
        UpdateRequirementAction $updateRequirement,
    ): JsonResponse {
        $updated = $updateRequirement->execute(
            $requirement,
            $request->validated()
        );

        return response()->json([
            'message' => 'Requirement updated successfully.',
            'data' => $updated,
        ]);
    }
}