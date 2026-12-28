<?php

// What the notification engine knows about. "days": a rule sets how many days before the date it speaks up.
// "mine": the event has one responsible person. "up": others can open the same record, so it can be passed on. "amount": has a sum of money.
return [
    'categories' => [
        'work' => 'Tasks and projects', 'money' => 'Invoices, payments and expenses', 'services' => 'Maintenance and renewals', 'outsourcing' => 'Outsourced work', 'development' => 'Bugs and releases',
        'inbox' => 'Messages and requests', 'approvals' => 'Approvals', 'email' => 'Emails', 'knowledge' => 'Knowledge Base', 'system' => 'System, backups and security',
    ],

    'types' => [
        'task.assigned'     => ['A task is assigned to someone', 'work', 'check-square'],
        'task.due'          => ['A task is due soon', 'work', 'check-square', 'days' => [0], 'mine' => true, 'up' => true],
        'task.late'         => ['A task is overdue', 'work', 'check-square', 'mine' => true, 'up' => true],
        'project.due'       => ['A project deadline is coming up', 'work', 'folder', 'days' => [7, 1], 'up' => true],
        'project.late'      => ['A project is past its deadline', 'work', 'folder', 'up' => true],
        'invoice.due'       => ['An invoice is due soon', 'money', 'receipt', 'days' => [3], 'up' => true, 'amount' => true],
        'invoice.late'      => ['An invoice is overdue', 'money', 'receipt', 'up' => true, 'amount' => true],
        'invoice.draft'     => ['A maintenance invoice waits to be checked', 'money', 'receipt', 'up' => true],
        'payment.received'  => ['A client payment is recorded', 'money', 'dollar', 'amount' => true],
        'expense.due'       => ['We have to pay something soon', 'money', 'wallet', 'days' => [3, 0], 'up' => true, 'amount' => true, 'hint' => 'Expenses, team payments and outsourced work.'],
        'expense.late'      => ['We are late with a payment', 'money', 'wallet', 'up' => true, 'amount' => true, 'hint' => 'Expenses, team payments and outsourced work.'],
        'budget.over'       => ['A budget is used up', 'money', 'target', 'up' => true],
        'compliance.due'    => ['A legal or tax date is coming up', 'money', 'lock', 'days' => [14, 3], 'mine' => true, 'up' => true],
        'compliance.late'   => ['A legal or tax date has passed', 'money', 'lock', 'mine' => true, 'up' => true],
        'renewal.due'       => ['A domain, hosting or service needs renewal', 'services', 'refresh', 'up' => true, 'hint' => 'The days are set under Renewals, for all of them or for each one.'],
        'contract.ending'   => ['A maintenance contract is ending', 'services', 'server', 'days' => [30, 7], 'up' => true],
        'outsourcing.due'   => ['Outsourced work is due soon', 'outsourcing', 'handshake', 'days' => [3], 'up' => true],
        'outsourcing.late'  => ['Outsourced work is late', 'outsourcing', 'handshake', 'up' => true],
        'outsourcing.check' => ['Outsourced work is ready to review', 'outsourcing', 'handshake', 'up' => true],
        'bug.assigned'      => ['A bug is assigned or reopened', 'development', 'bug'],
        'bug.critical'      => ['There is a critical bug', 'development', 'bug', 'up' => true],
        'bug.solved'        => ['A bug someone reported is resolved', 'development', 'bug'],
        'bug.late'          => ['A bug is past its target date', 'development', 'bug', 'mine' => true, 'up' => true],
        'release.due'       => ['A release is due soon or late', 'development', 'rocket', 'mine' => true, 'up' => true],
        'release.test'      => ['A release is ready for testing', 'development', 'rocket', 'mine' => true, 'up' => true],
        'release.failed'    => ['A release failed or was rolled back', 'development', 'rocket', 'mine' => true, 'up' => true],
        'message.new'       => ['Someone writes through the website', 'inbox', 'mail', 'up' => true],
        'lead.new'          => ['Someone asks for a website audit', 'inbox', 'search', 'up' => true],
        'approval.asked'    => ['Something waits for approval', 'approvals', 'shield', 'up' => true],
        'approval.decided'  => ['A request was approved or rejected', 'approvals', 'shield'],
        'email.check'       => ['A client email waits for a check', 'email', 'mail', 'up' => true],
        'email.failed'      => ['A client email did not arrive', 'email', 'mail', 'up' => true],
        'email.campaign'    => ['A campaign is finished', 'email', 'megaphone'],
        'email.mailbox'     => ['A mailbox cannot send', 'email', 'mail', 'up' => true],
        'knowledge.new'     => ['New instructions for someone\'s role', 'knowledge', 'book'],
        'knowledge.draft'   => ['A draft waits to become official', 'knowledge', 'book', 'up' => true],
        'backup.problem'    => ['A backup failed, is missing or is damaged', 'system', 'database', 'up' => true],
        'backup.restore'    => ['A restoration is authorised', 'system', 'database'],
        'system.website'    => ['The website is down or its certificate is ending', 'system', 'globe', 'up' => true],
        'system.jobs'       => ['Background jobs stopped or failed', 'system', 'server', 'up' => true],
        'integration.failed' => ['A connected service stopped working', 'system', 'link', 'up' => true],
        'access.ending'     => ['Someone\'s access is ending', 'system', 'shield', 'up' => true],
        'login.suspicious'  => ['Many wrong passwords for one account', 'system', 'alert', 'up' => true],
    ],

    'timing' => ['now' => 'At once', 'day' => 'At once, but not at night', 'digest' => 'In one summary each morning'],
    'channels' => ['bell' => 'In the dashboard', 'email' => 'Email', 'push' => 'Phone or browser'],
    'day' => [8, 21],       // hours that do not count as night
    'digest_hour' => 9,
    'keep_days' => 120,     // finished notifications and the delivery log
    'push_retry' => [5, 30, 180], // minutes

    // Only these services deliver browser notifications; nothing is ever sent to another address
    'push_hosts' => ['fcm.googleapis.com', 'updates.push.services.mozilla.com', 'web.push.apple.com', '*.push.services.mozilla.com', '*.push.apple.com', '*.notify.windows.com'],
];
