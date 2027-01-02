# Changelog Laravolt Versi 5
## v6.19.13

- Security: tables, forms and account pages show stored values as text.
- Tables: the `Label`, `Url`, `Button`, `Image`, `Dropdown`, `Date`, `DateTime` and `Id` columns escape their values. To show your own markup in a `Label` column, give it an `HtmlString`; for the other columns, use a `Raw` column. `Url`, `Button` and `Dropdown` columns only link to addresses that open a page.
- The `Html` column removes attributes and links that are not safe. Text longer than 50,000 bytes is shown without its formatting.
- Accounts: the status of an account must be one of the available statuses. An account that has no status, or a status that is no longer available, can still be edited and keeps it.
- Forms: the options of checkbox and radio groups, and the values and groups of a select, are escaped. To show your own markup in an option, give it an `HtmlString`.
- Panels: the title of `x-volt-panel` is shown as text. To show your own markup, use the slot: `<x-slot name="title">`.

## v6.19.12

- `laravolt:sync-permission --refresh` keeps the permissions of roles. It now adds and removes permissions like the command without `--refresh`, then makes users load their permissions again.
  If you ran it with an earlier version, check the permissions of every role. The release notes have a query for that. To restore them, put back `acl_permissions` and `acl_permission_role` together from a backup made before that, then run `php artisan cache:clear`. Without a backup, set the permissions of each role again. If no administrator is left, `php artisan laravolt:admin` creates one; use a new e-mail address, because it replaces the name and the password of an existing user.
  - **MySQL and MariaDB: every role lost its permissions**, also when the command ended with the error `There is no active transaction`.
  - PostgreSQL and SQLite: every role lost its permissions, `*` included.
  - SQL Server: the command failed and changed nothing.
- Uploader: stored files only link to `http`, `https` and relative addresses. Another value shows its name without a link.

## v6.19.11

This release brings the fixes of two advisories, published earlier for 7.x and 8.x, to 6.19.

- Forms: `display()` shows stored values and the labels of options as text. Use an `HtmlString` for HTML. Rich text keeps its formatting and loses its scripts.
- Database monitor: the backup pages need the `laravolt::manage-database` permission, as their menu entry already did.
- File manager: a download or delete link only works for the user who was shown it. Links from before the update stop working.

## v6.19.10

- Roles: someone who manages roles can only give permissions of Laravolt (`*` and `laravolt::*`) that they have too, and only edit or delete roles whose Laravolt permissions they have. Permissions of your application are not limited.

## v6.19.9

This release brings the fixes of five advisories, published earlier for 8.x, to 6.19.

- Workflow: the instance pages and the XML of a definition need a login. The public form and tracker stay open.
- Workflow: a task is only submitted through its own module. Guests can only submit free tasks listed in `tracker_tasks`; users can submit free tasks and their own.
- Workflow: a tracking code only opens an instance of that module. The diagram on the tracker has its own address: `{module}/tracker/{code}/diagram`.
- Direct uploads: every step needs the upload token, and the token only works for the upload and the person it was made for. `client-upload.security.require_auth` is enforced on the server.
- Chunked uploads: the server enforces `max_file_size` (100 MB by default) and at most 20 unfinished uploads per person (`validation.max_pending_uploads`).

**Upgrading:** see the release notes.

## v6.19.8

- Media: `media/stream/{media}` only streams media that the signed-in user owns, or that the `view` ability of your application allows. It needs a login now.
- Flash messages and validation messages show their text as text. Pass an `HtmlString` for HTML.
- `ModalBag` only opens the components listed in the new config `laravolt.ui.modals`.
- Lookup: the parent of a row must be in the parent collection.

**Upgrading:** see the release notes.

## v6.19.7

- Lists: `BelongsTo`, `MultipleValues`, and the automatic columns of auto-crud show values as text. A column that needs HTML can use `Raw`. Rich text is listed without its formatting.
- Users: someone who manages users can only give roles, and only edit or delete accounts, whose Laravolt permissions (`*` and `laravolt::*`) they have too. Roles with permissions of your application are not limited.
- Forms: `Str::of()` values and `AsStringable` attributes are shown as text. Use an `HtmlString` for HTML.
- Lookup: every row is saved in the collection of the page.
- Uploader: the file size is only read for files in the public folder.

## v6.19.6

- The component samples use sample data.
- If you published the views of Laravolt, delete or update your copy of `playground/components/table.blade.php` and `playground/components/form.blade.php`.

## v6.19.5

- Tables: only the actions of a table (sorting, paging, filters, and the ones you add) can be called from the browser. `resolve()` is now protected; a table that overrides it should use `protected` as well.
- The search box in a column header shows its value as text.

## v6.19.4

- Lists sort only by declared names. `autoSort()` accepts a column marked `sortable()` in a Livewire table, a name in `$sortableColumns` of the model, or, without that property, a visible column of the table or of a relation method with a return type. Other names are ignored. To sort by a relation without a return type or by an alias, add the return type or list the name: `protected $sortableColumns = ['name', 'province.name'];`
- `autoFilter()` and `autoSort()` on a model without the traits use only its visible columns. On `DB::table()` both need the list of columns: `autoFilter(['name', 'roles.name'])` and `autoSort('sort', 'direction', ['name'])`. Search terms in `whereLike()` are bound parameters.
- `dropdownDB()` passes the search term and the value of the parent field as bound parameters. Templates must use `%s`.
- The settings page requires the `laravolt::manage-settings` permission, as its menu entry already did. Holders of `*` keep access.
- The `resource` property of the auto-crud table cannot be changed by the browser.

## v6.19.3

- The media endpoints and `request()->media($key)->store()` accept only real uploads. HTML, SVG, XML, scripts and server-side code are refused with a 422 response. Other types work as before. Files a web server may execute (PHP, CGI, ASP, JSP, `.htaccess`) are refused whatever the settings say. An application that needs one of the browser types, and serves uploads from another domain or as downloads, can open it with `config/media-upload.php`: `return ['allow_active' => ['svg']];`
- Deleting media through the media endpoints needs a signed-in user who owns the media, or the application's `delete` ability for the media model.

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
