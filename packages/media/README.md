# Laravolt Media Package

The Laravolt Media package provides file upload and media management capabilities with support for traditional, chunked, and client-side (direct-to-cloud) uploads.

## Features

- **Traditional Upload**: Direct file upload using `RedactorMediaHandler` and `FileuploaderMediaHandler`
- **Chunked Upload**: Large file upload support using `ChunkedMediaHandler` with server-side chunking
- **Client-Side Upload**: Direct-to-cloud upload using presigned URLs (S3, R2, MinIO) - ideal for very large files
- **Form Uploader**: `form()->uploader()` fields become [FilePond](https://pqina.nl/filepond/) (MIT) fields that upload through `FileuploaderMediaHandler`
- **Multiple Clients**: Support for Resumable.js and FilePond
- **Guest Support**: Anonymous file uploads using Guest model
- **Media Library Integration**: Seamless integration with Spatie Media Library
- **Cleanup Jobs**: Automatic cleanup of stale chunk files
- **Validation**: File size, type, and security validation

## Upload Methods Comparison

| Feature | Traditional | Server Chunked | Client-Side (Direct) |
|---------|------------|----------------|---------------------|
| File Path | Client → Server → Storage | Client → Server → Storage | Client → Cloud (direct) |
| Server Load | High | High | Low (only generates URLs) |
| Max File Size | Limited by PHP/server | Up to ~2GB | Up to 5TB (S3 limit) |
| Best For | Small files (<10MB) | Medium files (10MB-500MB) | Large files (>100MB) |
| Storage Backend | Any | Any | S3-compatible only |
| Resumable | No | Yes | Yes |

## Installation

The media package is included with Laravolt by default. For chunked upload functionality, ensure you have the required dependency:

```bash
composer require pion/laravel-chunk-upload
```

## Basic Usage

### Traditional Upload

```php
// Using fileuploader handler
$response = $this->post('/media/media', [
    'handler' => 'fileuploader',
    '_action' => 'upload',
    '_key' => 'file', // form field name
    'file' => $uploadedFile
]);

// Using redactor handler  
$response = $this->post('/media/media', [
    'handler' => 'redactor',
    'file' => [$uploadedFile1, $uploadedFile2]
]);
```

### Form uploader

```php
{!! form()->uploader('avatar')->extensions(['jpg', 'png'])->fileMaxSize(5) !!}
{!! form()->uploader('attachments')->limit(10) !!}
{!! form()->uploader('scans')->ajax(false)->limit(5) !!}  {{-- needs a multipart form --}}
```

`@laravoltScripts` loads `/laravolt/assets/js/uploader.js`, which turns these
fields into FilePond fields; FilePond itself is loaded only on pages that have
one. Labels follow `<html lang>` (FilePond's locales, English otherwise).

- **With an upload endpoint** (the default, `media::store` with
  `handler=fileuploader`), each file is uploaded as soon as it is picked, and
  "undo" deletes it again. The form then posts `_avatar`: a JSON list of the
  attached file URLs, which `request()->media('avatar')` reads. Existing files
  (the field's value: media models or URLs) are listed and kept unless the user
  removes them; removing one does not delete it on the server.
- **With `->ajax(false)`**, the files are posted with the form as `scans[]`;
  `request()->media('scans')->store()` adds them to the media library.

Fields added to the page later (a modal, a fetched fragment) are picked up
automatically, or call `window.LaravoltUploader.init(element)`.

### Chunked Upload

```php
// Upload chunks
$response = $this->post('/media/chunk', [
    'file' => $chunkFile,
    'resumableChunkNumber' => 1,
    'resumableChunkSize' => 2097152, // 2MB
    'resumableTotalSize' => 10485760, // 10MB total
    'resumableIdentifier' => 'unique-file-id',
    'resumableFilename' => 'large-file.pdf',
]);
```

## Frontend Implementation

### Resumable.js Integration

```html
<!DOCTYPE html>
<html>
<head>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Chunked Upload Example</title>
</head>
<body>
    <div id="drop-zone" class="drop-zone">
        <p>Drop files here or <button id="browse-button">Browse</button></p>
        <div id="file-list"></div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/resumablejs@1.1.0/resumable.min.js"></script>
    <script src="{{ asset('js/components/chunked-uploader.js') }}"></script>
    
    <script>
    const uploader = new ChunkedUploader(document.getElementById('drop-zone'), {
        chunkSize: 2 * 1024 * 1024, // 2MB chunks
        maxFileSize: 100 * 1024 * 1024, // 100MB max
        onFileSuccess: function(file, response) {
            console.log('Upload completed:', response.files[0]);
        },
        onFileError: function(file, error) {
            console.error('Upload failed:', error);
        },
        onFileProgress: function(file, progress) {
            console.log('Progress:', Math.round(progress * 100) + '%');
        }
    });
    </script>
</body>
</html>
```

### FilePond Integration

```html
<!DOCTYPE html>
<html>
<head>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link href="https://unpkg.com/filepond/dist/filepond.css" rel="stylesheet">
    <title>FilePond Chunked Upload</title>
</head>
<body>
    <input type="file" 
           class="filepond" 
           name="files[]" 
           multiple
           data-chunked-uploader='{"maxFiles": 5, "chunkSize": 1048576}'>

    <script src="https://unpkg.com/filepond/dist/filepond.min.js"></script>
    <script src="https://unpkg.com/filepond-plugin-file-validate-size/dist/filepond-plugin-file-validate-size.min.js"></script>
    <script src="{{ asset('js/components/chunked-uploader.js') }}"></script>
</body>
</html>
```

### Auto-Initialize with Data Attributes

```html
<div data-chunked-uploader 
     data-chunked-uploader-options='{"chunkSize": 1048576, "maxFiles": 3}'
     class="drop-zone">
    <p>Drop files here or <span class="file-browse-button">Browse</span></p>
</div>
```

## Configuration

### Chunk Size Recommendations

- **Small files (< 10MB)**: 1MB chunks
- **Medium files (10-100MB)**: 2MB chunks  
- **Large files (> 100MB)**: 5MB chunks
- **Very large files (> 1GB)**: 10MB chunks

### Server Configuration

The chunked upload doesn't require changes to `php.ini` or nginx configuration, but you may want to optimize:

```ini
# php.ini (optional optimizations)
max_execution_time = 300
memory_limit = 256M
post_max_size = 10M        # Per chunk, not total file
upload_max_filesize = 10M  # Per chunk, not total file
```

### Laravel Configuration

```php
// config/filesystems.php
'disks' => [
    'chunks' => [
        'driver' => 'local',
        'root' => storage_path('app/chunks'),
    ],
],
```

## API Endpoints

### Chunked Upload Endpoints

| Method | Endpoint | Purpose |
|--------|----------|---------|
| POST | `/media/chunk` | Upload file chunks |
| GET | `/media/chunk/status` | Check upload status |
| POST | `/media/chunk/complete` | Complete upload (if needed) |
| DELETE | `/media/{id}` | Delete uploaded media |

### Response Format

All handlers return consistent JSON responses:

```json
{
    "success": true,
    "files": [
        {
            "file": "https://example.com/storage/media/file.pdf",
            "name": "document.pdf", 
            "size": 1048576,
            "type": "application/pdf",
            "data": {
                "id": 123,
                "url": "https://example.com/storage/media/file.pdf",
                "thumbnail": "https://example.com/storage/media/thumb.jpg"
            }
        }
    ]
}
```

## Validation

### File Size Validation

```php
// In your form request or controller
$request->validate([
    'file' => 'required|file|max:102400', // 100MB in KB
    'resumableTotalSize' => 'required|integer|max:104857600', // 100MB in bytes
]);
```

### Accepted File Types

Every file sent to the media endpoints, or stored with `request()->media($key)->store()`, is checked on the server before it enters the media library. Both the file extension and the content of the file must be on the list in `config/media-upload.php`. A refused file gets a 422 response with a `message`.

The list covers common images, documents, archives, audio and video. To accept another type, publish the config and add it:

```bash
php artisan vendor:publish --tag=laravolt-media-config
```

```php
// config/media-upload.php
'types' => [
    // ...
    'dwg' => ['image/vnd.dwg', 'application/octet-stream'],
],
```

HTML, SVG, XML and scripts are refused even when a list names them, because they run in the browser with the session of whoever opens them. Files a web server may execute (PHP, CGI, ASP, JSP, `.htaccess` and the like) are always refused. If your application needs one of the browser types, add it to `types` and to `allow_active`, and serve uploads from another domain, as downloads, or with a `Content-Security-Policy: sandbox` header:

```php
'types' => ['svg' => ['image/svg+xml'], /* ... */],
'allow_active' => ['svg'],
```

`allowed_mime_types` in `config/chunked-upload.php` can narrow the list further for chunked uploads. `config/client-upload.php` has its own lists for direct-to-storage uploads; `allow_active` applies there too.

#### Upgrading to 8.4.2

- SVG and XML uploads, including an SVG logo uploaded on the settings page, are refused until you open them as shown above. Files already stored are not touched.
- Files with an extension outside the list are refused. Check which extensions your users upload and add the missing ones.
- An `.xls` file that is really an HTML table (a common export shortcut) is refused. Export real `.xlsx` or `.csv` instead.
- The media endpoints answer 422 for a refused file. The redactor handler used to answer 200 with an `error` key; it now answers 422 with `error` and `message`.
- `allowed_mime_types` in `config/chunked-upload.php` was not applied before and now is. If you published that file, make sure it names what your users upload.

### Extra Validation

```php
$request->validate([
    'file' => 'required|file|mimes:pdf,doc,docx,jpg,png|max:51200', // 50MB
]);
```

### Frontend Validation

```javascript
const uploader = new ChunkedUploader(element, {
    fileType: ['image/*', 'application/pdf'],
    maxFileSize: 50 * 1024 * 1024, // 50MB
    maxFiles: 5,
    onFileAdded: function(file) {
        if (file.size > 50 * 1024 * 1024) {
            alert('File too large! Maximum size is 50MB.');
            return false;
        }
    }
});
```

## Cleanup and Maintenance

### Automatic Cleanup

Schedule the cleanup command in your `app/Console/Kernel.php`:

```php
protected function schedule(Schedule $schedule)
{
    // Clean up chunks older than 24 hours, daily at 2 AM
    $schedule->command('media:cleanup-chunks --hours=24')
             ->dailyAt('02:00');
}
```

### Manual Cleanup

```bash
# Clean up chunks older than 24 hours
php artisan media:cleanup-chunks

# Clean up chunks older than 48 hours
php artisan media:cleanup-chunks --hours=48

# Run cleanup in background queue
php artisan media:cleanup-chunks --queue
```

## Error Handling

### Common Issues and Solutions

#### 413 Request Entity Too Large
This error should not occur with chunked uploads since each chunk is small. If you still get this error:

1. Check your chunk size configuration
2. Verify nginx/Apache configuration
3. Ensure chunks are being sent individually

#### Chunks Not Assembling
If chunks upload but don't create a final file:

1. Check storage permissions
2. Verify chunk storage path exists
3. Check server logs for assembly errors

#### Resume Not Working
If upload resume fails:

1. Verify testChunks is enabled
2. Check that chunk identifiers are consistent
3. Ensure storage persists between requests

### Error Response Format

```json
{
    "success": false,
    "message": "Upload missing file exception"
}
```

## Advanced Usage

### Custom Progress Tracking

```javascript
const uploader = new ChunkedUploader(element, {
    onFileProgress: function(file, progress) {
        const percentage = Math.round(progress * 100);
        document.getElementById('progress-bar').style.width = percentage + '%';
        document.getElementById('progress-text').textContent = percentage + '%';
    }
});
```

### Custom Success Handler

```javascript
const uploader = new ChunkedUploader(element, {
    onFileSuccess: function(file, response) {
        const media = response.files[0];
        
        // Add to gallery
        const gallery = document.getElementById('uploaded-files');
        const item = document.createElement('div');
        item.innerHTML = `
            <img src="${media.data.thumbnail}" alt="${media.name}">
            <p>${media.name}</p>
            <button onclick="deleteMedia(${media.data.id})">Delete</button>
        `;
        gallery.appendChild(item);
    }
});

function deleteMedia(id) {
    fetch(`/media/${id}`, { method: 'DELETE' })
        .then(() => location.reload());
}
```

### Multiple Upload Zones

```javascript
// Different configurations for different zones
const documentUploader = new ChunkedUploader(document.getElementById('documents'), {
    fileType: ['application/pdf', 'application/msword'],
    maxFileSize: 50 * 1024 * 1024,
    chunkSize: 2 * 1024 * 1024
});

const imageUploader = new ChunkedUploader(document.getElementById('images'), {
    fileType: ['image/*'],
    maxFileSize: 10 * 1024 * 1024,
    chunkSize: 1 * 1024 * 1024
});
```

## Security Considerations

1. **File Type Validation**: Always validate file types on both client and server
2. **Size Limits**: Set appropriate file size limits
3. **Rate Limiting**: Consider rate limiting upload endpoints
4. **Authentication**: Use appropriate authentication for sensitive uploads
5. **Virus Scanning**: Consider integrating virus scanning for uploaded files
6. **Storage Security**: Ensure uploaded files are stored securely

## Performance Tips

1. **Chunk Size**: Balance between network efficiency and memory usage
2. **Concurrent Uploads**: Limit simultaneous uploads to prevent server overload
3. **Storage**: Use appropriate storage backend (local, S3, etc.)
4. **CDN**: Consider CDN for serving uploaded media
5. **Cleanup**: Regular cleanup prevents disk space issues

## Browser Compatibility

### Resumable.js
- Chrome 6+
- Firefox 4+
- Safari 6+
- Internet Explorer 10+
- Edge (all versions)

### FilePond
- Chrome 28+
- Firefox 23+
- Safari 7+
- Internet Explorer 11+
- Edge (all versions)

## Testing

Run the test suite:

```bash
# Run all media tests
php artisan test tests/Feature/Media/
php artisan test tests/Unit/Media/

# Run specific test
php artisan test tests/Feature/Media/ChunkedUploadTest.php
```

## Troubleshooting

### Debug Mode

Enable debug logging in your handler:

```php
// In ChunkedMediaHandler.php
protected function upload(): JsonResponse
{
    try {
        \Log::info('Chunk upload request', request()->all());
        
        // ... existing code
    } catch (\Exception $e) {
        \Log::error('Chunk upload error', [
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString(),
            'request' => request()->all()
        ]);
        throw $e;
    }
}
```

### Common Log Messages

```bash
# Successful chunk upload
[INFO] Chunk upload request: {"resumableChunkNumber":1,...}

# Chunk assembly complete  
[INFO] File assembled successfully: /tmp/chunks/file.pdf

# Cleanup completed
[INFO] Chunked upload cleanup completed: {"deleted_directories":5,...}

# Error cases
[ERROR] Chunk upload error: {"error":"Upload missing file exception",...}
```

## Client-Side (Direct-to-Cloud) Upload

For very large files, client-side upload provides the best performance by uploading directly from the browser to cloud storage (S3, R2, MinIO) without passing through your Laravel server.

### Quick Start

1. **Configure S3-compatible storage** in `config/filesystems.php`

2. **Enable client-side upload** in `.env`:
```env
CLIENT_UPLOAD_ENABLED=true
CLIENT_UPLOAD_DISK=s3
```

3. **Configure CORS** on your storage bucket to allow direct uploads

4. **Publish assets**:
```bash
php artisan vendor:publish --tag=laravolt-media-assets
```

5. **Use the JavaScript client**:
```html
<div id="upload-zone" class="file-drop-zone">
    <p>Drop files here or <button class="file-browse-button">Browse</button></p>
</div>

<script src="{{ asset('js/components/client-side-uploader.js') }}"></script>
<script>
const uploader = new ClientSideUploader(document.getElementById('upload-zone'), {
    onProgress: (upload, progress) => console.log(`${Math.round(progress * 100)}%`),
    onFileSuccess: (upload, response) => console.log('Uploaded:', response),
    onFileError: (upload, error) => console.error('Failed:', error),
});
</script>
```

### Client-Side Upload API Endpoints

| Method | Endpoint | Purpose |
|--------|----------|---------|
| GET | `/media/client-upload/config` | Get upload configuration |
| POST | `/media/client-upload/initiate` | Initiate upload (get presigned URL) |
| POST | `/media/client-upload/presign-part` | Get presigned URL for multipart part |
| POST | `/media/client-upload/presign-parts` | Get presigned URLs for multiple parts |
| POST | `/media/client-upload/complete-simple` | Complete simple upload |
| POST | `/media/client-upload/complete-multipart` | Complete multipart upload |
| POST | `/media/client-upload/abort` | Abort multipart upload |

### How It Works

1. **Simple Upload** (files < 100MB):
   - Client requests presigned URL from server
   - Client uploads directly to cloud storage
   - Client confirms completion with server

2. **Multipart Upload** (files >= 100MB):
   - Client initiates multipart upload
   - Client uploads parts concurrently with presigned URLs
   - Client completes multipart upload with ETags

For detailed documentation, see [CLIENT_UPLOAD_GUIDE.md](CLIENT_UPLOAD_GUIDE.md).

## Contributing

When contributing to the media package:

1. Follow PSR-12 coding standards
2. Add tests for new functionality
3. Update documentation
4. Ensure backward compatibility
5. Test with both Resumable.js and FilePond

## License

The Laravolt Media package is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).