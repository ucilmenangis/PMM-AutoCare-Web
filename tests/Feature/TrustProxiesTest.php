<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cloudflare Tunnel meneruskan request dari 127.0.0.1. Header X-Forwarded-* dari
 * proxy itu harus dipercaya; header palsu dari IP lain harus diabaikan.
 */
class TrustProxiesTest extends TestCase
{
    use RefreshDatabase;

    public function test_proxy_lokal_membuat_url_https_dan_ip_forwarded(): void
    {
        $respons = $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders([
                'X-Forwarded-Proto' => 'https',
                'X-Forwarded-For' => '203.0.113.10',
            ])
            ->get('/admin/dashboard');

        $lokasi = (string) $respons->headers->get('Location');
        $this->assertStringStartsWith('https://', $lokasi);
        $this->assertStringEndsWith('/login', $lokasi);
        $this->assertSame('203.0.113.10', app('request')->ip());
    }

    public function test_header_palsu_dari_ip_lain_diabaikan(): void
    {
        $respons = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])
            ->withHeaders([
                'X-Forwarded-Proto' => 'https',
                'X-Forwarded-For' => '198.51.100.99',
            ])
            ->get('/admin/dashboard');

        $lokasi = (string) $respons->headers->get('Location');
        $this->assertStringStartsWith('http://', $lokasi);
        $this->assertStringEndsWith('/login', $lokasi);
        $this->assertSame('203.0.113.5', app('request')->ip());
    }
}
