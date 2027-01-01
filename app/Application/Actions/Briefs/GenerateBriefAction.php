<?php

namespace App\Application\Actions\Briefs;

use App\Domain\Briefs\Services\ProjectBriefCompositionService;
use App\Exceptions\BriefNotReadyException;
use App\Models\Analysis;
use App\Models\Brief;
use Illuminate\Support\Facades\DB;

final class GenerateBriefAction
{
    public function __construct(
        private readonly ProjectBriefCompositionService $compositionService,
    ) {}

    public function execute(Analysis $analysis): Brief
    {
        if ($analysis->status !== 'completed') {
            throw new BriefNotReadyException(
                'A brief can only be generated from a completed analysis.'
            );
        }

        $analysis->load([
            'requirements',
            'riskAssessments',
            'clarificationQuestions',
        ]);

        $analysisResult = [
            'source_request' => $analysis->source_request,
            'summary' => $analysis->result_summary,
            'requirements' => $analysis->requirements->toArray(),
            'risk_assessments' => $analysis->riskAssessments->toArray(),
            'clarification_questions' => $analysis->clarificationQuestions->toArray(),
        ];

        $content = $this->compositionService->compose($analysisResult);

        return DB::transaction(function () use ($analysis, $content) {
            $brief = Brief::where('analysis_id', $analysis->id)
                ->lockForUpdate()
                ->first();

            if ($brief) {
                $brief->update([
                    'content' => $content,
                    'version' => $brief->version + 1,
                ]);

                return $brief->refresh();
            }

            return Brief::create([
                'analysis_id' => $analysis->id,
                'content' => $content,
                'version' => 1,
            ]);
        });
    }
}
