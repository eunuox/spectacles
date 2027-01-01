
<?php

use App\Models\Analysis;
use App\Models\Requirement;

beforeEach(function () {
    $this->analysis = Analysis::create([
        'source_request' => 'Build a website with user authentication.',
        'status' => 'completed',
    ]);
});

function createTestRequirement(
    Analysis $analysis,
    ?string $sourcePhrase = null,
    array $evidence = [],
): Requirement {
    return Requirement::create([
        'analysis_id' => $analysis->id,
        'description' => 'Implement user authentication.',
        'status' => 'unclear',
        'source_phrase' => $sourcePhrase,
        'rationale' => 'Requires verification.',
        'evidence' => $evidence,
        'sort_order' => 0,
    ]);
}

it('rejects confirmation without supporting evidence', function () {
    $requirement = createTestRequirement($this->analysis);

    $response = $this->patchJson(
        "/api/v1/requirements/{$requirement->id}",
        [
            'status' => 'confirmed',
        ]
    );

    $response->assertUnprocessable()
        ->assertJsonPath(
            'message',
            'A requirement cannot be confirmed without supporting evidence.'
        );

    expect($requirement->fresh()->status->value)
        ->toBe('unclear');
});

it('rejects fabricated evidence when confirming a requirement', function () {
    $requirement = createTestRequirement(
        $this->analysis,
        'fabricated authentication phrase',
        [
            [
                'source_phrase' => 'fabricated authentication phrase',
                'context' => null,
            ],
        ],
    );

    $response = $this->patchJson(
        "/api/v1/requirements/{$requirement->id}",
        [
            'status' => 'confirmed',
        ]
    );

    $response->assertUnprocessable()
        ->assertJsonPath(
            'message',
            'Requirement evidence does not exist in the original request.'
        );

    expect($requirement->fresh()->status->value)
        ->toBe('unclear');
});

it('allows confirmation when valid supporting evidence exists', function () {
    $requirement = createTestRequirement(
        $this->analysis,
        'user authentication',
        [
            [
                'source_phrase' => 'user authentication',
                'context' => null,
            ],
        ],
    );

    $response = $this->patchJson(
        "/api/v1/requirements/{$requirement->id}",
        [
            'status' => 'confirmed',
        ]
    );

    $response->assertOk()
        ->assertJsonPath('data.status', 'confirmed');

    expect($requirement->fresh()->status->value)
        ->toBe('confirmed');
});
