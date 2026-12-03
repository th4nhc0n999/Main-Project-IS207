# Complete Sprint 4 booking, payment and Admin integration

Hospital bookings lacked a store-pay flow, pending doctors could not complete activation through the UI, and Admin demo/refund paths duplicated business logic. Add these workflows and the Admin operations screens, route decisions through shared services, preserve booking deadlines, and make refund/complaint retries idempotent. Tighten reserved-slot/catalog/profile guards, complete ticket claims and card simulation, and replace unsupported homepage/footer content with API-backed information.

Reconcile all 51 tasks against the supplied PDF and Sprint 3 sources in [SPRINT4_REVIEW](SPRINT4_REVIEW.md), with domain documentation, ERD/glossary/rules, dated benchmark images and eight wireframes. Four documentation tasks still need eight real interview logs; daily PR review/merge history cannot be reconstructed.

Validation: full MySQL suite 189 tests/1,265 assertions, no skips; 7 gap regressions/45 assertions; final unit 82/119 and report/catalog 5/40. Edge browser E01/E02/E18 and first-password activation passed with a separate disposable MySQL database. ESLint/build/Pint passed. Schema checker reports 14 tables/0 differences within its documented scope. Final hospital/ticket regression passed 17 tests/171 assertions; final slot/catalog passed 5/28. Additional results are linked from the review.

Operational limits: payment collection/refund completion remains simulated for Sprint; demo flag controls QR/card simulation, MoMo sandbox remains separate. Production audit DB grants have not been applied by this change. No production database migration or deployment was performed.
