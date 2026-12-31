<?php

namespace App\Domain\Questions\Services;

final class ClarificationPrioritizationService
{
    public function prioritize(array $questions): array
    {
        foreach ($questions as $question) {
            if (
                !isset($question['question']) ||
                !is_string($question['question']) ||
                trim($question['question']) === ''
            ) {
                throw new \InvalidArgumentException(
                    'Every clarification question must have valid text.'
                );
            }

            if (
                !isset($question['priority']) ||
                !is_int($question['priority']) ||
                $question['priority'] < 1
            ) {
                throw new \InvalidArgumentException(
                    'Every question must have a positive priority.'
                );
            }
        }

        usort(
            $questions,
            fn (array $a, array $b) =>
                $a['priority'] <=> $b['priority']
        );

        return $questions;
    }
}