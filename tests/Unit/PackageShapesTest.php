<?php

namespace Tests\Unit;

use App\Support\PackageShapes;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PackageShapesTest extends TestCase
{
    public function test_two_packages_of_the_same_shape_have_distinct_gradient_ids(): void
    {
        $a = PackageShapes::render('jar', null, 'a');
        $b = PackageShapes::render('jar', null, 'b');

        $idsA = $this->ids($a);
        $idsB = $this->ids($b);

        $this->assertNotEmpty($idsA);
        $this->assertEmpty(array_intersect($idsA, $idsB));

        foreach ([$a => $idsA, $b => $idsB] as $svg => $ids) {
            preg_match_all('/url\(#([^)]+)\)/', $svg, $refs);
            $this->assertNotEmpty($refs[1]);

            foreach ($refs[1] as $ref) {
                $this->assertContains($ref, $ids);
            }
        }
    }

    public function test_unknown_shape_falls_back_to_generic(): void
    {
        $this->assertSame(
            PackageShapes::render('generic', null, 'x'),
            PackageShapes::render('does-not-exist', null, 'x'),
        );
    }

    public function test_fill_is_applied_and_escaped(): void
    {
        $svg = PackageShapes::render('jar', '#aabbcc', 'x');
        $this->assertStringContainsString('--comelo-fill: #aabbcc', $svg);

        $svg = PackageShapes::render('jar', '"><script>alert(1)</script>', 'x');
        $this->assertStringNotContainsString('<script', $svg);
        $this->assertStringNotContainsString('alert', $svg);
    }

    public function test_token_name_fill_is_accepted(): void
    {
        $svg = PackageShapes::render('jar', 'comelo-color-cream', 'x');
        $this->assertStringContainsString('--comelo-fill: var(--comelo-color-cream)', $svg);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function shapes(): array
    {
        $data = json_decode(file_get_contents(__DIR__.'/../../resources/contract/data/packaging-shapes.json'), true);
        $names = array_unique(array_merge(
            array_values($data['packaging_shapes']),
            array_values($data['categories']),
            ['generic'],
        ));

        $cases = [];
        foreach ($names as $name) {
            $cases[$name] = [$name];
        }

        return $cases;
    }

    #[DataProvider('shapes')]
    public function test_every_shared_shape_renders(string $shape): void
    {
        $svg = PackageShapes::render($shape, null, 'u');

        $this->assertStringStartsWith('<svg', $svg);
        $this->assertFileExists(base_path("resources/contract/assets/shapes/{$shape}.svg"));
        $this->assertStringContainsString('</svg>', $svg);
    }

    /**
     * @return list<string>
     */
    private function ids(string $svg): array
    {
        preg_match_all('/\bid="([^"]+)"/', $svg, $m);

        return $m[1];
    }
}
