<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The group a hazard belongs to (ISO 22000 §8.5.2: biological, chemical, physical, plus allergens and
 * radiological). Halal is kept because the seeded register (HZ-H-…) uses it for halal-integrity risks.
 * Food spoilage (الفساد الغذائي) was added for the general hazard library.
 */
enum HazardGroup: string
{
    case Biological = 'biological';
    case Chemical = 'chemical';
    case Physical = 'physical';
    case Allergen = 'allergen';
    case Radiological = 'radiological';
    case Halal = 'halal';
    case Spoilage = 'spoilage';

    /**
     * The types offered for general hazards (LH-xx); an empty type means "mixed".
     *
     * @return list<self>
     */
    public static function forGeneralHazards(): array
    {
        return [self::Biological, self::Chemical, self::Physical, self::Allergen, self::Spoilage];
    }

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
            self::Spoilage => 'S',
        };
    }

    public function label(): string
    {
        return __('hazards.groups.'.$this->value);
    }

    /**
     * Font Awesome icon of the group, e.g. "fa-bacteria".
     */
    public function icon(): string
    {
        return match ($this) {
            self::Biological => 'fa-bacteria',
            self::Chemical => 'fa-flask',
            self::Physical => 'fa-shapes',
            self::Allergen => 'fa-wheat-awn',
            self::Radiological => 'fa-radiation',
            self::Halal => 'fa-star-and-crescent',
            self::Spoilage => 'fa-hourglass-end',
        };
    }

    /**
     * Tailwind classes for the icon tile / badge of the group.
     */
    public function badgeClasses(): string
    {
        return match ($this) {
            self::Biological => 'bg-emerald-soft text-emerald-deep',
            self::Chemical => 'bg-amber-soft text-amber-deep',
            self::Physical => 'bg-teal-soft text-teal-deep',
            self::Allergen => 'bg-rose-soft text-rose-deep',
            self::Radiological, self::Halal, self::Spoilage => 'bg-brand-soft text-brand-deep',
        };
    }
}
