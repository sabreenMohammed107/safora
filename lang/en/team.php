<?php

return [
    'title' => 'HACCP team',
    'intro' => 'The multidisciplinary team that builds and maintains this branch\'s HACCP plan: one leader, a backup for each role, and training that is kept up to date.',
    'new' => 'Add team member',
    'empty' => 'No team members yet.',
    'no_leader' => 'The team has no leader yet. Codex requires a team leader with HACCP training.',
    'expired_count' => '{1} One member\'s HACCP training has expired.|[2,*] :count members\' HACCP training has expired.',
    'training_expired' => 'Training expired',
    'linked_account' => 'Portal account',
    'not_linked' => 'No portal account',
    'use_account_name' => 'Leave empty to use the account\'s name.',
    'delete_confirm' => 'Remove :name from the HACCP team?',

    'roles' => [
        'leader' => 'Team leader',
        'process_expert' => 'Process expert',
        'quality' => 'Quality / laboratory',
        'maintenance' => 'Maintenance / engineering',
        'purchasing' => 'Purchasing & stores',
        'management' => 'Top management',
        'other' => 'Other',
    ],

    'fields' => [
        'account' => 'Portal account',
        'name' => 'Name',
        'role' => 'Team role',
        'job_title' => 'Job title',
        'qualification' => 'Qualification',
        'responsibilities' => 'Responsibilities in the team',
        'backup' => 'Backup member',
        'evidence' => 'Evidence (certificate no., training record)',
        'appointed_on' => 'Appointed on',
        'training_expires_on' => 'HACCP training valid until',
    ],

    'validation' => [
        'one_leader' => ':name is already the team leader of this branch.',
    ],

    'flash' => [
        'created' => ':name added to the HACCP team.',
        'saved' => ':name saved.',
        'deleted' => ':name removed from the HACCP team.',
    ],
];
