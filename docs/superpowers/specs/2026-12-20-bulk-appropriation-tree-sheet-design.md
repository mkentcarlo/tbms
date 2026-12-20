# Bulk appropriation sheet in tree form — design

**Why:** the sheet is a flat A–Z list; budget staff read appropriations the way the Reports page shows them.
Appropriation = allotment with blank month (month 0), the year budget of an expense class (already how the app works).

**Approved by the user (2026-12-20):**
- Sheet order and tree = Reports page: Office Group → Office → Personal Services / MOOE / Capital Outlay → Expense Class.
  Groups, offices and classes in creation (id) order.
- Columns: ID | Office / Expense Class (indented by level) | Appropriation. Only class rows have an ID and an editable
  (yellow) amount. Group / office / type rows are bold headings whose amount is an Excel SUBTOTAL of the rows below.
- Upload reads only rows with an ID; heading/total rows are ignored. Review and Save unchanged.
- Classes with both an Annual Budget and a supplemental appropriation (several month-0 rows): keep all rows and save only
  the difference as a new row remarked "Bulk appropriation upload". Single-row classes are updated in place; classes with
  none get a new row (as today).

**Builder's calls:**
- Type order: Personal Services, MOOE, Capital Outlay, then any other tag A–Z; blank tag shown as "Other".
- Offices/groups with no expense classes are left out. Classes whose office has no group go under "No Office Group" at the end.
- The upload finds the Appropriation column from the header row, so a sheet downloaded before this change still uploads.
- Lowering a multi-row class adds a negative difference row (the total is what was typed; AB and supple stay untouched).

**Approaches considered:** separate Group/Office/Type columns with A–Z sort (filterable, but not a tree — rejected);
indented single column with heading rows and live totals (chosen); merge AB+supple on change (today's behaviour — rejected
by the user, loses history).

**Non-goals:** no change to the Review/Save pages, permissions, or the 25/50/75/100% buttons.
