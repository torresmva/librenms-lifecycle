<?php

namespace EolNetwork\LibreNMS\Tests\Unit;

use EolNetwork\LibreNMS\EolNetworkServiceProvider;
use Illuminate\Console\Scheduling\EventMutex;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Console\Scheduling\SchedulingMutex;
use Illuminate\Container\Container;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Stubs/Plugin.php';

class ScheduleTest extends TestCase
{
    protected function tearDown(): void
    {
        Container::setInstance(null);
    }

    /** Under systemd, LibreNMS's scheduler unit stops background commands when schedule:run exits. */
    public function test_the_sync_is_scheduled_in_the_foreground(): void
    {
        $app = new class extends Container
        {
            public function runningInConsole(): bool
            {
                return true;
            }
        };
        Container::setInstance($app);
        $app->instance(PluginManagerInterface::class, $this->createStub(PluginManagerInterface::class));
        $app->instance(EventMutex::class, $this->createStub(EventMutex::class));
        $app->instance(SchedulingMutex::class, $this->createStub(SchedulingMutex::class));

        (new EolNetworkServiceProvider($app))->boot();
        $sync = $app->make(Schedule::class)->events()[0];

        $this->assertStringContainsString('eol-network:sync --if-due', $sync->command);
        $this->assertFalse($sync->runInBackground);
        $this->assertSame('eol-network/sync', $sync->mutexName());
    }
}
