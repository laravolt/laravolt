# Changelog

## v8.4.11

- Security: tables, forms and account pages show stored values as text.
- Tables: the `Label`, `Url`, `Button`, `Image`, `Dropdown`, `Date`, `DateTime` and `Id` columns escape their values. To show your own markup in a `Label` column, give it an `HtmlString`; for the other columns, use a `Raw` column. `Url`, `Button` and `Dropdown` columns only link to addresses that open a page.
- The `Html` column removes attributes and links that are not safe. Text longer than 50,000 bytes is shown without its formatting.
- Accounts: the status of an account must be one of the available statuses. An account that has no status, or a status that is no longer available, can still be edited and keeps it.
- Forms: the options of checkbox and radio groups, and the values and groups of a select, are escaped. To show your own markup in an option, give it an `HtmlString`.

## v8.4.10

- `laravolt:sync-permission --refresh` keeps the permissions of roles. It now adds and removes permissions like the command without `--refresh`, then makes users load their permissions again.
  If you ran it with an earlier version, check the permissions of every role. The release notes have a query for that. To restore them, put back `acl_permissions` and `acl_permission_role` together from a backup made before that, then run `php artisan cache:clear`. Without a backup, set the permissions of each role again. If no administrator is left, `php artisan laravolt:admin` creates one; use a new e-mail address, because it replaces the name and the password of an existing user.
  - **MySQL and MariaDB: every role lost its permissions**, also when the command ended with the error `There is no active transaction`.
  - PostgreSQL and SQLite: every role lost its permissions, `*` included.
  - SQL Server: the command failed and changed nothing.
- Uploader: stored files only link to `http`, `https` and relative addresses. Another value shows its name without a link.
- Forms: `display()` shows rich text longer than 20,000 characters completely. Above 50,000 bytes, embedded images included, it is shown without its formatting, because cleaning longer text can take too much time and memory.
- Roles: a warning is logged when the sessions of users cannot be deleted because the connection of the role model is not known.

## v8.4.9

- Roles: the sessions of the users of a role are deleted after the role is saved. On SQL Server, a change of a role could be lost when `sessions.user_id` has another type than the id of the users.

## v8.4.8

- Roles: someone who manages roles can only give permissions of Laravolt (`*` and `laravolt::*`) that they have too, and only edit or delete roles whose Laravolt permissions they have. Permissions of your application are not limited.

## v8.4.7

- Media: `media/stream/{media}` only streams media that the signed-in user owns, or that the `view` ability of your application allows.
- Flash messages and validation messages show their text as text. Pass an `HtmlString` for HTML.
- `ModalBag` only opens the components listed in the new config `laravolt.ui.modals`.
- Lookup: the parent of a row must be in the parent collection.

**Upgrading:** see the release notes for the three steps.

## v8.4.6

- Lists: `BelongsTo`, `MultipleValues`, and the automatic columns of auto-crud and workflow show values as text. A column that needs HTML can use `Raw`.
- Auto-crud: the default list works again on Livewire 4.
- Users: someone who manages users can only give roles, and only edit or delete accounts, whose Laravolt permissions (`*` and `laravolt::*`) they have too. Roles with permissions of your application are not limited.
- Roles: deleting a role clears the cached permissions of its users.
- Generated modules: a list of permissions in `config/modules/*.php` protects the routes too, not only the menu. **Modules generated earlier keep their own routes file, see the release notes.**
- New middleware `Laravolt\Middleware\CanAny`: at least one of the permissions.
- Forms: `Str::of()` values and `AsStringable` attributes are shown as text. Use an `HtmlString` for HTML.
- Lookup: every row is saved in the collection of the page.
- `SortableTrait::sort()` respects the global scopes of the model.
- Uploader: the file size is only read for files in the public folder.
- Logo: comments, CDATA, and markup inside `<title>` and `<desc>` are removed.

## v8.4.5

