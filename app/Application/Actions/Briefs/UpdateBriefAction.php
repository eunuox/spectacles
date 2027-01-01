<?php

namespace App\Application\Actions\Briefs;

use App\Models\Brief;
use Illuminate\Support\Facades\DB;

final class UpdateBriefAction
{
    public function execute(Brief $brief, array $content): Brief
    {
        return DB::transaction(function () use ($brief, $content) {
            $brief->update([
                'content' => $this->mergeContent(
                    $brief->content ?? [],
                    $content
                ),
                'version' => $brief->version + 1,
            ]);

            return $brief->refresh();
        });
    }

    private function mergeContent(array $existing, array $incoming): array
    {
        foreach ($incoming as $key => $value) {
            if (
                is_array($value) &&
                isset($existing[$key]) &&
                is_array($existing[$key]) &&
                !array_is_list($value) &&
                !array_is_list($existing[$key])
            ) {
                $existing[$key] = $this->mergeContent(
                    $existing[$key],
                    $value
                );
            } else {
                $existing[$key] = $value;
            }
        }

        return $existing;
    }
}
