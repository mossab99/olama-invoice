# Olama Invoice financial release review

Local review builds only. No deployment, remote push, merge, production connection, real-data tool run, real role assignment or historical record change. The historical totals and incident figures in the roadmap are user-provided context. No current school total, cash custody or count is certified here. All seven requested mockups plus the extra top bar and former family view were present.

## Release register

Each phase starts from the preceding local branch. Each archive is olama-invoice-VERSION.zip in C:/Users/Mossab/Downloads/Olama-finance-releases. The phase notes contain specific rollout risks. Regression counts are PASS markers. Package scenarios combine multiple assertions.

| Phase | Branch | Version tag | Regression | Package scenarios | Notes |
|---|---|---|---:|---:|---|
| 1 | finance/phase-1 | v2.2.3 | 152 | 2 | [Phase 1](phases/phase-1.md) |
| 2 | finance/phase-2 | v2.3.0 | 182 | 2 | [Phase 2](phases/phase-2.md) |
| 3 | finance/phase-3 | v2.4.0 | 185 | 3 | [Phase 3](phases/phase-3.md) |
| 4 | finance/phase-4 | v2.5.0 | 185 | 6 | [Phase 4](phases/phase-4.md) |
| 5 | finance/phase-5 | v2.6.0 | 188 | 7 | [Phase 5](phases/phase-5.md) |
| 6 | finance/phase-6 | v2.7.0 | 188 | 7 | [Phase 6](phases/phase-6.md) |
| 7 | finance/phase-7 | v2.8.0 | 188 | 8 | [Phase 7](phases/phase-7.md) |
| 8 | finance/phase-8 | v2.9.0 | 188 | 10 | [Phase 8](phases/phase-8.md) |
| 9 | finance/phase-9 | v2.10.0 | 188 | 11 | [Phase 9](phases/phase-9.md) |

## Roadmap coverage

### 1. Safety

| Item | Status | Evidence or limit |
|---|---|---|
| 1 | Done | Diagnostic scripts and force/cleanup routes absent. |
| 2 | Done | Reset and movement repair disabled including direct calls. |
| 3 | Done | Dedicated capability and old/new audit on all three settings paths. No compulsory session activation. |
| 4 | Done | Nullable closer, explicit decision, locked transition and two identity exclusions even for admins. Unknown closer blocks review. |
| 5 | Done | Reasoned rejection, audited recount history, stale count protection, no variance before approval, unsettled-session guards. |
| 6 | Done | Audited hold for CSH-2026-00001, denial at close/review. Number reserved on fresh 2026 installs from Phase 5. |
| 7 | Done | Composite and direct amendment approval/post/cancellation checks. |
| 8 | Done | Dedicated permission and initial cash-source block. Later exception limited to a reviewed correction. |
| 9 | Done | Contract and fee links denied. Old entry points retired in 8. |
| 10 | Done | Reserved prefix rejection and internal reversal regression cases. |
| 11 | Done in code | Separate role matrix preview/apply/rollback, assigned manager required. No real role migration. Audit individual grants and multi-role users separately. |

### 2. Ownership and integrity

| Item | Status | Evidence or limit |
|---|---|---|
| 2a | Done in code | Assignment, unlinked report, preview, correction transfer, undo, audited release, readiness guard and deposit. No automatic attachment. Ordinary transfers retain their original limits. Real reconciliation pending operator review. |
| 2b | Done in code | Item and allocation shares with residual under __unassigned__. Check local student identifiers and family carry-forward before accepting. |
| 2c | Done for unpaid standalone invoices | Schedule resync uses the existing unpaid edit path. Contract schedules remain subject to amendment controls. |
| 2d | Done | External totals and whole-history hub calculations. |
| 2e | Done | Read-only integrity report recognizes original plus reversal. |
| 2f | Done | New bank and online references validated, old missing references flagged. Group parts use suffixes. |
| 2g | Partly done | HTTP precision guard plus service validators. Exhaustive direct PHP callers, external imports and legacy parsing paths unverified. |

### 3. Billing

1. Done. Invoice-based contract collection and standalone invoice due dates. Amendments remain the route for new contract fees.
2. Done. Atomic service invoice and payment with rollback tested.
3. Partly done. Ownership and wrong-student guards tested. External participants and all live Core reference formats need acceptance testing.
4. Done. Cancellation checks recognize fully reversed pairs.
5. Done. [Refund and prior-year credit proposal](refunds-proposal.md) only.

### 4. Cheques

1. Done. Locked received, deposited, cleared, bounced, cancelled and returned lifecycle.
2. Done. Required data and destination bank deferred until deposit.
3. Done. Clearance posts and return restores balances. Old instruments retain their prior accounting.
4. Done. Separate event dates and posting year of clearance.
5. Done in Invoice. Separate register keeps pending items visible without creating unpaid draft receipts. Synthetic next-year clearance passed.
6. Done. Payment review includes deposit, clearance, bounce and due list.
7. Done. Prior cheque records retain existing treatment and legacy reporting.
8. Done. [Core archive review](core-year-closeout.md). Core selects by invoice year. Retain both periods and avoid purge where cross-year dependencies exist.

