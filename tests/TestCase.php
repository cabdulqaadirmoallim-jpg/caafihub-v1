<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeSupabase;

abstract class TestCase extends BaseTestCase
{
    /** Delivery details every order must carry (merge into order bodies: self::DELIVERY + [...]). */
    protected const DELIVERY = ['delivery_address' => 'Hodan district, Mogadishu', 'delivery_phone' => '+252 61 234 5678'];

    /** Fake Supabase Auth for this test (accounts, sessions, signing keys). */
    protected FakeSupabase $supabase;

    public function createApplication()
    {
        $app = require __DIR__.'/../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'caafihub.supabase.url' => FakeSupabase::URL,
            'caafihub.supabase.anon_key' => FakeSupabase::ANON,
            'caafihub.supabase.service_role_key' => FakeSupabase::SERVICE,
        ]);
        $this->supabase = new FakeSupabase();
        Http::preventStrayRequests();
        Http::fake([FakeSupabase::URL . '/*' => fn ($request) => $this->supabase->handle($request)]);
    }
}
