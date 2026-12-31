<?php

namespace App\Domain\Requirements\Enums;

enum RequirementStatus: string
{
    case CONFIRMED = 'confirmed';
    case UNCLEAR = 'unclear';
    case MISSING = 'missing';

    public function label(): string
    {
        return match ($this) {
            self::CONFIRMED => 'Confirmed',
            self::UNCLEAR => 'Unclear',
            self::MISSING => 'Missing',
        };
    }
}
