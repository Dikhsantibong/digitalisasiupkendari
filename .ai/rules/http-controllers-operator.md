---
paths:
  - 'app/Services/Operator/**, app/Http/Controllers/Operator/**'
---

# Http Controllers Operator

## Logsheet daily review: only the unit's own TL approves (PLTD Langara → its TL Ophar)
User (2026-12-22): the TL step of the Logsheet daily review on PLTD Langara (and any Ophar unit) belongs to its TL Ophar, never to the TL Operasi of PLTD Wua-Wua in the same UL.
- `LogsheetDailyReview::reviewsUnit(user, unit)` decides every review right: pending, review(), status().can_review and monthlyOverview approve_unit_ids. Never use canAccessUnit for this.
- Koordinator Operasi: assigned to the unit.
- TL: a tl_operasi or tl_ophar role assignment on the unit itself. A containerized unit is the exception: the TL Operasi leading it via AccessControl.
- On screen, `tlLabel(unit)` shows "TL Ophar" for Ophar units. It is exposed as `tl_label` on daily_review, review_table, logsheet_reviews items, the Super Admin status/history and the toast/activity log.
- The signature block keeps `ReportSignatories::positionLabel` ("TL Operasi B", per the report rule).
- Real data, checked 2026-12-22: tl_operasi sits only on terpisah units (4) and tl_ophar only on ophar units (17).
