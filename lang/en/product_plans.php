<?php

return [
    'eyebrow' => 'HACCP PLANS · BRANCH PRODUCTS',
    'title' => 'HACCP plans',
    'intro' => 'A HACCP plan for every product of :branch: its stages and flow diagram, the hazards of each stage (S×L) and their critical limits. Add a product to the branch for its plan to appear, then open it to view and customise it.',
    'all_branches' => 'all branches',
    'count_branch' => 'Branch plans',
    'count_all' => 'Plans of the branches',
    'all_sectors' => 'All sectors',
    'empty_search' => 'No plans match your search.',
    'empty_products' => 'This branch has no products yet — a HACCP plan appears for every product you add to the branch.',
    'choose_products' => 'Choose branch products',
    'steps' => ':count steps',
    'custom' => 'Customised for :branch',
    'outdated_badge' => 'Update from SAFORA',
    'open' => 'Open HACCP plan',
    'open_hint' => '(plan table · flow diagram · stages and limits)',
    'flow_toggle' => 'Flow diagram and control points',
    'flow_hide' => 'Hide details',
    'pending_validation' => 'Limits in the plan are "pending validation" until your food-safety team approves them.',
    'choose_branch' => 'Choose a branch first — each branch has its own copy of the plan.',
    'back' => 'Back to HACCP plans',

    'show' => [
        'eyebrow' => 'HACCP PLAN',
        'branch_copy' => ':branch copy',
        'last_edit' => 'Last change :date · :name',
        'safora_plan' => 'SAFORA plan',
        'restore' => 'Restore SAFORA plan',
        'restore_confirm' => 'This deletes the changes :branch made to plan :code and brings back the plan as the SAFORA team prepared it. Filled plan records are not affected.',
        'all_branches_note' => 'Showing the SAFORA plan. Every branch has its own copy of the plan — choose a branch in the bar above to view and edit its copy.',
        'safora_note' => 'This is the SAFORA plan as the team prepared it.',
        'safora_note_edit' => 'Any change (✏️) creates a copy for :branch; the SAFORA plan is not affected.',
        'copy_note' => 'This is :branch\'s copy. Changes stay in this branch; the SAFORA plan is not affected.',
        'outdated' => 'The SAFORA team updated this plan after you copied it to the branch. Your copy has not changed.',
        'restore_updated' => 'Restore the updated SAFORA plan',
        'document' => 'Document no.',
        'activity' => 'Activity',
        'read_only' => 'Read only: changing the plan needs the "Manage HACCP plans" permission and an open branch that makes this product.',
    ],

    'stages' => [
        'delete_confirm' => 'Delete “:name” from plan :code in :branch? The SAFORA plan is not affected.',
        'add_after' => 'Added after',
        'save' => 'Save stage',
    ],

    'hazards' => [
        'duplicate' => 'This hazard is already recorded at this stage.',
        'delete_confirm' => 'Delete hazard “:name” and its limits from this stage in :branch?',
        'choose' => 'Choose a hazard',
    ],

    'limits' => [
        'delete_confirm' => 'Delete limit “:name” from the branch plan?',
        'any_deviation' => 'Any deviation',
    ],

    'flash' => [
        'saved' => 'Saved in the :branch plan.',
        'deleted' => 'Deleted from the :branch plan.',
        'restored' => 'Plan :code is back to the SAFORA plan in :branch.',
    ],

    'overview' => [
        'from_plans' => 'From the HACCP plans of the products of :branch.',
        'products' => 'products',
        'no_products' => 'No products in this branch yet.',
    ],

    'plan_hazards' => [
        'eyebrow' => 'HAZARDS · BRANCH PLANS',
        'title' => 'Hazards',
        'intro' => 'Every general hazard in the HACCP plans of the products of :branch: in how many products and stages, the range of severity and likelihood, the highest S×L, the class split and the riskiest stages.',
        'all_groups' => 'All groups',
        'products' => ':count products',
        'stages' => ':count stages',
        'top_score' => 'Highest S×L',
        'class_split' => 'Classes',
        'top_stages' => 'Riskiest stages',
        'in_products' => 'In products',
        'saudi' => 'Specific hazards (Saudi register)',
        'saudi_none' => 'Not linked to a specific hazard yet.',
        'more' => 'Show all :count stages',
        'less' => 'Show fewer',
        'empty' => 'No hazards in the plans of the branch products.',
    ],

    'plan_limits' => [
        'eyebrow' => 'CRITICAL LIMITS · BRANCH PLANS',
        'title' => 'Critical limits and temperatures',
        'intro' => 'The critical limits in the HACCP plans of the products of :branch: what a reading must show and what counts as a deviation. Edit a limit from its product\'s plan (the change goes to the branch copy).',
        'with_value' => 'with a value',
        'temperature_only' => 'Temperatures only (°C)',
        'defaults_only' => 'Default option only',
        'all_classes' => 'All classes',
        'standard' => 'Conforming',
        'deviation' => 'Deviation',
        'option' => 'Option :index of :count',
        'edit_in_plan' => 'Edit in plan',
        'empty' => 'No critical limits match.',
    ],

    'plan_controls' => [
        'eyebrow' => 'CONTROL POINTS · BRANCH PLANS',
        'title' => 'Control points (CCP / OPRP)',
        'intro' => 'Every CCP and OPRP hazard in the HACCP plans of the products of :branch, with its stage and critical limit.',
        'all' => 'All',
        'empty' => 'No CCP or OPRP in the plans of the branch products.',
    ],
];
