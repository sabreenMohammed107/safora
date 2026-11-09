<?php

return [
    'title' => 'Process flow diagrams',
    'intro' => 'For each product of this branch: every step from receiving to dispatch, what enters and leaves each step, rework loops — confirmed on site by the HACCP team.',
    'no_products' => 'This branch has no products yet. Add products first.',
    'open' => 'Open diagram',
    'create' => 'Draw diagram',
    'steps_count' => '{0} No steps|{1} 1 step|[2,*] :count steps',
    'verified' => 'Verified on site',
    'not_verified' => 'Not verified',
    'verified_by' => 'Verified on site by :name on :date (version :version)',
    'needs_verification' => 'This diagram has not been verified on site since it was last changed.',
    'verify' => 'Confirm on-site verification',
    'verify_hint' => 'Walk the line with the team and confirm the diagram matches what really happens (Codex step 5).',
    'empty' => 'No steps yet. Add the first step below.',
    'add_step' => 'Add step',
    'edit_step' => 'Edit step',
    'move_up' => 'Move up',
    'move_down' => 'Move down',
    'rework_label' => 'Rework → step :sequence',
    'hazards_label' => '{1} 1 hazard|[2,*] :count hazards',
    'whole_process' => 'Whole-process hazards',
    'hazard_analysis' => 'Hazard analysis',
    'delete_confirm' => 'Delete step :sequence? Its hazard analysis rows are deleted too.',

    'fields' => [
        'name' => 'Step name',
        'step_type' => 'Standard step type',
        'description' => 'What happens',
        'inputs' => 'Inputs (materials, water, packaging…)',
        'outputs' => 'Outputs (product, waste, by-products…)',
        'rework_to' => 'Rework goes back to',
        'verification_note' => 'Verification note',
        'none' => 'None',
    ],

    'validation' => [
        'no_steps' => 'Add the steps before verifying the diagram.',
    ],

    'flash' => [
        'step_added' => 'Step added.',
        'step_saved' => 'Step saved.',
        'step_moved' => 'Step moved.',
        'step_deleted' => 'Step deleted.',
        'verified' => 'On-site verification recorded (version :version).',
    ],
];
