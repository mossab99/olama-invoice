# Safety release 2.2.3

Branch `finance/phase-1` builds on 0d274a4. The original 2.2.2 review notes are superseded by this two-role plan.

## Controls

1. Diagnostic files and maintenance query actions absent. Tested by agreement-integrity.
2. Reset and movement repair blocked in services and views. Tested through service and reset AJAX.
3. Dedicated settings capability, audited values and frozen cheque policy. No settings enabled by installation.
4. Cash review uses a locked status transition, distinct cashier, closer and reviewer, and explicit decision. Unknown legacy closers are blocked.
5. Rejection records the reason and preserves counts. Rejected accounts and fiscal years remain unsettled until recount and independent approval.
6. System audit records the hold once on the affected session. Collection remains available. No release in this version.
7. Fee posting requires create, approval and posting. Cancellation also requires cancellation permission, including direct calls.
8. Dedicated correction permission and cash-source block remain. Form submissions now reserve a unique request in the posting transaction.
9. Contract and fee links are rejected before custom creation. Standalone services remain.
10. Reserved references are checked after whitespace normalization. Internal reversal numbering is unchanged.
11. Olama Users registers year closing. Account management and cancellation are checked in services. Role changes are a separate opt-in CLI operation.

## Files and tests

See `git diff --name-only 0d274a4 finance/phase-1`. Principal changes are in the activator, payment policy, agreement fees and invoice, account, cash session, request, reconciliation, finance roles and access classes, registration bootstrap, AJAX and cash/payment views. Tests live in tests/. Run `python tests/finance-gate.py PATH_TO_ZIP` with OLAMA_TEST_PORT pointing to a separate MySQL 8 olama_audit_test database. The installer uses WordPress core with isolated content and a random table prefix. Dependency registration and role persistence use Olama Users classes. Other school dependencies and Core context are fixtures. The simulated upgrade drops the new closer column on synthetic tables. No production installation or browser signoff.

## Deployment and rollback

Back up code, database and grants. Check for missing fiscal schema or outstanding legacy migrations before staging. Replace files as a directory, verify diagnostics absent and requests, closer and hold installed. Check totals and independent reviewer coverage. Keep the current mandatory-session value unchanged.

Use two approved non-administrator roles, with a named user already assigned to finance manager. As an administrator use `wp --user=ADMIN eval-file wp-content/plugins/olama-invoice/finance-roles-cli.php ACCOUNTANT_ROLE MANAGER_ROLE preview`. Inspect the matrix, including inherited user grants. Replace preview with `apply CONFIRM` only after review. Use `rollback CONFIRM` before reverting code. Drift blocks rollback. Keep the new columns and audit history. Pause writes for any downgrade and keep reset and repair disabled.

Cashiers retain payments, printing, bank confirmation, cheques, drafts and their own counts. Manager additionally receives review, account and transfer management, reversals, corrections, approval and posting, cancellation, settings and year closing. Old unrelated grants are retained. Existing individual grants and multiple roles still require operator review. Blind closing, receipt grouping and legacy payment path replacement are later work.

Gate passed with 152 checks plus two installation and registry checks. PHP and JavaScript syntax passed. No unintended synthetic ledger differences.
