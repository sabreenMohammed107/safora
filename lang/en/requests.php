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
