<?php

return [
    'title' => 'Notifications',
    'intro' => 'Updates for you: requests, approvals and decisions on accounts.',
    'empty' => 'No notifications yet.',
    'mark_all' => 'Mark all as read',
    'view_all' => 'View all notifications',
    'new' => 'New',
    'unread' => '{1} :count new|[2,*] :count new',
    'messages' => [
        'client_registered' => 'New client waiting for approval: :company (:source).',
        'product_requested' => 'New product request “:name” from :company.',
        'violation_reported' => 'New violation :code at :branch (:location) — awaiting corrective action.',
        'violation_resolved' => 'The corrective action for violation :code was recorded and it is closed.',
        'product_request_approved' => 'Your product request “:name” was approved and added to your branch.',
        'product_request_rejected' => 'Your product request “:name” was rejected.',
        'client_approved' => ':company is approved — pay the subscription to open your portal.',
        'client_paid' => ':company paid its subscription (:cycle, :amount) — the portal is open.',
        'agent_client_paid' => 'Your client :company paid its subscription (:cycle, :amount).',
        'payment_recorded' => 'The subscription of :company is paid — your portal is open. Welcome to SAFORA.',
        'agent_client_approved' => 'Your client :company was approved.',
        'agent_client_rejected' => 'Your client :company was rejected.',
        'agent_client_suspended' => 'Your client :company was suspended.',
        'agent_client_reactivated' => 'Your client :company was reactivated.',
        'unknown' => 'New notification.',
    ],
];
