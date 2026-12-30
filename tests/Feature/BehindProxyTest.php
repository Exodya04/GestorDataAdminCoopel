<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class BehindProxyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/_proxy', fn () => ['url' => url('/escaner'), 'ip' => request()->ip()]);
    }

    public function test_links_use_https_and_the_real_client_ip_behind_the_proxy(): void
    {
        $this->get('http://scanner.example.com/_proxy', [
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-For' => '203.0.113.7',
        ])->assertExactJson(['url' => 'https://scanner.example.com/escaner', 'ip' => '203.0.113.7']);
    }

    public function test_direct_access_keeps_http(): void
    {
        $this->get('http://172.10.30.15:3404/_proxy')
            ->assertJsonPath('url', 'http://172.10.30.15:3404/escaner');
    }

    public function test_forwarded_host_is_ignored(): void
    {
        $this->get('http://scanner.example.com/_proxy', ['X-Forwarded-Host' => 'malicioso.example'])
            ->assertJsonPath('url', 'http://scanner.example.com/escaner');
    }
}
