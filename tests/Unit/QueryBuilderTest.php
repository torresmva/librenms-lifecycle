<?php

namespace EolNetwork\LibreNMS\Tests\Unit;

use EolNetwork\LibreNMS\Support\Csv;
use EolNetwork\LibreNMS\Support\QueryBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class QueryBuilderTest extends TestCase
{
    public static function hardware(): array
    {
        return [
            ['CBS350-24P-4X V01', 'CBS350-24P-4X'],
            ['DGS-3000-28X Rev. B1', 'DGS-3000-28X'],
            ['DES-3528 Rev. A2', 'DES-3528'],
            ['Smart-UPS RT 10000 XL 476.19.W', 'Smart-UPS RT 10000 XL'],
            ['Smart-UPS RT 3000 XL 4.1', 'Smart-UPS RT 3000 XL'],
            ['Summit X650-24x(SSns)', 'Summit X650-24x'],
            ['  WS-C3560-48TS-S  ', 'WS-C3560-48TS-S'],
            ['FortiGate 60F', 'FortiGate 60F'],
            ['X', null],
            ['', null],
        ];
    }

    #[DataProvider('hardware')]
    public function test_clean_hardware(string $in, ?string $out): void
    {
        $this->assertSame($out, QueryBuilder::cleanHardware($in));
    }

    public function test_candidates_prefer_chassis_part_and_dedupe(): void
    {
        $this->assertSame(['JL635A', 'Aruba 8325-48Y8C 48p 25G 8p 100G Swch'], QueryBuilder::candidates('JL635A', 'Aruba 8325-48Y8C 48p 25G 8p 100G Swch'));
        $this->assertSame(['C9404R'], QueryBuilder::candidates('C9404R', 'C9404R'));
        $this->assertSame(['cbs350-24p-4x'], QueryBuilder::candidates('cbs350-24p-4x', 'CBS350-24P-4X V01'));
        // descriptions and placeholders are not part numbers
        $this->assertSame(['C9500'], QueryBuilder::candidates('CHASSIS', 'C9500'));
        $this->assertSame(['US-8'], QueryBuilder::candidates('Ubiquiti 8 port managed gigabit switch', 'US-8'));
        $this->assertSame([], QueryBuilder::candidates(null, ''));
    }

    public function test_parse_override(): void
    {
        $this->assertSame(['vendor' => 'cisco', 'product_id' => 'WS-C3560X-24P-S'], QueryBuilder::parseOverride(' WS-C3560X-24P-S ', 'Cisco'));
        $this->assertSame(['vendor' => null, 'product_id' => 'EX4300-48P'], QueryBuilder::parseOverride('EX4300-48P', ''));
        $this->assertSame(['vendor' => 'cisco', 'product_id' => 'WS-C3560X-24P-S'], QueryBuilder::parseOverride('https://eol.network/cisco/catalyst-3560-x/WS-C3560X-24P-S', 'juniper'));
        $this->assertSame(['vendor' => 'paloalto', 'product_id' => 'PA-220 R'], QueryBuilder::parseOverride('https://eol.network/paloalto/PA-220%20R/', null));
        $this->assertNull(QueryBuilder::parseOverride('  ', 'cisco'));
    }

    public function test_csv_cells_cannot_start_formulas(): void
    {
        $this->assertSame("'=HYPERLINK(\"x\")", Csv::cell('=HYPERLINK("x")'));
        $this->assertSame("'@SUM(A1)", Csv::cell('@SUM(A1)'));
        $this->assertSame('WS-C3560-48TS-S', Csv::cell('WS-C3560-48TS-S'));
        $this->assertSame(-30, Csv::cell(-30.0));
        $this->assertNull(Csv::cell(null));
    }
}
