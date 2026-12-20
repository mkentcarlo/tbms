# Bulk Appropriations and Allotment Percentage Buttons Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let users download an Excel sheet of every expense class's appropriation for a year, upload it edited, review the changes and save them; and add 25/50/75/100% buttons that fill the allotment amount.

**Architecture:** An export class builds the sheet; a small service parses uploaded rows into a review summary and applies the approved targets in one DB transaction; a thin controller wires download → upload → review (session) → save. The percentage buttons are front-end only, fed by a `data-appropriation` attribute on expense-class options.

**Tech Stack:** Laravel 11, PHP 8.2, maatwebsite/excel 3.1 (PhpSpreadsheet 1.30), Blade + Tailwind (Vite, `layouts.modern`), jQuery + Select2, PHPUnit 11.

**Spec:** `docs/superpowers/specs/2026-12-20-bulk-appropriation-and-allotment-percentages-design.md`

## Global Constraints

- No new composer or npm packages.
- An appropriation is an `allotments` row with `month = 0`; each allotment row has a `transactions` row (`type = 'allotment'`, `reference_id = allotment id`, `recepient = office_id`).
- Upload **replaces** an expense class's appropriation for the year. Blank amount = no change; `0` = set to zero (row kept).
- Nothing is written until **Save changes** on the review page.
- Percentages are of the **full appropriation**; the existing "Insufficient appropriation balance" check still applies.
- New remark text for created rows: `Bulk appropriation upload`.
- Success flash: `Appropriations saved: {changed} changed, {new} new.`
- Built assets in `public/build` are committed: run `npm run build` before committing view/CSS changes.
- Commit with explicit paths only (`git add -- <paths>`); the clone shows spurious `desktop/` deletions. Every commit message ends with `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- Tests must never touch the user's real database: they run on in-memory SQLite (Task 1 sets this up).

## Review Focus

1. **Re-uploading the sheet unchanged** → review shows only "no change", Save disabled, nothing written. Pinned by `test_round_trip_unchanged_sheet_has_no_changes` (Task 2).
2. **Excel float noise** (e.g. `45000.000000001`, or a formula cell) → compared after rounding to 2 decimals, so it is "no change", not a change. Pinned by `test_float_noise_is_no_change` (Task 2).
3. **Save with no pending upload** (session expired, double-click, back button) → redirect to the bulk page with an error, nothing written. Pinned by `test_save_without_pending_upload_writes_nothing` (Task 3).
4. **Wrong file type** (PDF, CSV, old `.xls`) → validation error on the bulk page, not a server error. Pinned by `test_upload_rejects_non_xlsx` (Task 2).
5. **Old appropriation rows with no transaction row** → save updates the allotment without crashing. Pinned by `test_apply_handles_appropriation_without_transaction` (Task 3).

---

### Task 1: Download sheet

**Files:**
- Modify: `phpunit.xml` (add `<server name="DB_CONNECTION" value="sqlite"/>` and `<server name="DB_DATABASE" value=":memory:"/>` in `<php>`)
- Create: `tests/Feature/BulkAppropriationTestCase.php` (abstract base, `DatabaseMigrations`)
- Create: `app/Exports/AppropriationSheetExport.php`
- Create: `app/Http/Controllers/admin/BulkAppropriationController.php`
- Create: `resources/views/dashboard/allotments/bulk.blade.php`
- Modify: `routes/web.php` (inside the `role:user|admin|super_admin` group, next to the allotment routes)
- Modify: `resources/views/dashboard/allotments/index.blade.php` (Bulk Appropriations button next to New Allotment)
- Test: `tests/Feature/BulkAppropriationDownloadTest.php`

**Interfaces:**
- Produces:
  - `BulkAppropriationTestCase::actingAsAdmin(): static` (user from `User::factory()`, role `admin` via `Role::firstOrCreate`).
  - `BulkAppropriationTestCase::makeExpenseClass(string $group, string $office, string $class): Office` (creates parent `OfficeCategory` with `parent_id = 0`, child category with `parent_id = group id`, and `Office` with `description = ''`; reuses categories with the same name).
  - `BulkAppropriationTestCase::makeAppropriation(Office $office, int $year, float $amount, bool $withTransaction = true): Allotment`.
  - `new AppropriationSheetExport(int $year)`; `->array(): array` returns the sheet rows: row 1 `['Year', $year]`, row 2 empty, row 3 `['ID','Office Group','Office','Expense Class','Appropriation']`, rows 4+ `[id, group name, office name, expense class name, float|null]`.
  - Routes: `bulk_appropriation.index` GET `allotments/bulk`, `bulk_appropriation.download` GET `allotments/bulk/download?year=`.

- [ ] **Step 1: Write the failing test**

```php
public function test_sheet_lists_every_expense_class_with_current_appropriation()
{
    $a = $this->makeExpenseClass('Health Services', 'Office of the Treasurer', 'Travelling Expenses');
    $b = $this->makeExpenseClass('Health Services', 'Office of the Treasurer', 'Training Expenses');
    $this->makeAppropriation($a, 2026, 60000);
    $this->makeAppropriation($a, 2026, 40000);   // two rows sum
    $this->makeAppropriation($a, 2025, 999);     // other year ignored

    $rows = (new AppropriationSheetExport(2026))->array();

    $this->assertSame(['Year', 2026], $rows[0]);
    $this->assertSame(['ID','Office Group','Office','Expense Class','Appropriation'], $rows[2]);
    $this->assertEquals([$b->id, 'Health Services', 'Office of the Treasurer', 'Training Expenses', null], $rows[3]);   // sorted by class name
    $this->assertEquals([$a->id, 'Health Services', 'Office of the Treasurer', 'Travelling Expenses', 100000.0], $rows[4]);
}

