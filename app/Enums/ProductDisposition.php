<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What happened to the product after a deviation, decided by the quality officer. A held product stays
 * open until it is released or destroyed.
 */
enum ProductDisposition: string
{
    case Release = 'release';
    case Rework = 'rework';
    case Destroy = 'destroy';
    case Hold = 'hold';

    public function label(): string
    {
        return __('monitoring.disposition.'.$this->value);
    }

    public function icon(): string
    {
        return match ($this) {
            self::Release => 'fa-circle-check',
            self::Rework => 'fa-rotate',
            self::Destroy => 'fa-trash-can',
            self::Hold => 'fa-hand',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Release => 'bg-emerald-soft text-emerald-deep',
            self::Rework => 'bg-teal-soft text-teal-deep',
            self::Destroy => 'bg-rose-soft text-rose-deep',
            self::Hold => 'bg-amber-soft text-amber-deep',
        };
    }

    /**
     * What a held product may become.
     *
     * @return list<self>
     */
    public static function releases(): array
    {
        return [self::Release, self::Rework, self::Destroy];
    }
}
