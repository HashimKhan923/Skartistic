<?php

// Document types in Admin > Documents. `fields` drive the form; public/js/documents.js draws the A4 page.
return [
    'currencies' => ['PKR', 'USD', 'EUR', 'GBP', 'AED', 'SAR', 'CAD', 'AUD'],

    'types' => [
        'invoice' => [
            'label' => 'Invoice', 'plural' => 'Invoices', 'prefix' => 'INV', 'icon' => 'receipt', 'heading' => 'Invoice',
            'priced' => true, 'due_label' => 'Due date',
            'statuses' => ['draft' => 'Draft', 'pending' => 'Pending', 'unpaid' => 'Unpaid', 'partial' => 'Partly paid', 'paid' => 'Paid'],
            'open' => ['pending', 'unpaid', 'partial'], 'open_label' => 'Awaiting payment',
            'cards' => ['paid', 'unpaid', 'pending'],
            'extra' => ['payment', 'notes'],
        ],
        'proposal' => [
            'label' => 'Proposal', 'plural' => 'Proposals', 'prefix' => 'PRO', 'icon' => 'file-text', 'heading' => 'Proposal',
            'priced' => true, 'due_label' => 'Valid until',
            'statuses' => ['draft' => 'Draft', 'sent' => 'Sent', 'accepted' => 'Accepted', 'declined' => 'Declined'],
            'open' => ['draft', 'sent'], 'open_label' => 'In progress',
            'cards' => ['accepted', 'sent', 'draft'],
            'extra' => ['sections', 'notes'],
        ],
        'quotation' => [
            'label' => 'Quotation', 'plural' => 'Quotations', 'prefix' => 'QUO', 'icon' => 'calculator', 'heading' => 'Quotation',
            'priced' => true, 'due_label' => 'Valid until',
            'statuses' => ['draft' => 'Draft', 'sent' => 'Sent', 'accepted' => 'Accepted', 'declined' => 'Declined'],
            'open' => ['draft', 'sent'], 'open_label' => 'Awaiting reply',
            'cards' => ['accepted', 'sent', 'draft'],
            'extra' => ['notes'],
        ],
        'letterhead' => [
            'label' => 'Letter', 'plural' => 'Letterheads', 'prefix' => 'LTR', 'icon' => 'mail', 'heading' => '',
            'priced' => false, 'due_label' => null,
            'statuses' => ['draft' => 'Draft', 'final' => 'Final'],
            'open' => ['draft'], 'open_label' => 'Drafts',
            'cards' => ['final', 'draft'],
            'extra' => ['letter'],
        ],
        'internship' => [
            'label' => 'Internship letter', 'plural' => 'Internship Letters', 'prefix' => 'INT', 'icon' => 'graduation-cap', 'heading' => '',
            'priced' => false, 'due_label' => null,
            'statuses' => ['draft' => 'Draft', 'issued' => 'Issued'],
            'open' => ['draft'], 'open_label' => 'Waiting to be issued',
            'cards' => ['issued', 'draft'],
            'extra' => ['student', 'letter'],
        ],
    ],

    // {{placeholders}} are filled from the student fields while typing.
    'internship_templates' => [
        'offer' => [
            'subject' => 'Internship Offer: {{designation}}',
            'body' => "Dear {{student}},\n\nWe are pleased to offer you an internship at {{company}} as {{designation}} in our {{department}} team.\n\nYour internship will begin on {{start}} and end on {{end}}, for a duration of {{duration}}. You will report to {{supervisor}}.\n\nDuring this period you are expected to follow company policies, keep client information confidential and complete the work assigned to you.\n\nPlease sign and return a copy of this letter to confirm your acceptance. We look forward to working with you.",
        ],
        'completion' => [
            'subject' => 'Internship Completion Certificate',
            'body' => "To whom it may concern,\n\nThis is to certify that {{student}} completed an internship at {{company}} as {{designation}} in our {{department}} team, from {{start}} to {{end}} ({{duration}}), under the supervision of {{supervisor}}.\n\nWe wish {{student}} every success in future endeavours.",
        ],
    ],
];
