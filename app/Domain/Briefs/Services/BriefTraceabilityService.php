<?php

namespace App\Domain\Briefs\Services;

use App\Models\Brief;
use App\Models\Requirement;

final class BriefTraceabilityService
{
    public function generate(Brief $brief): array
    {
        $analysis = $brief->analysis()
            ->with('requirements')
            ->first();

        if (!$analysis) {
            return [
                'source_available' => false,
                'total_requirements' => 0,
                'evidence_verified' => 0,
                'evidence_missing' => 0,
                'evidence_invalid' => 0,
                'semantic_review_required' => 0,
                'requirements' => [],
                'statement_traceability' => $this->emptyStatementTraceability(),
                'requirement_coverage' => $this->emptyRequirementCoverage(),
            ];
        }

        $sourceRequest = $analysis->source_request;
        $content = is_array($brief->content) ? $brief->content : [];

        $results = $analysis->requirements->map(
            function (Requirement $requirement) use ($sourceRequest) {
                $evidence = [];

                if (
                    is_string($requirement->source_phrase) &&
                    trim($requirement->source_phrase) !== ''
                ) {
                    $evidence[] = $requirement->source_phrase;
                }

                foreach ($requirement->evidence ?? [] as $item) {
                    if (
                        is_array($item) &&
                        isset($item['source_phrase']) &&
                        is_string($item['source_phrase'])
                    ) {
                        $evidence[] = $item['source_phrase'];
                    }
                }

                $evidence = array_values(array_unique($evidence));

                $verifiedEvidence = array_values(array_filter(
                    $evidence,
                    fn (string $phrase) =>
                        $this->containsEvidence($sourceRequest, $phrase)
                ));

                $invalidEvidence = array_values(array_filter(
                    $evidence,
                    fn (string $phrase) =>
                        !$this->containsEvidence($sourceRequest, $phrase)
                ));

                $classification = $requirement->status?->value;

                if ($classification === 'missing') {
                    $evidenceStatus = 'not_applicable';
                } elseif (empty($evidence)) {
                    $evidenceStatus = 'missing';
                } elseif (!empty($invalidEvidence)) {
                    $evidenceStatus = 'invalid';
                } else {
                    $evidenceStatus = 'verified';
                }

                return [
                    'requirement_id' => $requirement->id,
                    'description' => $requirement->description,
                    'classification' => $classification,
                    'evidence_status' => $evidenceStatus,

                    'semantic_review' => [
                        'status' => 'required',
                        'reason' => 'Evidence provenance does not establish that the requirement description preserves the original request meaning.',
                    ],

                    'evidence' => [
                        'total' => count($evidence),
                        'verified' => count($verifiedEvidence),
                        'invalid' => count($invalidEvidence),
                        'verified_phrases' => $verifiedEvidence,
                        'invalid_phrases' => $invalidEvidence,
                    ],
                ];
            }
        );

        $validRequirementIds = $analysis->requirements
            ->pluck('id')
            ->all();

        return [
            'source_available' => true,
            'total_requirements' => $results->count(),

            'evidence_verified' => $results->where(
                'evidence_status',
                'verified'
            )->count(),

            'evidence_missing' => $results->where(
                'evidence_status',
                'missing'
            )->count(),

            'evidence_invalid' => $results->where(
                'evidence_status',
                'invalid'
            )->count(),

            'semantic_review_required' => $results->where(
                'semantic_review.status',
                'required'
            )->count(),

            'requirements' => $results->values()->all(),

            'statement_traceability' => $this->generateStatementTraceability(
                $content,
                $validRequirementIds
            ),

            'requirement_coverage' => $this->generateRequirementCoverage(
                $results->all(),
                $content
            ),
        ];
    }

    private function containsEvidence(string $source, string $phrase): bool
    {
        $normalize = static fn (string $value): string =>
            mb_strtolower(
                preg_replace('/\\s+/u', ' ', trim($value)) ?? trim($value)
            );

        $source = $normalize($source);
        $phrase = $normalize($phrase);

        return $phrase !== '' && str_contains($source, $phrase);
    }

    private function generateStatementTraceability(
        array $content,
        array $validRequirementIds
    ): array {
        $statements = $this->extractStatements($content);
        $traceability = $content['requirement_traceability'] ?? [];

        if (!is_array($traceability)) {
            $traceability = [];
        }

        $mapped = [];
        $invalidMappings = [];

        foreach ($traceability as $path => $ids) {
            if (
                !is_string($path) ||
                !array_key_exists($path, $statements) ||
                !is_array($ids) ||
                $ids === []
            ) {
                $invalidMappings[] = [
                    'path' => $path,
                    'reason' => 'Invalid statement path or mapping structure.',
                ];

                continue;
            }

            $invalidIds = array_filter(
                $ids,
                fn ($id) =>
                    !is_int($id) ||
                    !in_array($id, $validRequirementIds, true)
            );

            if (
                count($invalidIds) > 0 ||
                count($ids) !== count(array_unique($ids))
            ) {
                $invalidMappings[] = [
                    'path' => $path,
                    'reason' => 'Mapping contains invalid or duplicate requirement IDs.',
                ];

                continue;
            }

            $mapped[$path] = $ids;
        }

        $totalStatements = count($statements);
        $mappedStatements = count($mapped);

        return [
            'total_statements' => $totalStatements,
            'mapped_statements' => $mappedStatements,
            'unmapped_statements' => max(
                0,
                $totalStatements - $mappedStatements
            ),
            'coverage_percentage' => $totalStatements > 0
                ? round(($mappedStatements / $totalStatements) * 100, 2)
                : 0,
            'invalid_mappings' => $invalidMappings,
        ];
    }

