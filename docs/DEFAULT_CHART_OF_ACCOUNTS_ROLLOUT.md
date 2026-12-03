# Default Chart of Accounts — controlled rollout

## Source and exact master list
Client file: "Basic Chart Of Account.pdf" (1 page; reviewed 2026-12-01).
`config/default_chart_of_accounts.php` preserves exactly:
- 6 Main Categories
- 29 distinct Main Heads
- 12 non-empty Child Accounts
The PDF spells "Employes" (kept as supplied); a blank Child Account cell means no child is created.
Do not substitute or fabricate additional PDF rows.

## Legacy ERP operational compatibility
BlueMarketing's existing voucher and plot code expects some extra legacy internal account labels:
- Labour → Labour Party
- Project Sale → Deduction, Resale Profit, Party Profit
- Old Project Sale (head without a child)
These are listed separately in config/system installer and NOT counted in the client's 29/12 master list. During later finance refactor, replace legacy name-based lookup with stable mapping keys and retire obsolete labels only after tests.

## Database changes
NO new tables.
Existing `account_types`, `head_accountings`, and `subhead_accountings` gain nullable unique `default_code` fields. Existing `project_head_account_types` and `project_head_subheads` hold per-project mappings; no ledger posting or opening balance is generated.
Default identifiers survive edits to names. Existing mappings/IDs, voucher history and active/deactivated records are preserved. Legacy five type names are deactivated ONLY when unreferenced; referenced legacy categories remain until a dedicated cleanup after finance migration/reconciliation.

## Staging / local rollout
From the Laravel project root, and AFTER database backup:

php artisan migrate --path=database/migrations/2026_12_01_220000_add_default_chart_identity_to_account_masters.php
php artisan optimize:clear
php artisan test --filter=DefaultChartOfAccountsContractTest
php artisan accounts:install-default-chart --dry-run
php artisan accounts:install-default-chart

Run the installer twice to verify no duplicate new mappings. To target one project:
php artisan accounts:install-default-chart --project=7 --dry-run
php artisan accounts:install-default-chart --project=7

Create a new test project in the UI: project creation must atomically provision the default chart without relying on ID 16 or 123. Confirm 6 new global categories, 29 PDF heads and 12 PDF child definitions. Extra legacy operational accounts are intentionally separate. Verify type names can be renamed without duplicate defaults appearing on rerun.
No old finance transactional data should be copied into the new clean database; only the explicitly approved CRM/leads migration is separate.

## Hostinger deployment
Deploy these app changes from branch upgrade/laravel-framework:
- config/default_chart_of_accounts.php
- app/Services/Finance/DefaultChartOfAccountsService.php
- app/Console/Commands/InstallDefaultChartOfAccounts.php
- app/Http/Controllers/ProjectController.php
- app/Http/Controllers/AccountingController.php
- database/migrations/2026_12_01_220000_add_default_chart_identity_to_account_masters.php

From the exact live Laravel root run:
php artisan migrate --path=database/migrations/2026_12_01_220000_add_default_chart_identity_to_account_masters.php --force
php artisan optimize:clear
php artisan view:cache
php artisan accounts:install-default-chart --dry-run
php artisan accounts:install-default-chart

Do not overwrite live .env, vendor, storage or production data; do not run a fresh DB reset on the live server.

## Owner verification — 2026-12-03
At 3b44c23a, identity migration already applied; installer completed 7 projects and created 107 account mappings. Contract tests 5/5 (101 assertions); 7-project posting integrity audit clean. Rerun and new project browser validation not yet recorded. Dealer liability lookup uses the standard category's stable default_code so editable labels do not break it. Existing inactive categories are not reactivated.