public function test_download_returns_xlsx_named_by_year()
{
    $this->actingAsAdmin()->get(route('bulk_appropriation.download', ['year' => 2026]))
        ->assertOk()
        ->assertDownload('appropriations-2026.xlsx');
}

public function test_download_rejects_bad_year()
{
    $this->actingAsAdmin()->get(route('bulk_appropriation.download', ['year' => 'abc']))
        ->assertSessionHasErrors('year');
}

public function test_allotments_page_links_to_bulk_page()
{
    $this->actingAsAdmin()->get(route('allotment.index'))->assertSee(route('bulk_appropriation.index'));
}
```

- [ ] **Step 2: Run to verify it fails**

Run: `php vendor/bin/phpunit tests/Feature/BulkAppropriationDownloadTest.php`
Expected: FAIL (class `AppropriationSheetExport` not found / route not defined).

- [ ] **Step 3: Implement**

- `AppropriationSheetExport` implements `FromArray`, `WithColumnFormatting` (E: `#,##0.00`), `WithStyles` or `WithEvents` (bold row 3, grey fill on column A rows 4+, comment or A2 text `Do not change the ID column`). Sort by group name, office name, class name. Amount is `null` when `getAppropriation($year)` is 0 **and** no month-0 row exists; a stored 0 exports as `0.0`.
- Controller `index()` returns the bulk view; `download(Request)` validates `year` as `required|integer|between:2021,` + (current year + 1) and returns `Excel::download(new AppropriationSheetExport($year), "appropriations-$year.xlsx")`.
- `bulk.blade.php` extends `layouts.modern`: card "Download sheet" (year select 2021..current+1, default current year) and card "Upload sheet" (form posts to the Task 2 route; leave the action `route('bulk_appropriation.upload')` and add the route in Task 2 — until then render the upload card only `@if(Route::has('bulk_appropriation.upload'))`).

- [ ] **Step 4: Run to verify it passes**

Run: `php vendor/bin/phpunit tests/Feature/BulkAppropriationDownloadTest.php`
Expected: 4 tests PASS.

- [ ] **Step 5: Commit**

```bash
git add -- phpunit.xml tests/Feature app/Exports/AppropriationSheetExport.php app/Http/Controllers/admin/BulkAppropriationController.php resources/views/dashboard/allotments/bulk.blade.php resources/views/dashboard/allotments/index.blade.php routes/web.php
git commit -m "Add appropriation sheet download"
```

---

### Task 2: Upload and review

