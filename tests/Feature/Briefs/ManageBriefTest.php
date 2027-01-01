
<?php

use App\Domain\Briefs\Services\ProjectBriefCompositionService;
use App\Models\Analysis;
use App\Models\Brief;

class FakeProjectBriefCompositionService extends ProjectBriefCompositionService
{
    public function __construct(
        private readonly array $briefContent,
    ) {}

    public function compose(array $analysisResult): array
    {
        return $this->briefContent;
    }
}

function validBriefContent(): array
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
    ];
}

it('generates a brief from a completed analysis', function () {
    $analysis = Analysis::create([
        'source_request' => 'Build an e-commerce platform.',
        'status' => 'completed',
        'result_summary' => 'An e-commerce platform for online purchases.',
    ]);

    $content = validBriefContent();

    app()->instance(
        ProjectBriefCompositionService::class,
        new FakeProjectBriefCompositionService($content)
    );

    $response = $this->postJson(
        "/api/v1/analyses/{$analysis->id}/brief"
    );

    $response->assertCreated()
        ->assertJsonPath('data.version', 1)
        ->assertJsonPath(
            'data.content.project_overview',
            $content['project_overview']
        );

    $this->assertDatabaseHas('briefs', [
        'analysis_id' => $analysis->id,
        'version' => 1,
    ]);
});

it('rejects brief generation for an incomplete analysis', function () {
    $analysis = Analysis::create([
        'source_request' => 'Build an e-commerce platform.',
        'status' => 'pending',
    ]);

    $response = $this->postJson(
        "/api/v1/analyses/{$analysis->id}/brief"
    );

    $response->assertUnprocessable()
    ->assertJsonPath(
        'message',
        'A brief can only be generated from a completed analysis.'
    );

    $this->assertDatabaseCount('briefs', 0);
});

it('regenerates an existing brief and increments its version', function () {
    $analysis = Analysis::create([
        'source_request' => 'Build an e-commerce platform.',
        'status' => 'completed',
        'result_summary' => 'Updated analysis.',
    ]);

    $brief = Brief::create([
        'analysis_id' => $analysis->id,
        'content' => validBriefContent(),
        'version' => 1,
    ]);

    $newContent = validBriefContent();

    $newContent['project_overview'] = 'Updated e-commerce platform.';

    app()->instance(
        ProjectBriefCompositionService::class,
        new FakeProjectBriefCompositionService($newContent)
    );

    $response = $this->postJson(
        "/api/v1/analyses/{$analysis->id}/brief"
    );

    $response->assertCreated()
        ->assertJsonPath('data.id', $brief->id)
        ->assertJsonPath('data.version', 2)
        ->assertJsonPath(
            'data.content.project_overview',
            'Updated e-commerce platform.'
        );

    $this->assertDatabaseCount('briefs', 1);
});

it('updates brief content and increments its version', function () {
    $analysis = Analysis::create([
        'source_request' => 'Build an e-commerce platform.',
        'status' => 'completed',
    ]);

    $brief = Brief::create([
        'analysis_id' => $analysis->id,
        'content' => validBriefContent(),
        'version' => 1,
    ]);

    $response = $this->patchJson(
        "/api/v1/briefs/{$brief->id}",
        [
            'content' => [
                'project_overview' => 'Updated project overview.',
            ],
        ]
    );

    $response->assertOk()
        ->assertJsonPath('data.version', 2)
        ->assertJsonPath(
            'data.content.project_overview',
            'Updated project overview.'
        );

    $this->assertDatabaseHas('briefs', [
        'id' => $brief->id,
        'version' => 2,
    ]);
});

it('preserves existing nested content when updating a brief', function () {
    $analysis = Analysis::create([
        'source_request' => 'Build an e-commerce platform.',
        'status' => 'completed',
    ]);

    $brief = Brief::create([
        'analysis_id' => $analysis->id,
        'content' => validBriefContent(),
        'version' => 1,
    ]);

    $response = $this->patchJson(
        "/api/v1/briefs/{$brief->id}",
        [
            'content' => [
                'scope' => [
                    'in_scope' => [
                        'Product catalogue',
                        'Shopping cart',
                    ],
                ],
            ],
        ]
    );

    $response->assertOk()
        ->assertJsonPath('data.version', 2)
        ->assertJsonPath(
            'data.content.scope.in_scope.1',
            'Shopping cart'
        )
        ->assertJsonPath(
            'data.content.scope.out_of_scope',
            []
        );
});
