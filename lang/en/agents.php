<?php

return [
    'all_agents' => 'All agents',
    'no_agent' => '— No agent —',
    'requested_plan' => 'Requested plan',
    'requested' => 'Requested',

    'columns' => [
        'agent' => 'Agent',
        'contact' => 'Contact',
        'clients' => 'Clients',
    ],

    'fields' => [
        'city' => 'City',
        'notes' => 'Internal notes',
    ],

    'referral' => [
        'title' => 'Registration link',
        'hint' => 'Facilities that register through this link are added to your clients automatically.',
        'registering_via' => 'You are registering through SAFORA agent :name.',
    ],

    'flash' => [
        'created' => 'Agent “:name” added. Share the sign-in details and the registration link with them.',
        'updated' => 'Agent “:name” saved.',
        'activated' => 'Agent “:name” activated.',
        'deactivated' => 'Agent “:name” deactivated; they can no longer sign in.',
        'client_created' => '“:company” (:code) added and sent to SAFORA for approval.',
    ],

    'auth' => [
        'inactive' => 'Your agent account has been deactivated. Contact SAFORA.',
        'title' => 'Agent sign in',
        'heading' => 'Agent portal sign in',
        'intro' => 'For SAFORA sales agents.',
        'aside_title' => 'SAFORA agents',
        'aside_text' => 'Bring in food businesses, set up their branches and users, and follow their subscriptions in one place.',
    ],

    'admin' => [
        'title' => 'Agents',
        'heading' => 'Agents',
        'intro' => 'Sales agents who bring in clients. Each agent has a sign-in, a personal registration link and only sees their own clients. Approval always stays with SAFORA.',
        'new' => 'New agent',
        'search' => 'Search by name, code, email or city',
        'empty' => 'No agents yet.',
        'confirm_deactivate' => 'Deactivate “:name”? They will be signed out and unable to sign in; their clients are kept.',
        'clients' => 'Clients',
        'all_clients' => 'Open in the client center',
        'no_clients' => 'No clients yet.',
        'details' => 'Agent details',
        'client_agent_hint' => 'Optional: the client will belong to this agent.',
    ],

    'team' => [
        'title' => 'My team',
        'intro' => 'Team members sign in with their own accounts, work on all your clients and send and receive messages in their own name.',
        'members' => 'Team members',
        'main' => 'Main account',
        'empty' => 'No members yet. Add the first one with the form.',
        'empty_admin' => 'No team members.',
        'add' => 'Add member',
        'password_hint' => 'A temporary password is shown once; the member changes it at first sign-in.',
        'flash' => ['created' => ':name was added to the team.'],
    ],

    'area' => [
        'tagline' => 'AGENT PORTAL',
        'menu' => 'Agent menu',
        'dashboard' => 'Dashboard',
        'clients' => 'My clients',
        'new_client' => 'New client',
        'role' => 'Agent',
    ],

    'dashboard' => [
        'heading' => 'Welcome, :name',
        'intro' => 'Your clients, their status and your registration link.',
        'total' => 'All clients',
        'latest' => 'Latest clients',
        'all_clients' => 'All clients',
        'empty' => 'No clients yet. Add one or share your registration link.',
        'how_title' => 'How it works',
        'how_1' => '1. Add a client or share your registration link. Either way the client is linked to you.',
        'how_2' => '2. SAFORA reviews the request and approves the subscription (with the plan you chose as the starting point).',
        'how_3' => '3. You keep managing your clients’ branches and users from “My clients”.',
    ],

    'portal' => [
        'open' => 'Open client portal',
        'hint' => 'You enter as the agent; everything you change in the portal is recorded under your name.',
        'not_active' => 'The client portal opens once SAFORA approves the client.',
    ],

    'clients' => [
        'intro' => 'Clients you added or who registered through your link.',
        'create_intro' => 'The same details as the registration form, plus the plan you recommend. The client waits for SAFORA approval.',
        'plan_section' => 'Requested plan',
        'plan_hint' => 'SAFORA uses this plan when approving; the final plan, dates and any discount are set at approval.',
        'pending_note' => 'Waiting for SAFORA approval. You can already add branches and users.',
        'plan_after_approval' => 'The subscription starts when SAFORA approves the client.',
    ],
];
