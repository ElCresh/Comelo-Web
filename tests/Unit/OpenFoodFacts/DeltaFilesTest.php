<?php

namespace Tests\Unit\OpenFoodFacts;

use App\Domain\OpenFoodFacts\DeltaFiles;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class DeltaFilesTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir().'/comelo-delta-'.uniqid().'.json.gz';
    }

    protected function tearDown(): void
    {
        if (file_exists($this->path)) {
            unlink($this->path);
        }
    }

    public function test_parses_a_valid_name(): void
    {
        $range = DeltaFiles::parseName('openfoodfacts_products_1700000000_1700086400.json.gz');

        $this->assertSame(1700000000, $range['starts_at']->getTimestamp());
        $this->assertSame(1700086400, $range['ends_at']->getTimestamp());
        $this->assertSame(0, $range['starts_at']->utcOffset());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidNames(): array
    {
        return [
            'empty' => [''],
            'other prefix' => ['products_1700000000_1700086400.json.gz'],
            'not gzip' => ['openfoodfacts_products_1700000000_1700086400.json'],
            'letters' => ['openfoodfacts_products_a_b.json.gz'],
            'one instant' => ['openfoodfacts_products_1700000000.json.gz'],
            'ends before start' => ['openfoodfacts_products_1700086400_1700000000.json.gz'],
            'path' => ['../openfoodfacts_products_1700000000_1700086400.json.gz'],
        ];
    }

    #[DataProvider('invalidNames')]
    public function test_rejects_an_invalid_name(string $name): void
    {
        $this->assertNull(DeltaFiles::parseName($name));
    }

    public function test_reads_lines_of_any_length(): void
    {
        $long = '{"code":"1","x":"'.str_repeat('a', 1_500_000).'"}';
        file_put_contents($this->path, gzencode("short\n{$long}\nlast"));

        $lines = iterator_to_array(DeltaFiles::lines($this->path), false);

        $this->assertSame(['short', $long, 'last'], $lines);
    }

    public function test_skips_empty_lines(): void
    {
        file_put_contents($this->path, gzencode("a\n\nb\n"));

        $this->assertSame(['a', 'b'], iterator_to_array(DeltaFiles::lines($this->path), false));
    }

    public function test_reads_every_member_of_a_multi_member_gzip(): void
    {
        $second = str_repeat("{\"code\":\"2\"}\n", 20000);
        file_put_contents($this->path, gzencode("first\nsplit ").gzencode("line\n".$second));

        $lines = iterator_to_array(DeltaFiles::lines($this->path), false);

        $this->assertCount(20002, $lines);
        $this->assertSame(['first', 'split line', '{"code":"2"}'], array_slice($lines, 0, 3));
    }

    public function test_a_truncated_second_member_throws(): void
    {
        $second = gzencode(str_repeat("{\"code\":\"2\"}\n", 5000));
        file_put_contents($this->path, gzencode("first\n").substr($second, 0, (int) (strlen($second) / 2)));

        $this->expectException(RuntimeException::class);

        iterator_to_array(DeltaFiles::lines($this->path), false);
    }

    public function test_a_broken_gzip_throws(): void
    {
        $gz = gzencode(str_repeat("{\"code\":\"1\"}\n", 5000));
        file_put_contents($this->path, substr($gz, 0, (int) (strlen($gz) / 2)));

        $this->expectException(RuntimeException::class);

        iterator_to_array(DeltaFiles::lines($this->path), false);
    }

    public function test_a_file_that_is_not_gzip_throws(): void
    {
        file_put_contents($this->path, "plain text\nnot compressed\n");

        $this->expectException(RuntimeException::class);

        iterator_to_array(DeltaFiles::lines($this->path), false);
    }
}
