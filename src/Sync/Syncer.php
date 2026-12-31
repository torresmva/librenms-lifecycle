<?php

namespace EolNetwork\LibreNMS\Sync;

use EolNetwork\LibreNMS\Api\EolApiException;
use EolNetwork\LibreNMS\Api\EolClient;
use EolNetwork\LibreNMS\Models\EolModel;
use EolNetwork\LibreNMS\Models\EolProduct;
use EolNetwork\LibreNMS\Models\EolRun;
use EolNetwork\LibreNMS\Support\LifecycleDate;
use EolNetwork\LibreNMS\Support\ProductType;
use EolNetwork\LibreNMS\Support\QueryBuilder;
use EolNetwork\LibreNMS\Support\VendorHint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One sync run.
 *
 *  1. Collect DISTINCT (os, hardware) from LibreNMS devices: the unit of work.
 *     3000 devices of 40 models cost 40 queries, never 3000. Each pair also carries
 *     the most common ENTITY-MIB chassis part number of its devices.
 *  2. Models that are new, changed, or older than recheck_days go to
 *     /integrations/match in batches of 100: first with the best query (chassis
 *     part number if any), then, only for models that missed, with the second
 *     (cleaned hardware string). Pinned overrides are resolved instead of matched;
 *     ignored models are skipped.
 *  3. KEV is refreshed once per stored product per day via /integrations/kev/lookup.
 *
 * maxItems caps the quota one run can spend; the rest waits for the next run.
 */
class Syncer
{
    /** confidences that end the search for a model; anything weaker tries the next query */
    private const GOOD = ['exact', 'prefix'];

    private const RANK = ['exact' => 4, 'prefix' => 3, 'family' => 2, 'search' => 1, 'none' => 0];

    private int $calls = 0;

    private int $items = 0;

    private int $budget;

    private ?EolRun $run = null;

    private ?Carbon $deadline = null;

    private bool $timedOut = false;

    private int $answered = 0; // calls that returned data

    public function __construct(
        private EolClient $client,
        private int $recheckDays = 7,
        private int $maxItems = 5000,
        private int $kevHours = 24,
        private int $maxSeconds = 0, // 0 = no limit
    ) {
        $this->budget = $maxItems;
    }

    public function run(string $trigger = 'schedule'): EolRun
    {
        $run = $this->run = EolRun::create(['trigger' => $trigger, 'started_at' => Carbon::now(), 'status' => 'running']);
        $this->deadline = $this->maxSeconds > 0 ? Carbon::now()->addSeconds($this->maxSeconds) : null;

        try {
            $pairs = $this->discoverPairs();
            $run->models_total = $pairs->count();
            $this->syncRows($pairs);
            $this->prune($pairs);

            $due = $this->duePairs($pairs);
            $take = $due->take(max(0, $this->budget));
            $left = $due->count() - $take->count();

            $pinned = $take->filter(fn ($p) => $p['row']->override_mode === 'pin')->values();
            $auto = $take->reject(fn ($p) => $p['row']->override_mode === 'pin')->values();

            $fresh = [];
            $run->models_matched = $this->resolvePinned($pinned, $fresh) + $this->matchAuto($auto, $fresh);
            $run->models_queried = $take->count();
            $run->kev_refreshed = $this->budget > 0 ? $this->refreshKev($fresh) : 0;

            $run->status = $left > 0 || $this->timedOut ? 'partial' : 'ok';
            $run->message = match (true) {
                $this->timedOut => "stopped after {$this->maxSeconds} s; the rest continues in an hour",
                $left > 0 => sprintf('%d models left for the next run (item budget for this run: %d)', $left, $this->maxItems),
                default => null,
            };
        } catch (\Throwable $e) {
            // finished batches are already saved; the rest stays due for the next run
            $run->status = $this->answered > 0 ? 'partial' : 'failed';
            $run->message = mb_substr(($e instanceof EolApiException ? '' : 'sync error: ') . $e->getMessage(), 0, 250);
            if (! $e instanceof EolApiException) {
                throw $e; // a bug, not an API answer: let the scheduler log it (the run is still saved)
            }
        } finally {
            $run->api_calls = $this->calls;
            $run->api_items = $this->items;
            $run->finished_at = Carbon::now();
            $run->save();
        }

        return $run;
    }

