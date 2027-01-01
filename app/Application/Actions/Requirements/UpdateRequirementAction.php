<?php

namespace App\Application\Actions\Requirements;

use App\Domain\Requirements\Enums\RequirementStatus;
use App\Exceptions\EvidenceVerificationException;
use App\Models\Requirement;
use Illuminate\Support\Facades\DB;

final class UpdateRequirementAction
{
    public function execute(
        Requirement $requirement,
        array $data
    ): Requirement {
        $updates = [];

        if (isset($data['description'])) {
            $updates['description'] = $data['description'];
        }

        if (isset($data['status'])) {
            $newStatus = RequirementStatus::from($data['status']);

            if ($newStatus === RequirementStatus::CONFIRMED) {
                $sourcePhrase = $requirement->source_phrase;
                $evidence = $requirement->evidence;

                if (
                    !is_string($sourcePhrase) ||
                    trim($sourcePhrase) === '' ||
                    !is_array($evidence) ||
                    empty($evidence)
                ) {
                    throw new EvidenceVerificationException(
                        'A requirement cannot be confirmed without supporting evidence.'
                    );
                }

                if (!str_contains(
                    $requirement->analysis->source_request,
                    $sourcePhrase
                )) {
                    throw new EvidenceVerificationException(
                        'Requirement evidence does not exist in the original request.'
                    );
                }
            }

            $updates['status'] = $newStatus;
        }

        if (array_key_exists('rationale', $data)) {
            $updates['rationale'] = $data['rationale'];
        }

        return DB::transaction(function () use ($requirement, $updates) {
            $requirement->update($updates);

            return $requirement->refresh();
        });
    }
}
