<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AnalysisController;
use App\Http\Controllers\RequirementController;
use App\Http\Controllers\BriefController;

Route::prefix('v1')->group(function () {

    // Analysis
    Route::post('/analyses', [AnalysisController::class, 'store']);
    Route::get('/analyses/{analysis}', [AnalysisController::class, 'show']);

    // Requirements
    Route::patch('/requirements/{requirement}', [
        RequirementController::class,
        'update'
    ]);

    // Project Briefs
    Route::post('/analyses/{analysis}/brief', [
        BriefController::class,
        'store'
    ]);

    Route::patch('/briefs/{brief}', [
        BriefController::class,
        'update'
    ]);

    Route::post('/briefs/{brief}/validate', [
        BriefController::class,
        'validate',
    ]);
});
