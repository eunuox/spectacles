
<?php

use App\Domain\Briefs\Services\BriefTraceabilityService;
use App\Models\Analysis;
use App\Models\Brief;

function requirementCoverageFixture(): array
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
        'risks' => [],
        'unresolved_requirements' => [],
        'open_questions' => [],
        'acceptance_criteria' => [],
        'implementation_considerations' => [],

        'requirement_traceability' => [
            'project_overview' => [10],
            'functional_requirements.0' => [10],
            'functional_requirements.1' => [11],
        ],
    ];
}

function createRequirementCoverageBrief(
    array $content,
    array $requirements = []
): Brief {
    $analysis = Analysis::create([
        'source_request' => 'Build an e-commerce platform with authentication and payments.',
        'status' => 'completed',
    ]);

    $createdRequirements = [];

    foreach ($requirements as $requirement) {
        $createdRequirements[] = $analysis->requirements()->create([
            'description' => $requirement['description'],
            'status' => $requirement['status'],
            'source_phrase' => $requirement['source_phrase'] ?? null,
            'rationale' => $requirement['rationale'] ?? null,
            'evidence' => $requirement['evidence'] ?? [],
            'sort_order' => count($createdRequirements) + 1,
        ]);
    }

    // Replace fixture placeholder IDs with actual database IDs.
    if (isset($content['requirement_traceability'])) {
        foreach ($content['requirement_traceability'] as $path => $ids) {
            if (!is_array($ids)) {
                continue;
            }

            $content['requirement_traceability'][$path] = array_map(
                fn ($id) => match ($id) {
                    10 => $createdRequirements[0]->id ?? $id,
                    11 => $createdRequirements[1]->id ?? $id,
                    12 => $createdRequirements[2]->id ?? $id,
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

function requirementCoverageRequirements(): array
{
    return [
        [
            'description' => 'User authentication',
            'status' => 'confirmed',
            'source_phrase' => 'authentication',
            'evidence' => [],
        ],
        [
            'description' => 'Payment processing',
            'status' => 'unclear',
            'source_phrase' => 'payments',
            'rationale' => 'Payment provider is not specified.',
            'evidence' => [
                ['source_phrase' => 'payments'],
            ],
        ],
        [
            'description' => 'Order tracking',
            'status' => 'missing',
            'source_phrase' => null,
            'rationale' => 'Tracking functionality was not specified.',
            'evidence' => [],
        ],
    ];
}

it('identifies represented and unrepresented requirements', function () {
    $brief = createRequirementCoverageBrief(
        requirementCoverageFixture(),
        requirementCoverageRequirements()
    );

    $result = app(BriefTraceabilityService::class)->generate($brief);

    expect($result['requirement_coverage'])
        ->toMatchArray([
            'total_requirements' => 3,
            'represented_requirements' => 2,
            'unrepresented_requirements' => 1,
            'coverage_percentage' => 66.67,
            'missing_classification_mapped' => 0,
        ])
        ->and($result['requirement_coverage']['requirement_details'])
        ->toHaveCount(3);
});

it('identifies unrepresented requirements', function () {
    $content = requirementCoverageFixture();

    $content['requirement_traceability'] = [];

    $brief = createRequirementCoverageBrief(
        $content,
        requirementCoverageRequirements()
    );

    $result = app(BriefTraceabilityService::class)->generate($brief);

    expect($result['requirement_coverage'])
        ->toMatchArray([
            'total_requirements' => 3,
            'represented_requirements' => 0,
            'unrepresented_requirements' => 3,
            'coverage_percentage' => 0,
        ]);
});

it('flags missing-classification requirements referenced by the brief', function () {
    $content = requirementCoverageFixture();

    $content['requirement_traceability'] = [
        'project_overview' => [12],
    ];

    $brief = createRequirementCoverageBrief(
        $content,
        requirementCoverageRequirements()
    );

    $result = app(BriefTraceabilityService::class)->generate($brief);

    expect($result['requirement_coverage'])
        ->toMatchArray([
            'represented_requirements' => 1,
            'missing_classification_mapped' => 1,
        ]);
});

it('rejects references to nonexistent requirement IDs', function () {
    $content = requirementCoverageFixture();

    $content['requirement_traceability'] = [
        'project_overview' => [999],
    ];

    $brief = createRequirementCoverageBrief(
        $content,
        requirementCoverageRequirements()
    );

    $result = app(BriefTraceabilityService::class)->generate($brief);

    expect($result['requirement_coverage']['invalid_requirement_references'])
        ->toHaveCount(1)
        ->and($result['requirement_coverage']['represented_requirements'])
        ->toBe(0);
});

it('returns zero coverage when no requirements exist', function () {
    $content = requirementCoverageFixture();

    $content['requirement_traceability'] = [];

    $brief = createRequirementCoverageBrief(
        $content,
        []
    );

    $result = app(BriefTraceabilityService::class)->generate($brief);

    expect($result['requirement_coverage'])
        ->toMatchArray([
            'total_requirements' => 0,
            'represented_requirements' => 0,
            'unrepresented_requirements' => 0,
            'coverage_percentage' => 0,
            'missing_classification_mapped' => 0,
            'invalid_requirement_references' => [],
            'requirement_details' => [],
        ]);
});
