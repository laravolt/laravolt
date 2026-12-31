# Changelog Laravolt Versi 5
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