    private function generateRequirementCoverage(
        array $requirements,
        array $content
    ): array {
        $traceability = $content['requirement_traceability'] ?? [];

        if (!is_array($traceability)) {
            $traceability = [];
        }

        $validStatementPaths = array_keys($this->extractStatements($content));
        $validMappings = [];
        $invalidReferences = [];

        foreach ($traceability as $path => $ids) {
            if (
                !is_string($path) ||
                !in_array($path, $validStatementPaths, true) ||
                !is_array($ids) ||
                $ids === [] ||
                count($ids) !== count(array_unique($ids))
            ) {
                continue;
            }

            $validMappings[$path] = [];

            foreach ($ids as $id) {
                if (!is_int($id)) {
                    $invalidReferences[] = [
                        'path' => $path,
                        'requirement_id' => $id,
                        'reason' => 'Requirement ID must be an integer.',
                    ];

                    continue;
                }

                $validRequirement = collect($requirements)->contains(
                    fn (array $requirement) =>
                        $requirement['requirement_id'] === $id
                );

                if (!$validRequirement) {
                    $invalidReferences[] = [
                        'path' => $path,
                        'requirement_id' => $id,
                        'reason' => 'Requirement does not belong to this analysis.',
                    ];

                    continue;
                }

                $validMappings[$path][] = $id;
            }
        }

        $referencedIds = collect($validMappings)
            ->flatten()
            ->unique()
            ->values()
            ->all();

        $details = [];

        foreach ($requirements as $requirement) {
            $id = $requirement['requirement_id'];
            $represented = in_array($id, $referencedIds, true);

            $details[] = [
                'requirement_id' => $id,
                'description' => $requirement['description'],
                'classification' => $requirement['classification'],
                'represented' => $represented,
                'status' => $represented
                    ? 'represented'
                    : 'unrepresented',
            ];
        }

        $total = count($details);

        $represented = collect($details)
            ->where('represented', true)
            ->count();

        $missingMapped = collect($details)
            ->where('classification', 'missing')
            ->where('represented', true)
            ->count();

        return [
            'total_requirements' => $total,
            'represented_requirements' => $represented,
            'unrepresented_requirements' => $total - $represented,

            'coverage_percentage' => $total > 0
                ? round(($represented / $total) * 100, 2)
                : 0,

            'missing_classification_mapped' => $missingMapped,

            'invalid_requirement_references' => $invalidReferences,

            'requirement_details' => $details,
        ];
    }

    private function emptyStatementTraceability(): array
    {
        return [
            'total_statements' => 0,
            'mapped_statements' => 0,
            'unmapped_statements' => 0,
            'coverage_percentage' => 0,
            'invalid_mappings' => [],
        ];
    }

    private function emptyRequirementCoverage(): array
    {
        return [
            'total_requirements' => 0,
            'represented_requirements' => 0,
            'unrepresented_requirements' => 0,
            'coverage_percentage' => 0,
            'missing_classification_mapped' => 0,
            'invalid_requirement_references' => [],
            'requirement_details' => [],
        ];
    }

    private function extractStatements(array $content): array
    {
        $statements = [];

        if (
            isset($content['project_overview']) &&
            is_string($content['project_overview']) &&
            trim($content['project_overview']) !== ''
        ) {
            $statements['project_overview'] = $content['project_overview'];
        }

        $arraySections = [
            'objectives',
            'functional_requirements',
            'non_functional_requirements',
            'deliverables',
            'constraints_and_deadlines',
            'client_responsibilities',
            'developer_responsibilities',
            'assumptions',
            'dependencies',
            'unresolved_requirements',
            'open_questions',
            'acceptance_criteria',
            'implementation_considerations',
        ];

        foreach ($arraySections as $section) {
            foreach ($content[$section] ?? [] as $index => $statement) {
                if (is_string($statement) && trim($statement) !== '') {
                    $statements["{$section}.{$index}"] = $statement;
                }
            }
        }

        foreach (
            ['in_scope', 'out_of_scope', 'requires_confirmation']
            as $scopeSection
        ) {
            foreach (
                $content['scope'][$scopeSection] ?? []
                as $index => $statement
            ) {
                if (is_string($statement) && trim($statement) !== '') {
                    $statements["scope.{$scopeSection}.{$index}"] = $statement;
                }
            }
        }

        foreach ($content['risks'] ?? [] as $index => $risk) {
            if (!is_array($risk)) {
                continue;
            }

            foreach (['risk', 'mitigation'] as $field) {
                $statement = $risk[$field] ?? null;

                if (is_string($statement) && trim($statement) !== '') {
                    $statements["risks.{$index}.{$field}"] = $statement;
                }
            }
        }

        return $statements;
    }
}
