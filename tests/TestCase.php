<?php

namespace Platform\Webshop\Tests;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as BaseTestCase;
use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolResult;
use Platform\Core\Models\User;
use Platform\Webshop\WebshopServiceProvider;

/**
 * Basis der Testbasis dieses Moduls – nach dem Muster von PausePlus.
 *
 * Nacktes Laravel (Testbench) auf SQLite im Arbeitsspeicher, mit den ECHTEN
 * Migrationen. Der ServiceProvider wird nicht registriert (Routen und
 * Plattform-Anbindung braucht hier niemand); nur die Config wird geladen.
 */
abstract class TestCase extends BaseTestCase
{
    /**
     * Fester Zeitpunkt für die ganze Suite – vor der HERA (31.01.2027) und vor
     * ihrem Bestellschluss (25.01.2027), damit "anstehend" auch anstehend heißt.
     */
    protected const JETZT = '2026-12-01 10:00:00';

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/Stubs/PlatformCore.php';

        parent::setUpBeforeClass();
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.connections.testing.foreign_key_constraints', true);
        $app['config']->set('app.timezone', 'Europe/Berlin');
        $app['config']->set('app.key', 'base64:' . base64_encode(str_repeat('k', 32)));
        $app['config']->set('webshop', require __DIR__ . '/../config/webshop.php');
    }

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(self::JETZT);
        Carbon::setTestNow(self::JETZT);

        DB::statement('PRAGMA foreign_keys = ON');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    protected function defineDatabaseMigrations(): void
    {
        Schema::create('teams', function (Blueprint $t) {
            $t->id();
            $t->string('name')->nullable();
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name')->nullable();
            $t->timestamps();
        });

        DB::table('teams')->insert([['id' => 1, 'name' => 'CULINARIA'], ['id' => 2, 'name' => 'Fremdes Haus']]);
        DB::table('users')->insert(['id' => 1, 'name' => 'Tester']);

        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
    }

    /** Ein Werkzeug im Team $teamId ausführen, wie es der MCP-Server täte. */
    protected function tool(string $name, array $args = [], int $teamId = 1): ToolResult
    {
        foreach (WebshopServiceProvider::tools() as $tool) {
            if ($tool->getName() === $name) {
                return $tool->execute($args, new ToolContext(User::find(1), (object) ['id' => $teamId]));
            }
        }

        $this->fail("Werkzeug {$name} gibt es nicht.");
    }

    /** Wie tool(), aber der Aufruf muss gelingen. */
    protected function ok(string $name, array $args = [], int $teamId = 1): mixed
    {
        $r = $this->tool($name, $args, $teamId);
        $this->assertTrue($r->success, "{$name} schlug fehl: [{$r->errorCode}] {$r->error}");

        return $r->data;
    }
}
