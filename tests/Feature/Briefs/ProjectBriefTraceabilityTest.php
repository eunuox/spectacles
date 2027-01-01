<?php

use App\Domain\Briefs\Services\ProjectBriefCompositionService;
use App\Exceptions\InvalidAIResponseException;
use App\Infrastructure\AI\Contracts\LLMClientInterface;
use App\Infrastructure\AI\Prompts\ProjectBriefPrompt;
use App\Infrastructure\AI\Providers\AdaptionLabs\AdaptionLabsResponseParser;

function traceabilityTestContent(): array
{
    return [
        'project_overview' => 'An e-commerce platform.',
        'objectives' => [
            'Enable online purchases',
        ],
        'scope' => [
            'in_scope' => ['Product catalogue'],
            'out_of_scope' => [],
            'requires_confirmation' => [],
        ],
        'functional_requirements' => [
            'User authentication',
        ],
        'non_functional_requirements' => [
            'Responsive interface',
        ],
        'deliverables' => [
            'Working web application',
        ],
        'constraints_and_deadlines' => [],
        'client_responsibilities' => [],
        'developer_responsibilities' => [],
        'assumptions' => [],
        'dependencies' => [],
        'risks' => [],
        'unresolved_requirements' => [],
        'open_questions' => [],
        'acceptance_criteria' => [],
        'implementation_considerations' => [],
        'requirement_traceability' => [
            'functional_requirements.0' => [10],
        ],
    ];
}

function createTraceabilityCompositionService(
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

function traceabilityTestAnalysis(): array
{
    return [
        'requirements' => [
            [
                'id' => 10,
                'description' => 'User authentication',
            ],
        ],
    ];
}

it('accepts valid requirement traceability mappings', function () {
    $service = createTraceabilityCompositionService(
        traceabilityTestContent()
    );

    $result = $service->compose(traceabilityTestAnalysis());

    expect($result['requirement_traceability'])
        ->toBe([
            'functional_requirements.0' => [10],
        ]);
});

it('rejects unknown requirement IDs', function () {
    $content = traceabilityTestContent();

    $content['requirement_traceability'] = [
        'functional_requirements.0' => [999],
    ];

    $service = createTraceabilityCompositionService($content);

    expect(fn () => $service->compose(traceabilityTestAnalysis()))
        ->toThrow(InvalidAIResponseException::class);
});

it('rejects non-integer requirement IDs', function () {
    $content = traceabilityTestContent();

    $content['requirement_traceability'] = [
        'functional_requirements.0' => ['10'],
    ];

    $service = createTraceabilityCompositionService($content);

    expect(fn () => $service->compose(traceabilityTestAnalysis()))
        ->toThrow(InvalidAIResponseException::class);
});

it('rejects invalid statement paths', function () {
    $content = traceabilityTestContent();

    $content['requirement_traceability'] = [
        'functional_requirements.99' => [10],
    ];

    $service = createTraceabilityCompositionService($content);

    expect(fn () => $service->compose(traceabilityTestAnalysis()))
        ->toThrow(InvalidAIResponseException::class);
});

it('rejects an empty traceability object when requirements exist', function () {
    $content = traceabilityTestContent();

    $content['requirement_traceability'] = [];

    $service = createTraceabilityCompositionService($content);

    expect(fn () => $service->compose(traceabilityTestAnalysis()))
        ->toThrow(
            InvalidAIResponseException::class,
            'Requirement traceability is empty despite the presence of analysed requirements.'
        );
});

it('accepts an empty traceability object when no requirements exist', function () {
    $content = traceabilityTestContent();

    $content['requirement_traceability'] = [];

    $service = createTraceabilityCompositionService($content);

    $result = $service->compose([
        'requirements' => [],
    ]);

    expect($result['requirement_traceability'])->toBe([]);
});
