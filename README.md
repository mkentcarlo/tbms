# TBMS — Treasury Budget Management System

A Laravel 11 app for managing appropriations, allotments and expenses by office.

## Main features

- **Dashboard** with recent transactions and a quick-add menu
- **Expenses** (with printable vouchers) and **Allotments**, including 25/50/75/100% buttons based on the appropriation
- **Bulk appropriations:** download an Excel sheet of every expense class, edit the amounts, upload, review and save
- **Manage Offices:** office groups, offices (objects of expenditure) and expense classes
- **Reports**
- **Administration:** users, roles, settings, backups and in-app updates

## Requirements

- PHP 8.2+ with the usual Laravel extensions
- MySQL (or SQLite for testing)
- Composer, and Node.js only if you change the styles or scripts

## Install

```bash
composer install
cp .env.example .env        # then set the DB_* values
php artisan key:generate
php artisan migrate
```

Migrations create the built-in roles (`super_admin`, `admin`, `user`) and the super admin account `superadmin@admin.com`. Change its password after your first login. `php artisan db:seed` is optional: it re-creates the same roles and account and sets the role order on the Roles page.

The built CSS and JS are committed in `public/build`. After changing anything in `resources/css` or `resources/js`, run:

```bash
npm install
npm run build
```

Windows: see `BUILD_INSTALLER.md` for the installer and `desktop/README.md` for the launchers.

## Run and test

```bash
php artisan serve           # http://localhost:8000
php vendor/bin/phpunit      # tests use an in-memory SQLite database
```

## Roles

- **user:** dashboard, expenses, allotments, offices, reports and their own profile
- **admin:** also manages users
- **super_admin:** also settings, roles, backups and updates

The built-in roles can't be renamed or deleted.
