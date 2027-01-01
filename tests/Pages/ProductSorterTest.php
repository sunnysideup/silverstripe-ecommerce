<?php

declare(strict_types=1);

namespace Sunnysideup\Ecommerce\Tests;

use ReflectionProperty;
use SilverStripe\Dev\SapphireTest;
use Sunnysideup\Ecommerce\Pages\Product;
use Sunnysideup\Ecommerce\ProductsAndGroups\Applyers\ProductSorter;

/**
 * Products with the same sort values must have a fixed order, or they can move between pages.
 *
 * @internal
 * @coversNothing
 */
class ProductSorterTest extends SapphireTest
{
    protected $usesDatabase = true;

    public function testProductsWithTheSameValuesAreSortedById(): void
    {
        $ids = [];
        for ($i = 0; $i < 3; ++$i) {
            $product = Product::create();
            $product->Title = 'Same';
            $product->Sort = 1;
            $product->Price = 10;
            $product->write();
            $ids[] = $product->ID;
        }

        foreach (['default', 'lowprice', 'highprice', 'name'] as $key) {
            $this->assertSame($ids, $this->sortedIds($key), $key);
        }

        // "Latest Arrivals" already sorts on the ID, that direction must stay
        $this->assertSame(array_reverse($ids), $this->sortedIds('new'));
    }

    private function sortedIds(string $key): array
    {
        $sorter = ProductSorter::create();
        $property = new ReflectionProperty($sorter, 'products');
        $property->setAccessible(true);
        $property->setValue($sorter, Product::get());

        return array_map('intval', $sorter->apply($key)->getProducts()->column('ID'));
    }
}
