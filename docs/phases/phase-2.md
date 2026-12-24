# Cash ownership and data quality 2.3.0

Branch finance/phase-2 at 7390a67. Initial investigation and subsequent approved exception.

The manager-only read-only report is available under Financial accounts. It filters by posting year, recorder and date. It includes all unlinked movement types. Only posted rows contribute to signed totals. The recorder need not be the person who physically holds cash.

The synthetic regression in tests/phase-two-cash.php creates two test cash accounts, a zero opening count and 76 unlinked payments from a different operator. It uses 75 × 50 and one × 85. These are invented values. The ledger calculation in Olama_Reg_Fiscal_Year::accounts gives 3,835.00 JOD. Olama_Reg_Cash_Bank_Movement::get_account_balance replaces ledger cash with open-session inventory, which gives 0.00 JOD. Its record_transfer returns insufficient_funds. The failed transfer changes no financial rows. The service can also attach an outgoing transfer to the operator's open session if the operator is the administrator.

A manager must distinguish physical custody from authorship. Proposed exception for a dedicated correction only, pending decision. Use a locked, signed list of verified unlinked receipt and reversal rows, exclude other movements, require documented custody and physical counts, cap the transfer at the lower of verified net and available book cash, and reject any unresolved mismatch. Use a visible dated pair of transfer movements outside the administrator session. Preserve original receipts and links. Keep the ordinary transfer guard. Make undo a separate compensating pair. Do not release the hold until an independent follow-up reconciliation.


## Implemented

The user approved a correction-only exception. Olama_Reg_Custody uses an assigned destination with no unsettled session. It verifies counts, locks source records and requires an exact preview token. Ordinary transfers still reject the original fixture. The source session stays unchanged. Reversal creates a compensating pair, preserving both transfer records. Undo is permitted before release while the destination has funds and no unsettled session. Manager actions for assignment, release and deposits are on Financial accounts. Access requires account management and review. Do not enable mandatory sessions until the readiness check succeeds.

Statements use line items and allocations. Enter __unassigned__ for the residual including invoice-level discounts and notes. Invoice reads no longer repair data. The existing schedule resync applies to unpaid standalone edits. Hub lists no longer truncate at 50. Integrity and reference checks are in class-reg-finance.php. The read-only report flags legacy references. HTTP validation covers named money fields and nested lines. Direct third-party PHP calls outside the normal handlers still require integration testing. See git diff --name-only v2.2.3 finance/phase-2.

## Operations

Stage after Phase 1 with backups. Assign each cashier an active JOD cash account before accepting new cash. Check both physical counts, unlinked report and current book balance. Never use the test amount for a real run. On a reviewed environment use wp --user=MANAGER eval-file wp-content/plugins/olama-invoice/includes/cash-correction-cli.php correct CASHIER_ID YYYY-MM-DD SOURCE_COUNT VERIFIED_CASH. Default is preview. Review every row, then append CONFIRM and the exact token to apply. Replace correct with undo and repeat preview for a compensating transfer. Do this before opening the destination or releasing the hold. Recheck reconciliation and document custody before release. No real commands executed. For rollback, pause writes, preserve rows, resolve correction and review any later receipts before considering a code downgrade. Do not drop assignment or audit tables.



Gate passed with 182 regression checks plus two ZIP activation and role integration checks. PHP and JavaScript syntax passed. Ledger comparison showed no unintended changes. Upgrade simulation uses synthetic tables. No deployed site testing.
