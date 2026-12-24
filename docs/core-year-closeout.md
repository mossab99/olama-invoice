# Cross-year cheque review

Read-only code inspection of olama-core/includes/class-olama-core-year-closeout-service.php, datasets(), lines 364–368. The invoice_payments and invoice_allocations datasets select by the parent invoice academic_year_id. They do not select on payment posting_year_id. The default purge flag in the dataset helper is true.

An invoice in year A with a cheque cleared in year B has its receipt and movement posted to B in Invoice. Core can include that receipt in a refreshed archive for A. An older archive made before clearance may lack it. An archive or purge based only on A therefore cannot establish that the B ledger is complete. The independent cheque register and movements are not part of this invoice predicate. Do not purge a year with cross-year dependencies. Retain both periods and reconcile before any future archiving decision. No Core code, archive, financial records or closeout state was touched.
