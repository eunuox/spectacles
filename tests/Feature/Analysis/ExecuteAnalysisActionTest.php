
<?php

use App\Application\Actions\Analysis\ExecuteAnalysisAction;
use App\Infrastructure\AI\Contracts\LLMClientInterface;
use App\Models\Analysis;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->analysis = Analysis::create([
        'source_request' => 'Build a website with user authentication and payment integration.',
        'status' => 'pending',
    ]);
});

/*
|--------------------------------------------------------------------------
| Test Data
|--------------------------------------------------------------------------
*/

function validAnalysisResponse(array $overrides = []): array
{
    return array_replace_recursive([
        'summary' => 'Project requirements analysed successfully.',

        'requirements' => [
            [
                'description' => 'Implement user authentication.',
                'status' => 'confirmed',
                'source_phrase' => 'user authentication',
                'rationale' => 'Explicitly requested.',
                'evidence' => [
                    [
                        'source_phrase' => 'user authentication',
                        'context' => null,
                    ],
                ],
                'sort_order' => 0,
            ],
            [
                'description' => 'Implement payment integration.',
                'status' => 'unclear',
                'source_phrase' => 'payment integration',
                'rationale' => 'Payment provider is unspecified.',
                'evidence' => [
                    [
                        'source_phrase' => 'payment integration',
                        'context' => null,
                    ],
                ],
                'sort_order' => 1,
            ],
        ],

        'risk_assessments' => [],

        'clarification_questions' => [
            [
                'requirement_index' => 1,
                'question' => 'Which payment gateway should be integrated?',
                'rationale' => 'The payment provider is unspecified.',
                'priority' => 1,
            ],
        ],
    ], $overrides);
}

/*
|--------------------------------------------------------------------------
| Mock AI Client
|--------------------------------------------------------------------------
*/

function mockClassificationService(array $response): void
{
    $mock = Mockery::mock(LLMClientInterface::class);

    $mock->shouldReceive('generate')
        ->once()
        ->andReturn([
            'choices' => [
                [
                    'message' => [
                        'content' => json_encode(
                            $response,
                            JSON_THROW_ON_ERROR
                        ),
                    ],
                ],
            ],
        ]);

    app()->instance(LLMClientInterface::class, $mock);
}

/*
|--------------------------------------------------------------------------
| Clarification Mapping Tests
|--------------------------------------------------------------------------
*/

it('maps clarification questions to the correct requirement', function () {
    mockClassificationService(validAnalysisResponse());

    $result = app(ExecuteAnalysisAction::class)
        ->execute($this->analysis);

    $requirement = $result->requirements->get(1);
    $question = $result->clarificationQuestions->first();

    expect($question->requirement_id)
        ->toBe($requirement->id)
        ->and($question->question)
        ->toBe('Which payment gateway should be integrated?')
        ->and($result->status)
        ->toBe('completed');
});

it('allows project-wide clarification questions without a requirement association', function () {
    mockClassificationService(
        validAnalysisResponse([
            'clarification_questions' => [
                [
                    'requirement_index' => null,
                    'question' => 'What is the expected project deadline?',
                    'rationale' => 'The overall timeline is unspecified.',
                    'priority' => 1,
                ],
            ],
        ])
    );

    $result = app(ExecuteAnalysisAction::class)
        ->execute($this->analysis);

    $question = $result->clarificationQuestions->first();

    expect($question->requirement_id)->toBeNull()
        ->and($question->question)
        ->toBe('What is the expected project deadline?');
});

it('maps multiple clarification questions to their respective requirements', function () {
    mockClassificationService(
        validAnalysisResponse([
            'clarification_questions' => [
                [
                    'requirement_index' => 0,
                    'question' => 'Should authentication support social login?',
                    'rationale' => 'Authentication methods are unspecified.',
                    'priority' => 1,
                ],
                [
                    'requirement_index' => 1,
                    'question' => 'Which payment gateway should be used?',
                    'rationale' => 'Payment provider is unspecified.',
                    'priority' => 2,
                ],
            ],
        ])
    );

    $result = app(ExecuteAnalysisAction::class)
        ->execute($this->analysis);

    $questions = $result->clarificationQuestions;

    expect($questions)->toHaveCount(2)
        ->and($questions[0]->requirement_id)
        ->toBe($result->requirements[0]->id)
        ->and($questions[1]->requirement_id)
        ->toBe($result->requirements[1]->id);
});

it('rejects clarification questions referencing an invalid requirement index', function () {
    mockClassificationService(
        validAnalysisResponse([
            'clarification_questions' => [
                [
                    'requirement_index' => 99,
                    'question' => 'Invalid association?',
                    'rationale' => 'Testing invalid index.',
                    'priority' => 1,
                ],
            ],
        ])
    );

    expect(
        fn () => app(ExecuteAnalysisAction::class)
            ->execute($this->analysis)
    )->toThrow(ValidationException::class);

    expect($this->analysis->fresh()->status)
        ->toBe('failed')
        ->and($this->analysis->requirements()->count())
        ->toBe(0)
        ->and($this->analysis->clarificationQuestions()->count())
        ->toBe(0);
});
