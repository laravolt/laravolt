<?php

declare(strict_types=1);

use Laravolt\Platform\Services\SvgSanitizer;

it('keeps drawings and drops everything a browser reads as HTML', function (string $svg): void {
    $clean = (string) (new SvgSanitizer)->sanitize($svg);

    expect($clean)->toContain('<rect')
        ->and(Dom\HTMLDocument::createFromString($clean, LIBXML_NOERROR)->getElementsByTagName('b')->length)->toBe(0);
})->with([
    'comment' => '<svg xmlns="http://www.w3.org/2000/svg"><!--><b>text</b>--><rect width="1"/></svg>',
    'cdata' => '<svg xmlns="http://www.w3.org/2000/svg"><title><style><![CDATA[</style><b>text</b>]]></style></title><rect width="1"/></svg>',
]);

it('keeps the title of a logo', function (): void {
    expect((string) (new SvgSanitizer)->sanitize('<svg xmlns="http://www.w3.org/2000/svg"><title>A &amp; B</title><rect width="1"/></svg>'))
        ->toContain('<title>A &amp; B</title>');
});
