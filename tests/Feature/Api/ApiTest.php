<?php

beforeEach(function () {
    projectFixture();
});

it('wraps successful responses in the envelope', function () {
    $this->getJson('/api/books')
        ->assertOk()
        ->assertJson(['success' => true])
        ->assertJsonStructure(['success', 'message', 'data', 'timestamp']);
});

it('returns every verse of a numbered book\'s chapter', function () {
    $this->getJson('/api/books/1John/chapters/4/verses')
        ->assertOk()
        ->assertJsonPath('data.total_verses', 21)
        ->assertJsonCount(21, 'data.verses');
});

it('returns one verse with its text', function () {
    $this->getJson('/api/books/John/chapters/3/verses/16')
        ->assertOk()
        ->assertJson(['success' => true]);

    expect(json_encode($this->getJson('/api/books/John/chapters/3/verses/16')->json('data')))->toContain('For God so loved the world');
});

it('answers unknown things with a JSON 404', function (string $uri) {
    $this->get($uri)->assertNotFound()->assertJson(['success' => false]);
})->with(['/api/books/Nope', '/api/books/John/chapters/99/verses', '/api/nope']);

it('rejects a NUL in a search with 422', function () {
    $this->get('/api/search?q='.rawurlencode("lo\0ve"))->assertStatus(422)->assertJson(['success' => false]);
});

it('finds verses and reports their verse numbers', function () {
    $results = $this->getJson('/api/search?q='.rawurlencode('God is love'))->assertOk()->json('data.results');

    expect($results)->not->toBeEmpty()
        ->and(collect($results)->firstWhere('reference', '1 John 4:8')['verse'] ?? null)->toBe(8);
});

it('returns a single verse as plain text to a third-party origin', function () {
    $this->getJson('/api/verses?refs=john.3.16', ['Origin' => 'https://reader.example'])
        ->assertOk()
        ->assertHeader('Access-Control-Allow-Origin', '*')
        ->assertJsonPath('data.translation', 'KJV')
        ->assertJsonPath('data.total_verses', 1)
        ->assertJsonPath('data.verses.0.osis_id', 'John.3.16')
        ->assertJsonPath('data.verses.0.text', fn (string $text) => str_contains($text, 'For God so loved the world') && $text === strip_tags($text));
});

it('returns verse ranges and individual verses in request order without duplicates', function () {
    $response = $this->getJson('/api/verses?refs=1John.4.8,John.3.16-18,John.3.17')
        ->assertOk()
        ->assertJsonPath('data.total_verses', 4);

    expect(array_column($response->json('data.verses'), 'osis_id'))
        ->toBe(['1John.4.8', 'John.3.16', 'John.3.17', 'John.3.18']);
});

it('rejects missing, malformed, reversed, and oversized verse requests', function (string $query) {
    $this->getJson('/api/verses'.$query)->assertUnprocessable()->assertJson(['success' => false]);
})->with(['', '?refs[]=John.3.16', '?refs=John.3.0', '?refs=John.3.18-16', '?refs=Ps.119.1-101']);

it('rejects a batch when any requested verse is absent', function () {
    $this->getJson('/api/verses?refs=John.3.16,John.3.999')->assertNotFound()->assertJson(['success' => false]);
});

it('returns a whole chapter as ordered plain-text verses', function () {
    $response = $this->getJson('/api/books/john/chapters/3', ['Origin' => 'https://reader.example'])
        ->assertOk()
        ->assertHeader('Access-Control-Allow-Origin', '*')
        ->assertJsonPath('data.translation', 'KJV')
        ->assertJsonPath('data.chapter_reference', 'John.3')
        ->assertJsonPath('data.total_verses', 36);

    $verses = $response->json('data.verses');
    expect(array_column($verses, 'verse_number'))->toBe(range(1, 36))
        ->and($verses[15])->toHaveKeys(['osis_id', 'verse_number', 'text'])
        ->not->toHaveKey('original_xml')
        ->and($verses[15]['text'])->toContain('For God so loved the world');
});

it('returns requested chapters in order and deduplicates case variants', function () {
    $response = $this->getJson('/api/chapters?refs=1john.4,John.3,1John.4')
        ->assertOk()
        ->assertJsonPath('data.translation', 'KJV')
        ->assertJsonPath('data.total_chapters', 2)
        ->assertJsonPath('data.chapters.0.total_verses', 21);

    expect(array_column($response->json('data.chapters'), 'chapter_reference'))->toBe(['1John.4', 'John.3']);
});