    /** @return Collection<int, array{os: string, hardware: string, chassis: ?string}> */
    public function discoverPairs(): Collection
    {
        $chassis = $this->chassisModels();

        return DB::table('devices')
            ->select('device_id', 'os', 'hardware')
            ->whereNotNull('hardware')
            ->where('hardware', '!=', '')
            ->get()
            // trim spaces only, as SQL TRIM() does in the Fleet join; the column holds 255 characters
            ->map(fn ($r) => ['os' => (string) $r->os, 'hardware' => trim((string) $r->hardware, ' '), 'chassis' => $chassis[$r->device_id] ?? null])
            ->filter(fn ($p) => mb_strlen($p['hardware']) >= 2 && mb_strlen($p['hardware']) <= 255 && mb_strlen($p['os']) <= 64)
            ->groupBy(fn ($p) => self::key($p['os'], $p['hardware']))
            ->map(function (Collection $g) {
                // the chassis part number most devices of this pair report
                $top = $g->pluck('chassis')->filter()->countBy()->sortDesc()->keys()->first();

                return ['os' => $g->first()['os'], 'hardware' => $g->first()['hardware'], 'chassis' => $top];
            })
            ->values();
    }

    /** device_id => first chassis entPhysicalModelName */
    private function chassisModels(): array
    {
        return DB::table('entPhysical')
            ->where('entPhysicalClass', 'chassis')
            ->whereNotNull('entPhysicalModelName')
            ->where('entPhysicalModelName', '!=', '')
            ->orderBy('entPhysicalIndex')
            ->get(['device_id', 'entPhysicalModelName'])
            ->groupBy('device_id')
            ->map(fn ($g) => trim((string) $g->first()->entPhysicalModelName))
            ->all();
    }

    /** Make sure every pair has a row and its chassis_model is current. */
    private function syncRows(Collection $pairs): void
    {
        $known = EolModel::query()->get()->keyBy(fn ($m) => self::key($m->os, $m->hardware));
        foreach ($pairs as $p) {
            $row = $known->get(self::key($p['os'], $p['hardware']));
            if (! $row) {
                EolModel::create(['os' => $p['os'], 'hardware' => $p['hardware'], 'chassis_model' => $p['chassis']]);
            } elseif ($row->chassis_model !== $p['chassis']) {
                // new chassis data changes the best query: look it up again
                $row->update(['chassis_model' => $p['chassis'], 'matched_at' => null]);
            }
        }
    }

    /** Forget models no device reports any more, unless an admin set an override or a plan on them. */
    private function prune(Collection $pairs): void
    {
        $live = $pairs->mapWithKeys(fn ($p) => [self::key($p['os'], $p['hardware']) => true]);
        $gone = EolModel::query()->whereNull('override_mode')->get(['id', 'os', 'hardware'])
            ->reject(fn ($m) => $live->has(self::key($m->os, $m->hardware)))->pluck('id')
            ->diff(DB::table('eol_network_plans')->whereNotNull('model_id')->pluck('model_id'));
        foreach ($gone->chunk(500) as $ids) {
            EolModel::whereKey($ids->all())->delete();
        }
    }

    /**
     * Never looked up, or older than recheck_days. Ignored models are skipped.
     * Never-looked-up first, then oldest first.
     */
    private function duePairs(Collection $pairs): Collection
    {
        $rows = EolModel::query()->get()->keyBy(fn ($m) => self::key($m->os, $m->hardware));
        $cutoff = Carbon::now()->subDays($this->recheckDays);

        return $pairs
            ->map(fn ($p) => $p + ['row' => $rows->get(self::key($p['os'], $p['hardware']))])
            ->filter(fn ($p) => $p['row'] && $p['row']->override_mode !== 'ignore')
            ->filter(fn ($p) => ! $p['row']->matched_at || $p['row']->matched_at->lt($cutoff))
            ->sortBy(fn ($p) => $p['row']->matched_at?->getTimestamp() ?? 0)
            ->values();
    }

