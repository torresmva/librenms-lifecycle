<?php

namespace EolNetwork\LibreNMS\Tests\Unit;

use EolNetwork\LibreNMS\Support\Fleet;
use EolNetwork\LibreNMS\Support\LifecycleDate;
use EolNetwork\LibreNMS\Support\ProductType;
use EolNetwork\LibreNMS\Support\VendorHint;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SupportTest extends TestCase
{
    public static function dates(): array
    {
        return [
            ['2027-03-31', '2027-03-31'],
            ['2027-03-31T00:00:00Z', '2027-03-31'],
            ['2027-03', '2027-03-01'],
            ['2027', '2027-01-01'],
            ['2027-02-30', null],
            ['2027-13', null],
            ['TBD', null],
            ['', null],
            [null, null],
            [20270331, null],
        ];
    }

    #[DataProvider('dates')]
    public function test_lifecycle_date(mixed $in, ?string $out): void
    {
        $this->assertSame($out, LifecycleDate::normalize($in));
    }

    public function test_vendor_hint(): void
    {
        $this->assertSame('cisco', VendorHint::for('iosxe'));
        $this->assertSame('juniper', VendorHint::for(' JunOS '));
        $this->assertSame('procurve', VendorHint::for('procurve'));
        $this->assertNull(VendorHint::for('linux'));
        $this->assertNull(VendorHint::for(null));
    }

    public static function statuses(): array
    {
        // today = 2026-12-17, window 18 months => horizon 2028-06-17
        return [
            'support already ended' => [null, '2026-12-16', Fleet::STATUS_PAST_LDOS],
            'support ends today counts as ending, not past' => [null, '2026-12-17', Fleet::STATUS_LDOS_SOON],
            'support ends inside window' => ['2024-01-01', '2028-06-17', Fleet::STATUS_LDOS_SOON],
            'support ends after window, sale ended' => ['2025-01-01', '2028-06-18', Fleet::STATUS_PAST_EOS],
            'sale ends today' => ['2026-12-17', null, Fleet::STATUS_PAST_EOS],
            'nothing announced' => [null, null, Fleet::STATUS_CURRENT],
            'sale ends in future' => ['2027-06-01', '2032-06-01', Fleet::STATUS_CURRENT],
        ];
    }

    public function test_a_confirmed_part_with_no_dates_is_not_current(): void
    {
        $f = new Fleet(['exact'], 18);
        $row = fn (array $x) => (object) ($x + ['hardware' => 'X', 'model_id' => 1, 'os' => 'ios', 'override_mode' => null, 'override_error' => null,
            'matched_at' => '2026-12-19', 'matched' => 1, 'confidence' => 'exact', 'error_code' => null, 'product_id' => 'P1',
            'end_of_sale_date' => null, 'last_date_of_support' => null]);

        $this->assertSame(Fleet::STATUS_NO_DATES, $f->status($row([])));
        $this->assertSame(Fleet::STATUS_NO_DATES, $f->status($row(['override_mode' => 'pin'])), 'a pinned part with no dates too');
        $this->assertSame(Fleet::STATUS_PAST_EOS, $f->status($row(['end_of_sale_date' => '2020-01-01'])));
        $this->assertSame(Fleet::STATUS_CURRENT, $f->status($row(['last_date_of_support' => '2099-01-01'])));
        $this->assertArrayHasKey(Fleet::STATUS_NO_DATES, Fleet::LABELS);
    }

    #[DataProvider('statuses')]
    public function test_lifecycle_status(?string $eos, ?string $ldos, string $expected): void
    {
        $f = new Fleet(['exact'], 18);
        $this->assertSame($expected, $f->lifecycleStatus($eos, $ldos, Carbon::parse('2026-12-17')));
    }

    public function test_product_type_deny_list(): void
    {
        foreach (['chassis', 'switch', 'router', 'firewall', 'wireless-ap', 'appliance', null, ''] as $t) {
            $this->assertTrue(ProductType::isDevice($t), "$t should count as a device");
        }
        foreach (['software-license', 'Subscription', 'module', 'optic', 'power-supply'] as $t) {
            $this->assertFalse(ProductType::isDevice($t), "$t should not count as a device");
        }
    }
}
