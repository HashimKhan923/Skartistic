<?php

// Maintenance contracts, renewals and outsourced work
return [
    'cycles' => [
        'monthly' => ['Every month', 1, 'month'], 'quarterly' => ['Every 3 months', 3, 'month'], 'half' => ['Every 6 months', 6, 'month'],
        'yearly' => ['Every year', 1, 'year'], 'custom' => ['Custom', null, null],
    ],
    'units' => ['day' => 'days', 'week' => 'weeks', 'month' => 'months', 'year' => 'years'],

    'contract_statuses' => ['draft' => 'Draft', 'active' => 'Active', 'paused' => 'Paused', 'ended' => 'Ended'],
    'invoicing' => ['draft' => 'Prepare a draft for someone to check', 'issue' => 'Issue the invoice straight away'],

    'renewal_types' => ['domain' => 'Domain', 'hosting' => 'Hosting', 'ssl' => 'SSL certificate', 'email' => 'Email service', 'other' => 'Other service'],
    // Expense category for each type
    'renewal_accounts' => ['domain' => 'domains', 'hosting' => 'hosting', 'ssl' => 'domains', 'email' => 'software', 'other' => 'software'],
    // Days before the date. 0 is the day itself, -1 keeps reminding after it, once a week.
    'reminders' => [60 => '60 days before', 30 => '30 days before', 14 => '14 days before', 7 => '7 days before', 3 => '3 days before', 1 => '1 day before', 0 => 'On the day', -1 => 'After it has passed'],
    'default_reminders' => [30, 14, 7, 3, 0, -1],

    'engagement_statuses' => ['planned' => 'Planned', 'active' => 'In progress', 'review' => 'In review', 'revision' => 'Changes requested', 'approved' => 'Approved', 'cancelled' => 'Cancelled'],
    'updates' => ['note' => 'Note', 'started' => 'Work confirmed', 'progress' => 'Progress', 'submitted' => 'Sent for review', 'revision' => 'Changes requested', 'approved' => 'Final approval', 'reopened' => 'Reopened', 'cancelled' => 'Cancelled'],
];
