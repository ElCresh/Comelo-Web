<?php

namespace Tests\Unit\Domain;

use App\Domain\Barcode;
use App\Domain\EffectiveExpiry;
use App\Domain\PackageQuantity;
use App\Domain\PackagingShape;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SharedFixturesTest extends TestCase
{
    /**
     * @return array<string, array{array<string, mixed>}>
     */
    private static function cases(string $file): array
    {
        $path = dirname(__DIR__, 3).'/resources/contract/api/fixtures/'.$file;
        $cases = [];
        foreach (json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR) as $i => $case) {
            $cases["#$i ".json_encode($case)] = [$case];
        }

        return $cases;
    }

    public static function barcodes(): array
    {
        return self::cases('barcodes.json');
    }

    public static function expiries(): array
    {
        return self::cases('effective-expiry.json');
    }

    public static function shapes(): array
    {
        return self::cases('packaging-shape-cases.json');
    }

    public static function packageQuantities(): array
    {
        return self::cases('package-quantities.json');
    }

    #[DataProvider('barcodes')]
    public function test_barcode_fixture(array $case): void
    {
        $this->assertSame(
            ['normalized' => $case['normalized'], 'restricted' => $case['restricted']],
            Barcode::classify($case['code']),
        );
    }

    #[DataProvider('expiries')]
    public function test_effective_expiry_fixture(array $case): void
    {
        $this->assertSame($case['expected'], EffectiveExpiry::of(
            $case['expiry_date'],
            $case['expiry_month_only'],
            $case['opened_on'],
            $case['opened_shelf_life_days'],
        ));
    }

    #[DataProvider('shapes')]
    public function test_packaging_shape_cases(array $case): void
    {
        $this->assertSame($case['expected'], PackagingShape::resolve(
            $case['shape'],
            PackagingShape::fromOpenFoodFacts($case['packaging_shapes'], $case['categories_tags']),
        ));
    }

    #[DataProvider('packageQuantities')]
    public function test_package_quantities_follow_the_shared_cases(array $case): void
    {
        $this->assertSame($case['units'], PackageQuantity::units($case['text']));
        $this->assertSame($case['unit_quantity'], PackageQuantity::unitQuantity($case['text']));
    }

    public function test_for_product_drops_invalid_and_restricted(): void
    {
        $this->assertNull(Barcode::forProduct('2012345678906'));
        $this->assertNull(Barcode::forProduct('abc'));
        $this->assertNull(Barcode::forProduct('76809513753'));
        $this->assertSame('8076809513753', Barcode::forProduct('8076809513753'));
    }
}
