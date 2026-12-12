# Notification system — acceptance handoff (2026-12-12)

Status: development delivered in batches; final acceptance deferred by owner. Do not treat this as release approval. Branch: upgrade/laravel-framework. Last N09 code commit: cb209a45. N11B owner terminal/browser acceptance at e1b7d53b: 23 tests, 143 assertions. N10: 21/125 at 5d2acac1; N11A: 22/132 at a086d59d; N08: 20/119 at 6ed0f4a9. These are cumulative focused suites, not additive totals.

## Completed development and browser test inventory

Use authorized isolated fixtures and two independent browser sessions (operator/requester and approver), same selected project unless explicitly testing isolation. Use a third unauthorized/foreign-project account. Record actual results, browser/version, commit, actor role and date without credentials or customer identifiers. Owner has reported module-level passes through N11B; individual checks below are the repeatable acceptance specification, not separately witnessed results.

| ID | Delivered scope | Repeatable browser acceptance |
|---|---|---|
| N01 | Authorized inbox core | Correct own/project history and unread count; read/unread and mark-all idempotent; foreign IDs rejected; revoked access hides history; unknown source types hidden. |
| N02 | Private Pusher invalidation | Enabled/disabled bootstrap; private auth; two sessions receive only authorized signals; no business payload or secrets; disabled/provider unavailable uses fallback. |
| N03 | Navbar and floating bell | Both counts agree; open/close, outside click and Escape; all/unread tabs; click authorized notification and mark read; no full-page refresh for read actions. |
| N04 | Notification Center | Newest activity first; date, module, priority, status and text filters; paging and global unread count; reset, scroll, sticky headings and visible footer; safe navigation. |
| N05 | Alert UX | Silent first baseline; new unread toast, bell shake, priority color and distinct event sound; click toast; mute persists across tabs; gesture unlock; reduced motion; no duplicate alerts in supported browsers. |
| N06 | Voucher notifications | Submit, approve, reject and resubmit on existing policy-controlled workflows; eligible reviewers and original requester receive correct messages; no cross-project delivery; no duplicate financial posting. |
| N06A | Central module sync | Opaque invalidation after commit; no rollback signal; focus/online/reconnect and visible 30-second fallback; modal/input guard; no repeated overlapping AJAX. |
| N06B | Voucher live sync | Approval queue/counters/history and voucher directory refresh without navigation; filters, sort, page and scroll retained; open confirmation safe. |
| N07 | Attendance | Authorized test punch in/out; relevant owner/reviewer alert and directory refresh; duplicate punch does not repeat alert; project/permission scope. Device historical backfill not certified by this checklist. |
| N08 | Tasks/recurrence | Create, edit, assign/reassign, completion, rework, archive, generated recurrence; old owner rows removed, new owner sees task; manager updates; standalone staff has no login inbox; filters and open forms retained. |
| N10 | CRM approval | Request, duplicate request, approve/reject; eligible reviewer and original requester alerts; queue and Lead Directory refresh; foreign-project requests/decisions denied; search/work detail not live-wired. |
| N11A | Booking/Dealer/Payroll | Draft submit/approve/return/reject/cancel; proposal issue/accept/reject; dealer revision request/approve/reject; payroll snapshot request/approval; each relevant directory/history refreshes, filters preserved. |
| N11B | Remaining ERP | Legacy finance source ownership (including inconsistent linked ledger and account projects), request/approve/reject, pending queue removal and requester result; proposal create/edit/conversion refresh, conversion alert, draft appears; payroll slip status/payment linkage refresh; unsaved inputs safe. |
| N09 | Final combined regression | Recheck all above in mixed-module sessions; offline/online, provider failure, browser back/forward, multi-tab toast claims/mute, delayed/deferred refresh, authorization changes, no unintended navigation or duplicate write. Final result pending. |

## Deferred test execution and release blockers

- N09 added offline/reconnect and browser history handling plus two combined regressions. Expected focused suite 25 tests; actual focused N09 result not confirmed in this conversation. Owner requests all remaining tests later.
- Full ERP run reported 1,899 passed, 415 failed, 1 warning, 1 skipped, 15,742 assertions, 216.59 s. Not a green baseline. Compare the pre-notification revision before classifying failures; do not weaken auth, posting guards or delete tests simply to make them pass.
- Repair inventory: migration syntax/missing archived migration references; MySQL SQL in SQLite fixtures; finance action permission and posting/approval discrepancies; stock and assignment archive integrity; attendance import/reconciliation and undefined profileId warning; outdated AJAX/layout/permission/navigation contract tests. Establish whether each is a real regression or stale expectation.
- Durable notification creation recovery (distinct from polling existing rows), raw SQL legacy pending writers, real multi-process concurrency, production scan/load, provider sandbox and final authorization regression remain open. Browser storage/Web Locks restrictions and bursts over recent-alert cap may limit toast dedupe/coverage; inbox history remains the source of truth.
- Do not run tests on development or persistent DB. Existing PHPUnit configuration forces SQLite memory; clear config cache first and verify isolation. No destructive Git/DB commands.

## Resume commands (PowerShell, local isolated testing)

```powershell
cd C:\laragon\www\blueMarketing
git pull --ff-only origin upgrade/laravel-framework
php artisan optimize:clear
node --check public/js/bm-notification-inbox.js
node --check public/js/bm-notification-center.js
node --check public/js/modern-account-directory.js
php -l tests/Feature/NotificationInboxTest.php
php artisan view:cache
php artisan test --filter=NotificationInboxTest
# Full suite only after baseline classification and isolated DB verification
php artisan test
git status --short
git log -1 --oneline
```

## Remaining roadmap

Communication tracker lists F01 combined security regression, F02 performance/concurrency, F03 hosting compatibility, F04 final owner acceptance after N09. These are release gates, not a new business module. WhatsApp W09 and Correspondence/Notice/Letterhead remain HOLD per owner; no live sends, enablement or further implementation. No new business module is selected by this handoff. Existing broader ERP holds must be checked against the project roadmap before starting a new module.
