<?php

declare(strict_types=1);

namespace Sunnysideup\Ecommerce\Tests;

use ReflectionProperty;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\Session;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Dev\TestOnly;
use Sunnysideup\Ecommerce\Api\EcommerceCache;
use Sunnysideup\Ecommerce\Config\EcommerceConfig;
use Sunnysideup\Ecommerce\Pages\Product;
use Sunnysideup\Ecommerce\Pages\ProductGroup;
use Sunnysideup\Ecommerce\Pages\ProductGroupController;
use Sunnysideup\Ecommerce\ProductsAndGroups\Builders\BaseProductList;
use Sunnysideup\Ecommerce\ProductsAndGroups\Builders\FinalProductList;

/**
 * A controller with cacheable product lists, so that a cached list can be tested.
 */
class ProductGroupCountTestController extends ProductGroupController implements TestOnly
{
    public function cacheProductIds(array $ids): void
    {
        EcommerceCache::inst()->save($this->ProductGroupListCachingKey(), $ids);
    }

    protected function productListsHTMLCanBeCached(): bool
    {
        return true;
    }
}

/**
 * @internal
 * @coversNothing
 */
class ProductGroupCountTest extends SapphireTest
{
    protected $usesDatabase = true;

    protected function setUp(): void
    {
        parent::setUp();
        EcommerceCache::inst()->clear();
        $this->resetStatic(BaseProductList::class, 'singleton_caches', []);
        $this->resetStatic(BaseProductList::class, 'excluded_products', []);
        $this->resetStatic(BaseProductList::class, 'checked_products', []);
        $this->resetStatic(FinalProductList::class, 'singleton_cache', null);
        EcommerceConfig::inst()->OnlyShowProductsThatCanBePurchased = true;
        EcommerceConfig::inst()->AllowFreeProductPurchase = false;
    }

    public function testCountIsTheCountOfTheCachedList(): void
    {
        $group = $this->createGroup();
        $first = $this->createProduct($group);
        $this->createProduct($group);
        $this->createProduct($group);

        $controller = ProductGroupCountTestController::create($group);
        $request = new HTTPRequest('GET', '/');
        $request->setSession(new Session([]));
        $controller->setRequest($request);
        // as if an earlier request had cached the result of a filter
        $controller->cacheProductIds([$first->ID]);

        $this->assertSame(1, $controller->TotalCount());
        $this->assertSame(1, $controller->getProductList()->count());
    }

    public function testProductsFoundByAnEarlierListAreAlsoExcluded(): void
    {
        $parent = $this->createGroup();
        $child = $this->createGroup($parent);
        $forSale = $this->createProduct($child);
        // no price: can not be purchased
        $notForSale = $this->createProduct($child, 0);

        $this->assertNotContains($notForSale->ID, BaseProductList::inst($child, Product::class, 99)->getProductIds());
        $parentIds = BaseProductList::inst($parent, Product::class, 99)->getProductIds();

        $this->assertContains($forSale->ID, $parentIds);
        $this->assertNotContains($notForSale->ID, $parentIds);
    }

    private function createGroup(?ProductGroup $parent = null): ProductGroup
    {
        $group = ProductGroup::create();
        $group->Title = 'Group';
        $group->ParentID = $parent?->ID ?: 0;
        $group->write();
        $group->publishSingle();

        return $group;
    }

    private function createProduct(ProductGroup $group, float $price = 10): Product
    {
        $product = Product::create();
        $product->Title = 'Product';
        $product->ParentID = $group->ID;
        $product->Price = $price;
        $product->AllowPurchase = true;
        $product->ShowInSearch = true;
        $product->write();
        $product->publishSingle();

        return $product;
    }

    private function resetStatic(string $className, string $name, mixed $value): void
    {
        $property = new ReflectionProperty($className, $name);
        $property->setAccessible(true);
        $property->setValue(null, $value);
    }
}
