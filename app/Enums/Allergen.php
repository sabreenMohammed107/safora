<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The 14 major food allergens that must be declared (the list used by GSO 9 / EU 1169/2011 labelling;
 * Codex CXS 1-1985 lists the first eight). Stored on raw materials and rolled up per product.
 */
enum Allergen: string
{
    case Gluten = 'gluten';
    case Crustaceans = 'crustaceans';
    case Eggs = 'eggs';
    case Fish = 'fish';
    case Peanuts = 'peanuts';
    case Soybeans = 'soybeans';
    case Milk = 'milk';
    case TreeNuts = 'tree_nuts';
    case Celery = 'celery';
    case Mustard = 'mustard';
    case Sesame = 'sesame';
    case Sulphites = 'sulphites';
    case Lupin = 'lupin';
    case Molluscs = 'molluscs';

    public function label(): string
    {
        return __('materials.allergens.'.$this->value);
    }
}
