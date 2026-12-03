<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Contracts\Console\Kernel;

abstract class TestCase extends BaseTestCase
{
    /** Delivery details every order must carry (merge into order bodies: self::DELIVERY + [...]). */
    protected const DELIVERY = ['delivery_address' => 'Hodan district, Mogadishu', 'delivery_phone' => '+252 61 234 5678'];

    public function createApplication()
    {
        $app = require __DIR__.'/../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }
}
