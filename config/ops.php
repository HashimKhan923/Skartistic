<?php

// Bugs, releases, live activity and backups
return [
    'bug_types' => ['bug' => 'Bug', 'ui' => 'UI problem', 'performance' => 'Performance', 'security' => 'Security', 'compatibility' => 'Compatibility', 'feature' => 'Feature request', 'other' => 'Other'],
    'levels' => ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High', 'critical' => 'Critical'],
    'bug_statuses' => ['open' => 'Open', 'assigned' => 'Assigned', 'progress' => 'In progress', 'testing' => 'Testing', 'resolved' => 'Resolved', 'reopened' => 'Reopened', 'closed' => 'Closed'],

    'release_types' => ['major' => 'Major', 'minor' => 'Minor', 'patch' => 'Patch', 'hotfix' => 'Hotfix'],
    'release_statuses' => [
        'development' => 'Development', 'ready_testing' => 'Ready for testing', 'testing' => 'Testing', 'passed' => 'Testing passed', 'ready' => 'Ready for deployment',
        'deploying' => 'Deployment in progress', 'released' => 'Released', 'failed' => 'Failed', 'rolled_back' => 'Rolled back',
    ],
    'release_notes' => ['features' => 'New features', 'improvements' => 'Improvements', 'fixes' => 'Bug fixes', 'known' => 'Known issues', 'breaking' => 'Breaking changes', 'affects' => 'Versions affected'],
    'environments' => ['staging' => 'Staging', 'production' => 'Production'],
    'deployment_statuses' => ['waiting' => 'Waiting for approval', 'approved' => 'Approved', 'running' => 'In progress', 'succeeded' => 'Successful', 'failed' => 'Failed', 'rolled_back' => 'Rolled back', 'cancelled' => 'Cancelled'],

    // Seconds. A hidden tab may only report once a minute, so "offline" waits a little longer than that.
    'presence' => ['every' => 25, 'offline' => 100, 'away' => 300, 'keep_days' => 90],

    'backup_kinds' => ['database' => 'Database', 'documents' => 'Uploaded documents', 'media' => 'Media library', 'website' => 'Website files', 'external' => 'Connected system'],
    'frequencies' => ['daily' => 'Every day', 'weekly' => 'Every week, on Sunday', 'monthly' => 'Every month, on the 1st', 'manual' => 'Only by hand'],
    'default_plans' => [
        ['kind' => 'database', 'name' => 'Database', 'frequency' => 'daily', 'time' => '02:00', 'keep' => 14, 'alert_days' => 2],
        ['kind' => 'documents', 'name' => 'Uploaded documents', 'frequency' => 'daily', 'time' => '02:30', 'keep' => 7, 'alert_days' => 2],
        ['kind' => 'media', 'name' => 'Media library', 'frequency' => 'weekly', 'time' => '03:00', 'keep' => 2, 'alert_days' => 9],
        ['kind' => 'website', 'name' => 'Website files', 'frequency' => 'weekly', 'time' => '03:30', 'keep' => 2, 'alert_days' => 9],
    ],
    // On the hosting account the copies go beside the website folder, where no web address can reach them
    'backup_path' => env('BACKUP_PATH', basename(base_path()) === 'public_html' ? dirname(base_path()).'/private-backups' : storage_path('app/backups')),
    'backup_limit_gb' => 5,
];