**Files:**
- Create: `app/Imports/RawSheetImport.php` (implements `ToArray`, empty `array()`; used only with `Excel::toArray`)
- Create: `app/Services/AppropriationUpload.php`
- Modify: `app/Http/Controllers/admin/BulkAppropriationController.php` (`upload`, `review`)
- Create: `resources/views/dashboard/allotments/bulk_review.blade.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/BulkAppropriationUploadTest.php`

**Interfaces:**
- Consumes: Task 1 helpers and `AppropriationSheetExport`.
- Produces:
  - `AppropriationUpload::parse(array $rows): array` with keys
    `year` (`int|null`), `error` (`string|null`, set only when the whole file is rejected), `rows_read` (`int`, rows with an ID),
    `changed` / `new` (lists of `['office_id' => int, 'label' => string, 'from' => float|null, 'to' => float]`),
    `unchanged` (`int`), `problems` (list of `['row' => int, 'message' => string]`, `row` is the Excel row number),
    `targets` (`array<int office_id, float amount>`, changed + new only).
  - `label` format: `"{Expense Class} ({Office})"`.
  - Session key `bulk_appropriation` = the parse result.
  - Routes: `bulk_appropriation.upload` POST `allotments/bulk/upload`, `bulk_appropriation.review` GET `allotments/bulk/review`.

- [ ] **Step 1: Write the failing tests**

```php
// $sheet() builds rows: [['Year', 2026], [], header, ...$dataRows]

public function test_classifies_rows()
{
    $chg = $this->makeExpenseClass('G', 'O', 'Supplies');   $this->makeAppropriation($chg, 2026, 45000);
    $new = $this->makeExpenseClass('G', 'O', 'Training');
    $same = $this->makeExpenseClass('G', 'O', 'Travel');    $this->makeAppropriation($same, 2026, 100000);
    $blank = $this->makeExpenseClass('G', 'O', 'Fuel');     $this->makeAppropriation($blank, 2026, 5000);
    $zero = $this->makeExpenseClass('G', 'O', 'Repairs');   $this->makeAppropriation($zero, 2026, 7000);

    $r = AppropriationUpload::parse($this->sheet([
        [$chg->id, 'G', 'O', 'Supplies', '50,000.00'],
        [$new->id, 'G', 'O', 'Training', 20000],
        [$same->id, 'G', 'O', 'Travel', 100000],
        [$blank->id, 'G', 'O', 'Fuel', null],
        [$zero->id, 'G', 'O', 'Repairs', 0],
        [999999, 'G', 'O', 'Ghost', 10],
        [$same->id, 'G', 'O', 'Travel', 1],
        [$chg->id, 'G', 'O', 'Supplies', 'abc'],   // duplicate of row 4 → duplicate wins over "not a number"
        [null, 'notes', null, null, null],
        [$new->id + 1000, 'G', 'O', 'X', -5],
    ]));

    $this->assertSame(2026, $r['year']);
    $this->assertNull($r['error']);
    $this->assertEquals([['office_id' => $chg->id, 'label' => 'Supplies (O)', 'from' => 45000.0, 'to' => 50000.0],
                         ['office_id' => $zero->id, 'label' => 'Repairs (O)', 'from' => 7000.0, 'to' => 0.0]], $r['changed']);
    $this->assertEquals([['office_id' => $new->id, 'label' => 'Training (O)', 'from' => null, 'to' => 20000.0]], $r['new']);
    $this->assertSame(2, $r['unchanged']);                      // same + blank
    $this->assertSame([9, 10, 11, 13], array_column($r['problems'], 'row'));
    $this->assertSame([$chg->id => 50000.0, $new->id => 20000.0, $zero->id => 0.0], $r['targets']);
}

public function test_rejects_missing_or_bad_year()
{
    $this->assertNotNull(AppropriationUpload::parse([['Year', 'next'], [], []])['error']);
    $this->assertNotNull(AppropriationUpload::parse([['Year', null]])['error']);
}

public function test_float_noise_is_no_change()
{
    $o = $this->makeExpenseClass('G', 'O', 'Supplies'); $this->makeAppropriation($o, 2026, 45000);
    $r = AppropriationUpload::parse($this->sheet([[$o->id, 'G', 'O', 'Supplies', 45000.000000001]]));
    $this->assertSame(1, $r['unchanged']);
    $this->assertSame([], $r['targets']);
}

public function test_round_trip_unchanged_sheet_has_no_changes()
{
    $o = $this->makeExpenseClass('G', 'O', 'Supplies'); $this->makeAppropriation($o, 2026, 45000);
    $this->makeExpenseClass('G', 'O', 'Training');
    $file = $this->exportAsUpload(2026);   // stores AppropriationSheetExport via Excel::raw(..., XLSX) into an UploadedFile

    $this->actingAsAdmin()->post(route('bulk_appropriation.upload'), ['sheet' => $file])
        ->assertRedirect(route('bulk_appropriation.review'));
    $this->get(route('bulk_appropriation.review'))
        ->assertSee('2 no change')
        ->assertSee('disabled');            // Save button disabled
    $this->assertSame([], session('bulk_appropriation')['targets']);
}

public function test_upload_rejects_non_xlsx()
{
    $this->actingAsAdmin()->post(route('bulk_appropriation.upload'),
        ['sheet' => UploadedFile::fake()->create('budget.pdf', 10, 'application/pdf')])
        ->assertSessionHasErrors('sheet');
}

public function test_file_level_error_returns_to_bulk_page()
{
    // sheet whose B1 is blank → redirect to bulk_appropriation.index with an 'error' flash, no session key
}
```

