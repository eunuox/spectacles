
<?php

use App\Domain\Briefs\Services\BriefConsistencyValidationService;
use App\Models\Analysis;
use App\Models\Brief;

function consistencyFixture(array $requirements, array $mappings): Brief
{
    $analysis = Analysis::create([
        'source_request' => 'Build an e-commerce platform.',
        'status' => 'completed',
    ]);

    $created = [];

    foreach ($requirements as $requirement) {
        $created[] = $analysis->requirements()->create([
            'description' => $requirement['description'],
            'status' => $requirement['status'],
            'source_phrase' => $requirement['source_phrase'] ?? null,
            'rationale' => $requirement['rationale'] ?? null,
            'evidence' => $requirement['evidence'] ?? [],
            'sort_order' => count($created) + 1,
        ]);
    }

    foreach ($mappings as $path => $indexes) {
        $mappings[$path] = array_map(
            fn (int $index) => $created[$index]->id,
            $indexes
        );
    }

    $content = validBriefContent();

    $content['requirement_traceability'] = $mappings;

    return Brief::create([
        'analysis_id' => $analysis->id,
        'content' => $content,
        'version' => 1,
    ]);
}

it('detects missing requirements mapped to finalized functionality', function () {
    $brief = consistencyFixture(
        [
            [
                'description' => 'Order tracking',
                'status' => 'missing',
            ],
        ],
        [
            'functional_requirements.0' => [0],
        ]
    );

    $result = app(BriefConsistencyValidationService::class)
        ->validate($brief);

    expect($result['is_consistent'])->toBeFalse()
        ->and($result['issues'][0]['code'])
        ->toBe('MISSING_REQUIREMENT_IN_SCOPE');
});

it('detects requirements mapped to conflicting scope categories', function () {
    $brief = consistencyFixture(
        [
            [
                'description' => 'User authentication',
                'status' => 'confirmed',
                'source_phrase' => 'authentication',
            ],
        ],
        [
            'scope.in_scope.0' => [0],
            'scope.out_of_scope.0' => [0],
        ]
    );

    $content = $brief->content;
    $content['scope']['out_of_scope'] = ['Mobile application'];
    $brief->update(['content' => $content]);

    $result = app(BriefConsistencyValidationService::class)
        ->validate($brief);

    expect($result['is_consistent'])->toBeFalse()
        ->and($result['issues'][0]['code'])
        ->toBe('REQUIREMENT_IN_CONFLICTING_SCOPE');
});

it('warns when unclear requirements are mapped as confirmed functionality', function () {
    $brief = consistencyFixture(
        [
            [
                'description' => 'Payment gateway provider',
                'status' => 'unclear',
                'source_phrase' => 'payment gateway',
                'rationale' => 'Provider is not specified.',
            ],
        ],
        [
            'functional_requirements.0' => [0],
        ]
    );

    $result = app(BriefConsistencyValidationService::class)
        ->validate($brief);

    expect($result['is_consistent'])->toBeTrue()
        ->and($result['warnings'][0]['code'])
        ->toBe('UNCLEAR_REQUIREMENT_PRESENTED_AS_CONFIRMED');
});

it('detects unresolved requirements also mapped to finalized functionality', function () {
    $brief = consistencyFixture(
        [
            [
                'description' => 'Payment gateway provider',
                'status' => 'unclear',
                'source_phrase' => 'payment gateway',
                'rationale' => 'Provider is not specified.',
            ],
        ],
        [
            'functional_requirements.0' => [0],
        ]
    );

    $content = $brief->content;
    $content['unresolved_requirements'] = [
        'Payment gateway provider',
    ];

    $brief->update(['content' => $content]);

    $result = app(BriefConsistencyValidationService::class)
        ->validate($brief);

    expect($result['is_consistent'])->toBeFalse()
        ->and(collect($result['issues'])->pluck('code'))
        ->toContain('UNRESOLVED_REQUIREMENT_PRESENTED_AS_FINALIZED');
});

it('returns a consistent result when no conflicting mappings exist', function () {
    $brief = consistencyFixture(
        [
            [
                'description' => 'User authentication',
                'status' => 'confirmed',
                'source_phrase' => 'authentication',
            ],
        ],
        [
            'scope.in_scope.0' => [0],
        ]
    );

    $result = app(BriefConsistencyValidationService::class)
        ->validate($brief);

    expect($result['is_consistent'])->toBeTrue()
        ->and($result['issues'])->toBeEmpty()
        ->and($result['warnings'])->toBeEmpty();
});
