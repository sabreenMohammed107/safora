<?php

return [
    'status' => [
        'active' => 'Active',
        'draft' => 'Draft',
    ],

    'stats' => [
        'total' => 'Programs',
        'active' => 'Active',
        'custom' => 'Added manually',
        'untranslated' => 'Need English translation',
        'forms' => 'Forms (active / draft)',
        'clients' => 'Clients on a HACCP plan',
    ],

    'programs' => [
        'title' => 'PRP programs',
        'heading' => 'Prerequisite programs',
        'intro' => '22 programs from the V17 library in 7 groups. Program content is always open for editing in both languages.',
        'new' => 'New program',
        'create' => 'Create program',
        'search' => 'Search by name or code',
        'custom' => 'Added manually',
        'library' => 'V17 library',
        'status_hint' => 'Drafts are hidden from clients.',
        'missing_en' => 'Missing English translation',
        'translate_placeholder' => 'Enter the English translation…',
        'checks_hint' => 'One verification question per line.',
        'unsaved' => 'Unsaved changes',
        'discard' => 'Discard',
        'delete' => 'Delete program',
        'with_standard_forms' => 'Also create the two standard forms (verification checklist + nonconformity), as drafts',
        'forms_heading' => 'Program forms',
        'forms_hint' => 'Active forms appear to every client whose plan includes HACCP. Edit and New open the studio and come back here.',
        'no_forms' => 'This program has no forms yet.',
    ],

    'fields' => [
        'group' => 'Group',
        'icon' => 'Icon',
        'status' => 'Status',
        'name' => 'Program name',
        'summary' => 'Description',
        'record_name' => 'Record name',
        'responsible' => 'Responsible',
        'frequency' => 'Frequency',
        'acceptance' => 'Acceptance criteria',
        'limit_text' => 'Controls',
        'steps' => 'Steps',
        'evidence' => 'Evidence',
        'failure' => 'Action on non-conformity',
        'haccp_link' => 'HACCP link',
        'checks' => 'Verification questions',
    ],

    'flash' => [
        'created' => 'Program :code created.',
        'saved' => ':code saved.',
        'deleted' => 'Program :code deleted.',
        'library_locked' => 'V17 library programs cannot be deleted — set them to draft instead.',
        'has_forms' => ':code still has forms — delete them first.',
    ],
];
