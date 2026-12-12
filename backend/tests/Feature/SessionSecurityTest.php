<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SessionSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_session_cookie_is_http_only_same_site_lax_and_secure_when_configured(): void
    {
        config([
            'session.secure' => true,
            'session.http_only' => true,
            'session.same_site' => 'lax',
        ]);

        $response = $this->getJson('/api/auth/session')->assertOk();
        $cookies = collect($response->headers->getCookies())->keyBy(fn ($cookie) => $cookie->getName());
        $sessionCookie = $cookies->get(config('session.cookie'));
        $csrfCookie = $cookies->get('XSRF-TOKEN');

        $this->assertNotNull($sessionCookie, 'Laravel should issue its server session cookie.');
        $this->assertTrue($sessionCookie->isHttpOnly());
        $this->assertTrue($sessionCookie->isSecure());
        $this->assertSame('lax', strtolower((string) $sessionCookie->getSameSite()));

        $this->assertNotNull($csrfCookie, 'Laravel should issue the Angular-readable CSRF cookie.');
        $this->assertFalse($csrfCookie->isHttpOnly());
        $this->assertTrue($csrfCookie->isSecure());
        $this->assertSame('lax', strtolower((string) $csrfCookie->getSameSite()));
    }

    public function test_session_manager_encrypts_session_data_before_database_storage(): void
    {
        config(['session.driver' => 'database', 'session.encrypt' => true]);
        $manager = app('session');
        $manager->forgetDrivers();
        $session = $manager->driver();
        $session->start();
        $session->put('private_marker', 'sensitive session value');
        $session->save();

        $payload = \Illuminate\Support\Facades\DB::table(config('session.table'))
            ->where('id', $session->getId())
            ->value('payload');

        $this->assertNotNull($payload, 'The session should be persisted by the database driver.');
        $stored = base64_decode($payload, true);
        $this->assertNotFalse($stored);
        $this->assertStringNotContainsString('private_marker', $stored);
        $this->assertStringNotContainsString('sensitive session value', $stored);
    }
}
