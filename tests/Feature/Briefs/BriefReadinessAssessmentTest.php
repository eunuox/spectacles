
<?php

use App\Domain\Briefs\Services\BriefReadinessAssessmentService;
use App\Models\Analysis;
use App\Models\Brief;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function createReadinessBrief(
    array $requirements = [],
    ?array $content = null
): Brief {
    $analysis = Analysis::create([
        'source_request' => 'Build an e-commerce platform with user authentication and payments.',
        'status' => 'completed',
        'result_summary' => 'E-commerce platform analysis.',
    ]);

    foreach ($requirements as $requirement) {
        $analysis->requirements()->create([
            'description' => $requirement['description'],
            'status' => $requirement['status'],
            'source_phrase' => $requirement['source_phrase'] ?? null,
            'evidence' => $requirement['evidence'] ?? [],
            'sort_order' => 0,
        ]);
    }

    return Brief::create([
        'analysis_id' => $analysis->id,
        'content' => $content ?? readinessBriefContent(),
        'version' => 1,
    ]);
}

function readinessBriefContent(): array
{
    return [
        'project_overview' => 'An e-commerce platform.',
        'objectives' => [
            'Enable online purchases.',
        ],
        'scope' => [
            'in_scope' => ['Product browsing.'],
            'out_of_scope' => [],
            'requires_confirmation' => [],
        ],
        'functional_requirements' => [
            'Users can browse products.',
        ],
        'non_functional_requirements' => [
            'The platform should be reliable.',
        ],
        'deliverables' => [
            'A working e-commerce platform.',
        ],
        'constraints_and_deadlines' => [],
        'client_responsibilities' => [
            'Provide product information.',
        ],
        'developer_responsibilities' => [
            'Develop the platform.',
        ],
        'assumptions' => [],
        'dependencies' => [],
        'risks' => [],
        'unresolved_requirements' => [],
        'open_questions' => [],
        'acceptance_criteria' => [
            'Users can complete purchases.',
        ],
        'implementation_considerations' => [],
        'requirement_traceability' => [],
    ];
}

it('returns needs review when semantic review is required', function () {
    $brief = createReadinessBrief();

    $result = app(BriefReadinessAssessmentService::class)->assess($brief);

    expect($result['status'])->toBe('needs_review')
        ->and($result['score'])->toBe(97)
        ->and($result['summary']['total_warnings'])->toBeGreaterThan(0);
});

it('returns needs review when only warnings exist', function () {
    $content = readinessBriefContent();
    $content['acceptance_criteria'] = [];

    $brief = createReadinessBrief(content: $content);

    $result = app(BriefReadinessAssessmentService::class)->assess($brief);

    expect($result['status'])->toBe('needs_review')
        ->and($result['summary']['total_warnings'])->toBeGreaterThan(0);
});

it('returns not ready when high severity issues exist', function () {
    $brief = createReadinessBrief([
        [
            'description' => 'Users can make payments.',
            'status' => 'unclear',
        ],
    ]);

    $result = app(BriefReadinessAssessmentService::class)->assess($brief);

    expect($result['status'])->toBe('not_ready')
        ->and($result['summary']['high_issues'])->toBeGreaterThan(0);
});

it('defines the critical issue scoring weight', function () {
    $brief = createReadinessBrief();

    $result = app(BriefReadinessAssessmentService::class)->assess($brief);

    expect($result['scoring']['weights']['critical_issue'])->toBe(25)
        ->and($result['scoring']['score_is_ai_confidence'])->toBeFalse();
});

it('never allows the readiness score below zero', function () {
    $brief = createReadinessBrief([
        [
            'description' => 'Requirement one.',
            'status' => 'unclear',
        ],
        [
            'description' => 'Requirement two.',
            'status' => 'missing',
        ],
        [
            'description' => 'Requirement three.',
            'status' => 'unclear',
        ],
    ]);

    $result = app(BriefReadinessAssessmentService::class)->assess($brief);

    expect($result['score'])->toBeGreaterThanOrEqual(0);
});

it('includes all four assessment components', function () {
    $brief = createReadinessBrief();

    $result = app(BriefReadinessAssessmentService::class)->assess($brief);

    expect($result['assessments'])->toHaveKeys([
        'quality',
        'traceability',
        'consistency',
        'completeness',
    ]);
});

it('includes the scoring methodology', function () {
    $brief = createReadinessBrief();

    $result = app(BriefReadinessAssessmentService::class)->assess($brief);

    expect($result['scoring']['method'])
        ->toBe('severity_weighted_heuristic')
        ->and($result['scoring']['score_is_ai_confidence'])
        ->toBeFalse();
});

it('reduces the score when findings increase', function () {
    $cleanBrief = createReadinessBrief();

    $issueBrief = createReadinessBrief([
        [
            'description' => 'Users can make payments.',
            'status' => 'unclear',
        ],
    ]);

    $service = app(BriefReadinessAssessmentService::class);

    $cleanResult = $service->assess($cleanBrief);
    $issueResult = $service->assess($issueBrief);

    expect($issueResult['score'])->toBeLessThan($cleanResult['score']);
});