    /**
     * Each model is saved as soon as its search is settled, batch by batch, so an error
     * or an empty budget later in the run never throws away answers already paid for.
     *
     * @param array<string, true> $fresh product keys written (KEV included)
     */
    private function matchAuto(Collection $todo, array &$fresh): int
    {
        $best = []; // index => [confidence, result row, query]
        $candidates = $todo->map(fn ($p) => QueryBuilder::candidates($p['chassis'], $p['hardware']))->all();
        $matched = 0;
        $save = function (array $idx) use ($todo, &$best, &$matched, &$fresh) {
            $now = Carbon::now();
            DB::transaction(function () use ($idx, $todo, &$best, &$matched, &$fresh, $now) {
                foreach ($idx as $i) {
                    [$conf, $r, $q] = $best[$i] ?? ['none', [], null];
                    $m = is_array($r['match'] ?? null) ? $r['match'] : [];
                    $id = $conf !== 'none' ? self::ident($m) : null;
                    $code = $r['error']['code'] ?? null;
                    $todo[$i]['row']->update([
                        'query' => $q,
                        'matched' => (bool) $id,
                        'confidence' => $id ? $conf : 'none',
                        'vendor_slug' => $id[0] ?? null,
                        'product_id' => $id[1] ?? null,
                        'error_code' => is_string($code) ? mb_substr($code, 0, 64) : null,
                        'matched_at' => $now,
                    ]);
                    if ($id) {
                        $matched++;
                        $this->storeProduct($m, $id[0], $id[1], $now);
                        $fresh[implode("\0", $id)] = true;
                    }
                }
            });
        };

        $save(array_keys(array_filter($candidates, fn ($c) => ! $c))); // nothing to ask: settled as no match
        foreach ([0, 1] as $pass) {
            $batch = [];
            foreach ($candidates as $i => $c) {
                // the second query only for models whose first answer was weak
                if (isset($c[$pass]) && ($pass === 0 || (isset($best[$i]) && ! in_array($best[$i][0], self::GOOD, true)))) {
                    $batch[$i] = $c[$pass];
                }
            }
            // models that boil down to the same query share one lookup
            $groups = [];
            foreach ($batch as $i => $q) {
                $groups[VendorHint::for($todo[$i]['os']) . "\0" . mb_strtolower($q)][] = $i;
            }
            foreach (array_chunk($groups, EolClient::BATCH, true) as $chunk) {
                if ($pass === 0 && $this->outOfTime()) {
                    break; // the second query still runs for the models already asked
                }
                $chunk = array_values(array_slice($chunk, 0, max(0, $this->budget), true));
                if (! $chunk) {
                    break 2; // out of budget: the rest stays due
                }
                $rows = $this->callMatch(array_map(fn ($g) => array_filter(['q' => $batch[$g[0]], 'vendor' => VendorHint::for($todo[$g[0]]['os'])]), $chunk));
                $idx = array_merge(...$chunk);
                foreach ($chunk as $k => $g) {
                    $r = is_array($rows[$k] ?? null) ? $rows[$k] : [];
                    $conf = ! empty($r['matched']) && is_string($r['confidence'] ?? null) ? $r['confidence'] : 'none';
                    $type = is_string($r['match']['product_type'] ?? null) ? $r['match']['product_type'] : null;
                    if ($conf !== 'none' && $conf !== 'exact' && ! ProductType::isDevice($type)) {
                        // a guess that landed on a license, module, optic...: not this device
                        // keep the evidence: eol.network has this family, just not a usable part
                        $pid = is_scalar($r['match']['product_id'] ?? null) ? (string) $r['match']['product_id'] : '';
                        $r = ['matched' => false, 'error' => ['code' => mb_substr('related:' . $type . ':' . $pid, 0, 64)]];
                        $conf = 'none';
                    }
                    foreach ($g as $i) {
                        if (! isset($best[$i]) || (self::RANK[$conf] ?? 0) > (self::RANK[$best[$i][0]] ?? 0)) {
                            $best[$i] = [$conf, $r, $batch[$i]];
                        }
                    }
                }
                // settled: answered by the second query, a good first answer, or nothing else to try
                $save(array_values(array_filter($idx, fn ($i) => $pass === 1 || in_array($best[$i][0], self::GOOD, true) || ! isset($candidates[$i][1]))));
            }
        }

        return $matched;
    }

