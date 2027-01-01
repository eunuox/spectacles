<?php

namespace App\Domain\Briefs\Services;

use App\Models\Brief;
use App\Models\Requirement;

final class BriefConsistencyValidationService
{
    public function validate(Brief $brief): array
    {
        $content = is_array($brief->content)
            ? $brief->content
            : [];

        $analysis = $brief->analysis()
            ->with('requirements')
            ->first();

        if (!$analysis) {
            return [
                'is_consistent' => true,
                'issues' => [],
                'warnings' => [],
                'checked_at' => now()->toISOString(),
            ];
        }

        $traceability = $content['requirement_traceability'] ?? [];

        if (!is_array($traceability)) {
            $traceability = [];
        }

        $requirements = $analysis->requirements->keyBy('id');

        $pathsByRequirement = [];

        foreach ($traceability as $path => $ids) {
            if (
                !is_string($path) ||
                !is_array($ids) ||
                $ids === [] ||
                count($ids) !== count(array_unique($ids))
            ) {
                continue;
            }

            $statement = data_get($content, $path);

            if (!is_string($statement) || trim($statement) === '') {
                continue;
            }

            foreach ($ids as $id) {
                if (!is_int($id) || !$requirements->has($id)) {
                    continue;
                }

                $pathsByRequirement[$id][] = $path;
            }
        }

        $issues = [];
        $warnings = [];

        foreach ($requirements as $requirement) {
            $paths = $pathsByRequirement[$requirement->id] ?? [];

            if ($paths === []) {
                continue;
            }

            $hasInScope = $this->hasPrefix(
                $paths,
                'scope.in_scope.'
            );

            $hasOutOfScope = $this->hasPrefix(
                $paths,
                'scope.out_of_scope.'
            );

            $hasFunctional = $this->hasPrefix(
                $paths,
                'functional_requirements.'
            );

            $hasConfirmation = $this->hasPrefix(
                $paths,
                'scope.requires_confirmation.'
            );

            $classification = $requirement->status?->value;

            // A requirement cannot be simultaneously in and out of scope.
            if ($hasInScope && $hasOutOfScope) {
                $issues[] = $this->issue(
                    'REQUIREMENT_IN_CONFLICTING_SCOPE',
                    'high',
                    $requirement,
                    $paths,
                    'The requirement is mapped to both in-scope and out-of-scope statements.'
                );
            }

            // Missing requirements cannot be presented as confirmed functionality.
            if (
                $classification === 'missing' &&
                ($hasInScope || $hasFunctional)
            ) {
                $issues[] = $this->issue(
                    'MISSING_REQUIREMENT_IN_SCOPE',
                    'high',
                    $requirement,
                    $paths,
                    'A requirement classified as missing is mapped to confirmed scope or functional requirements.'
                );
            }

            // Unclear requirements need explicit confirmation.
            if (
                $classification === 'unclear' &&
                ($hasInScope || $hasFunctional) &&
                !$hasConfirmation
            ) {
                $warnings[] = $this->issue(
                    'UNCLEAR_REQUIREMENT_PRESENTED_AS_CONFIRMED',
                    'medium',
                    $requirement,
                    $paths,
                    'An unclear requirement is mapped to finalized scope or functionality without a confirmation mapping.'
                );
            }

            // Unresolved requirements should not simultaneously appear finalized.
            if (
                $classification !== 'confirmed' &&
                $hasFunctional &&
                $this->isDocumentedAsUnresolved(
                    $content,
                    $requirement
                )
            ) {
                $issues[] = $this->issue(
                    'UNRESOLVED_REQUIREMENT_PRESENTED_AS_FINALIZED',
                    'medium',
                    $requirement,
                    $paths,
                    'The requirement is documented as unresolved but also mapped to finalized functional requirements.'
                );
            }
        }

        return [
            'is_consistent' => count($issues) === 0,
            'issues' => $issues,
            'warnings' => $warnings,
            'checked_at' => now()->toISOString(),
        ];
    }

    private function hasPrefix(array $paths, string $prefix): bool
    {
        foreach ($paths as $path) {
            if (str_starts_with($path, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function isDocumentedAsUnresolved(
        array $content,
        Requirement $requirement
    ): bool {
        $description = trim($requirement->description);

        $normalize = static fn (string $value): string =>
            mb_strtolower(
                preg_replace('/\\s+/u', ' ', trim($value)) ?? trim($value)
            );

        foreach ($content['unresolved_requirements'] ?? [] as $item) {
            if (
                is_string($item) &&
                $description !== '' &&
                str_contains($normalize($item), $normalize($description))
            ) {
                return true;
            }
        }

        return false;
    }

    private function issue(
        string $code,
        string $severity,
        Requirement $requirement,
        array $paths,
        string $message,
    ): array {
        return [
            'code' => $code,
            'severity' => $severity,
            'requirement_id' => $requirement->id,
            'description' => $requirement->description,
            'mapped_paths' => array_values($paths),
            'message' => $message,
        ];
    }
}
