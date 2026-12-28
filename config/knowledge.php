<?php

// The Knowledge Base: kinds of entries, what each folder rule can allow, and the folders it starts with.
return [
    'kinds' => [
        'page'  => ['Page', 'file-text', 'Text such as a guideline or an introduction'],
        'sop'   => ['SOP', 'check-square', 'Step by step instructions with a responsible person'],
        'file'  => ['File', 'image', 'Logo, image, document or design file'],
        'link'  => ['Link', 'link', 'Figma file or another website'],
        'color' => ['Colour', 'palette', 'A brand colour with its HEX and RGB values'],
        'code'  => ['Code', 'code', 'A snippet the team can copy'],
    ],
    'statuses' => ['draft' => ['Draft', 'badge-warn'], 'official' => ['Official', 'badge-ok'], 'archived' => ['Archived', 'badge-yellow']],
    'actions' => ['view' => 'View', 'download' => 'Download', 'upload' => 'Add and upload', 'edit' => 'Edit', 'delete' => 'Delete'],
    'departments' => ['Website development', 'Mobile development', 'UI/UX design', 'Video editing', 'Marketing', 'Finance', 'Management', 'Whole team'],
    'languages' => ['HTML', 'CSS', 'JavaScript', 'PHP', 'Laravel', 'React', 'Next.js', 'SQL', 'Bash', 'Dart', 'Other'],

    'file_types' => 'pdf,png,jpg,jpeg,webp,gif,svg,ico,doc,docx,xls,xlsx,csv,txt,md,ppt,pptx,zip,ai,eps,psd,fig,sketch,xd,ttf,otf,woff,woff2,mp4,json',
    'max_mb' => 50,
    // Shown inside the dashboard; every other type can only be downloaded
    'previews' => ['image/png', 'image/jpeg', 'image/webp', 'image/gif', 'image/svg+xml', 'application/pdf'],

    // Created once by the database update. "rules": role => what it may do there, instead of what the role says.
    'start' => [
        ['Brand Identity', 'Official logos, colours, fonts and how to use them', 'children' => [
            ['Logos', 'Website and app logos, light and dark versions, icon and favicon'],
            ['Colours', 'Brand colours with their HEX and RGB values', 'colors' => [['Deep violet', '#2c2464'], ['Brand violet', '#6756e8']]],
            ['Typography', 'Fonts, weights and sizes'],
            ['Guidelines', 'Brand rules, tagline and approved descriptions'],
        ]],
        ['Design Resources', 'UI/UX standards, Figma files, components and templates', 'rules' => ['UI/UX Designer' => ['view', 'download', 'upload'], 'Developer' => ['view']]],
        ['Development Resources', 'Coding standards, setup, deployment and reviews', 'rules' => ['UI/UX Designer' => []], 'children' => [
            ['Code Library', 'Snippets the team can reuse', 'rules' => ['Developer' => ['view', 'upload']]],
        ]],
        ['Company Information', 'Introduction, services, contact details and approved texts', 'rules' => ['UI/UX Designer' => ['view'], 'Developer' => ['view']], 'children' => [
            ['Legal and Financial', 'Registration and other sensitive papers', 'restricted' => true],
        ]],
        ['SOPs', 'How we work, step by step', 'rules' => ['UI/UX Designer' => ['view'], 'Developer' => ['view']]],
    ],
];