    /**
     * Pinned overrides: look the pinned part up as an exact match so its lifecycle
     * data is stored. A part eol.network does not have is reported on the override.
     *
     * @param  Collection<int, array{row: EolModel}>  $todo
     */
    public function resolvePinned(Collection $todo, array &$fresh): int
    {
        $ok = 0;
        foreach ($todo->chunk(EolClient::BATCH) as $chunk) {
            $chunk = $chunk->values()->take(max(0, $this->budget));
            if ($chunk->isEmpty() || $this->outOfTime()) {
                break;
            }
            $rows = $this->callMatch($chunk->map(fn ($p) => array_filter(['q' => $p['row']->override_product_id, 'vendor' => $p['row']->override_vendor_slug]))->all());
            $now = Carbon::now();
            foreach ($rows as $k => $r) {
                $row = $chunk[$k]['row'];
                $m = is_array($r['match'] ?? null) ? $r['match'] : [];
                $id = is_array($r) && ($r['confidence'] ?? '') === 'exact' ? self::ident($m) : null;
                if ($id && strcasecmp($id[1], (string) $row->override_product_id) === 0) {
                    $this->storeProduct($m, $id[0], $id[1], $now);
                    $fresh[implode("\0", $id)] = true;
                    $row->update(['override_vendor_slug' => $id[0], 'override_product_id' => $id[1], 'override_error' => null, 'matched_at' => $now]);
                    $ok++;
                } else {
                    $row->update([
                        'override_error' => sprintf('eol.network has no product %s%s', $row->override_product_id, $row->override_vendor_slug ? " from {$row->override_vendor_slug}" : ''),
                        'matched_at' => $now,
                    ]);
                }
            }
        }

        return $ok;
    }

    /** An admin just pinned a part: look it up now, recorded as its own run so the daily budget counts it. */
    public function pinNow(EolModel $row): void
    {
        $this->run = EolRun::create(['trigger' => 'override', 'started_at' => Carbon::now(), 'status' => 'running']);
        $fresh = [];
        try {
            $this->resolvePinned(collect([['row' => $row]]), $fresh);
            $this->run->status = 'ok';
        } catch (\Throwable $e) {
            $this->run->status = 'failed';
            $this->run->message = mb_substr($e->getMessage(), 0, 250);
            throw $e;
        } finally {
            $this->run->forceFill(['finished_at' => Carbon::now(), 'models_queried' => 1])->save();
        }
    }

    /** LibreNMS's scheduler waits for the sync it runs, so past the deadline no new models are taken on. */
    private function outOfTime(): bool
    {
        if ($this->deadline !== null && Carbon::now()->gte($this->deadline)) {
            $this->timedOut = true;
        }

        return $this->timedOut;
    }

    private function callMatch(array $queries): array
    {
        $this->bill(count($queries));
        $rows = $this->client->match(array_values($queries));
        $this->answered++;

        return $rows;
    }

    /**
     * Count items before the call: a timeout after the server billed must still count,
     * and the run row is updated at once so the daily budget sees it even if the process dies.
     */
    private function bill(int $items): void
    {
        $this->calls++;
        $this->items += $items;
        $this->budget -= $items;
        $this->run?->forceFill(['api_calls' => $this->calls, 'api_items' => $this->items])->save();
    }

    /** Grouping key for (os, hardware): case-insensitive, like the unique index in MySQL. */
    private static function key(string $os, string $hardware): string
    {
        return mb_strtolower($os . "\0" . $hardware);
    }

    /** [vendor, product_id] when a match names a product that fits the columns, else null. */
    public static function ident(array $m): ?array
    {
        $v = $m['vendor_slug'] ?? $m['vendor'] ?? null;
        $p = $m['product_id'] ?? null;

        return is_string($v) && is_string($p) && $v !== '' && $p !== '' && mb_strlen($v) <= 64 && mb_strlen($p) <= 191 ? [$v, $p] : null;
    }

