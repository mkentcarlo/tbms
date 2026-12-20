# Bulk appropriations and allotment percentage buttons

Status: approved design pending · 2026-12-20

## Why

At the start of the fiscal year every expense class needs its appropriation entered, and today that is one
form per expense class. Allotments are usually released as a share of the appropriation (often 25% a
quarter), so users work out the amount by hand each time.

## Goals

1. **Bulk appropriations.** Download an Excel sheet for a year that lists every expense class with its
   current appropriation, edit the amounts, upload it, review the changes, then save.
2. **Percentage buttons.** On Create Allotment and Edit Allotment, buttons for 25%, 50%, 75% and 100% fill
   the amount with that share of the expense class's appropriation.

## Non-goals

- Bulk monthly allotments (only appropriations, i.e. month 0).
- Changing how running balances are calculated. Known issue, left as is:
  `Transaction::recalculateEndingBalances` counts appropriation rows in its allotment total.
- Creating expense classes from the sheet. Rows only refer to existing ones.

## Anti-goals

- An upload must never change records the user did not see in the review step.
- A blank or half-filled sheet must never wipe out existing appropriations.

## Decisions (made with the user)

- **Upload replaces** an expense class's appropriation for that year; it does not add to it.
- **Option A:** upload → review page → Save. Nothing is written until Save.
- Percentages are of the **full appropriation**, not of what is left. The existing
  "Insufficient appropriation balance" check still blocks going over.

## Approaches considered

| Option | Trade-off | Chosen |
|---|---|---|
| A. Upload, review, then save | One extra click; catches a wrong year or typo before data changes | Yes |
| B. Upload saves immediately | Simpler; mistakes go straight into records, undo means re-uploading | No |
| Amounts typed on a page (no Excel) | No file round-trip, but the user asked for an exported sheet | Dropped |
| CSV instead of Excel | Excel mangles CSV numbers and IDs | Dropped |

## Design

### Where it lives

On **Allotments / Appropriations**, next to *New Allotment*, a **Bulk Appropriations** button opens a page with:

- **Download sheet:** a year picker (2021 to current year + 1, default current year) and a Download button.
- **Upload sheet:** a file field (.xlsx) and an Upload button.

Same access as the other allotment pages (users, admins, super admins).

### The sheet (`appropriations-2026.xlsx`)

```
A1: Year   B1: 2026
Row 3 headers: ID | Office Group | Office | Expense Class | Appropriation
Row 4+:         57 | Health ...  | Office of the Treasurer | Travelling Expenses | 100000.00
```

- One row per expense class (`offices` table), sorted by office group, office, expense class.
- **Appropriation** is pre-filled with the current total (`Office::getAppropriation($year)`); blank if none.
- The ID column is shaded with a note "Do not change"; amount column formatted as number with 2 decimals.

### Reading the upload

- Year comes from B1. If missing or not a 4-digit year: reject the whole file with a message.
- For each row with an ID:
  - **Blank amount** → no change.
  - **Number ≥ 0** (commas allowed) → target appropriation.
  - **Not a number, negative, or unknown ID** → listed as a problem; that row is skipped.
  - **Same ID twice** → problem on the second one.
- Rows without an ID are ignored.

### Review page

```
Year 2026 · 340 rows read
  12 changed     Office Supplies (Treasurer): 45,000.00 → 50,000.00
   3 new         Training Expenses (Treasurer): none → 20,000.00
 325 no change   (collapsed)
   1 problem     Row 88: "abc" is not a number
[ Save changes ]  [ Cancel ]
```

Save is disabled when there are no changes. Problems do not block saving the good rows.
The parsed changes are kept in the session between upload and save.

### Saving (one database transaction)

For each changed or new expense class:

- **Has appropriation rows (month 0) for the year:** set the first one's amount to the target and update its
  transaction's amount; delete any extra month-0 rows and their transactions, so the total equals the target.
- **Has none:** create an allotment (month 0, remark "Bulk appropriation upload") and its transaction the
  same way `AllotmentController@store` does.
- A target of **0** sets the appropriation to 0 (it does not delete the record).
- Then `Transaction::recalculateEndingBalances(office, year)` once per changed expense class.

Afterwards: back to the allotments list with "Appropriations saved: 12 changed, 3 new."

### Percentage buttons

- `load_expense_classes` adds `data-appropriation` to each option (it already adds `data-balance` when a year
  is given). The Edit Allotment page renders the same attribute on its server-rendered options.
- Under Amount: `[25%] [50%] [75%] [100%]  of appropriation ₱100,000.00`.
- Shown only when an expense class with an appropriation above 0 is selected **and** a month is chosen
  (an entry with no month *is* an appropriation, so a share of itself makes no sense).
- Click → amount = appropriation × percent, rounded to 2 decimals; then the existing balance recalculation
  runs as if the user typed it. The user can still edit the amount.
- Changing the year or expense class updates the buttons.

## Left to the builder

- Library: maatwebsite/excel (already installed) for both export and import.
- Exact page styling, following the existing allotment pages.
- Upload size limit: whatever PHP allows (2 MB default is plenty for ~1,000 rows).

## Testing

- Feature tests: export contains every expense class with current amounts; upload blank/0/new/changed/bad
  rows produce the right review; Save replaces, handles multiple month-0 rows, and recalculates balances;
  wrong year cell rejected.
- Browser check of the review page and the percentage buttons on create and edit.
