<?php

// Every admin section, the actions it supports, and the routes it owns.
// A route that is not listed here is open to the Super Admin only.
$document = ['view', 'create', 'edit', 'delete', 'export', 'sensitive'];
$content = ['view', 'create', 'edit', 'delete', 'upload'];

return [
    'actions' => [
        'view' => 'View', 'create' => 'Create', 'edit' => 'Edit', 'delete' => 'Delete', 'approve' => 'Approve', 'export' => 'Export',
        'download' => 'Download', 'upload' => 'Upload', 'assign' => 'Assign', 'settings' => 'Manage settings', 'sensitive' => 'View sensitive information',
    ],

    'sections' => [
        'clients'    => ['label' => 'Clients', 'group' => 'Business', 'actions' => ['view', 'create', 'edit', 'delete', 'upload', 'download', 'sensitive'], 'scoped' => true, 'hint' => 'Sensitive: email, phone, address and private notes'],
        'projects'   => ['label' => 'Projects', 'group' => 'Business', 'actions' => ['view', 'create', 'edit', 'delete', 'upload', 'download', 'assign'], 'scoped' => true],
        'tasks'      => ['label' => 'Tasks', 'group' => 'Business', 'actions' => ['view', 'create', 'edit', 'delete', 'assign'], 'scoped' => true],
        'invoice'    => ['label' => 'Invoices', 'group' => 'Documents', 'actions' => $document, 'scoped' => true, 'hint' => 'Sensitive: amounts and bank details'],
        'proposal'   => ['label' => 'Proposals', 'group' => 'Documents', 'actions' => $document, 'scoped' => true, 'hint' => 'Sensitive: amounts'],
        'quotation'  => ['label' => 'Quotations', 'group' => 'Documents', 'actions' => $document, 'scoped' => true, 'hint' => 'Sensitive: amounts'],
        'letterhead' => ['label' => 'Letterheads', 'group' => 'Documents', 'actions' => $document, 'scoped' => true, 'hint' => 'Sensitive: the letter itself'],
        'internship' => ['label' => 'Internship letters', 'group' => 'Documents', 'actions' => $document, 'scoped' => true, 'hint' => 'Sensitive: the letter itself'],
        'finance'    => ['label' => 'Accounts, ledger, reports and profit', 'group' => 'Finance', 'actions' => ['view', 'create', 'edit', 'approve', 'export'], 'hint' => 'Create covers transfers and manual entries. Edit covers accounts, reconciling and reversals.'],
        'income'     => ['label' => 'Client payments and receivables', 'group' => 'Finance', 'actions' => ['view', 'create', 'edit'], 'hint' => 'Edit covers refunds, notes and cancelling'],
        'expenses'   => ['label' => 'Expenses and payables', 'group' => 'Finance', 'actions' => ['view', 'create', 'edit', 'delete', 'upload', 'download']],
        'teampay'    => ['label' => 'Team payments', 'group' => 'Finance', 'actions' => ['view', 'create', 'edit', 'delete', 'upload', 'download'], 'hint' => 'Private: shows what each person is paid'],
        'budgets'    => ['label' => 'Budgets', 'group' => 'Finance', 'actions' => ['view', 'create', 'edit', 'delete']],
        'assets'     => ['label' => 'Fixed assets', 'group' => 'Finance', 'actions' => ['view', 'create', 'edit', 'delete']],
        'compliance' => ['label' => 'Legal, tax and compliance', 'group' => 'Finance', 'actions' => ['view', 'create', 'edit', 'delete', 'upload', 'download']],
        'contracts'  => ['label' => 'Maintenance contracts', 'group' => 'Services', 'actions' => ['view', 'create', 'edit', 'delete', 'upload', 'download', 'sensitive'], 'scoped' => true, 'hint' => 'Sensitive: contract amounts. Adding a contract needs it too.'],
        'renewals'   => ['label' => 'Domain and hosting renewals', 'group' => 'Services', 'actions' => ['view', 'create', 'edit', 'delete', 'upload', 'download', 'settings', 'sensitive'], 'scoped' => true, 'hint' => 'Edit covers confirming a renewal, which adds its cost to Expenses. Sensitive: costs.'],
        'engagements' => ['label' => 'Outsourced work', 'group' => 'Services', 'actions' => ['view', 'create', 'edit', 'delete', 'approve', 'upload', 'download', 'sensitive'], 'scoped' => true, 'hint' => 'Approve is the final approval of the work. Sensitive: agreed costs and payments.'],
        'vendors'    => ['label' => 'Third parties and vendors', 'group' => 'Services', 'actions' => ['view', 'create', 'edit', 'delete', 'upload', 'download']],
        'bugs'       => ['label' => 'Bugs and issues', 'group' => 'Development', 'actions' => ['view', 'create', 'edit', 'delete', 'assign', 'upload', 'download'], 'scoped' => true, 'hint' => 'Everyone who sees a bug can comment on it'],
        'releases'   => ['label' => 'Software releases', 'group' => 'Development', 'actions' => ['view', 'create', 'edit', 'delete', 'approve'], 'scoped' => true, 'hint' => 'Approve covers production: allowing a deployment, confirming that it worked and rolling back. Edit alone does not.'],
        'knowledge'  => ['label' => 'Knowledge Base', 'group' => 'Knowledge', 'actions' => ['view', 'download', 'upload', 'edit', 'delete'], 'hint' => 'Applies wherever a folder has no rule of its own. The Super Admin sets those rules inside the Knowledge Base. Upload covers adding entries.'],
        'email'      => ['label' => 'Email contacts, templates and campaigns', 'group' => 'Email', 'actions' => ['view', 'create', 'edit', 'delete', 'export', 'approve', 'settings'], 'hint' => 'Approve covers sending a campaign. Without it, a campaign waits for approval. Manage settings covers mailboxes and automatic emails.'],
        'clientmail' => ['label' => 'Emails to clients', 'group' => 'Email', 'actions' => ['view', 'create'], 'hint' => 'Create covers writing to clients and sending the automatic emails that wait for a check. Emails with amounts also need the sensitive permission for invoices.'],
        'designs'    => ['label' => 'A4 design', 'group' => 'Documents', 'actions' => ['view', 'upload']],
        'messages'   => ['label' => 'Messages and audit leads', 'group' => 'Inbox', 'actions' => ['view', 'delete']],
        'homepage'   => ['label' => 'Homepage and About', 'group' => 'Website', 'actions' => $content],
        'pages'      => ['label' => 'Pages and services', 'group' => 'Website', 'actions' => $content],
        'blog'       => ['label' => 'Blog', 'group' => 'Website', 'actions' => $content],
        'portfolio'  => ['label' => 'Portfolio and gallery', 'group' => 'Website', 'actions' => $content],
        'people'     => ['label' => 'Team page, testimonials, FAQs and careers', 'group' => 'Website', 'actions' => $content],
        'pricing'    => ['label' => 'Pricing and quote builder', 'group' => 'Website', 'actions' => $content],
        'media'      => ['label' => 'Media library', 'group' => 'Website', 'actions' => ['view', 'edit', 'upload', 'delete']],
        'analytics'  => ['label' => 'Analytics', 'group' => 'Website', 'actions' => ['view']],
        'seo'        => ['label' => 'SEO manager', 'group' => 'Website', 'actions' => ['settings']],
        'settings'   => ['label' => 'General settings', 'group' => 'System', 'actions' => ['settings']],
        'access'     => ['label' => 'Team access and roles', 'group' => 'System', 'actions' => ['view', 'create', 'edit', 'settings'], 'hint' => 'Edit covers status, passwords, sessions and grants. Manage settings covers roles.'],
        'monitoring' => ['label' => 'Live team activity', 'group' => 'System', 'actions' => ['view'], 'hint' => 'Who has the dashboard open, on which device, and what they recently did'],
        'backups'    => ['label' => 'Backups', 'group' => 'System', 'actions' => ['view', 'create', 'edit', 'download', 'settings', 'approve'], 'hint' => 'A database backup holds everything, so give Download with care. Edit covers asking for a restoration, Approve covers allowing and running it.'],
        'approvals'  => ['label' => 'Approvals', 'group' => 'System', 'actions' => ['approve', 'settings']],
        'audit'      => ['label' => 'Audit log', 'group' => 'System', 'actions' => ['view', 'export', 'sensitive'], 'hint' => 'Sensitive: the old and new values of each change'],
    ],

    // Route name (without "admin.") => section, or section.action when the action cannot be read from the route
    'routes' => [
        'documents.designs' => 'designs.view', 'documents.designs.update' => 'designs.upload',
        'finance.home' => 'finance.view', 'finance.accounts.reconcile*' => 'finance.edit', 'finance.accounts.unreconcile' => 'finance.edit', 'finance.accounts.*' => 'finance', 'finance.categories.*' => 'finance.edit',
        'finance.ledger.reverse' => 'finance.edit', 'finance.ledger.*' => 'finance', 'finance.transfer.*' => 'finance.create', 'finance.journal.*' => 'finance.create',
        'finance.reports.export' => 'finance.export', 'finance.reports.*' => 'finance.view',
        'finance.income.store' => 'income.create', 'finance.income.create' => 'income.create', 'finance.income.index' => 'income.view', 'finance.income.show' => 'income.view', 'finance.income.invoice' => 'income.view',
        'finance.income.*' => 'income.edit', 'finance.receivables' => 'income.view',
        'finance.expenses.pay' => 'expenses.edit', 'finance.expenses.void' => 'expenses.edit', 'finance.expenses.*' => 'expenses', 'finance.vendors.*' => 'vendors', 'finance.payables' => 'expenses.view',
        'finance.team.pay' => 'teampay.edit', 'finance.team.void' => 'teampay.edit', 'finance.team.*' => 'teampay',
        'finance.budgets.copy' => 'budgets.create', 'finance.budgets.*' => 'budgets', 'finance.assets.*' => 'assets', 'finance.compliance.*' => 'compliance',
        'contracts.bill' => 'contracts.edit', 'contracts.*' => 'contracts', 'renewals.reminders' => 'renewals.settings', 'renewals.*' => 'renewals', 'engagements.approve' => 'engagements.approve', 'engagements.*' => 'engagements',
        'knowledge.*' => 'knowledge.view',
        'email.mailboxes.*' => 'email.settings', 'email.contacts.export' => 'email.export', 'email.contacts.upload' => 'email.create', 'email.contacts.import' => 'email.create', 'email.contacts.finish' => 'email.create', 'email.contacts.gather' => 'email.create', 'email.*' => 'email',
        'clientmail.index' => 'clientmail.view', 'clientmail.show' => 'clientmail.view', 'clientmail.look' => 'clientmail.view', 'clientmail.download' => 'clientmail.view', 'clientmail.*' => 'clientmail.create',
        'bugs.comment' => 'bugs.view', 'bugs.assign' => 'bugs.assign', 'bugs.*' => 'bugs',
        'releases.start' => 'releases.edit', 'releases.finish' => 'releases.edit', 'releases.back' => 'releases.approve', 'releases.*' => 'releases',
        'monitoring.*' => 'monitoring.view',
        'backups.download' => 'backups.download', 'backups.plans.*' => 'backups.settings', 'backups.restore' => 'backups.edit', 'backups.execute' => 'backups.approve', 'backups.run' => 'backups.create', 'backups.record' => 'backups.create', 'backups.check' => 'backups.create', 'backups.*' => 'backups.view',
        'contacts.*' => 'messages', 'audit-leads.*' => 'messages',
        'announcements.*' => 'homepage', 'headings.*' => 'homepage', 'trust.*' => 'homepage', 'client-logos.*' => 'homepage', 'about' => 'homepage', 'about.*' => 'homepage',
        'pages.*' => 'pages', 'services.*' => 'pages', 'technologies.*' => 'pages',
        'blog.*' => 'blog', 'portfolio.*' => 'portfolio', 'gallery.*' => 'portfolio',
        'team.*' => 'people', 'testimonials.*' => 'people', 'faqs.*' => 'people', 'careers.*' => 'people',
        'pricing.*' => 'pricing', 'compare' => 'pricing', 'compare.*' => 'pricing', 'quote' => 'pricing', 'quote.*' => 'pricing',
        'media.upload' => 'media.upload', 'media.*' => 'media',
        'analytics' => 'analytics.view', 'seo.*' => 'seo.settings', 'settings' => 'settings.settings', 'settings.*' => 'settings.settings',
        'access.roles.*' => 'access.settings', 'access.users.create' => 'access.create', 'access.users.store' => 'access.create',
        'access.users.index' => 'access.view', 'access.users.show' => 'access.view', 'access.*' => 'access.edit',
        'approvals.rules' => 'approvals.settings', 'audit.export' => 'audit.export', 'audit.*' => 'audit.view',
    ],

    // Open to every signed-in team member; each page shows only what that person may see
    'open' => ['documents.first', 'dashboard', 'dashboard.data', 'pulse', 'notifications', 'search', 'profile', 'profile.*', 'logout', 'password.*', 'approvals.index', 'approvals.show', 'approvals.comment', 'approvals.decide', 'approvals.cancel', 'files.*'],

    'starter_roles' => [
        'Super Admin' => ['super' => true, 'description' => 'Full control of everything'],
        'Project Manager' => [
            'description' => 'Runs client work and assigns the team',
            'permissions' => ['clients.view', 'clients.create', 'clients.edit', 'clients.upload', 'clients.download', 'clients.sensitive', 'projects.view', 'projects.create', 'projects.edit', 'projects.upload', 'projects.download', 'projects.assign', 'tasks.view', 'tasks.create', 'tasks.edit', 'tasks.delete', 'tasks.assign', 'proposal.view', 'quotation.view', 'messages.view',
                'contracts.view', 'contracts.download', 'renewals.view', 'renewals.create', 'renewals.edit', 'engagements.view', 'engagements.create', 'engagements.edit', 'engagements.approve', 'engagements.upload', 'engagements.download', 'vendors.view', 'vendors.create', 'vendors.edit',
                'bugs.view', 'bugs.create', 'bugs.edit', 'bugs.delete', 'bugs.assign', 'bugs.upload', 'bugs.download', 'releases.view', 'releases.create', 'releases.edit', 'monitoring.view', 'knowledge.view', 'knowledge.download', 'knowledge.upload', 'knowledge.edit', 'clientmail.view', 'clientmail.create'],
        ],
        'Developer' => [
            'description' => 'Works on assigned projects and tasks',
            'permissions' => ['projects.view', 'projects.download', 'tasks.view', 'tasks.create', 'tasks.edit', 'bugs.view', 'bugs.create', 'bugs.edit', 'bugs.upload', 'bugs.download', 'releases.view', 'releases.create', 'releases.edit', 'knowledge.view', 'knowledge.download'],
            'scopes' => ['projects' => 'assigned', 'tasks' => 'assigned', 'bugs' => 'assigned', 'releases' => 'assigned'],
        ],
        'UI/UX Designer' => [
            'description' => 'Works on assigned projects and the portfolio',
            'permissions' => ['projects.view', 'projects.upload', 'projects.download', 'tasks.view', 'tasks.create', 'tasks.edit', 'portfolio.view', 'portfolio.create', 'portfolio.edit', 'portfolio.upload', 'media.view', 'media.upload', 'bugs.view', 'bugs.create', 'bugs.upload', 'bugs.download', 'knowledge.view', 'knowledge.download'],
            'scopes' => ['projects' => 'assigned', 'tasks' => 'assigned', 'bugs' => 'assigned'],
        ],
        'Video Editor' => [
            'description' => 'Works on assigned projects and media',
            'permissions' => ['projects.view', 'projects.upload', 'projects.download', 'tasks.view', 'tasks.edit', 'media.view', 'media.upload', 'knowledge.view', 'knowledge.download'],
            'scopes' => ['projects' => 'assigned', 'tasks' => 'assigned'],
        ],
        'Marketing' => [
            'description' => 'Runs the website, blog and enquiries',
            'permissions' => ['messages.view', 'homepage.view', 'homepage.edit', 'homepage.create', 'homepage.upload', 'pages.view', 'pages.edit', 'blog.view', 'blog.create', 'blog.edit', 'blog.upload', 'portfolio.view', 'portfolio.create', 'portfolio.edit', 'portfolio.upload', 'media.view', 'media.upload', 'media.edit', 'analytics.view', 'seo.settings', 'tasks.view', 'tasks.edit', 'bugs.view', 'bugs.create', 'bugs.upload', 'knowledge.view', 'knowledge.download', 'email.view', 'email.create', 'email.edit'],
            'scopes' => ['tasks' => 'assigned', 'bugs' => 'assigned'],
        ],
        'Finance' => [
            'description' => 'Handles invoices, quotations and client billing',
            'permissions' => ['clients.view', 'clients.create', 'clients.edit', 'clients.sensitive', 'projects.view', 'invoice.view', 'invoice.create', 'invoice.edit', 'invoice.export', 'invoice.sensitive', 'quotation.view', 'quotation.create', 'quotation.edit', 'quotation.export', 'quotation.sensitive', 'proposal.view', 'proposal.sensitive',
                'finance.view', 'finance.create', 'finance.export', 'income.view', 'income.create', 'income.edit', 'expenses.view', 'expenses.create', 'expenses.edit', 'expenses.upload', 'expenses.download',
                'budgets.view', 'budgets.create', 'budgets.edit', 'assets.view', 'assets.create', 'assets.edit', 'compliance.view', 'compliance.create', 'compliance.edit', 'compliance.upload', 'compliance.download',
                'contracts.view', 'contracts.create', 'contracts.edit', 'contracts.upload', 'contracts.download', 'contracts.sensitive', 'renewals.view', 'renewals.create', 'renewals.edit', 'renewals.upload', 'renewals.download', 'renewals.sensitive',
                'engagements.view', 'engagements.download', 'engagements.sensitive', 'vendors.view', 'vendors.create', 'vendors.edit', 'vendors.upload', 'vendors.download', 'knowledge.view', 'knowledge.download', 'clientmail.view', 'clientmail.create'],
        ],
    ],

    // Actions that can wait for a second person. The Super Admin acts directly.
    'approvals' => [
        'delete' => 'Deleting clients, projects, documents and Knowledge Base entries',
        'role'   => 'Changing what a role may do',
        'user'   => "Changing a person's role",
        'grant'  => 'Giving someone extra access',
        'payout' => 'Paying expenses and team members',
        'refund' => 'Refunding clients',
        'note'   => 'Credit notes, debit notes and write-offs',
        'journal' => 'Manual ledger entries',
        'deploy' => 'Deploying to production',
        'restore' => 'Restoring a backup',
        'campaign' => 'Sending an email campaign',
        'void'   => 'Cancelling payments, expenses and ledger entries',
    ],

    'file_types' => 'pdf,png,jpg,jpeg,webp,doc,docx,xls,xlsx,csv,txt,ppt,pptx,zip',
    'file_categories' => ['contract' => 'Contract', 'nda' => 'NDA', 'brief' => 'Brief', 'design' => 'Design', 'invoice' => 'Invoice or receipt', 'other' => 'Other'],
];
