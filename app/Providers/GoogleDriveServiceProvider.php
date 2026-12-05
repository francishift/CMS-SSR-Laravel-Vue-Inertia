<?php

namespace App\Providers;

use Google\Client;
use Google\Service\Drive;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use League\Flysystem\Filesystem;
use Masbug\Flysystem\GoogleDriveAdapter;

/**
 * Service Provider para registrar el driver de Google Drive en el sistema de archivos de Laravel.
 */
class GoogleDriveServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Storage::extend('google', function ($app, $config) {
            // El cron CLI de Plesk arranca con 128M por defecto y GoogleDriveAdapter sube bloques de 100 MB;
            // asegurar al menos 512M en consola evita fallos al transmitir archivos grandes.
            if ($app->runningInConsole() && !$app->runningUnitTests()) {
                GoogleDriveServiceProvider::elevarMemoriaMinimaConsola(512 * 1024 * 1024);
            }

            $client = new Client();
            $client->setClientId($config['clientId']);
            $client->setClientSecret($config['clientSecret']);
            // Reintentos automáticos con backoff exponencial ante microcortes o errores 5xx de Google API
            $client->setConfig('retry', ['retries' => 3]);
            $client->setHttpClient(new GuzzleClient([
                'connect_timeout' => 30,
                'timeout'         => 300,
            ]));
            $client->refreshToken($config['refreshToken']);

            $service = new Drive($client);

            $options = [
                'useHasDir'         => true,
                'supportsAllDrives' => true,
                'sharedFolderId'    => $config['folderId'] ?? null,
            ];
            $adapter = new GoogleDriveAdapter($service, null, $options);
            $driver = new Filesystem($adapter);

            return new FilesystemAdapter($driver, $adapter, $config);
        });
    }

    /**
     * Eleva el memory_limit de PHP CLI únicamente si el valor actual es inferior al umbral indicado.
     */
    public static function elevarMemoriaMinimaConsola(int $minBytes): void
    {
        $raw = trim((string) ini_get('memory_limit'));
        if ($raw === '-1' || $raw === '') {
            return;
        }

        $unit = strtolower(substr($raw, -1));
        $num = (int) $raw;
        $currentBytes = match ($unit) {
            'g' => $num * 1024 * 1024 * 1024,
            'm' => $num * 1024 * 1024,
            'k' => $num * 1024,
            default => $num,
        };

        if ($currentBytes > 0 && $currentBytes < $minBytes) {
            @ini_set('memory_limit', (int) ceil($minBytes / (1024 * 1024)) . 'M');
        }
    }
}
