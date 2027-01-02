# Changelog

## v7.0.11

- Security: tables, forms and account pages show stored values as text.
- Tables: the `Label`, `Url`, `Button`, `Image`, `Dropdown`, `Date`, `DateTime` and `Id` columns escape their values. To show your own markup in a `Label` column, give it an `HtmlString`; for the other columns, use a `Raw` column. `Url`, `Button` and `Dropdown` columns only link to addresses that open a page.
- The `Html` column removes attributes and links that are not safe. Text longer than 50,000 bytes is shown without its formatting.
- Accounts: the status of an account must be one of the available statuses. An account that has no status, or a status that is no longer available, can still be edited and keeps it.
- Forms: the options of checkbox and radio groups, and the values and groups of a select, are escaped. To show your own markup in an option, give it an `HtmlString`.

## v7.0.10

- `laravolt:sync-permission --refresh` keeps the permissions of roles. It now adds and removes permissions like the command without `--refresh`, then makes users load their permissions again.
  If you ran it with an earlier version, check the permissions of every role. The release notes have a query for that. To restore them, put back `acl_permissions` and `acl_permission_role` together from a backup made before that, then run `php artisan cache:clear`. Without a backup, set the permissions of each role again. If no administrator is left, `php artisan laravolt:admin` creates one; use a new e-mail address, because it replaces the name and the password of an existing user.
  - **MySQL and MariaDB: every role lost its permissions**, also when the command ended with the error `There is no active transaction`.
  - PostgreSQL and SQLite: every role lost its permissions, `*` included.
  - SQL Server: the command failed and changed nothing.
- Uploader: stored files only link to `http`, `https` and relative addresses. Another value shows its name without a link.
- Forms: `display()` shows rich text longer than 20,000 characters completely. Above 50,000 bytes, embedded images included, it is shown without its formatting, because cleaning longer text can take too much time and memory.
- Roles: a warning is logged when the sessions of users cannot be deleted because the connection of the role model is not known.

## v7.0.9

- Roles: the sessions of the users of a role are deleted after the role is saved. On SQL Server, a change of a role could be lost when `sessions.user_id` has another type than the id of the users.

## v7.0.8

- Roles: someone who manages roles can only give permissions of Laravolt (`*` and `laravolt::*`) that they have too, and only edit or delete roles whose Laravolt permissions they have. Permissions of your application are not limited.

## v7.0.7

This release brings the fixes of five advisories, published earlier for 8.x, to 7.0.

- Workflow: the instance pages and the XML of a definition need a login. The public form and tracker stay open.
- Workflow: a task is only submitted through its own module. Guests can only submit free tasks listed in `tracker_tasks`; users can submit free tasks and their own.
- Workflow: a tracking code only opens an instance of that module. The diagram on the tracker has its own address: `{module}/tracker/{code}/diagram`.
- Direct uploads: every step needs the upload token, and the token only works for the upload and the person it was made for. `client-upload.security.require_auth` is enforced on the server.
- Chunked uploads: chunks are kept per user or guest session. The server enforces `max_file_size` (100 MB by default) and at most 20 unfinished uploads per person (`validation.max_pending_uploads`).

**Upgrading:** see the release notes.

## v7.0.6

- Media: `media/stream/{media}` only streams media that the signed-in user owns, or that the `view` ability of your application allows. It needs a login now.
- Flash messages and validation messages show their text as text. Pass an `HtmlString` for HTML.
- `ModalBag` only opens the components listed in the new config `laravolt.ui.modals`.
- Lookup: the parent of a row must be in the parent collection.
- From 8.x: forms in display mode show values as text; rich text keeps its formatting, through the new dependency `symfony/html-sanitizer`.
- From 8.x: an SVG logo only keeps its drawing. A path with `..` is refused.
- From 8.x: the backup pages of database-monitor need the `manage-database` permission; the links of file-manager only work for the user who got them; `platform/dump` only answers in debug mode.

**Upgrading:** see the release notes.

## v7.0.5

- Lists: `BelongsTo`, `MultipleValues`, and the automatic columns of auto-crud and workflow show values as text. A column that needs HTML can use `Raw`. Rich text is listed without its formatting.
- Auto-crud: the default list works again on Livewire 4.
- Users: someone who manages users can only give roles, and only edit or delete accounts, whose Laravolt permissions (`*` and `laravolt::*`) they have too. Roles with permissions of your application are not limited.
- Roles: deleting a role clears the cached permissions of its users.
- Generated modules: a list of permissions in `config/modules/*.php` protects the routes too, not only the menu. **Modules generated earlier keep their own routes file, see the release notes.**
- New middleware `Laravolt\Middleware\CanAny`: at least one of the permissions.
- Forms: `Str::of()` values and `AsStringable` attributes are shown as text. Use an `HtmlString` for HTML.
- Lookup: every row is saved in the collection of the page.
- `SortableTrait::sort()` respects the global scopes of the model.
- Uploader: the file size is only read for files in the public folder.

## v7.0.4

- The component showcase uses sample data, and needs a login like the other pages under `platform`.
- If you published the views of Laravolt, delete or update your copy of `playground/components/table.blade.php` and `playground/components/form.blade.php`.

## v7.0.3

- Tables: only the actions of a table (sorting, paging, filters, and the ones you add) can be called from the browser. `resolve()` is now protected; a table that overrides it should use `protected` as well.
- The search box in a column header shows its value as text.
- Livewire 4.4.14 or newer is required. Older 4.x versions have a critical security problem in components with pagination, which every `TableView` uses ([GHSA-cj62-77f8-5j8p](https://github.com/livewire/livewire/security/advisories/GHSA-cj62-77f8-5j8p)).
- Versions of `symfony/http-foundation` with the upload problem of CVE-2026-149603 are refused.
- Media Library 11.23.15 fixes the same upload problem on its side. It needs Laravel 12 or newer, so it is not required here: update it too if your application allows it.
- The form packages ask for Carbon 3.17 and the Laravel versions of the main package.
- Update with `composer update laravolt/laravolt -W`, so that Composer may update these packages as well.

## v7.0.2

- Lists sort only by declared names. `autoSort()` accepts a column marked `sortable()` in a Livewire table, a name in `$sortableColumns` of the model, or, without that property, a visible column of the table or of a relation method with a return type. Other names are ignored. To sort by a relation without a return type or by an alias, add the return type or list the name: `protected $sortableColumns = ['name', 'province.name'];`
- `autoFilter()` and `autoSort()` on a model without the traits use only its visible columns. On `DB::table()` both need the list of columns: `autoFilter(['name', 'roles.name'])` and `autoSort('sort', 'direction', ['name'])`.
- `dropdownDB()` passes the search term and the value of the parent field as bound parameters. Templates must use `%s`.
- The settings page requires the `laravolt::manage-settings` permission, as its menu entry already did. Holders of `*` keep access.
- The `resource` property of the auto-crud table cannot be changed by the browser.

## v7.0.1

- The media endpoints and `request()->media($key)->store()` accept only real uploads. HTML, SVG, XML, scripts and server-side code are refused with a 422 response. Other types work as before. Files a web server may execute (PHP, CGI, ASP, JSP, `.htaccess`) are refused whatever the settings say. An application that needs one of the browser types, and serves uploads from another domain or as downloads, can open it with `config/media-upload.php`: `return ['allow_active' => ['svg']];`
- Deleting media through the media endpoints needs a signed-in user who owns the media, or the application's `delete` ability for the media model.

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
