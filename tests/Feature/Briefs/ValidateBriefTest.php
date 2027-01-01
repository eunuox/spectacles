<?php

use App\Models\Analysis;
use App\Models\Brief;
use App\Models\Requirement;
use App\Models\RiskAssessment;

function createBriefForValidation(array $content): Brief
{
    $analysis = Analysis::create([
        'source_request' => 'Build an e-commerce platform.',
        'status' => 'completed',
        'result_summary' => 'An e-commerce platform.',
    ]);

    return Brief::create([
        'analysis_id' => $analysis->id,
        'content' => $content,
        'version' => 1,
    ]);
}

it('validates a structurally correct brief', function () {
    $content = validBriefContent();

    $content['acceptance_criteria'] = [
        'Users can complete an online purchase.',
    ];

    $brief = createBriefForValidation($content);

    $risk = RiskAssessment::create([
        'analysis_id' => $brief->analysis_id,
        'requirement_id' => null,
        'level' => 'high',
        'score' => 80,
        'explanation' => 'Payment gateway failure.',
        'mitigation' => 'Implement payment failure handling.',
    ]);

    $content = $brief->content;

    $content['risks'] = [
        [
            'risk' => 'Payment gateway failure.',
            'level' => 'high',
            'mitigation' => 'Implement payment failure handling.',
            'source_risk_id' => $risk->id,
        ],
    ];

    $brief->update(['content' => $content]);

    $response = $this->postJson(
        "/api/v1/briefs/{$brief->id}/validate"
    );

    $response->assertOk()
        ->assertJsonPath('data.is_valid', true)
        ->assertJsonPath('data.score', 100)
        ->assertJsonCount(0, 'data.issues');
});

it('detects missing required brief sections', function () {
    $content = validBriefContent();

    unset($content['objectives']);

    $brief = createBriefForValidation($content);

    $response = $this->postJson(
        "/api/v1/briefs/{$brief->id}/validate"
    );

    $response->assertOk()
        ->assertJsonPath('data.is_valid', false)
        ->assertJsonFragment([
            'code' => 'MISSING_SECTION',
            'section' => 'objectives',
        ]);
});

it('detects malformed structured risk entries', function () {
    $content = validBriefContent();

    $content['risks'] = [
        [
            'risk' => 'Payment gateway failure.',
            'level' => 'extreme',
            'mitigation' => '',
        ],
    ];

    $brief = createBriefForValidation($content);

    $response = $this->postJson(
        "/api/v1/briefs/{$brief->id}/validate"
    );

    $response->assertOk()
        ->assertJsonPath('data.is_valid', false)
        ->assertJsonFragment([
            'code' => 'INVALID_RISK_LEVEL',
            'section' => 'risks.0.level',
        ])
        ->assertJsonFragment([
            'code' => 'INVALID_RISK_FIELD',
            'section' => 'risks.0.mitigation',
        ])
        ->assertJsonFragment([
            'code' => 'INVALID_RISK_REFERENCE',
            'section' => 'risks.0.source_risk_id',
        ]);
});

it('warns when acceptance criteria are missing', function () {
    $brief = createBriefForValidation(validBriefContent());

    $response = $this->postJson(
        "/api/v1/briefs/{$brief->id}/validate"
    );

    $response->assertOk()
        ->assertJsonPath('data.is_valid', true)
        ->assertJsonFragment([
            'code' => 'MISSING_ACCEPTANCE_CRITERIA',
            'section' => 'acceptance_criteria',
        ]);
});

it('detects unresolved requirements missing from the brief', function () {
    $content = validBriefContent();

    $analysis = Analysis::create([
        'source_request' => 'Build an e-commerce platform.',
        'status' => 'completed',
        'result_summary' => 'An e-commerce platform.',
    ]);

    Requirement::create([
        'analysis_id' => $analysis->id,
        'description' => 'Payment gateway provider.',
        'status' => 'unclear',
        'source_phrase' => 'payment gateway',
        'rationale' => 'Provider has not been specified.',
        'evidence' => ['payment gateway'],
        'sort_order' => 1,
    ]);

    $brief = Brief::create([
        'analysis_id' => $analysis->id,
        'content' => $content,
        'version' => 1,
    ]);

    $response = $this->postJson(
        "/api/v1/briefs/{$brief->id}/validate"
    );

    $response->assertOk()
        ->assertJsonPath('data.is_valid', false)
        ->assertJsonFragment([
            'code' => 'UNRESOLVED_REQUIREMENTS_NOT_DOCUMENTED',
        ]);
});

it('detects confirmed requirements without supporting evidence', function () {
    $analysis = Analysis::create([
        'source_request' => 'Build an e-commerce platform.',
        'status' => 'completed',
        'result_summary' => 'An e-commerce platform.',
    ]);

    Requirement::create([
        'analysis_id' => $analysis->id,
        'description' => 'User authentication.',
        'status' => 'confirmed',
        'source_phrase' => null,
        'rationale' => null,
        'evidence' => [],
        'sort_order' => 1,
    ]);

    $brief = Brief::create([
        'analysis_id' => $analysis->id,
        'content' => validBriefContent(),
        'version' => 1,
    ]);

    $response = $this->postJson(
        "/api/v1/briefs/{$brief->id}/validate"
    );

    $response->assertOk()
        ->assertJsonPath('data.is_valid', false)
        ->assertJsonFragment([
            'code' => 'CONFIRMED_REQUIREMENT_WITHOUT_EVIDENCE',
        ]);
});
