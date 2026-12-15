<?php

namespace Tests\Unit;

use App\Enums\VenueCategory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class VenueCategoryTest extends TestCase
{
    #[Test]
    #[DataProvider('boundaries')]
    public function it_maps_counts_to_categories(int $count, VenueCategory $expected): void
    {
        $this->assertSame($expected, VenueCategory::fromCount($count));
    }

    public static function boundaries(): array
    {
        return [
            [0, VenueCategory::D], [4, VenueCategory::D],
            [5, VenueCategory::C], [9, VenueCategory::C],
            [10, VenueCategory::B], [15, VenueCategory::B],
            [16, VenueCategory::A], [100, VenueCategory::A],
        ];
    }
}
