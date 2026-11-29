<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUpTraits()
    {
        // Se ejecuta ANTES de RefreshDatabase: impide tocar jamás una BD real por accidente
        if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException(
                'Seguridad de Tests: PHPUnit debe ejecutarse exclusivamente contra sqlite (:memory:). Ejecuta primero php artisan config:clear.'
            );
        }

        // Blindaje global de Redis: redirigir siempre el store 'redis' a memoria ('array') en todos los tests
        // para que PublicResponseCache jamás contamine la memoria RAM de Redis en servidores de producción
        config([
            'cache.default'      => 'array',
            'cache.stores.redis' => [
                'driver'    => 'array',
                'serialize' => false,
            ],
        ]);
        \Illuminate\Support\Facades\Cache::purge('redis');

        return parent::setUpTraits();
    }
}
