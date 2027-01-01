<?php

use App\Application\Actions\Analysis\ExecuteAnalysisAction;
use App\Domain\Evidence\Services\EvidenceVerificationService;
use App\Domain\Requirements\Services\RequirementClassificationService;
use App\Exceptions\EvidenceVerificationException;
use App\Infrastructure\AI\Contracts\LLMClientInterface;
use App\Models\Analysis;
use Illuminate\Validation\ValidationException;

function analysisTestResponse(array $overrides = []): array
{
    return array_replace([
        'summary' => 'A customer portal with shipment tracking.',
        'requirements' => [
            [
                'description' => 'Implement shipment tracking.',
                'status' => 'confirmed',
                'source_phrase' => 'track shipments',
                'rationale' => null,
                'evidence' => [
                    [
                        'source_phrase' => 'track shipments',
                        'context' => null,
                    ],
                ],
                'sort_order' => 0,
            ],
        ],
        'risk_assessments' => [],
        'clarification_questions' => [],
    ], $overrides);
}

function mockAnalysisLLMResponse(array $response): void
{
    $client = Mockery::mock(LLMClientInterface::class);

    $client->shouldReceive('generate')
        ->once()
        ->andReturn([
            'choices' => [
                [
                    'message' => [
                        'content' => json_encode($response),
                    ],
                ],
            ],
        ]);

    app()->instance(LLMClientInterface::class, $client);
}

beforeEach(function () {
    $this->analysis = Analysis::create([
        'source_request' => 'Build a customer portal. Users must track shipments.',
        'status' => 'pending',
    ]);
});

it('persists verified requirements and completes the analysis', function () {
    mockAnalysisLLMResponse(analysisTestResponse());

    $result = app(ExecuteAnalysisAction::class)->execute($this->analysis);

    expect($result->status)->toBe('completed')
        ->and($result->requirements)->toHaveCount(1)
        ->and($result->requirements->first()->source_phrase)
        ->toBe('track shipments');

    $this->assertDatabaseHas('requirements', [
        'analysis_id' => $this->analysis->id,
        'description' => 'Implement shipment tracking.',
        'status' => 'confirmed',
    ]);
});

it('rejects fabricated evidence', function () {
    $response = analysisTestResponse();

    $response['requirements'][0]['source_phrase'] =
        'fabricated shipment phrase';

    $response['requirements'][0]['evidence'] = [
        [
            'source_phrase' => 'fabricated shipment phrase',
            'context' => null,
        ],
    ];

    mockAnalysisLLMResponse($response);

    expect(fn () => app(ExecuteAnalysisAction::class)->execute($this->analysis))
        ->toThrow(EvidenceVerificationException::class);

    expect($this->analysis->fresh()->status)->toBe('failed');

    $this->assertDatabaseCount('requirements', 0);
});

it('rejects confirmed requirements without supporting evidence', function () {
    $response = analysisTestResponse();

    $response['requirements'][0]['source_phrase'] = null;
    $response['requirements'][0]['evidence'] = [];

    mockAnalysisLLMResponse($response);

    expect(fn () => app(ExecuteAnalysisAction::class)->execute($this->analysis))
        ->toThrow(ValidationException::class);

    expect($this->analysis->fresh()->status)->toBe('failed');
});

it('rejects missing requirements containing source evidence', function () {
    $response = analysisTestResponse();

    $response['requirements'][0]['status'] = 'missing';
    $response['requirements'][0]['source_phrase'] = null;
    $response['requirements'][0]['evidence'] = [
        [
            'source_phrase' => 'track shipments',
            'context' => null,
        ],
    ];

    mockAnalysisLLMResponse($response);

    expect(fn () => app(ExecuteAnalysisAction::class)->execute($this->analysis))
        ->toThrow(ValidationException::class);
});

it('stores clarification questions with valid requirement references', function () {
    $response = analysisTestResponse();

    $response['clarification_questions'] = [
        [
            'requirement_index' => 0,
            'question' => 'Which shipment carriers should be supported?',
            'rationale' => 'The supported carriers are unspecified.',
            'priority' => 1,
        ],
        [
            'requirement_index' => null,
            'question' => 'Is there an expected launch date?',
            'rationale' => 'No launch date was provided.',
            'priority' => 2,
        ],
    ];

    mockAnalysisLLMResponse($response);

    $result = app(ExecuteAnalysisAction::class)->execute($this->analysis);

    expect($result->clarificationQuestions)->toHaveCount(2)
        ->and($result->clarificationQuestions[0]->requirement_id)
        ->toBe($result->requirements[0]->id)
        ->and($result->clarificationQuestions[1]->requirement_id)
        ->toBeNull();
});

it('rejects clarification questions referencing nonexistent requirements', function () {
    $response = analysisTestResponse();

    $response['clarification_questions'] = [
        [
            'requirement_index' => 5,
            'question' => 'Which carriers should be supported?',
            'rationale' => 'Carrier requirements are unclear.',
            'priority' => 1,
        ],
    ];

    mockAnalysisLLMResponse($response);

    expect(fn () => app(ExecuteAnalysisAction::class)->execute($this->analysis))
        ->toThrow(ValidationException::class);

    expect($this->analysis->fresh()->status)->toBe('failed');
});

it('rejects risk assessments referencing nonexistent requirements', function () {
    $response = analysisTestResponse();

    $response['risk_assessments'] = [
        [
            'requirement_index' => 5,
            'level' => 'high',
            'score' => 80,
            'explanation' => 'The requirement is risky.',
            'mitigation' => 'Review the requirement.',
        ],
    ];

    mockAnalysisLLMResponse($response);

    expect(fn () => app(ExecuteAnalysisAction::class)->execute($this->analysis))
        ->toThrow(ValidationException::class);
});
