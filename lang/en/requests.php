<?php

return [
    'status' => [
        'pending' => 'Pending',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
    ],

    'scopes' => [
        'private' => 'Private to this client',
        'catalog' => 'Shared catalog',
    ],

    'fields' => [
        'name' => 'Product name',
        'name_ar' => 'Name (Arabic)',
        'name_en' => 'Name (English)',
        'sector' => 'Sector',
        'description' => 'Description',
        'reason' => 'Why is it needed?',
        'branch' => 'Branch',
        'scope' => 'Add to',
        'note' => 'Note',
    ],

    'portal' => [
        'lead' => 'For a product you can’t find in the catalogue: send a request and it is added to your products once the SAFORA team approves it.',
        'new_button' => 'Request a new product',
        'title' => 'Product requests',
        'intro' => 'Ask for a product that is not in the catalog. The request is recorded for the open branch; once SAFORA approves it the product is added to that branch.',
        'list' => 'Requests',
        'empty' => 'No requests yet.',
        'new' => 'Request a new product',
        'for_branch' => 'The product will be added to :branch when approved.',
        'choose_branch' => 'Choose a branch first — a request is recorded for one branch.',
        'submit' => 'Send request',
        'added' => 'Added as :code to :branch.',
        'catalog_title' => 'This product is already in the SAFORA catalogue!',
        'catalog_intro' => 'No need to wait for approval — use the matching product right away:',
        'catalog_pick' => 'Choose it for the branch',
        'catalog_add_sector' => 'Add the sector and choose it',
        'catalog_view' => 'View in products',
        'catalog_ask_owner' => 'Its sector isn’t on your account — the company manager can add it.',
        'catalog_continue' => 'Really need a different product? Fill in the fields and send the request.',
        'catalog_checking' => 'Searching the catalogue…',
        'catalog_status' => ['in_branch' => 'Chosen in your branch', 'allowed' => 'In your sectors', 'addable' => 'Sector not on your account'],
    ],

    'admin' => [
        'title' => 'Client requests',
        'intro' => 'Product requests from client branches. Approving creates the product and adds it to the branch that asked for it; its sector is granted to the client if needed.',
        'empty' => 'No requests here.',
        'approve' => 'Approve',
        'reject' => 'Reject',
        'confirm_approve' => 'Approve and add the product',
        'confirm_reject' => 'Reject the request',
        'reject_reason' => 'Reason (the client sees it)',
        'sector_hint' => 'If the client is not allowed this sector yet, it is granted.',
    ],

    'validation' => [
        'in_catalog' => 'This product is already listed in that sector — choose it from the products list.',
        'pending' => 'A request for this product is already pending.',
    ],

    'flash' => [
        'submitted' => 'Request sent — SAFORA will review it.',
        'approved' => 'Request approved — product :code added to the branch.',
        'rejected' => 'Request rejected.',
        'already_decided' => 'This request has already been decided.',
    ],
];
