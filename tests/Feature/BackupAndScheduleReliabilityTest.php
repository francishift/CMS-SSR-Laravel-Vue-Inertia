<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * Pruebas de regresión para la programación de tareas cron y resiliencia de copias de seguridad.
 */
class BackupAndScheduleReliabilityTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function configuracion_de_backup_excluye_caches_regenerables_y_activa_reintentos(): void
    {
        $excludes = config('backup.backup.source.files.exclude', []);

        $this->assertContains(storage_path('app/public/cache'), $excludes);
        $this->assertContains(base_path('bootstrap/ssr'), $excludes);
        $this->assertGreaterThanOrEqual(3, (int) config('backup.backup.tries'));
        $this->assertGreaterThanOrEqual(10, (int) config('backup.backup.retry_delay'));
        $this->assertGreaterThanOrEqual(3, (int) config('backup.cleanup.tries'));

        // Verificar que el helper estático de memoria mínima de consola eleva un límite bajo de 128M a 512M
        $originalLimit = ini_get('memory_limit');
        try {
            @ini_set('memory_limit', '128M');
            \App\Providers\GoogleDriveServiceProvider::elevarMemoriaMinimaConsola(512 * 1024 * 1024);
            $this->assertSame('512M', ini_get('memory_limit'));
        } finally {
            if ($originalLimit !== false && $originalLimit !== '') {
                @ini_set('memory_limit', (string) $originalLimit);
            }
        }
    }

    #[Test]
    public function tarea_programada_activitylog_clean_usa_bandera_force_sin_valor_y_purga_correctamente(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($e) => $e->description === 'Purgar registros antiguos de activity_log según clean_after_days');

        $this->assertNotNull($event);
        $this->assertStringContainsString('activitylog:clean --force', (string) $event->command);
        $this->assertStringNotContainsString('--force=', (string) $event->command);

        // Insertar un evento antiguo (superando clean_after_days) y verificar que el comando se ejecuta sin error
        $oldDays = max(1, (int) config('activitylog.delete_records_older_than_days', 180)) + 5;
        $oldActivity = Activity::create([
            'log_name'    => 'default',
            'description' => 'Evento antiguo para purgado programado',
        ]);
        Activity::whereKey($oldActivity->id)->update([
            'created_at' => now()->subDays($oldDays),
            'updated_at' => now()->subDays($oldDays),
        ]);

        $this->artisan('activitylog:clean --force')->assertExitCode(0);
        $this->assertDatabaseMissing('activity_log', ['id' => $oldActivity->id]);
    }
}
