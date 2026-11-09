<?php

return [
    'allergens' => [
        'gluten' => 'Cereals containing gluten',
        'crustaceans' => 'Crustaceans',
        'eggs' => 'Eggs',
        'fish' => 'Fish',
        'peanuts' => 'Peanuts',
        'soybeans' => 'Soybeans',
        'milk' => 'Milk',
        'tree_nuts' => 'Tree nuts',
        'celery' => 'Celery',
        'mustard' => 'Mustard',
        'sesame' => 'Sesame',
        'sulphites' => 'Sulphites',
        'lupin' => 'Lupin',
        'molluscs' => 'Molluscs',
    ],

    'packaging_types' => [
        'plastic' => 'Plastic',
        'glass' => 'Glass',
        'metal' => 'Metal',
        'paper' => 'Paper / board',
        'composite' => 'Composite',
        'other' => 'Other',
    ],

    'fields' => [
        'code' => 'Code',
        'name' => 'Name',
        'supplier' => 'Supplier',
        'origin' => 'Origin',
        'allergens' => 'Allergens',
        'storage_conditions' => 'Storage conditions',
        'specification' => 'Specification / acceptance criteria',
        'active' => 'In use',
        'material_type' => 'Material',
        'food_contact' => 'Touches the food',
        'closure_system' => 'Closure system',
        'used_in' => 'Used in',
    ],

    'used_in' => '{0} Not used yet|{1} :count product|[2,*] :count products',
    'inactive' => 'Not in use',
    'no_allergens' => 'No allergens',
    'delete_confirm' => 'Delete :code? Product descriptions that use it keep showing it.',

    'raw' => [
        'title' => 'Raw materials',
        'intro' => 'Ingredients, additives and processing aids used by all branches of the company, with their supplier and the allergens they carry. Product descriptions are built from this list.',
        'new' => 'New raw material',
        'empty' => 'No raw materials yet.',
    ],

    'packaging' => [
        'title' => 'Packaging materials',
        'intro' => 'Packs, films, closures and containers used by the company, and whether they touch the food.',
        'new' => 'New packaging material',
        'empty' => 'No packaging materials yet.',
    ],

    'validation' => [
        'over_100' => 'The raw material shares add up to :total %, more than 100 %.',
    ],

    'flash' => [
        'created' => ':code added.',
        'saved' => ':code saved.',
        'deleted' => ':code deleted.',
    ],

    'description' => [
        'title' => 'Product descriptions',
        'intro' => 'HACCP step 2: describe each product of this branch — composition, safety characteristics, shelf life, packaging, intended use and labelling. Allergens are taken from the raw materials.',
        'no_products' => 'This branch has no products yet. Add products first.',
        'not_started' => 'Not described yet',
        'version' => 'Version :version',
        'describe' => 'Describe',
        'composition' => 'Composition',
        'composition_hint' => 'Raw materials in recipe order. The share is optional.',
        'add_material' => 'Add raw material',
        'remove' => 'Remove',
        'no_raw_materials' => 'The company has no raw materials yet.',
        'no_packaging' => 'The company has no packaging materials yet.',
        'manage_raw' => 'Manage raw materials',
        'manage_packaging' => 'Manage packaging',
        'derived_allergens' => 'Allergens (from the raw materials)',
        'safety' => 'Characteristics affecting safety',
        'use_and_distribution' => 'Use, distribution and labelling',
        'fields' => [
            'ph' => 'pH',
            'water_activity' => 'Water activity (aw)',
            'moisture' => 'Moisture %',
            'percentage' => 'Share %',
            'processing' => 'Processing (how it is made)',
            'shelf_life' => 'Shelf life',
            'storage_conditions' => 'Storage conditions',
            'intended_use' => 'Intended use',
            'target_consumers' => 'Target consumers (including vulnerable groups)',
            'distribution' => 'Distribution',
            'labelling' => 'Labelling requirements',
        ],
        'flash' => [
            'saved' => 'Description of :product saved (version :version).',
        ],
    ],
];
