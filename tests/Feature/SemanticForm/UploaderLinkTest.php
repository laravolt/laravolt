<?php

declare(strict_types=1);

namespace Laravolt\Tests\Feature\SemanticForm;

use Laravolt\SemanticForm\Elements\Uploader;
use Laravolt\Tests\AppTestCase;

class UploaderLinkTest extends AppTestCase
{
    public function test_files_only_link_to_web_addresses(): void
    {
        foreach (['javascript://a%0arun()', 'JavaScript://a%0arun()', 'data://text/html,run()', 'vbscript://a%0arun()', 'file://host/a.pdf'] as $value) {
            $field = (new Uploader('files'))->value([$value, '/storage/b.pdf']);
            $files = html_entity_decode($field->render());

            $this->assertSame(1, substr_count($field->displayValue(), '<a '), $value);
            $this->assertStringContainsString('b.pdf', $files);
            $this->assertStringNotContainsString(str_replace('/', '\/', $value), $files);
        }

        // Browsers ignore spaces and tabs in front of, and tabs inside, an address.
        foreach ([' javascript:run()', "\tjavascript://a%0arun()", "java\tscript://a%0arun()", 'javascript:run()', 'javascript&colon;run()', '/storage/1/a.pdf', 'storage/1/a.pdf'] as $value) {
            preg_match('/href=["\'](.*?)["\']/', (new Uploader('files'))->value([$value])->displayValue(), $link);

            $this->assertStringStartsWith('http://localhost/', $link[1]);
        }
    }

    public function test_the_server_does_not_open_the_address_of_a_file(): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $timeout = ini_set('default_socket_timeout', '1');

        try {
            (new Uploader('files'))->value(['http://'.stream_socket_get_name($server, false).'/a.pdf'])->render();

            $this->assertFalse(@stream_socket_accept($server, 0));
        } finally {
            ini_set('default_socket_timeout', (string) $timeout);
            fclose($server);
        }
    }

    public function test_the_type_of_a_file_comes_from_its_name(): void
    {
        foreach (['/a.webp' => 'image/webp', 'https://cdn.test/a.PNG?v=2' => 'image/png', '/a.mp4' => 'video/mp4', '/a' => 'application/octet-stream'] as $address => $type) {
            $files = html_entity_decode((new Uploader('files'))->value([$address])->render());

            $this->assertStringContainsString('"type":'.json_encode($type), $files);
        }
    }

    public function test_the_size_of_a_public_file_is_shown(): void
    {
        $file = public_path('uploader-size.pdf');
        file_put_contents($file, '12345');

        try {
            $files = html_entity_decode((new Uploader('files'))->value(['/uploader-size.pdf', '/../composer.json'])->render());
        } finally {
            unlink($file);
        }

        $this->assertStringContainsString('"size":5,"type":"application\/pdf"', $files);
        $this->assertStringContainsString('"size":0', $files);
    }
}
