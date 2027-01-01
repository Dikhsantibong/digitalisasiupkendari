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
- The signature block keeps `ReportSignatories::positionLabel` ("TL Operasi B", per the report rule). It is printed in the PDF only (user, 2027-01-01): the page shows no signatures and `daily_review` carries no `signers`.
- Real data, checked 2026-12-22: tl_operasi sits only on terpisah units (4) and tl_ophar only on ophar units (17).

## Data fix: TL logsheet marks by another unit's TL Operasi on Ophar units
User (2026-12-22): migration 2026_12_22_115843 clears tl_user_id / tl_name / tl_reviewed_at on operator_logsheet_reviews when all of these hold:
- the unit is `ophar`;
- the reviewer holds `tl_operasi`;
- the reviewer has no tl_operasi or tl_ophar assignment on that unit.
Nothing else is touched: Koordinator marks, readings, other units, and marks of a former TL Ophar who has since moved all stay.
The cleared rows are backed up to storage/app/private/migration-backups/operator_logsheet_reviews_tl_ophar_units_*.json. down() restores them only where tl_reviewed_at is still null.
Test: tests/Feature/Operator/ResetTlLogsheetReviewsOnOpharUnitsTest.php.
