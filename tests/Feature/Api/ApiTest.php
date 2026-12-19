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