- [ ] **Step 2: Run to verify they fail**

Run: `php vendor/bin/phpunit tests/Feature/BulkAppropriationUploadTest.php`
Expected: FAIL (class `AppropriationUpload` not found).

- [ ] **Step 3: Implement**

- `parse`: year from `$rows[0][1]`, valid only if it is a whole number 2000–2100 (accept `2026` and `"2026"`). Data rows start at index 3 (Excel row 4). A row is skipped silently when column A is empty. ID read as int from int, float or numeric string. Amount: strip commas and spaces; blank → no change; non-numeric → `"\"abc\" is not a number"`; negative → `"Amount cannot be negative"`; unknown ID → `"No expense class with ID 999999"`; repeat ID → `"ID 57 appears more than once"` (checked before the amount). Compare `round(target, 2)` with `round(current, 2)` where current is `Office::getAppropriation($year)`; `from` is `null` when no month-0 row exists for that office and year. Load all needed offices in one query.
- `upload(Request)`: validate `sheet` `required|file|mimes:xlsx|max:5120`; `Excel::toArray(new RawSheetImport, $file)[0]`; on `error` redirect to index with the message; else `session(['bulk_appropriation' => $result])` and redirect to review.
- `review()`: redirect to index if no session key; render the summary as in the spec (counts, changed and new lists with `number_format(…, 2)` and `none` for `from = null`, problems list, unchanged count collapsed in a `<details>`). Save button posts to `bulk_appropriation.save` (Task 3; guard with `Route::has` like Task 1) and has `disabled` when `targets` is empty. Cancel links to `bulk_appropriation.index`.
- `index()` now calls `session()->forget('bulk_appropriation')`.

- [ ] **Step 4: Run to verify they pass**

Run: `php vendor/bin/phpunit tests/Feature`
Expected: all PASS.

- [ ] **Step 5: Commit**

```bash
git add -- app/Imports/RawSheetImport.php app/Services/AppropriationUpload.php app/Http/Controllers/admin/BulkAppropriationController.php resources/views/dashboard/allotments routes/web.php tests/Feature
git commit -m "Add appropriation sheet upload and review"
```

---

### Task 3: Save

**Files:**
- Modify: `app/Services/AppropriationUpload.php` (`apply`)
- Modify: `app/Http/Controllers/admin/BulkAppropriationController.php` (`save`)
- Modify: `routes/web.php`
- Test: `tests/Feature/BulkAppropriationSaveTest.php`

**Interfaces:**
- Consumes: session key `bulk_appropriation` and `targets` from Task 2.
- Produces: `AppropriationUpload::apply(int $year, array $targets): array` returning `['changed' => int, 'new' => int]`; route `bulk_appropriation.save` POST `allotments/bulk/save`.

- [ ] **Step 1: Write the failing tests**

