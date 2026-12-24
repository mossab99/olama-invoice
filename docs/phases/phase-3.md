
# Phase 3 billing

The billing invoice, payment, agreement policy, fiscal checks, customer hub and AJAX handlers now validate service due dates, owner links and signed reversal pairs. Service collection shares a transaction and saves the audit before commit. The package also passed a third installation check for foreign student denial and rollback. See docs/refunds-proposal.md. No refund functionality shipped. Known risk is that quick creation of an external child remains separate from the financial transaction. Stage after 2.3.0, check partial and reversed contracts and retry a failed payment. Roll back code under a write pause, keeping all committed documents.

Gate passed with 185 regression checks plus two ZIP activation and role integration checks. PHP and JavaScript syntax passed. Ledger comparison showed no unintended changes. Upgrade simulation uses synthetic tables. No deployed site testing.
