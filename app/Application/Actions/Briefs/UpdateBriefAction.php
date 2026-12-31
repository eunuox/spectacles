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
                'content' => array_replace_recursive(
                    $brief->content ?? [],
                    $content
                ),
                'version' => $brief->version + 1,
            ]);

            return $brief->refresh();
        });
    }
}