### 5. Closing and approvals

1. Done. Seven denominations, integer validation, server total, optional note and immutable audit. CLI service compatibility still accepts numeric counts.
2. Partly done. Removed embedded expected values, restricted reports, scoped receipts and reduced AJAX account/session fields. No proof across third-party exports, arbitrary custom roles, browser caches or inference by manually summing receipts.
3. Done. No opening acknowledgment or cashier shortage explanation. Rejection may request a recount without giving a variance amount.
4. Done. Independent reviewer breakdown and explanation for opening or closing differences.
5. Done for eligible single receipts. Locked receipt, movement and open non-held session, current period, independent decision and replay checks. Group corrections blocked. No posted correction of closed or unlinked cash.

### 6. Shared design

1. Partly done. Shared RTL styles, fonts with license, cards, controls and navigation. Some legacy components and date formats still use page-specific markup.
2. Done by Phase 7. Home, hub, agreements, receipts, drawer, reports, search and collection. Invoices remain in all sections.
3. Done with permissions. Active year, closed sign, settings, statement and signed user links. Cashier visibility overrides reporting shortcuts.
4. Done in code. Grouped permission-filtered search through Core and document tables with slash shortcut. Real directory and signed user switching untested.
5. Done. Central settings and contract opening tab selection.
6. Partly done. Old collection URLs redirect, common shortcuts consolidated. Legacy controls outside tested views may still need routing checks.
7. Done. Previous layout switch retained. No release has run at the school. The switch does not resurrect retired posting endpoints.

### 7. Home and services

1. Done. [Hub inventory](hub-feature-map.md) committed before hub changes. Mixed search, F/E filtering and external entry. Recent balance is a local last-viewed value, not a live quote. Clear shared terminal storage.
2. Partly done. Header actions, year and dues metrics. The band uses selected-year invoice figures and can differ from the carry-inclusive family card.
3. Done in code. Initial dues panel and numeric navigation alongside 1–9 with typing guards.
4. Done. Full family card and financial details retained.
5. Done for new cheques. Pending amounts are shown separately from paid amounts.
6. Done. Standalone custom entry continued until 8.
7. Partly done. Six task counts and links, latest 15 receipts and own session. Incomplete means draft. Some destinations require additional filtering.
8. Done. Aggregate home queries and bounded receipt list.

### 8. Collection

1. Done for immediate single and grouped collections. Confirmation, details, due caps and overdue selection. An invoice shortcut preselects that invoice.
2. Done. Exact installment IDs checked under lock, with a saved plan for deferred settlement. Stale selections must be rechecked at confirmation.
3. Partly done. Cash and immediate bank/online payments support same-payer groups in one transaction with one movement per invoice. Deferred methods and cheques are restricted to one invoice so individual confirmation cannot partially post a group.
4. Partly done. First part supplies the public number. Main list, group print, family statements and hub receipt panel aggregate. Whole-group reversal tested. Other views including invoice-specific details, historical snapshots, some reports and recent lists can still expose internal parts.
5. Partly done. Unified entry supports external IDs and a single standalone description. Retired forms and AJAX handlers no longer post. Multi-child template builder and quick add within the old payment dialog have no equivalent inside the new form. Use customer management and invoicing for complex items.
6. Done. Two concurrent PHP workers, replay, failure after first part, retry, movement count and reversal.

### 9. Reporting

1. Done in the main ledger. 25 rows per page, year, range, search, method, operator, account, session, reversal and missing reference filters. Numeric IDs for operator/account/session. Gross includes reversed originals, reversal total is positive, net signed. Pending items excluded from totals. Cashier scope and no subtotal also apply at export.
2. Partly done. New workbooks for overdue aging, daily cash, internal bank/online comparison, cheque register, changes and statements. Bank comparison uses system movements only. Unmatched standalone bank movements require account ledger review. Legacy cheques have their own report. Aging is current remaining by due date. A review of all opening balances, student residuals and full ledger parity for each filter is pending.
3. Partly done. Shared styles cover remaining forms and lists. No comprehensive field-by-field parity audit of all edit dialogs.
4. Partly done. Automated isolated render checks described below. Live workflows and assistive technology not verified.
5. Done. Previous layout retained pending an actual release.

## Gate results and limits

The final tests/finance-gate.py run exited 0. It included PHP lint, JS syntax, whitespace checks, agreement integrity 36, navigation 2, customer audit 49, fiscal MySQL 97, roles 1 and blind closing 3. Tests used an isolated WordPress distribution with temporary tables, synthetic people and a dedicated local MySQL instance. The test instance was shut down. No real database was queried.

The final package passed 11 integration scenarios plus rendering. They covered fresh and repeat activation, simulated legacy upgrade, synthetic financial comparisons, Olama Users registry round trip, service rollback, cheque lifecycle, blind closing, two-person correction, hub reconciliation, grouped payments and report output. Separate workers contested the same installment and exactly one committed. A synthetic trigger forced the second part to fail, leaving the first unposted. Reports used signed ledger totals, matched movements, cleared cheque values, reference search and XML parsing. No native Excel or live Oracle testing.