- The component showcase uses sample data, and needs a login like the other pages under `platform`.
- If you published the views of Laravolt, delete or update your copy of `playground/components/table.blade.php` and `playground/components/form.blade.php`.

## v8.4.4

- Tables: only the actions of a table (sorting, paging, filters, and the ones you add) can be called from the browser. `resolve()` is now protected; a table that overrides it should use `protected` as well.
- The search box in a column header shows its value as text.
- Livewire 4.4.14 or newer is required. Older 4.x versions have a critical security problem in components with pagination, which every `TableView` uses ([GHSA-cj62-77f8-5j8p](https://github.com/livewire/livewire/security/advisories/GHSA-cj62-77f8-5j8p)).
- Versions of `symfony/http-foundation` with the upload problem of CVE-2026-149603 are refused.
- Media Library 11.23.15 or newer is required ([GHSA-3f3j-v7xc-j26j](https://github.com/spatie/laravel-medialibrary/security/advisories/GHSA-3f3j-v7xc-j26j)).
- The form packages ask for Carbon 3.17 and the Laravel versions of the main package.
- Update with `composer update laravolt/laravolt -W`, so that Composer may update these packages as well.

## v8.4.3

- Lists sort only by declared names. `autoSort()` accepts a column marked `sortable()` in the table, a name in `$sortableColumns` of the model, or, without that property, a visible column of the table or of a relation method with a return type. Other names are ignored. To sort by a relation without a return type or by an alias, add the return type or list the name: `protected $sortableColumns = ['name', 'province.name'];`
- `autoFilter()` and `autoSort()` on a model without the traits use only its visible columns. On `DB::table()` both need the list of columns: `autoFilter(['name', 'roles.name'])` and `autoSort('sort', 'direction', ['name'])`.
- `dropdownDB()->dependency()` passes the value of the parent field as a bound parameter. Templates must use `%s`.
- The `resource` property of the auto-crud table is locked.

## v8.4.2

- The media endpoints and `request()->media($key)->store()` check every file on the server: only real uploads, with an extension and content on the list in the new `config/media-upload.php`. SVG, XML, HTML and scripts are refused unless the application opens them. See "Upgrading to 8.4.2" in `packages/media/README.md`.

## v8.0.0

### Breaking

- **Requires PHP 8.3+ and Laravel 12.68+ or 13.29+.** `illuminate/*` is now `^12.68|^13.29`; Laravel 11 is no longer supported, and the floor excludes framework versions affected by **CVE-2026-114509** / GHSA-f9x3-7vq9-cph6 (critical) (#465, #466).
- **Requires `laravolt/avatar` ^8.0** (same API, Laravel 12.68+/13.29+ only).
- **No longer installs `laravel/octane`, `barryvdh/laravel-dompdf`, `barryvdh/laravel-debugbar` or `spatie/laravel-web-tinker`.** Laravolt itself never used them; they reached applications only transitively. They are listed under `suggest`.
- `larastan/larastan` and `spaze/phpstan-disallowed-calls` moved to `require-dev` (#468).

### Upgrade from v7

1. Make sure the app runs on PHP 8.3+ and Laravel 12.68+ or 13.29+.
2. If the app uses any of these, require them directly before upgrading:
   ```bash
   composer require laravel/octane            # if you serve with Octane
   composer require barryvdh/laravel-dompdf   # if you use Pdf::
   composer require --dev barryvdh/laravel-debugbar
   composer require spatie/laravel-web-tinker
   composer require --dev larastan/larastan spaze/phpstan-disallowed-calls  # if you run PHPStan
   ```
3. `composer require laravolt/laravolt:^8.0`

### Fixed

- `Acl::syncPermission()` loads existing permissions in one query instead of one per permission (#462).
- Flaky `SyncPermissionCommandTest` assertions (#469).

### Maintenance

- Package test job on PHP 8.3/8.4/8.5 × lowest/stable (#465), Dependabot config (#467), MIT `LICENSE` file (#464).

---

## v7.0.0 — Stable

_Released 2026-07-21._

Laravolt v7 graduates to stable. Highlights since `v7.0.0-beta.4`:

### Generators (Thunderclap)

- Generated CRUD modules ship with **FormRequest-backed PrelineForm** by default: `Requests/Store.php` and `Requests/Update.php` both extend `Illuminate\Foundation\Http\FormRequest`, the controller imports and typehints them, and `_form.blade.php` uses PrelineForm helpers (`form()->action`, `form()->submit`, `form()->linkButton`). Regression test: `tests/Unit/Thunderclap/FormRequestStubsTest.php`.
- Generated routes and menus now share **one permission gate**. By default, every generated module gates on `modules.<module-name>.view` via `can:<permission>` middleware in `routes/web.php` and the same value on the sidebar menu entry. Override per module in `config/{module-name}.php` (string for module-wide gate, `false` for open access, array for OR-checks). Regression test: `tests/Unit/Thunderclap/MenuAclStubsTest.php`.
- Generated test stub seeds an admin role with wildcard `*` permission in `beforeEach()` so generated CRUD tests pass under the new gate.

### UI

- Suitable `Label` column now renders a **Preline pill badge** (`<span class="... rounded-full ...">`) instead of Fomantic `<div class="ui label">`. Backwards-compatible: `addClass()`, `addClassIf()`, `map()` still work; pass Tailwind utilities for custom palettes.
- `Epicentrum\Livewire\UserTable` and `Epicentrum\Table\UserTable`: removed legacy `->addClass('mini')` (Fomantic-only size class, no-op in Tailwind).
- Audit confirms zero Fomantic class leakage in `resources/views/components/` and `resources/views/ui-component/`. New regression test `tests/Unit/Ui/NoFomanticClassesTest.php` scans for forbidden tokens.

### Highlights from earlier beta cycle (carried into stable)

- Unified `TableView` / Suitable / `<x-volt-table>` Preline styling.
- Thunderclap end-to-end validation against fresh starter-kit app.
- Permission cache hardening against stale serialized values (`__PHP_Incomplete_Class` defense).
- Docker dev and prod templates in `laravel-starter-kit`.

### Known out-of-scope items (pre-existing, not v7 regressions)

- `tests/Feature/Acl/HasRoleAndPermissionTest.php` and `tests/Feature/Acl/Models/RoleTest.php` assert integer IDs against the ULID schema. Scheduled for a Phase 4 ULID test sweep.
- `tests/Unit/Media/*` chunk-binding tests need service container bindings fixed.

---

# Changelog Laravolt Versi 5
## Middleware
- Namespace middleware berubah dari `Laravolt\Platform\Http\Middleware` menjadi `Laravolt\Middleware`.
- Middleware perlu ditambahkan secara eksplisit ke app\Http\Kernel.php:
    - `Laravolt\Middleware\DetectFlashMessage`
    - `Laravolt\Middleware\CheckPassword`

## Migrations
- migrations script harus dipublish dulu dengan `php artisan vendor:publish --tag=laravolt-migrations` atau `php artisan laravolt:install`

## Installation
- Tidak perlu compile assets dulu
- Ganti `php artisan ui laravolt` menjadi `php artisan laravolt:install`

## Facade
- `SemanticForm` dihapus, pakai `Form`

## Layout
- ubah dari @extends menjadi component based

## New Feature
- font awesome 5 pro icon: regular, solid, light, duotone

## Configurations
- Config key `route` diubah menjadi `routes` supaya align dengan folder `routes` Laravel

- route('dashboard') dihilangkan, pindah ke route('home')
- registrasi menu di config `config/laravolt/menu/`, tidak boleh ada pemanggilan fungsi helper, semuanya harus static text
- flatten menu array, ubah `permission` jadi `permissions`