```php
public function test_apply_replaces_creates_and_merges()
{
    $one = $this->makeExpenseClass('G', 'O', 'Supplies');  $this->makeAppropriation($one, 2026, 45000);
    $two = $this->makeExpenseClass('G', 'O', 'Travel');    $this->makeAppropriation($two, 2026, 30000); $this->makeAppropriation($two, 2026, 20000);
    $new = $this->makeExpenseClass('G', 'O', 'Training');
    $monthly = Allotment::forceCreate(['office_id' => $one->id, 'year' => 2026, 'month' => 3, 'amount' => 1000]);

    $res = AppropriationUpload::apply(2026, [$one->id => 50000.0, $two->id => 0.0, $new->id => 20000.0]);

    $this->assertSame(['changed' => 2, 'new' => 1], $res);
    $this->assertEquals(50000, $one->getAppropriation(2026));
    $this->assertSame(1, Allotment::where(['office_id' => $two->id, 'year' => 2026, 'month' => 0])->count());
    $this->assertEquals(0, $two->getAppropriation(2026));
    $this->assertSame(1, Transaction::where('type', 'allotment')->whereIn('reference_id',
        Allotment::where('office_id', $two->id)->pluck('id'))->count());          // extra row's transaction deleted
    $created = Allotment::where(['office_id' => $new->id, 'month' => 0])->sole();
    $this->assertSame('Bulk appropriation upload', $created->remarks);
    $this->assertEquals(20000, $created->transaction->amount);
    $this->assertEquals(1000, $monthly->fresh()->amount);                         // monthly untouched
}

public function test_apply_handles_appropriation_without_transaction()
{
    $o = $this->makeExpenseClass('G', 'O', 'Supplies'); $this->makeAppropriation($o, 2026, 45000, withTransaction: false);
    AppropriationUpload::apply(2026, [$o->id => 50000.0]);
    $this->assertEquals(50000, $o->getAppropriation(2026));
}

public function test_save_applies_pending_upload_and_clears_session()
{
    // put a parse result with targets in session, POST save
    // → redirect to allotment.index, flash 'message' === 'Appropriations saved: 1 changed, 0 new.', session key gone
}

public function test_save_without_pending_upload_writes_nothing()
{
    $this->actingAsAdmin()->post(route('bulk_appropriation.save'))
        ->assertRedirect(route('bulk_appropriation.index'))->assertSessionHas('error');
    $this->assertSame(0, Allotment::count());
}
```

- [ ] **Step 2: Run to verify they fail**

Run: `php vendor/bin/phpunit tests/Feature/BulkAppropriationSaveTest.php`
Expected: FAIL (method `apply` / route not defined).

- [ ] **Step 3: Implement**

- `apply` runs inside `DB::transaction`. Per office: month-0 rows for the year ordered by id; if any, set the first one's amount (and its transaction's amount, if it has one), delete the rest and their transactions → counts as `changed`; if none, create the allotment (`month = 0`, remark as in Global Constraints) and a transaction with the same fields `AllotmentController@store` sets (`ending_balance = 0`, `transaction_date = created_at`, zero totals) → counts as `new`. After the transaction commits, call `Transaction::recalculateEndingBalances($officeId, $year)` once per office.
- `save()`: if no session key or empty `targets`, redirect to index with `error` `Nothing to save. Please upload the sheet again.`; else apply, forget the key, redirect to `allotment.index` with the success flash.

- [ ] **Step 4: Run to verify they pass**

Run: `php vendor/bin/phpunit tests/Feature`
Expected: all PASS.

- [ ] **Step 5: Commit**

```bash
git add -- app/Services/AppropriationUpload.php app/Http/Controllers/admin/BulkAppropriationController.php routes/web.php tests/Feature
git commit -m "Save bulk appropriation uploads"
```

---

### Task 4: Percentage buttons

**Files:**
- Modify: `app/Http/Controllers/admin/OfficesController.php` (`load_expense_classes`: add `data-appropriation='{$appropriation}'` to the year branch)
- Modify: `app/Http/Controllers/admin/AllotmentController.php` (`edit`: pass `appropriations` = `[office_id => getAppropriation($allotment->year)]` for `$expense_classes`)
- Modify: `resources/views/dashboard/allotments/create.blade.php`, `resources/views/dashboard/allotments/edit.blade.php`
- Test: `tests/Feature/AllotmentPercentTest.php`

