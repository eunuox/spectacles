
<?php

use App\Domain\Briefs\Services\ProjectBriefCompositionService;
use App\Exceptions\InvalidAIResponseException;
use App\Infrastructure\AI\Contracts\LLMClientInterface;
use App\Infrastructure\AI\Prompts\ProjectBriefPrompt;
use App\Infrastructure\AI\Providers\AdaptionLabs\AdaptionLabsResponseParser;

function riskValidationTestContent(): array
{
    return [
        'project_overview' => 'A customer portal.',
        'objectives' => [],
        'scope' => [
            'in_scope' => [],
            'out_of_scope' => [],
            'requires_confirmation' => [],
        ],
        'functional_requirements' => [],
        'non_functional_requirements' => [],
        'deliverables' => [],
        'constraints_and_deadlines' => [],
        'client_responsibilities' => [],
        'developer_responsibilities' => [],
        'assumptions' => [],
        'dependencies' => [],
        'risks' => [
            [
                'risk' => 'Shipment data source is undefined.',
                'level' => 'high',
                'mitigation' => 'Confirm the data source.',
                'source_risk_id' => 5,
            ],
            [
                'risk' => 'Timeline may be aggressive.',
                'level' => 'medium',
                'mitigation' => 'Validate feasibility.',
                'source_risk_id' => 6,
            ],
        ],
        'unresolved_requirements' => [],
        'open_questions' => [],
        'acceptance_criteria' => [],
        'implementation_considerations' => [],
        'requirement_traceability' => [],
    ];
}

function createRiskValidationCompositionService(
    array $content
): ProjectBriefCompositionService {
    $client = Mockery::mock(LLMClientInterface::class);

    $client->shouldReceive('generate')
        ->once()
        ->andReturn([
            'choices' => [
                [
                    'message' => [
                        'content' => json_encode($content),
                    ],
                    'finish_reason' => 'stop',
                ],
            ],
        ]);

    return new ProjectBriefCompositionService(
        $client,
        new ProjectBriefPrompt(),
        new AdaptionLabsResponseParser(),
    );
}

function riskValidationTestAnalysis(): array
{
    return [
        'requirements' => [],
        'risk_assessments' => [
            ['id' => 5, 'level' => 'high'],
            ['id' => 6, 'level' => 'medium'],
        ],
    ];
}

it('accepts valid risks with complete source provenance', function () {
    $service = createRiskValidationCompositionService(
        riskValidationTestContent()
    );

    $result = $service->compose(riskValidationTestAnalysis());

    expect($result['risks'])->toHaveCount(2);
});

it('rejects a risk without its risk description', function () {
    $content = riskValidationTestContent();
    unset($content['risks'][0]['risk']);

    $service = createRiskValidationCompositionService($content);

    expect(fn () => $service->compose(riskValidationTestAnalysis()))
        ->toThrow(InvalidAIResponseException::class);
});

it('rejects a risk without its severity level', function () {
    $content = riskValidationTestContent();
    unset($content['risks'][0]['level']);

    $service = createRiskValidationCompositionService($content);

    expect(fn () => $service->compose(riskValidationTestAnalysis()))
        ->toThrow(InvalidAIResponseException::class);
});

it('rejects a risk without its mitigation', function () {
    $content = riskValidationTestContent();
    unset($content['risks'][0]['mitigation']);

    $service = createRiskValidationCompositionService($content);

    expect(fn () => $service->compose(riskValidationTestAnalysis()))
        ->toThrow(InvalidAIResponseException::class);
});

it('rejects a risk without its source risk ID', function () {
    $content = riskValidationTestContent();
    unset($content['risks'][0]['source_risk_id']);

    $service = createRiskValidationCompositionService($content);

    expect(fn () => $service->compose(riskValidationTestAnalysis()))
        ->toThrow(InvalidAIResponseException::class);
});

it('rejects an unknown source risk ID', function () {
    $content = riskValidationTestContent();
    $content['risks'][0]['source_risk_id'] = 999;

    $service = createRiskValidationCompositionService($content);

    expect(fn () => $service->compose(riskValidationTestAnalysis()))
        ->toThrow(InvalidAIResponseException::class);
});

it('rejects duplicate source risk IDs', function () {
    $content = riskValidationTestContent();
    $content['risks'][1]['source_risk_id'] = 5;

    $service = createRiskValidationCompositionService($content);

    expect(fn () => $service->compose(riskValidationTestAnalysis()))
        ->toThrow(InvalidAIResponseException::class);
});

it('rejects omitted analysis risks', function () {
    $content = riskValidationTestContent();
    array_pop($content['risks']);

    $service = createRiskValidationCompositionService($content);

    expect(fn () => $service->compose(riskValidationTestAnalysis()))
        ->toThrow(InvalidAIResponseException::class);
});

it('rejects unsupported risk levels', function () {
    $content = riskValidationTestContent();
    $content['risks'][0]['level'] = 'extreme';

    $service = createRiskValidationCompositionService($content);

    expect(fn () => $service->compose(riskValidationTestAnalysis()))
        ->toThrow(InvalidAIResponseException::class);
});

it('rejects a risk with a severity different from its source assessment', function () {
    $content = riskValidationTestContent();

    // Source risk ID 5 has severity "high".
    // The generated brief incorrectly changes it to "medium".
    $content['risks'][0]['level'] = 'medium';

    $service = createRiskValidationCompositionService($content);

    expect(fn () => $service->compose(riskValidationTestAnalysis()))
        ->toThrow(InvalidAIResponseException::class);
});
