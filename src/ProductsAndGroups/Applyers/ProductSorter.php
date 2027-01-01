<?php

namespace Sunnysideup\Ecommerce\ProductsAndGroups\Applyers;

use SilverStripe\ORM\DataList;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\DataQuery;
use Sunnysideup\Ecommerce\Api\ArrayMethods;
use Sunnysideup\Ecommerce\Pages\Product;

/**
 * provides data on the user.
 */
class ProductSorter extends BaseApplyer
{
    protected static $defaultSortOrderFromFilter = [];

    /**
     * @var array
     */
    private static $options = [
        BaseApplyer::DEFAULT_NAME => [
            'Title' => 'Default Order',
            'SQL' => '"Sort" ASC, "Title" ASC',
            'UsesParamData' => false,
            'IsShowFullList' => false,
        ],
        'new' => [
            'Title' => 'Latest Arrivals',
            'SQL' => '"ID" DESC',
            'UsesParamData' => false,
            'IsShowFullList' => false,
        ],
        'lowprice' => [
            'Title' => 'Lowest Price',
            'SQL' => '"Price" ASC, "Sort" ASC, "Title" ASC',
            'UsesParamData' => false,
            'IsShowFullList' => false,
        ],
        'highprice' => [
            'Title' => 'Highest Price',
            'SQL' => '"Price" DESC, "Sort" ASC, "Title" ASC',
            'UsesParamData' => false,
            'IsShowFullList' => false,
        ],
        'name' => [
            'Title' => 'Name',
            'SQL' => '"Title" ASC, "Sort" ASC',
            'UsesParamData' => false,
            'IsShowFullList' => false,
        ],
    ];

    public static function setDefaultSortOrderFromFilter(array $array)
    {
        self::$defaultSortOrderFromFilter = $array;
    }

    /**
     * @param string       $key    optional key
     * @param array|string $params optional params to go with key
     */
    public function apply(?string $key = null, $params = null): self
    {
        if (! $this->applyStart($key, $params)) {
            $sort = $this->getSql($key, $params);
            if (is_array($sort) && count($sort)) {
                $this->products = $this->products->sort($sort);
            } elseif ($sort) {
                $this->products = $this->products->orderBy($sort);
            }
            $this->products = $this->addUniqueSortField($this->products);
            // @todo
            $this->applyEnd($key, $params);
        }

        return $this;
    }

    /**
     * Products with the same sort values have no fixed order in the database, so they could move from
     * one page to another. The ID is added as the last sort field to stop this.
     */
    protected function addUniqueSortField(DataList $list): DataList
    {
        return $list->alterDataQuery(function (DataQuery $query): void {
            $column = '"' . DataObject::getSchema()->baseDataTable($query->dataClass()) . '"."ID"';
            // a second sort on the same column would replace the direction of the first one
            if (! isset($query->query()->getOrderBy()[$column])) {
                $query->sort($column, 'ASC', false);
            }
        });
    }

    /**
     * if the key is default and you provide a param of IDs then it sort by params.
     *
     * @param array|string $params additional param for sql
     *
     * @return array|string
     */
    public function getSql(?string $key = null, $params = null)
    {
        // if (BaseApplyer::DEFAULT_NAME === $key && self::$defaultSortOrderFromFilter) {
        //     return self::$defaultSortOrderFromFilter;
        // }
        // @todo: make smarter...
        if (is_array($params) && count($params)) {
            return ArrayMethods::create_sort_statement_from_id_array($params, Product::class);
        }

        return parent::getSql($key, $params);
    }

    /**
     * you can add an extra sort (or two), based on filters (or other stuff.).
     */
    public function getOptions(): array
    {
        return self::$defaultSortOrderFromFilter + parent::getOptions();
    }
}
