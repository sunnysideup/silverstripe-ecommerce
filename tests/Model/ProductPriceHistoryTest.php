<?php

declare(strict_types=1);

namespace Sunnysideup\Ecommerce\Tests;

use SilverStripe\Dev\SapphireTest;
use Sunnysideup\Ecommerce\Model\Money\ProductPriceHistory;

/**
 * @internal
 * @coversNothing
 */
class ProductPriceHistoryTest extends SapphireTest
{
    protected $usesDatabase = true;

    public function testARowIsOnlyAddedWhenAPriceChanges(): void
    {
        $this->assertTrue(ProductPriceHistory::record(1, 100, 100, 'published'));
        $this->assertFalse(ProductPriceHistory::record(1, 100.001, 100, 'daily check'));
        $this->assertTrue(ProductPriceHistory::record(1, 80, 100, 'daily check'));
        $this->assertTrue(ProductPriceHistory::record(1, 80, 90, 'published'), 'the shelf price changed');
        $this->assertFalse(ProductPriceHistory::record(1, 0, 90, 'published'), 'no price');
        $this->assertSame(3, ProductPriceHistory::get()->count());
        $this->assertSame(80.0, ProductPriceHistory::get_last_rows([1, 2])[1]['Price']);
    }

    public function testTheLowestPriceIncludesThePriceInForceAtTheStart(): void
    {
        ProductPriceHistory::record(1, 50, 50, 'old', '2020-01-01 00:00:00');
        ProductPriceHistory::record(1, 100, 100, 'old', '2020-02-01 00:00:00');
        ProductPriceHistory::record(1, 120, 120, 'in period', '2020-03-10 00:00:00');

        $this->assertSame(100.0, ProductPriceHistory::get_lowest_price(1, 'ShelfPrice', '2020-03-01 00:00:00'));
        $secondRow = (int) ProductPriceHistory::get()->filter(['Price' => 100])->first()->ID;
        $this->assertSame(50.0, ProductPriceHistory::get_lowest_price(1, 'Price', '2020-01-15 00:00:00', $secondRow));
        $this->assertNull(ProductPriceHistory::get_lowest_price(2, 'Price', '2020-01-01 00:00:00'));
    }
}
