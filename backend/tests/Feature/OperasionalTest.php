<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

test('/up 200 bila aplikasi & database sehat', function () {
    $this->get('/up')->assertOk();
});

test('/up 500 bila database tidak bisa dihubungi (TEST-129, AC-112-1)', function () {
    config([
        'database.connections.mati' => [...config('database.connections.pgsql'), 'port' => 1, 'connect_timeout' => 1],
        'database.default' => 'mati',
    ]);
    DB::purge('mati');

    $this->get('/up')->assertStatus(500);
});

test('id request dari Nginx dicantumkan di konteks log (NFR-O02)', function () {
    $this->withHeader('X-Request-Id', '3f2a9c1e7b6d4e5fa0b1c2d3e4f5a6b7')->getJson('/api/user')->assertUnauthorized();

    expect(Log::sharedContext())->toMatchArray(['request_id' => '3f2a9c1e7b6d4e5fa0b1c2d3e4f5a6b7']);
});

test('id request dengan format aneh tidak masuk log', function (string $id) {
    $this->withHeader('X-Request-Id', $id)->getJson('/api/user')->assertUnauthorized();

    expect(Log::sharedContext())->not->toHaveKey('request_id');
})->with(['pendek', "abc123def456\nPALSU", str_repeat('a', 65)]);

test('tamu tanpa header Accept JSON tetap mendapat 401 JSON, bukan 500 (redirect ke login)', function () {
    $this->get('/api/user')
        ->assertUnauthorized()
        ->assertExactJson(['message' => 'Unauthenticated.']);
});