**Interfaces:**
- Consumes: nothing from Tasks 1–3 (independent).
- Produces: `<option data-appropriation="…">` on expense-class options (create via AJAX with `?year=`, edit server-rendered); a `#percent-buttons` block with `button[data-percent="25|50|75|100"]` and `#percent-base` text.

- [ ] **Step 1: Write the failing tests**

```php
public function test_expense_class_options_carry_appropriation()
{
    $o = $this->makeExpenseClass('G', 'O', 'Supplies'); $this->makeAppropriation($o, 2026, 100000);
    $this->actingAsAdmin()->get(route('office.load_expense_classes', $o->office_category_id) . '?year=2026')
        ->assertSee("data-appropriation='100000'", false);
}

public function test_edit_page_shows_percent_buttons_with_appropriation()
{
    $o = $this->makeExpenseClass('G', 'O', 'Supplies'); $this->makeAppropriation($o, 2026, 100000);
    $a = Allotment::forceCreate(['office_id' => $o->id, 'year' => 2026, 'month' => 3, 'amount' => 1000]);
    $this->actingAsAdmin()->get(route('allotment.edit', $a->id))
        ->assertSee('data-appropriation="100000"', false)
        ->assertSee('data-percent="25"', false);
}
```

- [ ] **Step 2: Run to verify they fail**

Run: `php vendor/bin/phpunit tests/Feature/AllotmentPercentTest.php`
Expected: FAIL (attribute not found).

- [ ] **Step 3: Implement**

- Under the Amount field on both pages: `[25%] [50%] [75%] [100%]  of appropriation ₱100,000.00` (small secondary buttons, `type="button"`).
- One `updatePercentButtons()` per page: read `data-appropriation` of the selected `#office_id` option; show the block only when that value > 0 **and** `#month` has a non-empty, non-zero value; set `#percent-base` with 2-decimal, comma-grouped formatting. Call it on `#office_id`, `#month` and `#year` change and on page load.
- Click: `#amount` = `(appropriation * percent / 100).toFixed(2)`, then `$('#amount').trigger('keyup')` so the existing balance logic on Create runs.
- On `#year` change, both pages reload `#office_id` options from `office.load_expense_classes` with `?year=` (keep the selected id, then `trigger('change.select2')`), so `data-appropriation` matches the chosen year. Skip on Create if it already does this.

- [ ] **Step 4: Run to verify they pass**

Run: `php vendor/bin/phpunit tests/Feature`
Expected: all PASS.

- [ ] **Step 5: Commit**

```bash
git add -- app/Http/Controllers/admin/OfficesController.php app/Http/Controllers/admin/AllotmentController.php resources/views/dashboard/allotments tests/Feature/AllotmentPercentTest.php
git commit -m "Add percentage buttons to allotment amount"
```

---

### Task 5: Build, browser check, push

**Files:**
- Modify: `public/build/*` (regenerated)

- [ ] **Step 1: Build and run everything**

Run: `npm run build` then `php vendor/bin/phpunit tests/Feature` then the scratchpad `smoke.php`.
Expected: build succeeds; all Feature tests PASS; smoke script prints all 200/302 lines and `login 200`.

- [ ] **Step 2: Browser check on the local test site (seeded test DB)**

Check: Bulk Appropriations button on the allotments list; download opens in Excel-compatible form (read it back with `Excel::toArray` in a tinker one-liner); upload an edited copy → review shows changed/new/problem rows; Save → success flash and amounts on the list; Cancel drops the pending upload; Create Allotment: buttons hidden with no month, shown after month + expense class, 25% of 100,000 fills `25000.00` and the balance drops to match; 100% on an already-allotted class shows the existing insufficient-balance error on save; Edit Allotment buttons work; no new console errors; mobile width has no sideways scroll.

- [ ] **Step 3: Commit and push**

```bash
git add -- public/build
git commit -m "Rebuild assets for bulk appropriations"
git push origin main
```

Expected: `git rev-parse HEAD` equals `git ls-remote origin main`.
