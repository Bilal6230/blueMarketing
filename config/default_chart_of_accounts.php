<?php

/**
 * BlueMarketing standard Chart of Accounts.
 *
 * Exact rows transcribed from the client's one-page
 * "Basic Chart Of Account.pdf": 6 categories, 29 heads, 12 children.
 * Head definitions are shared; project links live in existing mapping tables.
 */
return [
    // Names intentionally match the client's "Basic Chart Of Account.pdf".
    'categories' => [
        'ASSETS & RECEIVABLE',
        'LIABILITIES & PAYABLES',
        'CAPITAL & EQUITY',
        'SALES & OTHER INCOME',
        'PURCHASES & DIRECT PROJECT COSTS',
        'OPERATING & ADMINISTRATIVE EXPENSES',
    ],
    // Exactly 29 unique Main Heads and 12 non-empty Child Accounts in the PDF.
    // The source spells "Employes"; retain that spelling until client approves a change.
    'heads' => [
        ['category'=>'ASSETS & RECEIVABLE', 'name'=>'Cash & Bank', 'children'=>['Cash In Hand']],
        ['category'=>'ASSETS & RECEIVABLE', 'name'=>'Employes', 'children'=>[]],
        ['category'=>'ASSETS & RECEIVABLE', 'name'=>'Receivables & Advances', 'children'=>[]],
        ['category'=>'ASSETS & RECEIVABLE', 'name'=>'Fixed Assets', 'children'=>['Furniture and Fixture']],

        ['category'=>'LIABILITIES & PAYABLES', 'name'=>'Supplier & Vendors', 'children'=>['Labour']],
        ['category'=>'LIABILITIES & PAYABLES', 'name'=>'Old Plot Buyers Payable', 'children'=>[]],
        ['category'=>'LIABILITIES & PAYABLES', 'name'=>'Other Payables', 'children'=>[]],
        ['category'=>'LIABILITIES & PAYABLES', 'name'=>'Loans & Borrowings', 'children'=>[]],

        ['category'=>'CAPITAL & EQUITY', 'name'=>'Owner / Sponsor Capital', 'children'=>[]],
        ['category'=>'CAPITAL & EQUITY', 'name'=>'Additional Capital Contributions', 'children'=>[]],

        ['category'=>'SALES & OTHER INCOME', 'name'=>'Residential Plot Sales', 'children'=>['Residential Sales Value']],
        ['category'=>'SALES & OTHER INCOME', 'name'=>'Commercial Plot Sales', 'children'=>['Commercial Sales Value']],
        ['category'=>'SALES & OTHER INCOME', 'name'=>'Transfer & Processing Income',
            'children'=>['Deductions', 'Resales Income', 'Transfer Fee Income']],
        ['category'=>'SALES & OTHER INCOME', 'name'=>'Other Project Income', 'children'=>[]],
        ['category'=>'SALES & OTHER INCOME', 'name'=>'Marketing & Commission Income', 'children'=>[]],

        ['category'=>'PURCHASES & DIRECT PROJECT COSTS', 'name'=>'Land Acquisition & Purchase Costs', 'children'=>[]],
        ['category'=>'PURCHASES & DIRECT PROJECT COSTS', 'name'=>'Construction Materials & Procurement', 'children'=>[]],
        ['category'=>'PURCHASES & DIRECT PROJECT COSTS', 'name'=>'Infrastructure Development Costs', 'children'=>[]],
        ['category'=>'PURCHASES & DIRECT PROJECT COSTS', 'name'=>'Survey, Planning & Consultancy Costs', 'children'=>[]],
        ['category'=>'PURCHASES & DIRECT PROJECT COSTS', 'name'=>'Development Maintenance Costs', 'children'=>[]],
        ['category'=>'PURCHASES & DIRECT PROJECT COSTS', 'name'=>'Direct Sales & Dealer Commission', 'children'=>[]],
        ['category'=>'PURCHASES & DIRECT PROJECT COSTS', 'name'=>'Other Direct Project Costs', 'children'=>[]],

        ['category'=>'OPERATING & ADMINISTRATIVE EXPENSES', 'name'=>'Marketing & Advertisement Expenses', 'children'=>[]],
        ['category'=>'OPERATING & ADMINISTRATIVE EXPENSES', 'name'=>'Salaries & Staff Expenses', 'children'=>['Salaries']],
        ['category'=>'OPERATING & ADMINISTRATIVE EXPENSES', 'name'=>'Office Expenses',
            'children'=>['Food and Kitchen','Office General']],
        ['category'=>'OPERATING & ADMINISTRATIVE EXPENSES', 'name'=>'Travel & Vehicle Expenses', 'children'=>[]],
        ['category'=>'OPERATING & ADMINISTRATIVE EXPENSES', 'name'=>'Legal & Professional Expenses', 'children'=>[]],
        ['category'=>'OPERATING & ADMINISTRATIVE EXPENSES', 'name'=>'Bank Charges & Non-Recoverable Taxes', 'children'=>['Bank Charges']],
        ['category'=>'OPERATING & ADMINISTRATIVE EXPENSES', 'name'=>'Repairs & Maintenance', 'children'=>[]],
    ],
    // Existing ERP finance modules require these system accounts independently
    // of the client's PDF. They are deliberately NOT all assumed to be in it.
    'system_accounts' => [
        ['head' => 'Labour', 'child' => 'Labour Party', 'category' => 'PURCHASES & DIRECT PROJECT COSTS'],
        ['head' => 'Project Sale', 'child' => 'Deduction', 'category' => 'SALES & OTHER INCOME'],
        ['head' => 'Project Sale', 'child' => 'Resale Profit', 'category' => 'SALES & OTHER INCOME'],
        ['head' => 'Project Sale', 'child' => 'Party Profit', 'category' => 'SALES & OTHER INCOME'],
        // Dealer commission accounting: explicitly approved expense child (see BOOKING_DEALER_ARCHITECTURE).
        ['head' => 'Direct Sales & Dealer Commission', 'child' => 'Dealers Commissions', 'category' => 'PURCHASES & DIRECT PROJECT COSTS'],
        // New client report: separate project/head mappings for Customer Profit.
        ['head' => 'Residential Plot Sales', 'child' => 'Customer Profit', 'category' => 'SALES & OTHER INCOME'],
        ['head' => 'Commercial Plot Sales', 'child' => 'Customer Profit', 'category' => 'SALES & OTHER INCOME'],
    ],
];