    /** Only links into eol.network are stored (never javascript:, data: or other hosts); otherwise a search link. */
    public static function productUrl(mixed $url, string $vendor, string $pid): string
    {
        return is_string($url) && strlen($url) <= 255 && preg_match('~^https://eol\.network/[^\s"\'<>\\\\]*$~D', $url)
            ? $url : 'https://eol.network/search?q=' . rawurlencode("$vendor $pid");
    }

    private function storeProduct(array $m, string $vendor, string $pid, Carbon $now): void
    {
        $kev = is_array($m['kev'] ?? null) ? $m['kev'] : [];

        EolProduct::updateOrCreate(
            ['vendor_slug' => $vendor, 'product_id' => $pid],
            [
                'product_name' => is_scalar($m['product_name'] ?? null) && $m['product_name'] !== '' ? mb_substr((string) $m['product_name'], 0, 255) : null,
                'end_of_sale_date' => LifecycleDate::normalize($m['end_of_sale_date'] ?? null),
                'end_of_sw_maintenance_date' => LifecycleDate::normalize($m['end_of_sw_maintenance_date'] ?? null),
                'end_of_vuln_security_support_date' => LifecycleDate::normalize($m['end_of_vuln_security_support_date'] ?? null),
                'last_date_of_support' => LifecycleDate::normalize($m['last_date_of_support'] ?? null),
                'url' => self::productUrl($m['url'] ?? null, $vendor, $pid),
                'kev_exposed' => (bool) ($kev['exposed'] ?? false),
                'kev_count' => (int) ($kev['count'] ?? 0),
                'kev_cve_ids' => array_values(array_filter((array) ($kev['cve_ids'] ?? []), 'is_string')),
                'kev_checked_at' => $now,
            ],
        );
    }

    /** @param array<string, true> $alreadyFresh products just written by /match (KEV included) */
    private function refreshKev(array $alreadyFresh): int
    {
        $cutoff = Carbon::now()->subHours($this->kevHours);
        $inUse = fn ($q) => $q->from('eol_network_models as m')->where(function ($w) {
            $w->where(fn ($a) => $a->where('m.matched', true)->whereNull('m.override_mode')
                ->whereColumn('m.vendor_slug', 'eol_network_products.vendor_slug')
                ->whereColumn('m.product_id', 'eol_network_products.product_id'))
                ->orWhere(fn ($b) => $b->where('m.override_mode', 'pin')
                    ->whereColumn('m.override_vendor_slug', 'eol_network_products.vendor_slug')
                    ->whereColumn('m.override_product_id', 'eol_network_products.product_id'));
        });

        $stale = EolProduct::query()
            ->whereExists($inUse)
            ->where(fn ($q) => $q->whereNull('kev_checked_at')->orWhere('kev_checked_at', '<', $cutoff))
            ->orderBy('kev_checked_at')
            ->get(['id', 'vendor_slug', 'product_id'])
            ->reject(fn ($p) => isset($alreadyFresh[$p->vendor_slug . "\0" . $p->product_id]))
            ->take(max(0, $this->budget))
            ->values();

        $done = 0;
        foreach ($stale->chunk(EolClient::BATCH) as $chunk) {
            if ($this->outOfTime()) {
                break;
            }
            $chunk = $chunk->values();
            $this->bill($chunk->count());
            $rows = $this->client->kevLookup($chunk->map(fn ($p) => ['vendor_slug' => $p->vendor_slug, 'product_id' => $p->product_id])->all());
            $this->answered++;
            $now = Carbon::now();
            foreach ($rows as $i => $r) {
                $r = is_array($r) ? $r : [];
                $kev = is_array($r['kev'] ?? null) ? $r['kev'] : [];
                $update = ['kev_checked_at' => $now];
                if (! empty($r['found'])) {
                    $update += [
                        'kev_exposed' => (bool) ($kev['exposed'] ?? false),
                        'kev_count' => (int) ($kev['count'] ?? 0),
                        'kev_cve_ids' => json_encode(array_values(array_filter((array) ($kev['cve_ids'] ?? []), 'is_string'))),
                    ];
                }
                EolProduct::whereKey($chunk[$i]->id)->update($update);
                $done++;
            }
        }

        return $done;
    }
}
