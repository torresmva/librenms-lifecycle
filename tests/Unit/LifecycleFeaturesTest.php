<?php

namespace EolNetwork\LibreNMS\Tests\Unit;

use EolNetwork\LibreNMS\Support\DeviceLifecycle;
use EolNetwork\LibreNMS\Support\DeviceList;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

/** The device list filters, the alert table and the alert rules, against in-memory SQLite. */
class LifecycleFeaturesTest extends TestCase
{
    private Capsule $db;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is not installed: these tests run against in-memory SQLite');
        }
        $this->db = new Capsule;
        $this->db->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $this->db->setAsGlobal();
        $this->db->bootEloquent();
        $app = new Container;
        $app->instance('db', $this->db->getDatabaseManager());
        $app->bind('db.schema', fn () => $this->db->schema());
        $app->instance('cache', new class
        {
            public array $items = [];

            public function get($k, $d = null) { return $this->items[$k] ?? $d; }

            public function forever($k, $v) { $this->items[$k] = $v; }

            public function forget($k) { unset($this->items[$k]); }
        });
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($app);
        foreach (glob(__DIR__ . '/../../database/migrations/*.php') as $f) {
            (require $f)->up();
        }
        // the LibreNMS core table the rules go into (only the columns the plugin writes)
        $this->db->schema()->create('alert_rules', function ($t) {
            $t->increments('id');
            $t->string('severity');
            $t->string('extra');
            $t->boolean('disabled');
            $t->string('name')->unique();
            $t->text('query');
            $t->text('builder');
            $t->boolean('invert_map')->default(false);
            $t->text('notes')->nullable();
        });
    }

    private static function device(int $id, string $status, ?string $eos, ?string $ldos, array $extra = []): object
    {
        return (object) ($extra + [
            'device_id' => $id, 'hostname' => "10.0.0.$id", 'sysName' => null, 'display' => null, 'location' => null, 'serial' => "SN$id",
            'hardware' => 'X', 'vendor_slug' => 'cisco', 'product_id' => "P$id", 'eol_status' => $status,
            'end_of_sale_date' => $eos, 'last_date_of_support' => $ldos, 'kev_exposed' => 0, 'kev_count' => 0, 'plan' => null,
        ]);
    }

    public function test_filters_fall_back_to_defaults_for_anything_malformed(): void
    {
        $f = DeviceList::filters(['scope' => ['x'], 'plan' => 'bogus', 'window' => '7', 'milestone' => 'nope', 'asof' => '2027-13-45', 'q' => str_repeat('a', 500)]);
        $this->assertSame('attention', $f['scope']);
        $this->assertSame('', $f['plan']);
        $this->assertSame('18', $f['window']);
        $this->assertSame('support', $f['milestone']);
        $this->assertSame(Carbon::today()->addYear()->toDateString(), $f['asof']);
        $this->assertSame(191, mb_strlen($f['q']));

        $f = DeviceList::filters(['scope' => 'as_of', 'milestone' => 'sale', 'asof' => '2027-06-30', 'window' => '36']);
        $this->assertSame(['as_of', 'sale', '2027-06-30', '36'], [$f['scope'], $f['milestone'], $f['asof'], $f['window']]);
    }

    public function test_as_of_lists_devices_whose_milestone_falls_on_or_before_the_date(): void
    {
        $rows = collect([
            self::device(1, 'past_support', '2016-10-30', '2021-10-31'),
            self::device(2, 'past_sale', '2024-06-15', '2027-06-30'),
            self::device(3, 'past_sale', '2025-09-29', '2030-09-29'),
            self::device(4, 'current', null, null),
        ]);
        $ids = fn ($f) => DeviceList::filter($rows, DeviceList::filters($f))->pluck('device_id')->all();

        $this->assertSame([1, 2], $ids(['scope' => 'as_of', 'milestone' => 'support', 'asof' => '2027-06-30']));
        $this->assertSame([1, 2, 3], $ids(['scope' => 'as_of', 'milestone' => 'sale', 'asof' => '2026-01-01']));
        $this->assertSame([3], $ids(['scope' => 'all', 'q' => 'sn3']), 'search covers the serial');
    }

    public function test_the_alert_table_holds_only_confirmed_devices_with_their_plan(): void
    {
        $n = DeviceLifecycle::refresh(collect([
            self::device(1, 'past_support', '2016-10-30', '2021-10-31 00:00:00', ['kev_exposed' => 1, 'kev_count' => 36, 'plan' => (object) ['decision' => 'replace', 'target_date' => '2027-06-30']]),
            self::device(2, 'current', null, '2032-01-13', ['kev_exposed' => 0, 'kev_count' => 5]),
            self::device(3, 'unmatched', null, null),
            self::device(4, 'possible', null, '2020-01-01'),
        ]));

        $this->assertSame(2, $n, 'no row for devices without confirmed lifecycle data');
        $rows = $this->db->table('eol_network_device_lifecycle')->orderBy('device_id')->get();
        $this->assertSame(['2021-10-31', 36, 'replace', '2027-06-30'], [$rows[0]->end_of_support_date, (int) $rows[0]->kev_count, $rows[0]->plan_decision, $rows[0]->plan_target_date]);
        $this->assertSame([0, null], [(int) $rows[1]->kev_count, $rows[1]->plan_decision], 'KEV only counts when exposed');

        DeviceLifecycle::refresh(collect([self::device(2, 'current', null, '2032-01-13')]));
        $this->assertSame([2], $this->db->table('eol_network_device_lifecycle')->pluck('device_id')->map(fn ($v) => (int) $v)->all(), 'a refresh replaces the table');
    }

    public function test_the_alert_table_sees_plans_even_when_plans_are_turned_off(): void
    {
        // a past-support model with a plan: the refresh must carry the plan whatever the plans setting
        $this->db->schema()->create('devices', function ($t) {
            $t->increments('device_id');
            $t->string('hostname');
            $t->string('sysName')->nullable();
            $t->string('display')->nullable();
            $t->string('os');
            $t->text('hardware')->nullable();
            $t->string('serial')->nullable();
            $t->boolean('status')->default(true);
            $t->boolean('disabled')->default(false);
            $t->unsignedInteger('location_id')->nullable();
        });
        $this->db->schema()->create('locations', function ($t) {
            $t->increments('id');
            $t->string('location');
        });
        $this->db->table('devices')->insert(['hostname' => '10.0.0.1', 'os' => 'ios', 'hardware' => 'WS-C3560X-24P-S']);
        $model = $this->db->table('eol_network_models')->insertGetId(['os' => 'ios', 'hardware' => 'WS-C3560X-24P-S', 'matched' => 1, 'confidence' => 'exact',
            'vendor_slug' => 'cisco', 'product_id' => 'WS-C3560X-24P-S', 'matched_at' => '2026-12-19 00:00:00']);
        $this->db->table('eol_network_products')->insert(['vendor_slug' => 'cisco', 'product_id' => 'WS-C3560X-24P-S',
            'end_of_sale_date' => '2016-10-30', 'last_date_of_support' => '2021-10-31']);
        $this->db->table('eol_network_plans')->insert(['model_id' => $model, 'decision' => 'retire']);

        DeviceLifecycle::refreshIfStale(['exact', 'prefix']);

        $row = $this->db->table('eol_network_device_lifecycle')->first();
        $this->assertSame(['past_support', 'retire'], [$row->status, $row->plan_decision]);
    }

    public function test_alert_rules_are_added_once_and_disabled(): void
    {
        $this->assertSame(3, DeviceLifecycle::createRules());
        $this->assertSame(0, DeviceLifecycle::createRules(), 'running it again adds nothing');

        $rules = $this->db->table('alert_rules')->get();
        $this->assertCount(3, $rules);
        foreach ($rules as $r) {
            $this->assertSame(1, (int) $r->disabled);
            $this->assertStringStartsWith('SELECT devices.*, l.status AS eol_status', $r->query);
            $this->assertStringContainsString(' FROM devices INNER JOIN eol_network_device_lifecycle l ON l.device_id = devices.device_id WHERE devices.device_id = ? AND ', $r->query);
            $this->assertTrue(json_decode($r->extra, true)['options']['override_query']);
        }
        $this->assertEqualsCanonicalizing(array_keys(DeviceLifecycle::RULES), DeviceLifecycle::existingRules());
    }
}
