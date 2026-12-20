# UI cleanup: fix broken pages, remove Electron and unused modules

Status: approved by the user in chat, 2026-12-20 ("Yes, go ahead").

## Why
Pages still on the old CoreUI layout (`dashboard.base`) render unstyled because its CSS/JS are not in the repo.
The repo also carries an unused Electron desktop app (~11k files) and the starter kit's demo modules, which
make the system look unfinished and add attack surface (public Register page, an unauthenticated `/backup` route).

## Goals
1. Rebuild every page the sidebar reaches that still uses an old layout, on `layouts.modern`, keeping fields,
   form actions and behaviour: office edit pages (`offices/edit`, `edit_ooe`, `main_offices/edit`,
   `office_groups/edit`), role pages (`roles/create`, `edit`, `show`), and the 404/500 error pages.
2. Remove Electron: `desktop/electron`, `.github/workflows/build-windows.yml`, `DESKTOP_APP_GUIDE.md` and Electron
   build docs in `desktop/`. `desktop/TBMS-Desktop.bat` keeps only the start-server-and-open-browser path.
   Installer start/stop/autostart scripts stay.
3. Remove modules the sidebar does not use: CoreUI demo pages (base, buttons, icons, notifications, charts, colors,
   typography, widgets), notes, mail/email templates, media manager, menu editor (+ `get.menu` middleware and the
   menu builder), BREAD form builder, resource CRUD, `modern-test`, `phase2-demo`, public register, the
   unauthenticated `/backup` route, their controllers/models/services/seeders/tests, and the old layouts
   (`dashboard.base`, `authBase`, `errorBase`, `dashboard/shared`) once nothing uses them.
4. After login (and password reset / verification) users land on the Dashboard instead of Notes.

## Non-goals / anti-goals
- No database migrations are removed or tables dropped: stored notes/menus stay in the database.
- No change to how kept pages work. Nothing a sidebar page uses may break.

## Approaches
| Option | Trade-off | Chosen |
|---|---|---|
| Rebuild old pages on the modern layout | One look everywhere, searchable dropdowns; a few pages rewritten | Yes |
| Restore the old CoreUI CSS/JS | Fewer edits, but two styles side by side and old assets to maintain | No |

## Builder's calls
- Packages only used by removed modules may stay in composer.json (removing them changes vendor/ and the updater).
- Every sidebar page is checked in a browser before pushing.
