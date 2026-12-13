# Point 06 CRM — Persistent chat session / handoff
Updated 2026-12-13. This file is the durable session state, not a verbatim chat transcript. Repository Bilal6230/blueMarketing; active branch upgrade/laravel-framework; Windows Laragon PowerShell; local path per AGENTS.md C:\laragon\www\blueMarketing.

## New chat start
Read AGENTS.md, docs/README.md, docs/CRM_DEVELOPMENT_ROADMAP.md, docs/CRM_DEVELOPMENT_TRACKER.md and this file at current branch head. Continue exact pending task, no repeated audit or planning, no request to restate context. If owner provides successful test output, record evidence and implement next task immediately. If failure fix same task. Do not claim local/browser tests that were not run.

## Owner instructions
Roman Urdu communication; actual implementation and Git push, then exact pull commands, focused terminal checks and step-by-step browser testing. One task per acceptance batch. Minimum new tables strictly, last resort with documented necessity and explicit approval. Preserve existing data, finance and UI shared architecture. All three CRM docs and docs/README.md updated per implementation, including next task and results. No unrelated changes or destructive commands. Do not wait for extra next-task authorization after PASS. No background work promises.

## Current state
- Owner verified clean synchronized 53cc7424 and three documentation files (22264, 2975, 3210 bytes). New permanent rule: provide all terminal commands in one copyable PowerShell block, with fail-fast guards; browser steps separately.
- CRM-001 source changes prepared: web lead read/write/assignment/search scoped to authorized active project and existing assignment policy; same-project restricted search retains request ID but hides identity and assignment metadata; ordinary edit preserves joint assignments; legacy form-token API binds verified actor; mobile write rechecks scope under lock and denies inactive actors. No migration/new table/UI changes. Existing admin/mobile role distinction retained; CRM-015 mandatory discontinue approval still pending (legacy delete permission remains). Runtime, MySQL concurrency and browser acceptance pending. Focused command: php artisan test --filter='LeadTest|CrmLeadHistoryAccessTest|CrmLeadDirectoryPaginationTest|LeadPendingApprovalTest'.
- Current gate CRM-001; on PASS implement CRM-002 directly.
- Audit baseline: 20ffbb0b87760be21accde766759d335c40460f4. Relevant code reviewed; full migration/test inventory/live data not verified. Roadmap contains confirmed evidence and limitations.
- Documentation initialization: no application changes or migrations; no new database tables; no runtime/browser tests needed for docs.
- Existing ERP regression deferred (1899 passed, 415 failed, 1 warning, 1 skipped); N09 25 focused tests unconfirmed; WhatsApp/Correspondence HOLD remains. Do not reopen accepted pages or held work without authorization.
- Previous implementation target: CRM-001 lead authorization hardening. Relevant LeadController show/assign/store/update/destroy/search, existing project/membership/role checks, mobile parity, focused negative authorization tests. Read exact files/current tests before patching, not broad inspection. Preserve current authorized behavior.
- Next acceptance evidence: clean pull, PHP lint, focused tests, browser lead list/create/edit/work/search and authorized denial; no schema changes.

## Local synchronization
Run from repository in PowerShell: git status --short; git branch --show-current; git pull --ff-only origin upgrade/laravel-framework; git status --short; git log -1 --oneline. Only pull if current branch is correct and tree clean. Stop on divergence or unrelated work; never reset/stash/force. Subsequent batches provide actual focused test names and browser routes, only isolated test DB; no migrations until verified environment. For docs batch verify three files with Get-Item and Get-Content; no PHP/browser test necessary.

## Session update template
Date / task / commit / files / new table decision / migration / checks actually run / owner terminal and browser evidence / pending risks / next task. Keep latest checkpoint at top, retain concise history below. Never invent results.

CRM-001 follow-up source review: preserved missing-ID non-AJAX validation response; use validated ID for uniqueness exclusion; protect hidden self-assignment even for non-superadmin with assignment permission; mobile excludes archived/inactive projects using existing project access contract; added mobile direct-record regression. Local runtime remains pending. Initial implementation commit afdc0d561ae50d92d964752c17838cfe82f53098.
