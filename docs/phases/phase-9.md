# Phase 9 · v2.10.0

The report desk class, partial-desk, payments, billing reports, admin routes and navigation add filtered grouped receipts, 25 results per page, role-aware totals and six report workbooks. The XLSX writer uses inline strings for text and numeric money cells. Financial accounts handle null notes. Settings respect drawer readiness. Shared CSS covers remaining screens. Legacy layout switch retained until a real release runs.

The complete gate passed with 188 regression checks, 11 package scenarios and 18 rendered views at three widths. tests/reports.php checks ledger, reversal, group, workbook and visibility behavior. tests/render.php and screen-check.py cover synthetic HTML, keyboard search, RTL, palette and print. upgrade-chain.php and upgrade-step.php exercised the nine archives sequentially.

No live bank statement, native Excel, Oracle, real directory, physical printer or interactive edit-dialog validation. Ledger comparisons and browser checks have the limits in the final report. Install after 8, compare every workbook with the corresponding account, check role boundaries and printer output. Revert to Phase 8 under a write pause if needed. Keep grouped payment data and journal history.
