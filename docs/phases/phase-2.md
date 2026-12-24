# Phase 2a investigation

Branch finance/phase-2 at 7390a67. Partial work only. Do not install.

The manager-only read-only report is available under Financial accounts. It filters by posting year, recorder and date. It includes all unlinked movement types. Only posted rows contribute to signed totals. The recorder need not be the person who physically holds cash.

The synthetic regression in tests/phase-two-cash.php creates two test cash accounts, a zero opening count and 76 unlinked payments from a different operator. It uses 75 × 50 and one × 85. These are invented values. The ledger calculation in Olama_Reg_Fiscal_Year::accounts gives 3,835.00 JOD. Olama_Reg_Cash_Bank_Movement::get_account_balance replaces ledger cash with open-session inventory, which gives 0.00 JOD. Its record_transfer returns insufficient_funds. The failed transfer changes no financial rows. The service can also attach an outgoing transfer to the operator's open session if the operator is the administrator.

A manager must distinguish physical custody from authorship. Proposed exception for a dedicated correction only, pending decision. Use a locked, signed list of verified unlinked receipt and reversal rows, exclude other movements, require documented custody and physical counts, cap the transfer at the lower of verified net and available book cash, and reject any unresolved mismatch. Use a visible dated pair of transfer movements outside the administrator session. Preserve original receipts and links. Keep the ordinary transfer guard. Make undo a separate compensating pair. Do not release the hold until an independent follow-up reconciliation.

Changed files are listed by git show --stat 7390a67. The PHP and JS syntax and 159 regression checks pass. The full Phase 2 gate remains closed. No Phase 2 release or rollback is needed. Resume from this branch after the balance policy is decided.
