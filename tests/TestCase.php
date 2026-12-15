<?php

namespace Tests;

use App\Support\Icg\IcgFalso;
use App\Support\Icg\IcgGateway;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected IcgFalso $icg;

    protected function setUp(): void
    {
        parent::setUp();

        // Las pruebas no dependen de haber compilado el frontend.
        $this->withoutVite();

        // Las pruebas nunca tocan el ICG real (CLAUDE.md): siempre el doble en memoria.
        $this->app->instance(IcgGateway::class, $this->icg = new IcgFalso);
    }
}
