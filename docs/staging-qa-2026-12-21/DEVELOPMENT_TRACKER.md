# BlueMarketing staging QA cycle — 2026-12-21

Branch: `upgrade/laravel-framework`. Baseline: `dc767a0fdab48f921d02d2212c39edffa01e3196`.
Source: Housing Scheme Software — Staging Test Report (21 Dec 2026), 20 pages; staging SQL snapshot (177 tables, 93 with INSERT data). QA project ID 8 / PRJ-000008. Raw SQL and secrets must never be committed.

Status: planning only; no fixes or runtime tests executed. Report checkpoint values are not necessarily final snapshot balances. CRM multiple-request complaint withdrawn on p15; excluded. Prioritize containment and authorization before financial changes; posting fixes before dependent report reconciliation. Independent fixes may proceed only with documented dependencies.

Total milestones: 37. Status values: Pending / In progress / Code committed / Local verified / Staging deployed / Client verified / Blocked. All start Pending except baseline In progress. P0 critical, P1 high, P2 polish. Grouped milestones consolidate repeat complaints; not a count of individual client bugs.

| ID | Priority | Status | Report pages | Scope | Commit | Test evidence | Staging |
|---|---|---|---|---|---|---|---|
| SB-P00-M01 | P0 | In progress | 1–20 | Baseline: capture deployed SHA, full tests, logs, isolated DB restore; compare migrations/schema and report checkpoints | — | Not run | Not deployed |
| SB-P00-M02 | P0 | Pending | 13–14,20 | Restrict temporary QA elevated role; review test CAPTCHA keys securely; retain evidence before cleanup | — | Not run | Not deployed |
| SB-P01-M01 | P0 | Pending | 5–6 | Employee task ownership and manager permission split; restrict reassignment, due date, priority, cancel/rework and repeat settings | — | Not run | Not deployed |
| SB-P01-M02 | P0 | Pending | 14 | Identity review manager-only access, decisions, sensitive fields and notifications | — | Not run | Not deployed |
| SB-P01-M03 | P0 | Pending | 11–12,17 | Dashboard finance data authorization; project-scoped party/joint accounts and CRM counters | — | Not run | Not deployed |
| SB-P01-M04 | P1 | Pending | 14 | CRM superadmin follow-up 404; delegation 403; ownership transfer workflow | — | Not run | Not deployed |
| SB-P02-M01 | P0 | Pending | 2–4,7–9,18–19 | CCR/CDR/BOR/BOP/EC direction including refund and online/cheque sources; CR/DR semantics decision | — | Not run | Not deployed |
| SB-P02-M02 | P0 | Pending | 2–3,7,9 | Cash/bank funds guard and active posted balance dropdown; CDR and BW overdraw | — | Not run | Not deployed |
| SB-P02-M03 | P0 | Pending | 2–3,8–9,19 | Historical wrong posting reconciliation | — | Not run | Not deployed |
| SB-P02-M04 | P1 | Pending | 3–4,7,10 | Voucher settings labels/keys; duplicate SV/PP directory rows; draft voucher missing; JV sequence gap; general SV creation decision | — | Not run | Not deployed |
| SB-P02-M05 | P1 | Pending | 4 | Extra charge names/status/voucher number/success feedback; duplicate account identity 640/648 | — | Not run | Not deployed |
| SB-P03-M01 | P0 | Pending | 2–3,10–11,19 | PPR online/cheque source resolver, active project bank mapping, expense account exclusion, auto-fill bank, missing customers-byplot route and specific overpayment error | — | Not run | Not deployed |
| SB-P03-M02 | P0 | Pending | 3–4,10 | File transfer failure and broker/dealer-only selection (booking and transfer) | — | Not run | Not deployed |
| SB-P03-M03 | P0 | Pending | 7–10 | ReSale cancellation profit/charge/none; refund payment and cancellation/delete UX | — | Not run | Not deployed |
| SB-P03-M04 | P1 | Pending | 3,10,13 | Dealer commission missing frozen policy; audited remediation and approval policy decision | — | Not run | Not deployed |
| SB-P03-M05 | P1 | Pending | 2,11–12 | Booking validation retains all input; approve without advance decision; draft unit label | — | Not run | Not deployed |
| SB-P03-M06 | P0 | Pending | 19 | Post-dated cheque clearing and finalize date guards | — | Not run | Not deployed |
| SB-P03-M07 | P1 | Pending | 4,18–19 | Online pending reject decision; completed history text; OUT cheque issue date and direction-specific messages; duplicate child options | — | Not run | Not deployed |
| SB-P04-M01 | P0 | Pending | 1–2 | Trial Balance direction, Cash Book scope and NaN | — | Not run | Not deployed |
| SB-P04-M02 | P0 | Pending | 2–3,19 | Cheque Report 500 and Party Ledger 500 | — | Not run | Not deployed |
| SB-P04-M03 | P1 | Pending | 2,17–19 | Financial Summary and cheque/online counters | — | Not run | Not deployed |
| SB-P04-M04 | P1 | Pending | 2,4,11 | Plot inventory rate × size and actual sold agreement value; plot purchase rate label, amount and size display | — | Not run | Not deployed |
| SB-P04-M05 | P1 | Pending | 12,17 | CRM completed follow-ups counter and report parity | — | Not run | Not deployed |
| SB-P05-M01 | P0 | Pending | 3,8–9,17 | Stock IN/OUT and billing 1/100 posting; supplier vs Labour account; unified stock balances/value; bill number preview | — | Not run | Not deployed |
| SB-P05-M02 | P1 | Pending | 3,13 | Labour Add Site 500 and blocked attendance/site voucher/payment flow | — | Not run | Not deployed |
| SB-P06-M01 | P1 | Pending | 5–6,9,14 | Verify scheduler registration/cron/timezone and overdue jobs; recurrence daily/weekly/edit, catch-up and idempotency; CRM alerts | — | Not run | Not deployed |
| SB-P06-M02 | P1 | Pending | 6–7 | One active timer per employee; start moves task to In Progress | — | Not run | Not deployed |
| SB-P06-M03 | P2 | Pending | 6 | Recurring task labels/dates, confirmation text, history employee names, refresh menu, stuck schedule UX | — | Not run | Not deployed |
| SB-P06-M04 | P1 | Pending | 10,14–15 | CRM PKT timestamps, browser timezone validation, overdue header/late days, latest report comment and priority | — | Not run | Not deployed |
| SB-P06-M05 | P1 | Pending | 10–11,15–16 | CRM assign eligible employees; Call Logs dependency/help; required field markers and optional office address | — | Not run | Not deployed |
| SB-P06-M06 | P1 | Pending | 15 | CRM audit old/new values and names; normalized full-name comparison and repeat identity review deduplication | — | Not run | Not deployed |
| SB-P07-M01 | P1 | Pending | 4,13 | Correspondence category persistence/feedback and letterhead profile guidance; complete letters test | — | Not run | Not deployed |
| SB-P07-M02 | P1 | Pending | 9,13 | Landing Page draft persistence/preview/publish | — | Not run | Not deployed |
| SB-P07-M03 | P1 | Pending | 10–11 | File manager vendor assets, storage/logo/avatar/loading/favicon 404 | — | Not run | Not deployed |
| SB-P07-M04 | P2 | Pending | 4,11,16 | Plot/hold/sector/role spellings, attendance project name, Indonesian popup/API locale, receipt debit label, Pakistani amount words and paisa | — | Not run | Not deployed |
| SB-P07-M05 | P2 | Pending | 11–12 | Dealer multi-word search, user updated timestamp/CNIC text/optional avatar, internal party phone requirement, project selector refresh, Customers title, permission page performance | — | Not run | Not deployed |
| SB-P07-M06 | P1 | Pending | 1,13–14,17–20 | Final regression, 97-menu smoke, blocked flows, QA cleanup and staging release | — | Not run | Not deployed |

## Daily release log
| Date (PKT) | Verified SHA | Tasks | Backup | Migration | Smoke | Outcome |
|---|---|---|---|---|---|---|
| 2026-12-21 | — | Planning only | — | — | — | Not deployed |
