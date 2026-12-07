# Phase 10 final acceptance

M01–M08 owner accepted. M09 implementation adds combined report reconciliation and actual CV reversal regression assertions; execution and final sign-off remain pending.

## Runtime gates

Run the eight report/permission test filters, BookingFinancialLifecycleIntegrationTest, BookingAmendmentIntegrationTest, DealerAgreementRevisionTest, DealerCommission, DealerPaymentAccountTest, DailyVoucherApproval and finance:audit-posting-balances. All must pass; no active posting integrity exceptions. Use a disposable test database for mutations.

## Browser gates

Reports menu: financial dashboard, dealer-wise, customer-wise, plot-sale, revision-amendment, commission-voucher and payment-outstanding reports. Verify current project, scoped permissions and direct URL denial, fixed card layout, header filters, numeric sorting, pagination, reset, filtered exports and modal/tab navigation without reload. Compare dashboard sale/recovery/customer due with unfiltered customer/plot totals; compare approved/paid/outstanding/pending/held/available with dealer/payment reports and verified CV credits (not header amounts). Incomplete evidence must be disclosed rather than treated as complete. Revision proposals are not posted movements. On disposable data exercise CV draft, approval, verified reversal and payment release; verify reversal remains visible with zero current credit and release restores capacity once. Do not reverse live vouchers for testing.

## Performance

On representative large staging data, use browser developer tools Network, disable cache, and record three loads of each report (dashboard includes its AJAX metrics request). Record project, row counts, response time, transferred bytes and browser responsiveness. Compare against agreed deployment requirements, report slow queries and lock contention separately. No production benchmark has been executed by the implementation author; no invented performance threshold or result. Do not run mutating fixtures against production. Record measurements and owner acceptance before marking performance verified.

## Closure

Record actual test counts, audit output, browser findings and performance results in development tracker. Keep existing client-approved current-position summary scope. No migration or financial record modification is introduced by M09 test changes.
