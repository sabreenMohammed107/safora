<?php

return [
    'plan' => [
        'title' => 'HACCP plans',
        'intro' => 'Ready-made HACCP plans for the sectors of your company. Link a plan to the open branch: its 13 sections are filled from the template once, then the branch completes and edits its own copy.',
    ],
    'ctrl' => [
        'title' => 'Control points',
        'intro' => 'CCP and OPRP points of your sectors. Link the ones the branch applies, then keep their monitoring log and deviations.',
    ],
    'limit' => [
        'title' => 'Critical limits',
        'intro' => 'Critical limits and temperatures of your sectors. Link the ones the branch measures and record readings — “within limit” is checked automatically.',
    ],
    'trace' => [
        'title' => 'Traceability & recall',
        'intro' => 'Traceability products of your sectors with the eleven traceability and recall tabs. Link the branch’s products and fill in each tab.',
    ],

    'choose_branch' => 'You are viewing all branches: links and records differ from branch to branch — choose a branch to link items or open them.',
    'no_products' => 'This branch has no products yet. Choose its products first so the items matching them are marked.',
    'only_linked' => 'Linked only',
    'linked' => 'Linked',
    'matches_products' => 'Matches branch products',
    'link' => 'Link to :branch',
    'unlink' => 'Unlink from the branch',
    'unlink_confirm' => 'Unlink this item from the branch? Its records are kept and come back if you link it again.',
    'not_linked' => 'This item is not linked to :branch.',
    'not_linked_short' => 'Not linked to this branch',
    'linked_branches' => 'Linked in :count branch|Linked in :count branches',
    'records' => ':count record|:count records',
    'empty' => 'No items for your company’s sectors match these filters.',
    'sections_label' => 'Sections',
    'auto_check' => '“within limit” is checked automatically',
    'auto_check_hint' => '“Within limit” is set automatically from the reading against :limit.',

    'filters' => [
        'all' => 'All',
        'incomplete' => 'Incomplete',
        'open' => 'Open',
    ],

    'sections' => [
        'monitoring' => 'Monitoring log',
        'deviation' => 'Deviations & actions',
        'readings' => 'Readings',
    ],

    'doc_items' => [
        'doc_no' => 'Document no.',
        'version' => 'Version',
        'issue_date' => 'Issue date',
        'review_cycle' => 'Review cycle',
        'scope' => 'Scope',
        'doc_status' => 'Document status',
        'site' => 'Facility / branch',
        'prepared_by' => 'Prepared by',
        'reviewed_by' => 'Reviewed by',
        'approved_by' => 'Approved by',
    ],

    'dispositions' => [
        'hold' => 'Hold',
        'rework' => 'Rework',
        'destroy' => 'Destroy',
        'release_after_evaluation' => 'Release after evaluation',
    ],

    'fields' => [
        'item' => 'Item',
        'value' => 'Value',
        'name' => 'Name',
        'no' => 'No.',
        'inputs' => 'Inputs / description',
        'verified' => 'On-site verification (date / name)',
        'score' => 'Score S×L',
        'decision' => 'Classification',
        'control' => 'Control measure',
        'date' => 'Date',
        'time' => 'Time',
        'batch' => 'Batch',
        'where' => 'Device / location',
        'point' => 'CCP / OPRP',
        'measured' => 'What was measured',
        'ok' => 'Within limit',
        'action' => 'Immediate action',
        'by' => 'Recorded by',
        'verifier' => 'Reviewed by',
        'findings' => 'Findings',
        'result' => 'Result',
        'deviation' => 'Deviation',
        'correction' => 'Immediate correction',
        'rootCause' => 'Root cause',
        'corrective' => 'Corrective action',
        'owner' => 'Owner / due date',
        'effective' => 'Effectiveness verified',
        'disposition' => 'Product disposition',
        'status' => 'Status',
        'freq' => 'Frequency',
    ],

    'flash' => [
        'linked' => '“:name” linked to :branch.',
        'linked_seeded' => '“:name” linked to :branch — :count rows filled from the template.',
        'unlinked' => '“:name” unlinked from :branch. Its records are kept.',
    ],
];