it('rejects invalid or oversized chapter batches', function (string $query) {
    $this->getJson('/api/chapters'.$query)->assertUnprocessable()->assertJson(['success' => false]);
})->with(['', '?refs[]=John.3', '?refs=John.3.16', '?refs=John.0', '?refs=John.1,John.2,John.3,John.4,John.5,John.6']);

it('returns a JSON 404 for missing chapters', function (string $uri) {
    $this->getJson($uri)->assertNotFound()->assertJson(['success' => false]);
})->with(['/api/books/John/chapters/999', '/api/chapters?refs=John.3,John.999']);

it('advertises chapter and verse endpoints in its capabilities', function () {
    $this->getJson('/api/capabilities')
        ->assertOk()
        ->assertJsonPath('data.translation', 'KJV')
        ->assertJsonPath('data.endpoints.chapter', '/api/books/{bookOsisId}/chapters/{chapterNumber}')
        ->assertJsonPath('data.endpoints.verse_batch', '/api/verses?refs={refs}');
});

it('adds verse HTML markup without changing the plain text', function () {
    $with = $this->getJson('/api/verses?refs=John.3.16,Gen.1.2&markup=1')->assertOk()->json('data.verses');
    $without = $this->getJson('/api/verses?refs=John.3.16,Gen.1.2&markup=0')->assertOk()->json('data.verses');

    expect($with[0]['markup'])->toContain('<span class="text-red-600')
        ->and($with[1]['markup'])->toContain('<em')
        ->and(array_column($with, 'text'))->toBe(array_column($without, 'text'))
        ->and($without[0])->not->toHaveKey('markup');
});

it('includes markup in single and grouped chapter responses when requested', function () {
    $chapter = $this->getJson('/api/books/John/chapters/3?markup=true')->assertOk()->json('data.verses');
    $batch = $this->getJson('/api/chapters?refs=John.3,1John.4&markup=1')->assertOk()->json('data.chapters');

    expect($chapter[15]['markup'])->toContain('<span class="text-red-600')
        ->and($batch[0]['verses'])->toBe($chapter);

    $plain = $this->getJson('/api/books/John/chapters/3')->assertOk()->json('data.verses.15');
    expect($plain)->not->toHaveKey('markup')
        ->and($plain['text'])->toBe($chapter[15]['text']);
});

it('rejects an invalid markup flag', function (string $url) {
    $this->getJson($url)->assertUnprocessable()->assertJsonValidationErrors('markup');
})->with([
    '/api/books/John/chapters/3?markup=html',
    '/api/chapters?refs=John.3&markup[]=1',
    '/api/verses?refs=John.3.16&markup=2',
]);

it('accepts shorthand book names in verse batches and returns canonical IDs', function () {
    $response = $this->getJson('/api/verses?refs=jn.3.16,1%20Jn.4.8,John.3.16&markup=1')
        ->assertOk()
        ->assertJsonPath('data.total_verses', 2)
        ->assertJsonPath('data.verses.0.book_osis_id', 'John');

    expect(array_column($response->json('data.verses'), 'osis_id'))->toBe(['John.3.16', '1John.4.8']);
});

it('deduplicates chapter aliases and accepts names with spaces', function () {
    $response = $this->getJson('/api/chapters?refs=1%20John.4,Jn.3,John.3')
        ->assertOk()
        ->assertJsonPath('data.total_chapters', 2);

    expect(array_column($response->json('data.chapters'), 'chapter_reference'))->toBe(['1John.4', 'John.3']);
});

it('accepts shorthand in nested API routes', function (string $uri, string $path, mixed $value) {
    $this->getJson($uri)->assertOk()->assertJsonPath($path, $value);
})->with([
    ['/api/books/Jn', 'data.book.osis_id', 'John'],
    ['/api/books/Jn/chapters', 'data.0.osis_ref', 'John.3'],
    ['/api/books/Jn/chapters/3', 'data.chapter_reference', 'John.3'],
    ['/api/books/Jn/chapters/3/verses', 'data.chapter_reference', 'John.3'],
    ['/api/books/Jn/chapters/3/verses/16', 'data.verse.osis_id', 'John.3.16'],
]);

it('does not guess an unknown shorthand book name', function () {
    $this->getJson('/api/verses?refs=Jxx.3.16')->assertNotFound()->assertJson(['success' => false]);
});
