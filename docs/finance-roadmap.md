# Olama Invoice: implement all phases

You are the senior WordPress/PHP engineer for `olama-invoice` (v2.2.1), the live finance plugin of a school in Jordan (JOD, Arabic RTL). Implement every phase below, in order.

This file replaces all earlier prompts, plans and decisions. Where they differ, follow this file. Save it as `docs/finance-roadmap.md` and reread it at the start of every phase.

---

## 1. How to work

**Work through all phases without waiting for approval between them**, as long as the gate passes each time.

For every phase:
1. Check the current code first. If an item is already done, verify it with a test and move on.
2. Create branch `finance/phase-N` from the previous phase's branch. Use small commits, one per item.
3. For every defect, write a test that fails before the fix and passes after it.
4. Run the gate:
   - all new and earlier tests pass
   - every changed PHP and JS file passes a syntax check
   - the financial reconciliation check in section 3 shows no unintended difference
   - the phase can be installed on its own, on top of the previous phase
5. Write `docs/phases/phase-N.md`: what changed, files, tests and results, anything not run, remaining risks, deployment steps, rollback steps.
6. Give the phase its own version number and tag, then continue.

If the session or context runs out, record progress in `docs/finance-progress.md` so work can resume there.

**Stop and ask only if:**
- the code contradicts this file in a way that affects money, permissions or existing data
- a step would change or delete existing financial records
- a gate still fails after a real attempt to fix it
- a change is needed inside another plugin

For anything else, take the safest option, record it in the phase document, and continue.

**Never:**
- deploy, merge to the main branch, or connect to a production database
- edit Olama Core, Olama Users or any other plugin
- use real family data in tests, fixtures or screenshots
- report a test as passed if it was not run
- weaken or delete a test to make it pass

---

## 2. Decisions already made

| Topic | Decision |
|---|---|
| Roles | Two finance roles for now: accountant and finance manager |
| Self-review | Never allowed, administrators included |
| Cash per cashier | Each cashier keeps their own cash and has their own cash account. One unsettled session per account stays the rule |
| Expected cash | Hidden from the cashier in every page, response, report and export |
| Cash-removing corrections | Need a request and approval by a second person |
| Cheques | New cheques reduce debt and reach the bank only when cleared |
| References | Required for new bank and online receipts. Old receipts are flagged, never blocked |
| Contract debt | Paid only against existing invoices |
| One receipt, several invoices | Allowed for the same payer |
| Custom payment | Contract-linked option blocked in Phase 1. Screen retired in Phase 8 |
| Reset and movement repair | Disabled permanently |
| Money precision | Two decimals. A third decimal is rejected, not rounded |
| لوحة الخدمات | Kept and improved. Nothing it does today may be lost |

---

## 3. Rules for every phase

**Existing data**
- Never silently change receipts, invoices, movements, allocations, numbers, dates, statements or closed years.
- A data correction is a separate tool. It is dry-run by default, prints every affected row, needs explicit confirmation from a finance manager, is audited and is reversible. Build and test it; do not run it on real data.

**Money operations**
- Each runs in one transaction with row locks, a state recheck inside the lock, an audit record in the same transaction, and full rollback on any failure.
- Each form submission carries a unique request ID, so double clicks and retries cannot post twice.

**Permissions**
- Check them in the service layer as well as in menus, pages and AJAX.
- `current_user_can_any()` gives `manage_options` a broad bypass. Identity checks (reviewer is not the cashier, approver is not the requester) must not go through it.
- Register capabilities through the existing Olama Users integration. `save_plugin_capabilities()` appears to replace the whole set, so always merge with the existing grants and verify the result.

**Database**
- Changes are additive and idempotent, each with its own version option.
- Raising `OLAMA_REG_VERSION`, or the `3.2.0` database check, currently triggers `upgrade()` and then `run_migrations()`, including old backfills. Prevent unrelated migrations from running on these releases, and prove it with a test. New installations must still work.