An additional run unpacked all nine release ZIPs in sequence, executing each version's installer in a distinct PHP process over the same synthetic schema. No unintended change to the seeded ledger was detected. This does not simulate every existing plugin hook or every historical schema. Some defects have integration or static coverage only. There is no complete archive of failing-before and passing-after evidence for every roadmap line. Transaction, request-ID and audit guarantees were tested on the covered paths, not proven for every inherited AJAX or third-party entry point.

Chromium checked 390, 768 and 1366 pixel widths on 18 rendered views. It checked document overflow, RTL direction, slash search, focus, Escape, print navigation suppression, PDF generation and five palette contrast pairs. Views included home, receipts, drawer, payment review, fees, settings, accounts, settlements, invoices, collection, agreement list, customer hub and six report views. The harness removed inline scripts and loaded navigation JS. These checks do not exercise interactive edit dialogs, role switching, all color combinations, print clipping, the real theme or visual parity. No school records were used.

## Operator sequence after review

Run only on an independently backed-up review environment first. Freeze writes while comparing snapshots. Keep snapshots protected outside the web root. All commands below are instructions only. Substitute real identifiers and verified counts at execution time.

1. Record active year, account ownership, role grants and an independent physical count. Keep mandatory sessions at their existing setting. Use the read-only CLI class in includes/class-reg-reconciliation.php. Load it with require_once if needed. Call Olama_Reg_Reconciliation::snapshot() before and after each update and compare using Olama_Reg_Reconciliation::compare($before,$after). Inspect record IDs, counts, amounts, family and account balances. An unexplained difference stops rollout. Do not treat the December sample as today's target.
2. After Phase 1 assign a named manager and test independent access. Preview the matrix with `wp --user=ADMIN eval-file wp-content/plugins/olama-invoice/finance-roles-cli.php ACCOUNTANT_ROLE MANAGER_ROLE preview`. Review extra roles and user-level grants. Replace preview with `apply CONFIRM` only after review. Use `rollback CONFIRM` before a downgrade if grants have not drifted.
3. After Phase 2 use a manager without a drawer. Inspect Financial accounts, unlinked movements by user and date, integrity issues and actual source inventory. Assign separate active JOD cash accounts. Keep the correction destination free of unsettled sessions. Do not run the disabled repair or attach old receipts. Do not close the held administrator session.
4. Preview with `wp --user=MANAGER eval-file wp-content/plugins/olama-invoice/includes/cash-correction-cli.php correct CASHIER_ID YYYY-MM-DD SOURCE_COUNT VERIFIED_CASH`. Review every ID, direction, movement date and total against the current physical counts. No confirmation means preview. Stop for any mismatch. Only the dedicated tool has the approved exception. To apply a reviewed preview append `CONFIRM PREVIEW_TOKEN`. Recheck both accounts and verify no receipt changes. Before release, undo by replacing correct with undo and previewing again. Confirm the new undo token only if authorized. Undo adds a compensating transfer and requires sufficient funds and an unsettled-session-free destination.
5. Only after reconciliation and a fresh physical count use the audited release action with a reason. Require independent review of the count. Release has no routine undo. Test readiness before optionally requiring cash sessions. Flag old missing references. Never backfill automatically.

## Rollout and rollback

Review each release separately. Back up plugin files, schema, data and grants, pause financial writes and deploy as a clean directory replacement when separately authorized. Recheck the ledger and access after every step. Avoid restoring an old database over later transactions. Retain additive tables, audit history and accepted documents.

| Phase | Acceptance check | Recovery under write pause |
|---|---|---|
| 1 | Diagnostics absent, hold and independent reviewer effective, known grants | Revert role matrix first. Keep unsafe legacy routes disabled even if code reverts. |
| 2 | Individual drawers, physical counts, unlinked report, transfer, deposit | Resolve custody first. Use compensating transfer only under the prerequisites above. Restore 1 only if safe. |
| 3 | Wrong student refused, failed service leaves no debt, reversed contract cancels | Restore 2 while preserving all documents. |
| 4 | New cheque has no bank effect until clearance and clears across years | Freeze instrument changes. Resolve outstanding new instruments before considering 3. No archive purge. |
| 5 | Blind counts, independent recount, method approval and no disclosure | Resolve pending approvals and restrict access before restoring 4, which lacks blind closing. |
| 6 | RTL controls, settings access, signed switch links, contract tabs | Toggle the previous layout or restore 5. |
| 7 | Search, home links, 0–9, external customer, year change | Restore 6 and clear cached assets. |
| 8 | Selected installment, same payer, replay, print, group reversal | Revert to 7 only if no groups or saved plans exist. Otherwise suspend writes and forward fix. |
| 9 | Compare ledger, all filtered exports, roles, browser and print | Restore 8 and refresh caches. Preserve group tables. |

Open decisions are how to confirm a grouped deferred payment atomically, how to represent multiple invoices per cheque, whether to restore multi-child collection in one form, and how to handle cross-year archive dependencies. Retain the old layout switch until a real release has run. No rollout or further phase was initiated.
