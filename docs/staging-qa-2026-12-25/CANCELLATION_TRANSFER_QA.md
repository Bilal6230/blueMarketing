# 25 December client QA: cancellation, resale and file transfer

Source: client Developer Note — Resale, Cancellation and File Transfer Vouchers (25 Dec 2026), sections 1–9, and the two staging screenshots. Test in a staging project using isolated synthetic customers, plots and transactions. Do not edit an already posted voucher directly. Verify original posting batch and ledger evidence remain auditable.

## Browser acceptance checklist

| ID | Page / scenario | Expected result | Browser result |
|---|---|---|---|
| C01 | Plot Management → Plot Sales → Cancellation: Payment not received | Only None of them and Charge Customer (Deduction); profit excluded and rejected server-side. | Pending |
| C02 | Cancellation → Plot Purchase / ReSale | Three allowed effects; effect-dependent label/help; None locks or hides adjustment and clears old value. | Pending |
| C03 | Sale 3,000,000; receipt 800,000 | Received Amount 800,000; Outstanding 2,200,000. None: Net Amount 3,000,000, Refund Payable 800,000. | Pending |
| C04 | Same booking, fixed deduction 50,000 | Net Amount 2,950,000; Refund Payable 750,000. | Pending |
| C05 | Same booking, fixed customer profit 500,000 | Net Amount 3,500,000; Refund Payable 1,300,000. Eligible cancellation only. | Pending |
| C06 | Same booking, 10% deduction or profit | Adjustment 80,000 from amount received, not sale price; refund 720,000 or 880,000 respectively. | Pending |
| C07 | Update → verification popup → Edit | Booking, plot, name, action/effect/method, sale/received/outstanding/adjustment/net/final payable all shown; no posting until confirmed; Edit preserves form. | Pending |
| C08 | Confirm valid cancellation; try duplicate submission | One cancellation SV, exact balanced legs; cancellation/reversal evidence is atomic. Repeat cannot repost. | Pending |
| C09 | Old buyer account after cancellation | Exact former plot/customer pivot under Liabilities → Old Plot Buyers Payable; historical rows/vouchers retained. Other active plots unaffected. | Pending |
| R01 | Cancel without profit at 2,875,000, resell at 14,625,000 | Exactly one new BOOKING SV; new party debit 14,625,000; correct Sales credit 2,875,000; Resale Profit/Loss credit 11,750,000. No RESALE-ALLOCATION voucher. | Pending |
| R02 | Cancel 3,000,000 booking with customer profit 500,000 | Cancellation debits Sales 3,000,000 and Customer Profit 500,000, credits previous party 3,500,000. | Pending |
| R03 | Resell R02 at 4,000,000 | One SV: new party debit 4,000,000; Sales credit 3,000,000; Customer Profit credit 500,000; Resale P/L credit 500,000. Customer Profit clears. | Pending |
| R04 | Lower resale price than cancellation value | Same single voucher, loss debited to Resale Profit/Loss, correct customer debit and balanced totals. | Pending |
| R05 | Residential and commercial plots | Sales account and Customer Profit child are under correct respective head, scoped to selected project. | Pending |
| T01 | Plot Management → Plot Sales → File Transfer | Same New Sale settings/prefilled property; new customer/dealer, prior party profit fixed/% of receipts, fee/payer; shared validation and confirmation. | Pending |
| T02 | Old sale 3,000,000, profit 500,000, new price 4,000,000, fee 25,000 paid by new buyer | One transfer SV; Sales debit+credit 3,000,000 each, Customer Profit debit+credit 500,000 each, old buyer net credit 3,500,000, new buyer net debit 4,025,000, Resale P/L credit 500,000 and fee income credit 25,000; combined debit and credit totals 7,525,000. | Pending |
| T03 | Same transfer, fee paid by previous buyer | Old party net credit 3,475,000, new party sale debit 4,000,000; fee income credit 25,000; balanced exact entries. | Pending |
| T04 | Refund or direct shift after transfer | Existing Transfer Settlements evidence and source links preserved; old party payable, customer reports, receipts, and prior/new ownership histories correct. | Pending |
| T05 | Description and chart of accounts | Every voucher leg describes plot, transaction type, sale value, customer(s), in transfer/resale both former and new buyer; correct old buyer liability pivot. | Pending |
| T06 | Invalid input / stale review / wrong project | No orphan voucher, new booking, customer account, fee, or posting batch; existing authorization and transaction checks enforced. | Pending |
| A01 | Daily Entries → Sales Vouchers, Reports → Trial Balance | Voucher details and balances match examples. Company margin is not duplicated. | Pending |

## Release integrity

- Keep already posted historical transactions intact until a separate audit-safe correction is authorized; never rewrite posted ledger rows through an application update.
- No new database tables. Account provisioning must be idempotent in the selected project's existing chart of accounts and must not delete balances or historical postings.
- Use official project-scoped account identities, exact decimal calculations, existing voucher numbering and locked posting gateways, not guessed amounts or account names.
- Run the targeted PHP/JS regression suite, Blade view compilation and `finance:audit-posting-balances` on staging.

## Implementation and deployment notes

- `2026_12_25_190000_provision_customer_profit_accounts.php` provisions existing chart-of-accounts records for linked Residential/Commercial Sales heads. It creates no database tables or columns, is idempotent, and deliberately does not remove accounts on rollback. Back up the target database before applying it; verify the table inventory and posted-balance audit after deployment.
- New resale uses one `BOOKING-<id>` SV. Previously posted `RESALE-ALLOCATION-<id>` vouchers are historical evidence and are not silently changed. The old reversal/read paths remain supported.
- Transfer sale/cancellation use one SV. Separate explicit party principal, profit and fee lines within that SV preserve existing immutable receipt/source evidence and fee auditability; net customer account values match T02/T03. The direct-shift TAV remains a distinct, explicit settlement transaction, not a second sale. A previously paid or transferred credit is not counted twice. Unresolved fee-bearing cancellation discrepancies fail closed for reconciliation rather than guessing a fee refund.
- A split sale's posted principal/profit/loss cannot be silently amended via the old two-leg price editor. Existing historical and current ownership accounting is resolved through validated source evidence.
- The user's decision on any historical posted-record correction or consolidation of party display lines remains separate from this safe new-transaction release.