**Reconciliation check**
Build a read-only check that compares before and after, row by row and in total: agreements, invoices, payments, allocations, movements, invoiced, collected, outstanding, balance per family and balance per account. For reference, the live data on 24 December 2026 was: 88 agreements, 141 invoices, 292 payments, 504 allocations, 292 movements, invoiced 50,885.00, collected 24,839.69, outstanding 26,045.31. Live numbers have grown since.

---

## PHASE 1: Safety release

1. Remove `test-db.php` and `fix-db.php`. Remove the `force_db_create` and `olama_db_cleanup` GET handlers in `olama-registration.php`.
2. Disable the AJAX reset, `Olama_Reg_Activator::reset_demo_data()` and `Olama_Reg_Receipt_Repair::run()` in the service itself, and remove their controls.
3. Add `olama_manage_financial_settings`. Require it in the save handlers for cash sessions, payment review and billing settings. Audit old and new values. Do not change any current setting value.
4. Cash session review:
   - add nullable `closed_by`; the reviewer must differ from both `cashier_id` and `closed_by`
   - lock the session row and recheck its status inside the transaction
   - a missing or unknown decision is an error, never an approval
5. Rejected sessions: reuse the `rejected` status as "مطلوب إعادة الجرد". Require a reason, keep every earlier count, allow a recount, post no variance until approval, and block opening a new session on that account and closing the year until resolved.
6. Put an audited hold on session `CSH-2026-00001`. `close()` and `review()` must refuse it with a clear Arabic message. Collection continues normally. Section 2a removes the hold.
7. `add_fee_and_post()` and `cancel_fee_and_post()`: check every required capability before writing anything. Also protect `approve()`, `post()` and `cancel_fee_item()`.
8. Payment method correction: add `olama_correct_payment_method`. Block any correction that removes cash until Phase 5.
9. Custom payment: reject any agreement or fee link on the server before anything is created. Remove the links that lead there. Standalone services keep working.
10. Reject user references starting with `REVERSAL-` (any case, with spaces) at every entry point. Real reversals keep working.
11. Roles, shipped as a separate reversible step with a before/after matrix, which refuses to run until a finance manager is assigned:
    - Accountant keeps: record and print payments, confirm bank payments, cheques, create amendments, open and close own session.
    - Accountant loses: approve/post amendments, cancel financial agreements, review sessions, reverse payments, financial settings, account management and transfers, year closing.
    - Finance manager holds those.
    - Align menus, pages and AJAX so nobody loses a page they still need.

Keep `olama_require_cash_session` at its current value (0). Turning it on now would stop the accountant from taking cash.

---

## PHASE 2: Cash ownership and correct data

**2a. Cash ownership**

Known facts: session `CSH-2026-00001` belongs to the administrator and opened at 0.00. The accountant recorded 76 later movements (net 3,835.00 on 24 December 2026, more since) that are linked to no session. Receipts attach only to a session with the same `cashier_id`, while only one unsettled session is allowed per account, so the accountant can neither attach nor open one.

- Add a cash account assignment per cashier. A cashier's receipts use their own cash account and session.
- Build a read-only report of all unlinked cash movements by user and date.
- Build the correction tool for the accountant's movements, following section 3. It moves that cash to the accountant's own account through a visible, dated transfer. It must never attach those movements to the administrator's session or rewrite old receipts.
- Release the hold only through an audited action by a finance manager, after a physical count and the reconciliation report.
- Offer the mandatory-session setting only when every active cashier has an account and can open a session.
- Add a cash deposit workflow: cash account to bank, with date, slip reference, amount and session. The books currently show no cash-to-bank transfer at all.

**2b. Student statement.** Use only that student's invoice items and allocations. All student balances must add up to the family balance, with any unassigned amount shown separately.

**2c. Installments.** Editing an unpaid invoice must resync its installments so both totals match.

**2d. Summaries.** Fix the external customer summary, and the customer hub totals that count only the first 50 rows.

