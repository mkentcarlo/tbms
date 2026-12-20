# UI cleanup Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans. Steps use checkbox (`- [ ]`) syntax.

**Goal:** Rebuild the old-layout pages on the modern layout, delete Electron and the unused starter-kit modules.
**Architecture:** View rewrites on `layouts.modern` + deletions; routes trimmed; feature tests pin that kept pages render and removed URLs are gone.
**Tech Stack:** Laravel 11, Blade, Tailwind (Vite, built assets committed), PHPUnit 11 (in-memory SQLite).
**Spec:** `docs/superpowers/specs/2026-12-20-ui-cleanup-design.md`

## Global Constraints
- Never `git add -A` at repo root (spurious `desktop/` deletions); stage explicit paths. Commits end with `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- Keep migrations; no tables dropped. Run `npm run build` and commit `public/build` after view changes.

## Review Focus
1. A kept page links to a removed route → 500 "Route not defined". Pinned by `test_sidebar_pages_render` (Task 1) and a `route(` grep in Task 3.
2. Role delete/create still touching the removed menu-role table → error. Pinned by `test_role_can_be_created_and_deleted` (Task 1).
3. Login landing on removed `/notes` → 404. Pinned by `test_login_redirects_to_dashboard` (Task 3).
4. Error pages extending a deleted layout → blank 500 on any 404. Pinned by `test_unknown_url_shows_styled_404` (Task 1).
5. Old pages' JS (category → object chain) lost in the rewrite. Browser check in Task 4.

### Task 1: Rebuild broken pages
Files: `resources/views/dashboard/offices/{edit,edit_ooe}.blade.php`, `offices/main_offices/edit.blade.php`, `offices/office_groups/edit.blade.php`, `roles/{create,edit,show}.blade.php`, `errors/{404,500}.blade.php`, `app/Http/Controllers/RolesController.php` (drop Menurole use); Test: `tests/Feature/PagesRenderTest.php` (extends `BulkAppropriationTestCase` helpers).
- [ ] Tests: `test_sidebar_pages_render` (every sidebar route + each edit page returns 200 and contains `layouts.modern` marker `id="app-sidebar"` or the modern sidebar text, never `c-sidebar`), `test_role_can_be_created_and_deleted`, `test_unknown_url_shows_styled_404` (404 status, contains "Page not found" and `/build/` asset link). Run → FAIL.
- [ ] Rewrite each page on `layouts.modern` with the same form fields/names/actions as today, `form-input`/`form-label`/`card` classes like `offices/create.blade.php`, `js-searchable` selects, existing JS kept. Error pages: standalone page using `@vite`, link back to Dashboard.
- [ ] Run → PASS. Commit.

### Task 2: Remove Electron
- [ ] Delete `desktop/electron`, `.github/workflows/build-windows.yml`, `DESKTOP_APP_GUIDE.md`, `desktop/{BUILD_EXE_ON_MAC,BUILD_ON_MAC,BUILD_WINDOWS,EXECUTE_BUILD,QUICK_BUILD_EXE}.md`, `desktop/build-windows.sh`; drop Electron lines from `.gitignore`, `desktop/README.md`, `BUILD_INSTALLER.md`, `desktop/TBMS-Desktop.bat`.
- [ ] Verify: `git grep -i electron` → no hits outside docs/superpowers. Commit.

### Task 3: Remove unused modules
- [ ] Tests: `test_login_redirects_to_dashboard`; `test_removed_pages_are_gone` (`/notes`, `/register`, `/mail`, `/media`, `/menu/element`, `/bread`, `/base/cards`, `/backup`, `/modern-test` → 404 for an admin). Run → FAIL.
- [ ] Delete routes, controllers (Notes, Mail, Media, Menu, MenuElement, Bread, Resource, Auth\Register), models (Notes, EmailTemplate, Folder, Form, FormField, Menulist, Menurole, Menus, Example, Status, Users), services (EditMenuView, Form, RemoveFolder, Resource), `app/Http/Menus`, `app/MenuBuilder`, `GetMenu` middleware + alias, seeders for them (DatabaseSeeder calls trimmed), old Unit tests for them, views (demo dirs, notes, email, media, editmenu, form, resource, auth/register, modern-test, phase2-demo, auth-temp, `homepage.blade copy.php`, `dashboard/{base,authBase,errorBase}.blade.php`, `dashboard/shared`, `dashboard/{404,500}.blade.php`). `Auth::routes(['register' => false])`. `redirectTo = '/dashboard'` in Login/ResetPassword/Verification controllers.
- [ ] Verify: `php artisan route:list` OK; `git grep -n "route('"` targets all exist; `view:cache` compiles; run → PASS. Commit.

### Task 4: Browser check, build, push
- [ ] `npm run build`; full Feature suite; smoke script.
- [ ] Browser: every sidebar page + each rebuilt page (office edit dropdown chain, role create/edit/show, 404) on desktop and mobile; no console errors.
- [ ] Final review, merge `ui-cleanup` into main, push.
