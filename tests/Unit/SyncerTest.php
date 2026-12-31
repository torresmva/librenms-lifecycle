<?php

namespace EolNetwork\LibreNMS\Tests\Unit;

use EolNetwork\LibreNMS\Api\EolApiException;
use EolNetwork\LibreNMS\Api\EolClient;
use EolNetwork\LibreNMS\Models\EolModel;
use EolNetwork\LibreNMS\Models\EolPlan;
use EolNetwork\LibreNMS\Models\EolRun;
use EolNetwork\LibreNMS\Sync\Syncer;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

/** Sync runs against in-memory SQLite and a fake API client: no network, no quota. */
class SyncerTest extends TestCase
{
    private Capsule $db;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is not installed: the sync tests run against in-memory SQLite');
        }
        $this->db = new Capsule;
        $this->db->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $this->db->setAsGlobal();
        $this->db->bootEloquent();
        $app = new Container;
        $app->instance('db', $this->db->getDatabaseManager());
        $app->bind('db.schema', fn () => $this->db->schema());
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($app);
        foreach (glob(__DIR__ . '/../../database/migrations/*.php') as $f) {
            (require $f)->up();
        }
        $this->db->schema()->create('devices', function ($t) {
            $t->increments('device_id');
            $t->string('os');
            $t->text('hardware')->nullable();
        });
        $this->db->schema()->create('entPhysical', function ($t) {
            $t->integer('device_id');
            $t->integer('entPhysicalIndex');
            $t->string('entPhysicalClass');
            $t->string('entPhysicalModelName')->nullable();
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
    }

    private function devices(array $hardware, string $os = 'ios'): void
    {
        foreach ($hardware as $h) {
            $this->db->table('devices')->insert(['os' => $os, 'hardware' => $h]);
        }
    }

    /** @param callable(array, int): array $answer receives the queries and the call number */
    private function syncer(callable $answer, int $budget = 5000, int $maxSeconds = 0): Syncer
    {
        $client = new class($answer) extends EolClient
        {
            public int $calls = 0;

            public function __construct(private $answer)
            {
                parent::__construct('k');
            }

            public function match(array $queries): array
            {
                return ($this->answer)($queries, ++$this->calls);
            }

            public function kevLookup(array $products): array
            {
                return array_map(fn () => ['found' => false], $products);
            }
        };

        return new Syncer($client, 7, $budget, maxSeconds: $maxSeconds);
    }

    private static function exact(array $q): array
    {
        return ['matched' => true, 'confidence' => 'exact', 'match' => ['vendor_slug' => 'cisco', 'product_id' => $q['q'], 'product_type' => 'switch', 'url' => 'https://eol.network/cisco/' . $q['q']]];
    }

    /** An API where every call takes $seconds. */
    private function slow(int $seconds, callable $answer): callable
    {
        Carbon::setTestNow('2026-06-15 12:00:00');

        return function ($queries) use ($seconds, $answer) {
            Carbon::setTestNow(Carbon::now()->addSeconds($seconds));

            return array_map($answer, $queries);
        };
    }

    public function test_a_scheduled_sync_starts_no_new_lookups_after_its_time_limit(): void
    {
        $this->devices(array_map(fn ($i) => "WS-C3560-$i", range(1, 250))); // three batches of up to 100

        $run = $this->syncer($this->slow(25, fn ($q) => self::exact($q)), 5000, 45)->run('schedule');

        $this->assertSame(['partial', 2, 200], [$run->status, $run->api_calls, $run->models_matched]); // calls at 0 s and 25 s
        $this->assertSame(50, EolModel::whereNull('matched_at')->count(), 'the third batch stays due');
        $this->assertStringContainsString('stopped after 45 s', $run->message);
    }

    /** A weak first answer is only saved after its second query, so stopping must still send that one. */
    public function test_models_already_asked_get_their_second_query_at_the_time_limit(): void
    {
        foreach (range(1, 150) as $i) {
            $this->devices(["ABC $i switch"]);
            $this->db->table('entPhysical')->insert(['device_id' => $i, 'entPhysicalIndex' => 1, 'entPhysicalClass' => 'chassis', 'entPhysicalModelName' => "ABC-$i-X"]);
        }
        $family = fn ($q) => ['matched' => true, 'confidence' => 'family', 'match' => ['vendor_slug' => 'acme', 'product_id' => 'ABC', 'product_type' => 'switch']];

        $run = $this->syncer($this->slow(50, $family), 5000, 45)->run('schedule');

        $this->assertSame(100, EolModel::whereNotNull('matched_at')->count(), 'the first batch got both queries and was saved');
        $this->assertSame(50, EolModel::whereNull('matched_at')->count(), 'the second batch was never asked');
        $this->assertSame(2, $run->api_calls);
    }

    public function test_finished_batches_survive_a_later_api_error(): void
    {
        $this->devices(array_map(fn ($i) => "WS-C3560-$i", range(1, 150)));
        $run = $this->syncer(function ($queries, $call) {
            if ($call === 2) {
                throw new EolApiException('server error', 'http_500');
            }

            return array_map(fn ($q) => self::exact($q), $queries);
        })->run('cli');

        $this->assertSame('partial', $run->status);
        $this->assertSame(100, EolModel::whereNotNull('matched_at')->count());
        $this->assertSame(50, EolModel::whereNull('matched_at')->count(), 'unanswered models stay due');
        $this->assertSame(150, $run->api_items, 'the failed call counts too: the server may have billed it');
    }

    public function test_a_weak_first_answer_is_not_saved_until_the_second_query_runs(): void
    {
        $this->devices(['ABC 123 switch']);
        $this->db->table('entPhysical')->insert(['device_id' => 1, 'entPhysicalIndex' => 1, 'entPhysicalClass' => 'chassis', 'entPhysicalModelName' => 'ABC-123-X']);
        $family = fn ($queries) => array_map(fn ($q) => ['matched' => true, 'confidence' => 'family', 'match' => ['vendor_slug' => 'acme', 'product_id' => 'ABC', 'product_type' => 'switch']], $queries);

        $this->syncer($family, 1)->run('cli');
        $this->assertNull(EolModel::first()->matched_at, 'budget ran out before the second query: still due');

        $this->syncer($family)->run('cli');
        $this->assertNotNull(EolModel::first()->matched_at);
        $this->assertSame('family', EolModel::first()->confidence);
    }

    public function test_case_variants_share_a_row_and_oversized_hardware_is_skipped(): void
    {
        $this->devices(['C9300-24P', 'c9300-24p ', str_repeat('X', 300)]);
        $run = $this->syncer(fn ($queries) => array_map(fn ($q) => self::exact($q), $queries))->run('cli');

        $this->assertSame('ok', $run->status);
        $this->assertSame(1, EolModel::count());
    }

    public function test_malformed_answers_are_stored_as_no_match(): void
    {
        $this->devices(['A-1', 'B-2', 'C-3', 'D-4']);
        $run = $this->syncer(fn () => [
            'not an array',
            ['matched' => true, 'confidence' => 'exact', 'match' => ['vendor_slug' => ['cisco'], 'product_id' => 'B-2']],
            ['matched' => true, 'confidence' => 'exact', 'match' => ['vendor_slug' => str_repeat('v', 65), 'product_id' => 'C-3']],
            ['matched' => true, 'confidence' => ['exact'], 'match' => 'x'],
        ])->run('cli');

        $this->assertSame('ok', $run->status);
        $this->assertSame(4, EolModel::whereNotNull('matched_at')->where('matched', false)->count());
    }

    public function test_an_unexpected_error_marks_the_run_failed_and_is_rethrown(): void
    {
        $this->devices(['A-1']);
        try {
            $this->syncer(fn () => throw new \RuntimeException('boom'))->run('cli');
            $this->fail('expected the error to be rethrown');
        } catch (\RuntimeException) {
        }
        $this->assertSame('failed', EolRun::first()->status);
        $this->assertSame('sync error: boom', EolRun::first()->message);
    }

    public function test_models_with_the_same_query_share_one_lookup(): void
    {
        $this->devices(['CBS350-24P-4X V01', 'CBS350-24P-4X V02']);
        $run = $this->syncer(fn ($queries) => array_map(fn ($q) => self::exact($q), $queries))->run('cli');

        $this->assertSame(1, $run->api_items);
        $this->assertSame(2, EolModel::where('matched', true)->count());
    }

    public function test_models_of_removed_devices_are_forgotten_unless_planned_or_overridden(): void
    {
        $this->devices(['A-1', 'B-2', 'C-3', 'D-4']);
        $exact = fn ($queries) => array_map(fn ($q) => self::exact($q), $queries);
        $this->syncer($exact)->run('cli');
        EolModel::where('hardware', 'B-2')->update(['override_mode' => 'ignore']);
        EolPlan::create(['model_id' => EolModel::where('hardware', 'C-3')->value('id'), 'decision' => 'retire']);
        $this->db->table('devices')->delete();
        $this->devices(['D-4']);

        $this->syncer($exact)->run('cli');
        $this->assertSame(['B-2', 'C-3', 'D-4'], EolModel::orderBy('hardware')->pluck('hardware')->all());
    }

    public function test_only_eol_network_links_are_stored(): void
    {
        $search = 'https://eol.network/search?q=cisco%20X';
        foreach ([
            'https://eol.network/cisco/x' => 'https://eol.network/cisco/x',
            'javascript:alert(1)//https://eol.network/' => $search,
            'http://eol.network/cisco/x' => $search,
            'https://eol.network.evil.example/x' => $search,
            'https://evil.example/https://eol.network/' => $search,
            'https://eol.network/x"onmouseover=1' => $search,
        ] as $in => $out) {
            $this->assertSame($out, Syncer::productUrl($in, 'cisco', 'X'), $in);
        }
        $this->assertSame($search, Syncer::productUrl(['x'], 'cisco', 'X'));
    }

    public function test_plan_return_paths_stay_on_plans_pages(): void
    {
        foreach (['/plugin/eol-network/plans', '/plugin/eol-network/plans?scope=all&q=WS-C3560%20X', '/plugin/eol-network/plans/device/12?window=18'] as $ok) {
            $this->assertSame($ok, EolPlan::safeReturn($ok));
        }
        foreach (['/plugin/eol-network/../../logout', '//evil.example/', 'https://evil.example/', '/plugin/eol-network/plans\\@evil', '/plugin/eol-network/plans/device/1/../../x', "/plugin/eol-network/plans\n", '', null] as $bad) {
            $this->assertNull(EolPlan::safeReturn($bad), (string) $bad);
        }
    }
}
