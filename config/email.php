<?php

$align = ['left' => 'Left', 'center' => 'Centre', 'right' => 'Right'];
$url = ['Link', 'url', ''];
$fonts = ['' => 'Same as the email', 'Arial' => 'Arial', 'Verdana' => 'Verdana', 'Tahoma' => 'Tahoma', 'Trebuchet MS' => 'Trebuchet', 'Georgia' => 'Georgia', 'Times New Roman' => 'Times', 'Courier New' => 'Courier'];
$pad = ['Space above and below', 'px', 8, 0, 60];

return [
    // Kind of contact. Groups are extra lists the team makes itself.
    'categories' => ['client' => 'Client', 'potential' => 'Potential client', 'partner' => 'Partner', 'agency' => 'Agency', 'freelancer' => 'Freelancer', 'lead' => 'Lead', 'newsletter' => 'Newsletter subscriber', 'other' => 'Other'],
    'contact_statuses' => ['none' => ['Not subscribed', 'badge-yellow'], 'subscribed' => ['Subscribed', 'badge-ok'], 'unsubscribed' => ['Unsubscribed', 'badge-red']],
    // "all" stops every email to the address; the others only stop campaigns
    'block_reasons' => ['unsubscribed' => ['Unsubscribed', false], 'bounced' => ['Address does not work', true], 'complaint' => ['Complained about spam', true], 'manual' => ['Blocked by the team', true]],
    'message_statuses' => ['review' => ['Waiting for your check', 'badge-warn'], 'queued' => ['In the queue', 'badge-yellow'], 'sending' => ['Being sent', 'badge-purple'], 'sent' => ['Accepted', 'badge-ok'], 'failed' => ['Failed', 'badge-red'], 'bounced' => ['Bounced', 'badge-red'], 'skipped' => ['Not sent', 'badge-yellow'], 'cancelled' => ['Cancelled', 'badge-yellow']],
    'campaign_statuses' => ['draft' => ['Draft', 'badge-yellow'], 'scheduled' => ['Scheduled', 'badge-purple'], 'sending' => ['Sending', 'badge-warn'], 'paused' => ['Paused', 'badge-warn'], 'sent' => ['Finished', 'badge-ok'], 'cancelled' => ['Cancelled', 'badge-red']],
    'template_categories' => ['newsletter' => 'Newsletter', 'offer' => 'Offer', 'announcement' => 'Announcement', 'client' => 'Client email', 'other' => 'Other'],

    'providers' => [
        'hostinger' => ['Hostinger Email', 'smtp.hostinger.com', 465, 'imap.hostinger.com', 993],
        'google' => ['Google Workspace or Gmail', 'smtp.gmail.com', 465, 'imap.gmail.com', 993],
        'other' => ['Another provider', '', 465, '', 993],
    ],
    'dkim_selectors' => ['hostingermail-a', 'hostingermail-b', 'hostingermail-c', 'google', 'default', 'selector1', 'selector2', 'mail', 'dkim', 'k1'],

    'attempts' => [5, 30, 120], // minutes before each new attempt
    'attachment_mb' => 10,
    'import_rows' => 10000,

    // Emails to clients. Each one can be off, wait for a person, or go out by itself.
    'workflows' => [
        'onboarding' => ['label' => 'Welcome a new client', 'when' => 'After a client with an email address is added', 'money' => false],
        'invoice' => ['label' => 'Send an invoice', 'when' => 'When an invoice leaves draft', 'money' => true],
        'receipt' => ['label' => 'Confirm a payment', 'when' => 'When a client payment is recorded', 'money' => true],
        'project' => ['label' => 'Project update', 'when' => 'When a project starts, pauses or is completed', 'money' => false],
        'maintenance' => ['label' => 'Maintenance payment reminder', 'when' => 'Before an unpaid maintenance invoice is due', 'money' => true, 'days' => [3]],
        'renewal' => ['label' => 'Renewal reminder', 'when' => "Before a client's domain, hosting or service runs out", 'money' => false, 'days' => [30, 7]],
        'enquiry' => ['label' => 'Tell us about website enquiries', 'when' => 'When someone sends the contact or audit form. Goes to the email address in General Settings.', 'money' => false, 'inside' => true],
    ],
    // Words that are filled in for each reader
    'fields' => ['first_name' => 'First name', 'name' => 'Full name', 'company' => 'Their company', 'email' => 'Their email', 'our_name' => 'Our name', 'number' => 'Invoice or receipt number', 'amount' => 'Amount', 'date' => 'Due or expiry date', 'item' => 'Project or service', 'status' => 'Project status'],

    'style' => [
        'bg' => ['Background', 'color', '#f3f2fb'], 'panel' => ['Content background', 'color', '#ffffff'], 'text' => ['Text', 'color', '#3a3558'], 'head' => ['Headings', 'color', '#2c2464'], 'accent' => ['Buttons and links', 'color', '#6756e8'],
        'font' => ['Font', 'pick', 'Arial', array_slice($fonts, 1)], 'size' => ['Text size', 'px', 16, 12, 22], 'width' => ['Width', 'px', 600, 480, 720], 'radius' => ['Round corners', 'px', 16, 0, 32],
    ],
    'section' => [
        'bg' => ['Background', 'color', ''], 'image' => ['Background picture', 'image', ''], 'pad' => ['Space above and below', 'px', 16, 0, 80], 'side' => ['Space left and right', 'px', 32, 0, 60], 'border' => ['Border colour', 'color', ''], 'line' => ['Border width', 'px', 0, 0, 6],
    ],
    'layouts' => ['1' => [100], '1-1' => [50, 50], '1-2' => [34, 66], '2-1' => [66, 34], '1-1-1' => [33.33, 33.33, 33.34]],

    // name => [label, icon, fields]. A field is [label, type, start value, ...limits or choices]; the builder and the check on the server both read this.
    'blocks' => [
        'logo' => ['Company logo', 'badge-check', ['width' => ['Width', 'px', 150, 40, 400], 'align' => ['Position', 'pick', 'center', $align], 'url' => $url, 'pad' => $pad]],
        'heading' => ['Heading', 'type', ['text' => ['Text', 'line', 'Your heading'], 'size' => ['Size', 'px', 28, 14, 56], 'color' => ['Colour', 'color', ''], 'font' => ['Font', 'pick', '', $fonts], 'align' => ['Position', 'pick', 'left', $align], 'pad' => $pad]],
        'text' => ['Text', 'file-text', ['text' => ['Text', 'area', 'Write your text here.'], 'size' => ['Size', 'px', 0, 0, 32], 'color' => ['Colour', 'color', ''], 'font' => ['Font', 'pick', '', $fonts], 'align' => ['Position', 'pick', 'left', $align], 'pad' => $pad]],
        'image' => ['Picture', 'image', ['src' => ['Picture', 'image', ''], 'alt' => ['Description for people who cannot see it', 'line', ''], 'width' => ['Width in percent', 'px', 100, 10, 100], 'radius' => ['Round corners', 'px', 12, 0, 40], 'align' => ['Position', 'pick', 'center', $align], 'url' => $url, 'pad' => $pad]],
        'banner' => ['Banner', 'megaphone', ['image' => ['Background picture', 'image', ''], 'bg' => ['Background colour', 'color', '#2c2464'], 'title' => ['Heading', 'line', 'Something new from us'], 'text' => ['Text', 'line', ''], 'label' => ['Button text', 'line', ''], 'url' => $url, 'color' => ['Text colour', 'color', '#ffffff'], 'align' => ['Position', 'pick', 'center', $align], 'inner' => ['Height of the banner', 'px', 48, 16, 120], 'pad' => $pad]],
        'button' => ['Button', 'arrow-up-right', ['label' => ['Text', 'line', 'Read more'], 'url' => ['Link', 'url', 'https://'], 'bg' => ['Colour', 'color', ''], 'color' => ['Text colour', 'color', '#ffffff'], 'radius' => ['Round corners', 'px', 24, 0, 30], 'align' => ['Position', 'pick', 'left', $align], 'pad' => $pad]],
        'divider' => ['Line', 'minus', ['color' => ['Colour', 'color', '#dedaf2'], 'line' => ['Thickness', 'px', 1, 1, 8], 'pad' => ['Space above and below', 'px', 16, 0, 60]]],
        'spacer' => ['Empty space', 'columns', ['height' => ['Height', 'px', 24, 4, 120]]],
        'social' => ['Social icons', 'link', ['size' => ['Size', 'px', 32, 20, 48], 'align' => ['Position', 'pick', 'center', $align], 'pad' => $pad]],
        'footer' => ['Footer', 'landmark', ['text' => ['Text', 'area', "{{our_name}}"], 'color' => ['Colour', 'color', '#6b6785'], 'align' => ['Position', 'pick', 'center', $align], 'pad' => $pad]],
        'details' => ['Invoice or service details', 'receipt', ['pad' => $pad]],
        'message' => ['The written message', 'pen', ['pad' => $pad]],
        'html' => ['Own HTML', 'code', ['html' => ['HTML', 'html', '<p>Your HTML</p>'], 'pad' => $pad]],
    ],

    // Templates the system starts with: name, category, subject, body, extra blocks, key used by the automatic emails
    'starters' => [
        ['key' => 'onboarding', 'name' => 'Welcome', 'category' => 'client', 'subject' => 'Welcome to {{our_name}}', 'head' => 'Welcome, {{first_name|there}}', 'text' => "Thank you for choosing {{our_name}}. We are glad to work with you.\n\nHere is what happens next:\n\n1. We talk through your goals and what you need from us.\n2. You receive a clear plan with dates and costs.\n3. We keep you informed at every step.\n\nIf you have a question, simply reply to this email."],
        ['key' => 'invoice', 'name' => 'Invoice', 'category' => 'client', 'subject' => 'Invoice {{number}} from {{our_name}}', 'head' => 'Invoice {{number}}', 'text' => "Hello {{first_name|there}},\n\nhere is your invoice. Please find the details below.", 'blocks' => ['details'], 'after' => 'If something is not right, simply reply to this email.'],
        ['key' => 'receipt', 'name' => 'Payment received', 'category' => 'client', 'subject' => 'We received your payment, thank you', 'head' => 'Thank you for your payment', 'text' => "Hello {{first_name|there}},\n\nwe received your payment of **{{amount}}**.", 'blocks' => ['details']],
        ['key' => 'project', 'name' => 'Project update', 'category' => 'client', 'subject' => 'Update on {{item}}', 'head' => '{{item}}', 'text' => "Hello {{first_name|there}},\n\na short update: your project **{{item}}** is now **{{status}}**.\n\nWe will write again when there is news. If you have a question, simply reply to this email."],
        ['key' => 'maintenance', 'name' => 'Maintenance payment reminder', 'category' => 'client', 'subject' => 'Your maintenance payment is due on {{date}}', 'head' => 'A friendly reminder', 'text' => "Hello {{first_name|there}},\n\nthe payment for **{{item}}** is due on **{{date}}**.", 'blocks' => ['details'], 'after' => 'Already paid? Then please ignore this email.'],
        ['key' => 'renewal', 'name' => 'Renewal reminder', 'category' => 'client', 'subject' => '{{item}} runs out on {{date}}', 'head' => 'Time to renew', 'text' => "Hello {{first_name|there}},\n\n**{{item}}** runs out on **{{date}}**. Please tell us if you want to keep it, so that nothing goes offline.\n\nSimply reply to this email."],
        ['key' => 'letter', 'name' => 'Personal message', 'category' => 'client', 'subject' => 'A message from {{our_name}}', 'head' => '', 'text' => '', 'blocks' => ['message', 'details']],
        ['key' => null, 'name' => 'Newsletter', 'category' => 'newsletter', 'subject' => 'News from {{our_name}}', 'head' => 'Hello {{first_name|there}}', 'text' => "Write one or two sentences about what is new.\n\nKeep it short, and link to the full story on your website.", 'blocks' => ['button', 'divider', 'social']],
    ],
];
