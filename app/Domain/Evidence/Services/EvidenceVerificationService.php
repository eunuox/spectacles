<?php

namespace App\Domain\Evidence\Services;

use App\Application\DTOs\Evidence\EvidenceData;
use App\Exceptions\EvidenceVerificationException;

final class EvidenceVerificationService
{
    public function isVerified(
        string $sourceRequest,
        EvidenceData $evidence,
    ): bool {
        $phrase = trim($evidence->sourcePhrase);

        return $phrase !== ''
            && str_contains($sourceRequest, $phrase);
    }

    public function verify(
        string $sourceRequest,
        EvidenceData $evidence,
    ): bool {
        if (trim($evidence->sourcePhrase) === '') {
            throw new EvidenceVerificationException(
                'Evidence phrase cannot be empty.'
            );
        }

        if (! $this->isVerified($sourceRequest, $evidence)) {
            throw new EvidenceVerificationException(
                'Evidence phrase does not exist verbatim in the original request.'
            );
        }

        return true;
    }
}
