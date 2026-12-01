<?php

/**
 * BlueMarketing standard Chart of Accounts.
 *
 * The six requested top-level categories are global. The client's complete
 * Main Head / Child Account PDF is not stored in this repository; do not
 * invent account names. Populate 'heads' from the approved list only.
 * Head definitions are shared; project links are in existing mapping tables.
 */
return [
    'categories' => [
        'Assets & Receivable',
        'Liabilities & Payables',
        'Capital & Equity',
        'Sales & Other Income',
        'Purchases & Direct Project Costs',
        'Operating & Administrative Expenses',
    ],
    // Each item: ['category' => '...', 'name' => '...', 'children' => ['...']]
    // No blank Child Account rows: empty children means no ledger to seed.
    'heads' => [],
    // Existing ERP finance modules require these system accounts independently
    // of the client's PDF. They are deliberately NOT all assumed to be in it.
    'system_accounts' => [
        ['head' => 'Cash & Bank', 'child' => 'Cash In Hand', 'category' => 'Assets & Receivable'],
        ['head' => 'Labour', 'child' => 'Labour Party', 'category' => 'Purchases & Direct Project Costs'],
        ['head' => 'Project Sale', 'child' => 'Deduction', 'category' => 'Sales & Other Income'],
        ['head' => 'Project Sale', 'child' => 'Resale Profit', 'category' => 'Sales & Other Income'],
        ['head' => 'Project Sale', 'child' => 'Party Profit', 'category' => 'Sales & Other Income'],
    ],
];
