<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Laravel\Fortify\Features;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Hentikan test sebelum migrasi apa pun bila koneksinya bukan SQLite in-memory.
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $connection = $app['config']->get('database.default');
        $database = $app['config']->get("database.connections.{$connection}.database");
        $url = $app['config']->get("database.connections.{$connection}.url");

        if ($connection !== 'sqlite' || $database !== ':memory:' || filled($url)) {
            throw new RuntimeException('Test hanya boleh berjalan di SQLite in-memory.');
        }

        return $app;
    }

    /**
     * Tidak ada permintaan HTTP keluar yang sungguhan dari test (mis. ke Gotenberg); pakai Http::fake().
     */
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