**2e. Integrity report.** Read-only replacement for the disabled repair. Treat an original receipt and its reversal as a valid pair.

**2f. References.** Required for new bank and online receipts, with duplicates blocked within the same account. Include the custom payment path, which does not pass a reference today.

**2g. Amounts.** Reject a third decimal at every money entry point.

---

## PHASE 3: Billing rules

- Contract debt is collected only against existing invoices. An extra service creates a service invoice with a required due date. A new contract fee is an amendment.
- Creating an invoice and paying it succeed or fail together. No orphan invoices.
- Validate that family, students, agreement, fees and invoice belong together.
- Allow cancelling a contract when all its payments have been reversed.
- Refunds and prior-year credit notes: write `docs/refunds-proposal.md` with options, accounting effect and approvals. Do not build them.

---

## PHASE 4: Cheques

- States: received, deposited, cleared, bounced, cancelled, returned after clearance. Enforce allowed transitions in the service, under a lock.
- Required: number, bank, due date, amount. No bank account can be chosen at receipt. The destination bank is chosen at deposit.
- Debt falls and the bank balance rises only on clearance. A return after clearance restores the debt and adjusts the bank.
- Store receipt, deposit and clearance dates separately. The money belongs to the year in which the cheque clears.
- Uncleared cheques must not block year closing, but must appear in the closing report. They must be clearable in the next year.
- Add a cheque screen with deposit, clear and bounce actions and a due-soon list. The current interface has none.
- Existing cheques keep their current treatment. Produce a report on them.
- Check how Olama Core year closing handles a payment whose posting year differs from its invoice year. Report only.

---

## PHASE 5: Blind cash closing

- The cashier counts by denomination: 50, 20, 10, 5, 1, 0.50 and 0.25 JOD, with an optional note. The server calculates the total. A submitted count cannot be edited.
- Neither expected cash nor the account balance may reach the cashier through any page, HTML attribute, AJAX response, report or export. The cashier can still see their own receipts, but not a cash subtotal.
- Remove the rule that makes the cashier explain a difference. Do not reveal that a difference exists.
- The reviewer sees opening, received, reversed, deposited, expected, counted and difference, and must give a reason for any difference. The actions are approve or request a recount.
- Replace the Phase 1 block on cash-removing corrections with request and approval by a different person. Recheck the receipt, movement and session under lock before applying it.

---

## PHASE 6: Shared design and navigation

Follow the attached mockups (section 4).

- Build shared components once: top bar, buttons, tables, filters, status labels, forms, pagination, empty states, messages, money and date formats.
- Top bar: الرئيسية، لوحة الخدمات، العقود والفواتير، السندات، الصندوق، التقارير, then search and "قبض دفعة".
- Also include, although not drawn in the mockups: active year with a closed-year sign, all sections menu, settings for authorized users, today's statement (كشف اليوم) and the current user menu with its account switching.
- One search for family, student, phone, file number, receipt, invoice and contract. Results are grouped and respect permissions. Keep the `/` shortcut.
- One settings page. New contracts open on "بيانات العقد", existing ones on their summary.
- Remove duplicate menu entries. Old addresses keep working or redirect.
- Keep the old layout available behind a setting for one release. Both layouts must use the same services and permission checks.

---

## PHASE 7: Home and لوحة الخدمات

**Before changing لوحة الخدمات**, list every feature it has today and where each one goes in the new screen, in `docs/hub-feature-map.md`. Any feature without a place must be added to the new design, not dropped.

**لوحة الخدمات** (keep `page=olama-registration`)
- Search: families and external customers together, by family or student name, file number and phone. F and E filter by type. Recent searches show the overdue or remaining amount. Keep "عميل خارجي جديد".
- Customer page: year selector; invoice, contract and settlement actions; a band with overdue, next due, remaining and paid.
- Side list: 0 dues and recent payments (opens first), 1 customer details, 2 contracts, 3 invoices, 4 receipts, 5 students, 6 financial summary, 7 statement, 8 operations log, 9 settlement receipts. Number keys open them, except while typing.
- The financial summary keeps fees, discounts, contract net, extra invoices, previous balance, net invoiced, paid and remaining.
- Show uncleared cheques separately. Never count them as paid.
- Keep "دفعة مخصصة" for standalone services until Phase 8.

