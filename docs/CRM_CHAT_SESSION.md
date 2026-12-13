# Point 06 CRM — Persistent chat session / handoff
Updated 2026-12-13. This file is the durable session state, not a verbatim chat transcript. Repository Bilal6230/blueMarketing; active branch upgrade/laravel-framework; Windows Laragon PowerShell; local path per AGENTS.md C:\laragon\www\blueMarketing.

## New chat start
Read AGENTS.md, docs/README.md, docs/CRM_DEVELOPMENT_ROADMAP.md, docs/CRM_DEVELOPMENT_TRACKER.md and this file at current branch head. Continue exact pending task, no repeated audit or planning, no request to restate context. If owner provides successful test output, record evidence and implement next task immediately. If failure fix same task. Do not claim local/browser tests that were not run.

## Owner instructions
Roman Urdu communication; actual implementation and Git push, then exact pull commands, focused terminal checks and step-by-step browser testing. One task per acceptance batch. Minimum new tables strictly, last resort with documented necessity and explicit approval. Preserve existing data, finance and UI shared architecture. All three CRM docs and docs/README.md updated per implementation, including next task and results. No unrelated changes or destructive commands. Do not wait for extra next-task authorization after PASS. No background work promises.

## Current state
- Audit baseline: 20ffbb0b87760be21accde766759d335c40460f4. Relevant code reviewed; full migration/test inventory/live data not verified. Roadmap contains confirmed evidence and limitations.
- Documentation initialization: no application changes or migrations; no new database tables; no runtime/browser tests needed for docs.
- Existing ERP regression deferred (1899 passed, 415 failed, 1 warning, 1 skipped); N09 25 focused tests unconfirmed; WhatsApp/Correspondence HOLD remains. Do not reopen accepted pages or held work without authorization.
- Next implementation: CRM-001 lead authorization hardening. Relevant LeadController show/assign/store/update/destroy/search, existing project/membership/role checks, mobile parity, focused negative authorization tests. Read exact files/current tests before patching, not broad inspection. Preserve current authorized behavior.
- Next acceptance evidence: local pull and documentation verification. Then implement CRM-001 in same response to owner confirmation. No schema change expected for CRM-001.

## Local synchronization
Run from repository in PowerShell: git status --short; git branch --show-current; git pull --ff-only origin upgrade/laravel-framework; git status --short; git log -1 --oneline. Only pull if current branch is correct and tree clean. Stop on divergence or unrelated work; never reset/stash/force. Subsequent batches provide actual focused test names and browser routes, only isolated test DB; no migrations until verified environment. For docs batch verify three files with Get-Item and Get-Content; no PHP/browser test necessary.

## Session update template
Date / task / commit / files / new table decision / migration / checks actually run / owner terminal and browser evidence / pending risks / next task. Keep latest checkpoint at top, retain concise history below. Never invent results.
