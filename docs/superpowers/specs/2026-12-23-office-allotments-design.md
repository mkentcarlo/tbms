# Add allotments for a whole office at once

Approved by the user on 2026-12-23. Size: small change.

**Why:** the Add Allotment page saves one expense class at a time, so the same form is repeated for every class, every month.

**Approaches**
- Picked: rework the Add Allotment page. Choosing an office lists all its expense classes as rows.
- Not picked: a separate bulk page (two places for the same job); monthly allotments in the Excel upload (the user wants this outside Excel).

**Behaviour**
- Pick year, month, office group, office. Rows: expense class, appropriation, balance left, %, amount. Total below. One remarks field for all rows.
- 25/50/75/100% use each class's own appropriation for the year. Top buttons fill every row; each row has its own %. Amounts stay editable. Clear empties all.
- A class with no appropriation stays blank when a percentage is used.
- Blank (and zero) rows are not saved. At least one amount is required.
- For a month, an amount over the balance left (appropriation - allotments for the year) turns the row red and nothing is saved. Checked on the server too. Negative amounts (corrections) are allowed.
- Saving adds new allotments. A row that already has one for that month shows a note.
- Blank month = appropriation: same rows, no percentages, no balance limit.
- The save is all or nothing, and what was typed comes back after an error.

**Not changing:** Excel bulk appropriations, the Edit page.

**Plan (each step test-first)**
1. `GET allotments/office_rows?category_id=&year=&month=` returns JSON `[{id,name,appropriation,balance,this_month}]`. `App\Services\OfficeAllotments::rows(int $categoryId, int $year, int $month): array`.
2. `POST allotments/store` takes `year, month, office_category_id (the office), amounts[expense class id], remarks`; `OfficeAllotments::save(...)`.
3. Rebuild `allotments/create.blade.php`; browser check; review.
