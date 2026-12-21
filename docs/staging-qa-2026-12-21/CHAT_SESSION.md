# BlueMarketing staging QA cycle — 2026-12-21

Branch: `upgrade/laravel-framework`. Baseline: `dc767a0fdab48f921d02d2212c39edffa01e3196`.
Source: Housing Scheme Software — Staging Test Report (21 Dec 2026), 20 pages; staging SQL snapshot (177 tables, 93 with INSERT data). QA project ID 8 / PRJ-000008. Raw SQL and secrets must never be committed.

Status: planning only; no fixes or runtime tests executed. Report checkpoint values are not necessarily final snapshot balances. CRM multiple-request complaint withdrawn on p15; excluded. Prioritize containment and authorization before financial changes; posting fixes before dependent report reconciliation. Independent fixes may proceed only with documented dependencies.

## Resume instructions
Read PLAN.md and DEVELOPMENT_TRACKER.md in this directory at the latest branch head. Check git head and status before editing; never overwrite unrelated changes. Start SB-P00-M01 baseline, then containment and SB-P01-M01. Work one milestone at a time. User runs local PowerShell at C:\laragon\www\blueMarketing; server path $HOME/domains/bluepos.pk/public_html/bluemarketing-original is historically used, but verify actual staging path before any deployment. No server credentials or live shell confirmed. Do not ask user to repeat established context.

## Current state
- Full 20-page report read; SQL schema inventory scanned, activity audit evidence sampled; selected controllers/routes read from GitHub. No isolated database restored, no application tests run, no application changes or staging deploy.
- Next: capture current staging SHA, logs for 500s and 422s, schedule:list and cron evidence; run local baseline against dedicated testing DB. Do not run tests against staging dump without isolation.
- Known direct code defect: EmployeeTaskController update-as-manager privilege escalation (see plan). Other root causes require targeted inspection.
- Open decisions in PLAN.md; do not block unrelated safe fixes.

## Update after every change
Record date, task ID, exact changed files, root cause, test names/commands/results, commit SHA, local/staging/client verification separately, blockers, next task. Update all three docs with status and decisions before moving on. If a test fails, keep same milestone open and resolve/retest. At day end deploy only verified changes with backup and smoke; record release log. Never claim tests passed or deployed without evidence.

## Session log
2026-12-21: Initial planning; baseline inspection only. No application commit or test result yet.
