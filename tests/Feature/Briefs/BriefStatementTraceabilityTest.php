
<?php

use App\Domain\Briefs\Services\BriefTraceabilityService;
use App\Models\Analysis;
use App\Models\Brief;

function statementTraceabilityFixture(): array
{
    return [
        'project_overview' => 'An e-commerce platform.',

        'objectives' => [
            'Enable online purchases.',
        ],

        'scope' => [
            'in_scope' => ['Product catalogue'],
            'out_of_scope' => [],
            'requires_confirmation' => [],
        ],

        'functional_requirements' => [
            'User authentication',
            'Payment processing',
        ],

        'non_functional_requirements' => [],
        'deliverables' => ['Working web application'],
        'constraints_and_deadlines' => [],
        'client_responsibilities' => [],
        'developer_responsibilities' => [],
        'assumptions' => [],
        'dependencies' => [],

        'risks' => [
            [
                'risk' => 'Payment failure',
                'level' => 'high',
                'mitigation' => 'Implement payment retry handling.',
            ],
        ],

        'unresolved_requirements' => [],
        'open_questions' => [],
        'acceptance_criteria' => [],
        'implementation_considerations' => [],

        // Temporary IDs are replaced with actual database IDs
        // inside createStatementTraceabilityBrief().
        'requirement_traceability' => [
            'project_overview' => [10],
            'functional_requirements.0' => [10],
            'risks.0.risk' => [11],
        ],
    ];
}

function createStatementTraceabilityBrief(array $content): Brief
{
    $analysis = Analysis::create([
        'source_request' => 'Build an e-commerce platform with authentication and payments.',
        'status' => 'completed',
    ]);

    $requirements = $analysis->requirements()->createMany([
        [
            'description' => 'User authentication',
            'status' => 'confirmed',
            'source_phrase' => 'authentication',
            'sort_order' => 1,
        ],
        [
            'description' => 'Payment processing',
            'status' => 'confirmed',
            'source_phrase' => 'payments',
            'sort_order' => 2,
        ],
    ]);

    $requirementIds = $requirements->pluck('id')->all();

    if (isset($content['requirement_traceability'])) {
        foreach ($content['requirement_traceability'] as $path => $ids) {
            if (!is_array($ids)) {
                continue;
            }

            $content['requirement_traceability'][$path] = array_map(
                fn ($id) => match ($id) {
                    10 => $requirementIds[0],
                    11 => $requirementIds[1],
                    default => $id,
                },
                $ids
            );
        }
    }

    return Brief::create([
        'analysis_id' => $analysis->id,
        'content' => $content,
        'version' => 1,
    ]);
}

it('calculates statement traceability coverage', function () {
    $brief = createStatementTraceabilityBrief(
        statementTraceabilityFixture()
    );

    $result = app(BriefTraceabilityService::class)->generate($brief);

    expect($result['statement_traceability'])
        ->toMatchArray([
            'total_statements' => 8,
            'mapped_statements' => 3,
            'unmapped_statements' => 5,
            'coverage_percentage' => 37.5,
            'invalid_mappings' => [],
        ]);
});

it('detects invalid statement mappings', function () {
    $content = statementTraceabilityFixture();

    $content['requirement_traceability'] = [
        'functional_requirements.99' => [10],
    ];

    $brief = createStatementTraceabilityBrief($content);

    $result = app(BriefTraceabilityService::class)->generate($brief);

    expect($result['statement_traceability']['invalid_mappings'])
        ->toHaveCount(1)
        ->and($result['statement_traceability']['mapped_statements'])
        ->toBe(0);
});

it('returns zero coverage when no statements exist', function () {
    $brief = createStatementTraceabilityBrief([
        'project_overview' => '',
        'requirement_traceability' => [],
    ]);

    $result = app(BriefTraceabilityService::class)->generate($brief);

    expect($result['statement_traceability'])
        ->toMatchArray([
            'total_statements' => 0,
            'mapped_statements' => 0,
            'unmapped_statements' => 0,
            'coverage_percentage' => 0,
        ]);
});
