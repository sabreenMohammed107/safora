<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a packaging material is made of.
 */
enum PackagingType: string
{
    case Plastic = 'plastic';
    case Glass = 'glass';
    case Metal = 'metal';
    case Paper = 'paper';
    case Composite = 'composite';
    case Other = 'other';

    public function label(): string
    {
        return __('materials.packaging_types.'.$this->value);
    }
}
