<?php

namespace Tests\Unit\Domain;

use App\Domain\PackageQuantity;
use PHPUnit\Framework\TestCase;

class PackageQuantityTest extends TestCase
{
    public function test_text_that_is_not_valid_utf8_is_not_recognised_and_does_not_throw(): void
    {
        $this->assertNull(PackageQuantity::units("4 x 125 g \xC3\x28"));
        $this->assertNull(PackageQuantity::unitQuantity("\xFF 4 x 125 g"));
    }

    public function test_valid_text_is_still_read(): void
    {
        $this->assertSame(4, PackageQuantity::units('4 x 125 g'));
        $this->assertSame('125 g', PackageQuantity::unitQuantity('4 x 125 g'));
    }
}
