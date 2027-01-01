
<?php

use App\Domain\Briefs\Services\BriefCompletenessAnalysisService;
use App\Models\Analysis;
use App\Models\Brief;

function createCompletenessFixture(
    array $requirements = [],
    array $risks = [],
    array $questions = [],
    ?array $content = null,
): Brief {
    $analysis = Analysis::create([
        'source_request' => 'Build an e-commerce platform with authentication and payments.',
        'status' => 'completed',
        'result_summary' => 'An e-commerce platform.',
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

    foreach ($risks as $risk) {
        $requirementIndex = $risk['requirement_index'] ?? null;

        $analysis->riskAssessments()->create([
            'requirement_id' => $requirementIndex !== null
                ? $createdRequirements[$requirementIndex]->id
                : null,
            'level' => $risk['level'] ?? 'medium',
            'score' => $risk['score'] ?? 50,
            'explanation' => $risk['explanation'],
            'mitigation' => $risk['mitigation'] ?? null,
        ]);
    }

    foreach ($questions as $question) {
        $requirementIndex = $question['requirement_index'] ?? null;

        $analysis->clarificationQuestions()->create([
            'requirement_id' => $requirementIndex !== null
                ? $createdRequirements[$requirementIndex]->id
                : null,
            'question' => $question['question'],
            'rationale' => $question['rationale'] ?? null,
            'priority' => $question['priority'] ?? 1,
            'status' => $question['status'] ?? 'open',
        ]);
    }

    $content ??= validBriefContent();

    return Brief::create([
        'analysis_id' => $analysis->id,
        'content' => $content,
        'version' => 1,
    ]);
}

it('detects requirements not represented in the brief', function () {
    $brief = createCompletenessFixture(
        requirements: [
            [
                'description' => 'User authentication',
                'status' => 'confirmed',
                'source_phrase' => 'authentication',
            ],
        ],
    );

    $result = app(BriefCompletenessAnalysisService::class)
        ->analyze($brief);

    expect($result['is_complete'])->toBeFalse()
        ->and($result['issues'][0]['code'])
        ->toBe('UNREPRESENTED_REQUIREMENT')
        ->and($result['coverage']['requirements']['percentage'])
        ->toBe(0.0);
});

it('detects unresolved requirements without open clarification questions', function () {
    $brief = createCompletenessFixture(
        requirements: [
            [
                'description' => 'Payment gateway provider',
                'status' => 'unclear',
                'source_phrase' => 'payment gateway',
                'rationale' => 'Provider is not specified.',
            ],
        ],
    );

    $result = app(BriefCompletenessAnalysisService::class)
        ->analyze($brief);

    expect(collect($result['issues'])->pluck('code'))
        ->toContain('MISSING_CLARIFICATION_QUESTION');
});

it('accepts an open clarification question linked to an unresolved requirement', function () {
    $brief = createCompletenessFixture(
        requirements: [
            [
                'description' => 'Payment gateway provider',
                'status' => 'unclear',
                'source_phrase' => 'payment gateway',
            ],
        ],
        questions: [
            [
                'requirement_index' => 0,
                'question' => 'Which payment gateway should be integrated?',
                'status' => 'open',
            ],
        ],
    );

    $result = app(BriefCompletenessAnalysisService::class)
        ->analyze($brief);

    expect(collect($result['issues'])->pluck('code'))
        ->not->toContain('MISSING_CLARIFICATION_QUESTION');
});

it('detects risks without mitigation', function () {
    $brief = createCompletenessFixture(
        risks: [
            [
                'explanation' => 'Payment gateway failure.',
                'mitigation' => null,
            ],
        ],
    );

    $result = app(BriefCompletenessAnalysisService::class)
        ->analyze($brief);

    expect(collect($result['issues'])->pluck('code'))
        ->toContain('RISK_WITHOUT_MITIGATION');
});

it('detects analysis risks absent from the brief', function () {
    $brief = createCompletenessFixture(
        risks: [
            [
                'explanation' => 'Payment gateway failure.',
                'mitigation' => 'Implement payment retry handling.',
            ],
        ],
    );

    $result = app(BriefCompletenessAnalysisService::class)
        ->analyze($brief);

    expect(collect($result['warnings'])->pluck('code'))
        ->toContain('ANALYSIS_RISK_NOT_IN_BRIEF');
});

it('calculates requirement and risk coverage', function () {
    $content = validBriefContent();

    $content['requirement_traceability'] = [
        'functional_requirements.0' => [10],
    ];

    $brief = createCompletenessFixture(
        requirements: [
            [
                'description' => 'User authentication',
                'status' => 'confirmed',
                'source_phrase' => 'authentication',
            ],
            [
                'description' => 'Payment processing',
                'status' => 'confirmed',
                'source_phrase' => 'payments',
            ],
        ],
        risks: [
            [
                'explanation' => 'Payment gateway failure.',
                'mitigation' => 'Implement payment retry handling.',
            ],
            [
                'explanation' => 'Server downtime.',
                'mitigation' => 'Configure redundant hosting.',
            ],
        ],
        content: $content,
    );

    $analysis = $brief->analysis()
        ->with(['requirements', 'riskAssessments'])
        ->first();

    $content = $brief->content;

    $content['requirement_traceability']['functional_requirements.0'] = [
        $analysis->requirements->first()->id,
    ];

    $content['risks'] = [
        [
            'risk' => 'Payment gateway failure.',
            'level' => 'high',
            'mitigation' => 'Implement payment retry handling.',
            'source_risk_id' => $analysis->riskAssessments->first()->id,
        ],
    ];

    $brief->update(['content' => $content]);

    $result = app(BriefCompletenessAnalysisService::class)
        ->analyze($brief);

    expect($result['coverage']['requirements']['percentage'])
        ->toBe(50.0)
        ->and($result['coverage']['risks']['percentage'])
        ->toBe(50.0);
});

it('warns when acceptance criteria and responsibilities are missing', function () {
    $content = validBriefContent();

    $content['acceptance_criteria'] = [];
    $content['client_responsibilities'] = [];
    $content['developer_responsibilities'] = [];

    $brief = createCompletenessFixture(content: $content);

    $result = app(BriefCompletenessAnalysisService::class)
        ->analyze($brief);

    $warningCodes = collect($result['warnings'])->pluck('code');

    expect($warningCodes)
        ->toContain('ACCEPTANCE_CRITERIA_NOT_DEFINED')
        ->and($warningCodes)
        ->toContain('RESPONSIBILITIES_NOT_DEFINED');
});

it('returns zero coverage when no requirements or risks exist', function () {
    $brief = createCompletenessFixture();

    $result = app(BriefCompletenessAnalysisService::class)
        ->analyze($brief);

    expect($result['coverage']['requirements']['percentage'])
        ->toBe(0.0)
        ->and($result['coverage']['risks']['percentage'])
        ->toBe(0.0)
        ->and($result['is_complete'])
        ->toBeTrue();
});

it('calculates risk coverage using valid source risk IDs', function () {
    $brief = createCompletenessFixture(
        risks: [
            [
                'explanation' => 'Payment gateway failure.',
                'mitigation' => 'Implement payment retry handling.',
            ],
            [
                'explanation' => 'Server downtime.',
                'mitigation' => 'Configure redundant hosting.',
            ],
        ],
    );

    $riskIds = $brief->analysis
        ->riskAssessments()
        ->pluck('id')
        ->all();

    $content = $brief->content;

    $content['risks'] = [
        [
            'risk' => 'Payment processing may fail.',
            'level' => 'high',
            'mitigation' => 'Implement payment retry handling.',
            'source_risk_id' => $riskIds[0],
        ],
    ];

    $brief->update(['content' => $content]);

    $result = app(BriefCompletenessAnalysisService::class)
        ->analyze($brief);

    expect($result['coverage']['risks']['total'])->toBe(2)
        ->and($result['coverage']['risks']['represented'])->toBe(1)
        ->and($result['coverage']['risks']['percentage'])->toBe(50.0);
});

it('detects analysis risks missing from risk traceability', function () {
    $brief = createCompletenessFixture(
        risks: [
            [
                'explanation' => 'Payment gateway failure.',
                'mitigation' => 'Implement payment retry handling.',
            ],
        ],
    );

    $content = $brief->content;
    $content['risks'] = [];

    $brief->update(['content' => $content]);

    $result = app(BriefCompletenessAnalysisService::class)
        ->analyze($brief);

    expect(collect($result['warnings'])->pluck('code'))
        ->toContain('ANALYSIS_RISK_NOT_IN_BRIEF');
});

it('detects unknown source risk IDs', function () {
    $brief = createCompletenessFixture(
        risks: [
            [
                'explanation' => 'Payment gateway failure.',
                'mitigation' => 'Implement payment retry handling.',
            ],
        ],
    );

    $content = $brief->content;

    $content['risks'] = [
        [
            'risk' => 'Payment gateway failure.',
            'level' => 'high',
            'mitigation' => 'Implement payment retry handling.',
            'source_risk_id' => 999999,
        ],
    ];

    $brief->update(['content' => $content]);

    $result = app(BriefCompletenessAnalysisService::class)
        ->analyze($brief);

    expect(collect($result['warnings'])->pluck('code'))
        ->toContain('INVALID_RISK_REFERENCE');
});

it('detects duplicate source risk IDs', function () {
    $brief = createCompletenessFixture(
        risks: [
            [
                'explanation' => 'Payment gateway failure.',
                'mitigation' => 'Implement payment retry handling.',
            ],
        ],
    );

    $riskId = $brief->analysis
        ->riskAssessments()
        ->value('id');

    $content = $brief->content;

    $content['risks'] = [
        [
            'risk' => 'Payment gateway failure.',
            'level' => 'high',
            'mitigation' => 'Implement payment retry handling.',
            'source_risk_id' => $riskId,
        ],
        [
            'risk' => 'Payment processing disruption.',
            'level' => 'high',
            'mitigation' => 'Use retry handling.',
            'source_risk_id' => $riskId,
        ],
    ];

    $brief->update(['content' => $content]);

    $result = app(BriefCompletenessAnalysisService::class)
        ->analyze($brief);

    expect(collect($result['warnings'])->pluck('code'))
        ->toContain('DUPLICATE_RISK_REFERENCE');
});
