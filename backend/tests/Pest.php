<?php

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\ExcelFixture;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(LazilyRefreshDatabase::class)
    // Test client Laravel diam-diam mengirim "Accept-Language: en-us"; tiru frontend
    // yang selalu mengirim bahasa UI (default Indonesia). Bisa ditimpa per test.
    ->beforeEach(fn () => $this->withHeader('Accept-Language', 'id'))
    // File Excel dummy dari fixture tidak boleh tertinggal di disk
    ->afterEach(fn () => ExcelFixture::hapusSemua())
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

// Tiru request berikutnya dari browser: kirim cookie sesi dari respons
// sebelumnya dan buang user yang di-cache guard selama test berjalan,
// sehingga user benar-benar dimuat ulang dari sesi & database.
function lanjutkanSesi(TestResponse $response): void
{
    $cookie = $response->getCookie(config('session.cookie'));

    auth()->forgetGuards();
    test()->withCookie($cookie->getName(), $cookie->getValue());
}