**Home**
- Items needing action, each with a direct link: overdue families, cheques due within 7 days, receipts without a reference, incomplete contracts, sessions awaiting review, pending settlements.
- Today's receipts and session status. Show users only what they may see.
- Use limited aggregate queries. Do not load every family's history.

---

## PHASE 8: One payment screen

- One form: choose dues, method, amount and required details, then confirm. Overdue items are selected first. The amount cannot exceed the selected items.
- Allocate to exactly the selected dues, not automatically to the oldest installment.
- Several invoices of the same payer on one receipt: add a receipt group with one customer-facing number. Keep one payment and one movement per invoice inside it, because the year-closing check expects exactly one matching movement per payment. Post the whole group in one transaction.
- Printing, statements and lists show the group as one receipt. Reversing it reverses every part together. Existing single receipts stay as they are.
- Cover standalone services and external customers here, then retire "دفعة مخصصة" and the other old payment forms. Redirect their addresses.
- Test two cashiers paying the same invoice at once, double clicks, retries and a failure halfway through a group.

---

## PHASE 9: Receipts, reports and remaining screens

- Receipts: server-side pagination; search; filters for date, method, cashier, account, session, reversed and no reference; visible actions according to permission; separate gross, reversed and net totals for all results. Excel export uses the same filters and permissions.
- Reports: overdue by age, daily cash, bank and online reconciliation, cheques, reversals and corrections, family and student statements. Each must reconcile to the ledger and export correctly.
- Apply the shared design to contracts, invoices, fee templates, accounts, reports and settings. No mockups exist for these, so keep every current field and action, and change only layout and components.
- Test phone and tablet widths, printing, keyboard use, focus, contrast and Arabic RTL on every screen.
- Remove the old layout only if one release has already run with the switch. Otherwise leave it and note it.

---

## 4. Mockups

| Image | Screen | Phase |
|---|---|---|
| `01-hub-search` | لوحة الخدمات: search | 7 |
| `02-hub-family` | لوحة الخدمات: family | 7 |
| `03-hub-external` | لوحة الخدمات: external customer | 7 |
| `04-home` | الرئيسية | 7 |
| `05-payment` | قبض دفعة | 8 |
| `06-receipts` | السندات | 9 |
| `07-cash-closing` | إغلاق الصندوق (cashier side) | 5 and 6 |

If an image is missing, say so and build from the description. Names and amounts in the images are invented; do not copy them into the code. In `07`, the cashier/reviewer switch is only for the demo. In the plugin, the role decides.

Match layout, spacing and colours closely, but this file wins on behaviour.

- Font: IBM Plex Sans Arabic, bundled with the plugin
- Navy `#12304f`, text `#14263f`, muted text `#55657a`, page `#f3f6f9`, borders `#dfe5ec`
- Primary action only: amber `#f5a623` with dark text
- Success `#0d5a42` on `#dff1e9`; overdue or problem `#a33a16` on `#fdece4`
- Cards with 12px corners, controls with 8px corners and at least 44px high

---

## 5. Final report

When all phases are done, write `docs/finance-final-report.md` and summarise it in chat:

1. Status of every numbered item: done, partly done or not done, with the reason
2. Branch, tag and version for each phase
3. Test results, including anything not run
4. Decisions you made that this file did not cover
5. Known bypasses, risks and open questions
6. Data tools that I must run myself, in order, with dry-run instructions
7. Deployment order, one phase at a time, with checks and rollback for each

Then stop. I will review and test each phase before it goes live.

**Start now:** confirm which mockup images you received, check which Phase 1 items already exist in the code, then begin.
