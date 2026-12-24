
# Phase 4 cheques

See class-reg-cheque-book, billing payment, method details, payment review and partial-cheque-book. The separate register creates a posted payment only on clearance. Payments received under the prior policy are unchanged. The disabled legacy policy selector describes old processing only. The due list is on payment review. Package checks also verified next-year posting, duplicate/terminal transitions, return and legacy command denial, six package checks in total. See docs/core-year-closeout.md for the Core archive risk. Stage after 2.4.0. Verify the register table, compare cleared payments and account movements, retain legacy rows and avoid purging either year. Suspend receipt entry and preserve outstanding instruments if downgrading. No schema deletion.

Gate passed with 185 regression checks plus two ZIP activation and role integration checks. PHP and JavaScript syntax passed. Ledger comparison showed no unintended changes. Upgrade simulation uses synthetic tables. No deployed site testing.
