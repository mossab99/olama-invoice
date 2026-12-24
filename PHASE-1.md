# Olama Invoice 2.2.2 safety release

## Proposed roles

Keep existing assignments until access has been checked with individual test accounts. The plugin registers capabilities with Olama Users. It does not rewrite the accountant role or remove existing grants.

| Role | Proposed duties |
| --- | --- |
| Cashier | Record receipts and open, count and close own cash sessions. No review or method correction. |
| Accountant | Reconcile receipts and reports, prepare amendments and correct eligible noncash receipts with dedicated permission. |
| Supervisor | Review another person's cash counts and bank payments, approve amendments and authorize reversals. |
| Finance manager | Manage financial settings, post approved amendments and close fiscal years. Provide independent review coverage. |

Grant module and relevant page access alongside actions. Cash sessions, payment review and receipt corrections use olama_manage_registration_payments. Grant olama_manage_financial_settings only to designated settings owners and olama_correct_payment_method only to authorized correction operators. Leave olama_approve_payment_correction unused. Changing a cash receipt is blocked until independent approval is implemented.

Automatic fee posting requires create, approve and post together. Cancellation also requires olama_cancel_financial_agreement. Reserve these combined permissions for explicitly designated users. Use draft, approval and posting steps where duties are split.

## Release checklist

1. Back up plugin files, role assignments and the database. Stage the update on a disposable copy first. Verify the starting plugin version is 2.2.1, database migration level is 3.2.0 and fiscal migrations are current. Stop for separate review if legacy migrations are outstanding.
2. Check for pending or rejected sessions with unknown closers. These cannot be reviewed or resubmitted automatically. Do not infer a closer. Ensure a separate reviewer is available for each cashier and closer.
3. Replace the plugin directory during a write pause. An overlay can leave test-db.php and fix-db.php behind. Exclude test scripts from deployment. Avoid deactivation and reactivation, which run broader legacy setup.
4. Verify the nullable closed_by column and the olama_invoice_closer_schema option. Compare pre-update financial totals and movement links. No financial backfill is part of this update.
5. Verify the Olama Users catalogue, administrator recovery access, manager settings access, designated correction operators and independent reviewer access before narrowing any grants. Preserve unrelated grants when saving roles.
6. On staging, exercise close, reject, recount and independent approval with distinct users. Verify cash corrections are unavailable, cheque policy is unchanged, and reset, repair and contract-linked custom payments are blocked. Confirm CSH-2026-00001 stays on hold. No reconciliation or linking is authorized by this release.

## Rollback

Pause writes and preserve all new audit and movement rows. Prefer a forward fix. If code rollback is required, restore the previous reviewed build with diagnostic files, reset, repair and legacy maintenance routes disabled. Keep cash review and method corrections offline until their protections are restored. Retain closed_by and the migration marker. Restore role grants from the snapshot only if changed during deployment. Verify totals, pending counts and session holds before resuming. Never restore an old database over newer transactions.

## Local tests

Run php tests/agreement-integrity.php and php tests/navigation.php. For php tests/customer-audit.php and php tests/fiscal-year-mysql.php set OLAMA_TEST_PORT to a separate local MySQL 8 server with an empty olama_audit_test database. The suites create disposable tables and use stubbed WordPress users and options. They do not test browser rendering or actual Olama Users assignments.
