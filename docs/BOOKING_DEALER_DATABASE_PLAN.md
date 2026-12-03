# Database plan — Phase 00 proposal, not executed
Baseline 98b6509537eef2a7c136f3e116deeb25011af9d2. No schema modifications in Phase 00.
| Existing storage | Proposed extension / constraint |
|---|---|
| bookings | separate document lifecycle, draft/final references, version, customer/plot/pricing snapshots, declaration/witness fields; preserve status and cancel_status |
| booking_details | regular/advance/additional discriminator, description, due date, exact amount; preserve receipt history and existing IDs |
| hold_plots | nullable booking ownership, active uniqueness guard after duplicate audit; manual holds remain valid |
| leads / works | reuse CRM identity and activity; add missing fields only after schema check; stable event source key and visibility |
| booking_edit_audits | reuse for append-only revision and approval evidence if compatible; immutable issue snapshots may need separate storage |
| projects | project threshold, validity, print mode/offset settings; no global-only setting for project policy |
| commision_vouchers / details | nullable constrained dealer agreement reference, booking link, approval attachment and immutable calculation snapshot; existing CV numbering and source claims |
| project_head_subheads | existing project posting mapping; validate category, active account and project |
| booking_vouchers / customer_ledger / finance posting sources | authoritative receipt evidence; no duplicated balances |
| daily_voucher_approvals / events | reuse with explicit new source type and mandatory approval adapter after schema validation |
Proposed new tables (not final count): dealers; booking_dealer_agreements; booking_dealer_agreement_revisions (unless existing audit supports immutable approved revisions); booking_proposals (versioned immutable snapshots and schedule JSON initially evaluated; no fake booking rows); dealer_commission_payment_allocations. Project-specific dealer account/CRM mapping may require a relationship table if dealers are global; confirm with owner. Print snapshots/revisions may use existing generic storage only if safe and independent from held notice module. Avoid table per status/type and parallel ledgers.
Constraints: project scoped references, unique serial per configured scope, one active hold per plot, one conversion per proposal, one active agreement per booking/dealer, unique idempotency keys for posting/events and payment allocation source. Money decimal or integer cents, never float. Existing monetary columns decimal(10,2); reject overflow or explicitly widen after audit. Preserve original spellings for existing schema.
Migration rehearsal: inspect SHOW CREATE TABLE and migration status in local clone; count orphan and duplicate holds, ambiguous active bookings, legacy brokers and unmapped receipt links, verify customer/project/plot agreement. Do not auto-map broker by name or create speculative commission values; retain historical broker_id and manual mapping review. Legacy finalized classification only when evidence supports it; unresolved rows quarantined for review, no silent status change. Backfill in idempotent batches, compare before/after counts and ledger totals; no production migrations until backup and owner approval. Drafts must be excluded from legacy sale/recovery/notice readers unless explicitly intended. Existing notice work remains untouched; shared read contracts reviewed before rollout.
Open policy decisions: global vs project dealer scope, account/CRM mappings, threshold changes for existing sales, 0% threshold (proposed reject), legacy plot type mapping, discount basis, hold expiry (proposed none), numbering, physical stationery dimensions, treatment of unapplied/overpaid dealer payments. Resolve in relevant phases; no invented defaults.

## Phase 01 A implemented
One new dealers table with unique project phone/CNIC/CRM and unique permanent account mapping. Account and CRM links immutable in initial batch. Reuse existing project accounting masters; no ledger posting or CRM duplicate table. Project-scoped dealer chosen for consistent CRM and account ownership; global consolidation remains a design option. Private uploads retained on replacement; retention policy pending.

Phase 01 B adds no schema changes. Existing activity_audits and activity_audit_impacts reused. Legacy broker_id remains a child-account ID; exact matching is informational only, not migration or commission evidence.
