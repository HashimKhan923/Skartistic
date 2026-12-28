<?php

return [
    // Accounts the system posts to by itself. The expense ones double as expense categories.
    'accounts' => [
        'asset' => [
            'receivable' => 'Accounts receivable', 'withholding' => 'Withholding tax deducted by clients', 'team_advances' => 'Advances to team',
            'fixed_assets' => 'Fixed assets', 'depreciation_total' => 'Accumulated depreciation',
        ],
        'liability' => ['payable' => 'Accounts payable', 'team_payable' => 'Team payments due', 'client_credit' => 'Client advances and credit', 'sales_tax' => 'Sales tax payable'],
        'equity' => ['opening' => 'Opening balances', 'exchange' => 'Currency exchange', 'capital' => 'Owner capital and drawings'],
        'income' => ['income' => 'Client income', 'other_income' => 'Other income', 'asset_gain' => 'Gain on assets sold'],
        'expense' => [
            'team' => 'Team payments', 'freelancers' => 'Freelancers', 'outsourcing' => 'Outsourcing', 'software' => 'Software subscriptions', 'hosting' => 'Hosting',
            'domains' => 'Domain renewals', 'cloud' => 'Cloud infrastructure', 'marketing' => 'Marketing', 'equipment' => 'Equipment', 'office' => 'Office expenses',
            'transport' => 'Transportation', 'professional' => 'Professional services', 'government' => 'Government fees', 'taxes' => 'Taxes', 'misc' => 'Miscellaneous',
            'bank_charges' => 'Bank charges', 'bad_debts' => 'Bad debts', 'depreciation' => 'Depreciation', 'asset_loss' => 'Loss on assets sold',
        ],
    ],
    // Posted by the system only, so they are not offered when entering an expense
    'automatic' => ['team', 'bad_debts', 'depreciation', 'asset_loss'],

    'kinds'   => ['bank' => 'Bank account', 'cash' => 'Cash', 'wallet' => 'Digital wallet', 'other' => 'Other account'],
    'methods' => ['bank' => 'Bank transfer', 'cash' => 'Cash', 'card' => 'Card', 'cheque' => 'Cheque', 'wallet' => 'Digital wallet', 'other' => 'Other'],
    'types'   => [
        'invoice' => 'Invoice issued', 'income' => 'Income', 'receipt' => 'Payment received', 'expense' => 'Expense', 'payment' => 'Payment made', 'team' => 'Team payment',
        'transfer' => 'Transfer', 'tax' => 'Tax', 'refund' => 'Refund', 'adjustment' => 'Adjustment', 'credit_note' => 'Credit note', 'debit_note' => 'Debit note',
        'opening' => 'Opening balance', 'depreciation' => 'Depreciation', 'other' => 'Other',
    ],
    'repeat'     => ['weekly' => 'Every week', 'monthly' => 'Every month', 'quarterly' => 'Every 3 months', 'half' => 'Every 6 months', 'yearly' => 'Every year'],
    'pay_types'  => ['salary' => 'Salary', 'project' => 'Project payment', 'bonus' => 'Bonus', 'advance' => 'Advance', 'other' => 'Other'],
    'vendors'    => ['vendor' => 'Vendor', 'agency' => 'Agency', 'company' => 'Company', 'freelancer' => 'Freelancer', 'contractor' => 'Independent contractor', 'supplier' => 'Supplier', 'provider' => 'Service provider'],
    'conditions' => ['new' => 'New', 'good' => 'Good', 'fair' => 'Fair', 'repair' => 'Needs repair', 'broken' => 'Broken'],

    'compliance' => [
        'categories' => [
            'corporate' => 'Corporate record or filing', 'ownership' => 'Directors and ownership', 'income_tax' => 'Income tax', 'sales_tax' => 'Sales tax', 'withholding' => 'Withholding tax',
            'agreement' => 'Client or service agreement', 'contract' => 'Freelancer or outsourcing contract', 'nda' => 'NDA', 'ip' => 'Intellectual property and trademark', 'licence' => 'Licence or registration', 'other' => 'Other',
        ],
        'statuses' => ['upcoming' => 'Upcoming', 'awaiting_review' => 'Awaiting review', 'missing_documents' => 'Missing documents', 'completed' => 'Completed'],
    ],
];
