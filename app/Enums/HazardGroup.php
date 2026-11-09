<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The group a hazard belongs to (ISO 22000 §8.5.2: biological, chemical, physical, plus allergens and
 * radiological). Halal is kept because the seeded register (HZ-H-…) uses it for halal-integrity risks.
 */
enum HazardGroup: string
{
    case Biological = 'biological';
    case Chemical = 'chemical';
    case Physical = 'physical';
    case Allergen = 'allergen';
    case Radiological = 'radiological';
    case Halal = 'halal';

    /**
     * The letter used in hazard codes, e.g. "B" in HZ-B-001.
     */
    public function codePrefix(): string
    {
        return match ($this) {
            self::Biological => 'B',
            self::Chemical => 'C',
            self::Physical => 'P',
            self::Allergen => 'A',
            self::Radiological => 'R',
            self::Halal => 'H',
        };
    }

    public function label(): string
    {
        return __('hazards.groups.'.$this->value);
    }
}
