<?php

beforeEach(fn () => projectFixture());

it('links the manifest, icon and worker script on reader pages', function (string $url) {
    $this->get($url)->assertOk()
        ->assertSee('<link rel="manifest" href="/manifest.webmanifest">', false)
        ->assertSee('<link rel="apple-touch-icon" href="/bible-180.png">', false)
        ->assertSee('<script defer src="/pwa.js"></script>', false);
})->with(['/books/Gen/chapters/1', '/books/Gen', '/searches']);

it('has an installable manifest whose icons exist at their declared sizes', function () {
    $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);

    expect($manifest)->toMatchArray(['name' => 'Bible', 'start_url' => '/', 'scope' => '/', 'display' => 'standalone'])
        ->and(array_column($manifest['icons'], 'sizes'))->toContain('192x192', '512x512');

    foreach ($manifest['icons'] as $icon) {
        [$width, $height, $type] = getimagesize(public_path($icon['src']));

        expect("{$width}x{$height}")->toBe($icon['sizes'])
            ->and(image_type_to_mime_type($type))->toBe($icon['type']);
    }
});

it('marks up the chapter the way the offline copy looks it up', function () {
    // public/pwa.js saves `.page-current .prose`, and only when it holds a verse anchor.
    $dom = new DOMDocument;
    @$dom->loadHTML($this->get('/books/Gen/chapters/1')->getContent());

    $saved = (new DOMXPath($dom))->query(
        '//*[contains(concat(" ", @class, " "), " page-current ")]'
        .'//*[contains(concat(" ", @class, " "), " prose ")][.//*[@id="verse-1"]]'
    );

    expect($saved->length)->toBe(1);
});
