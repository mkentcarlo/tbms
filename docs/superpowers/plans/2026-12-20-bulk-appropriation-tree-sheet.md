# Bulk Appropriation Tree Sheet Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans. Steps use checkbox (`- [ ]`) syntax.

**Goal:** Download the appropriation sheet as a tree (group → office → type → class) with live totals, and keep AB/supplemental records on save.
**Architecture:** `AppropriationSheetExport` builds tree rows + SUM formulas; `AppropriationUpload::parse` locates the amount column from the header; `apply` adds a difference row for multi-row classes.
**Tech Stack:** Laravel 11, maatwebsite/excel 3.1, PHPUnit 11 (sqlite memory).
**Spec:** docs/superpowers/specs/2026-12-20-bulk-appropriation-tree-sheet-design.md

## Global Constraints
- Header row 3 = `['ID', 'Office / Expense Class', 'Appropriation']`; `FIRST_DATA_ROW = 4`; Year in B1.
- Type order: 'Personal Services', 'MOOE', 'Capital Outlay', others A–Z, blank → 'Other'.
- Difference rows use `AppropriationUpload::REMARK` ('Bulk appropriation upload') and get a matching allotment transaction.

## Review Focus
1. Old 5-column sheet uploaded after the change → still parsed (amount in column E). Test in Task 1.
2. Totals rows evaluated by WithCalculatedFormulas must not be read as data (no ID). Test in Task 1.
3. Lowering a multi-row class → negative difference row; total equals target; AB row untouched. Test in Task 2.
4. Skip-if-changed-since-upload still works for multi-row classes (sum compare). Existing test.
5. Class with no group/office → appears under 'No Office Group', still editable. Test in Task 1.

### Task 1: Tree sheet + header-based parse
Files: `app/Exports/AppropriationSheetExport.php`, `app/Services/AppropriationUpload.php`, tests `tests/Feature/BulkAppropriationDownloadTest.php`, `tests/Feature/BulkAppropriationUploadTest.php`.
- [ ] Tests: `test_sheet_is_a_tree_in_report_order` (rows: group heading, office heading, type headings in PS/MOOE/CO order, class rows with ID + amount; headings have no ID and a `=SUBTOTAL(9,…)` amount), `test_heading_totals_add_up` (calculated values), `test_class_without_group_listed_last`, `test_old_flat_sheet_still_uploads`, `test_tree_sheet_round_trip_reads_only_class_rows`. Update existing tests to the new columns. Run → FAIL.
- [ ] Implement; run → PASS; commit.

### Task 2: Keep AB and supplemental rows
Files: `app/Services/AppropriationUpload.php`, test `tests/Feature/BulkAppropriationSaveTest.php`.
- [ ] Tests: `test_multi_row_class_gets_difference_row` (AB 1,000 + supple 500 → target 2,000: both kept, new row 500 with REMARK + transaction, sum 2,000), `test_lowering_multi_row_class_adds_negative_difference`. Update the old merge test. Run → FAIL.
- [ ] Implement; run full suite → PASS; commit.

### Task 3: Browser check, review, push
- [ ] Download 2026 sheet from the real-data copy, inspect tree + totals, edit, upload, review, save; check DB.
- [ ] Fresh reviewer (opus) on the branch; fix Critical/Important; fast-forward main; push.
