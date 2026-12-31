<?php

namespace App\Application\Actions\Requirements;

use App\Models\Requirement;
use App\Domain\Requirements\Enums\RequirementStatus;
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
            $updates['status'] = RequirementStatus::from($data['status']);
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