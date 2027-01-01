<?php

declare(strict_types=1);

namespace Sunnysideup\Ecommerce\Model\Money;

use InvalidArgumentException;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\DB;
use SilverStripe\ORM\FieldType\DBDatetime;
use Sunnysideup\Ecommerce\Pages\Product;

/**
 * One row for every change of the price of a product: what it sold for (discounts that everybody gets included)
 * and its shelf price. Nothing is recorded by itself: a project calls record() (e.g. on publish and once a day).
 *
 * @property float $Price
 * @property float $ShelfPrice
 * @property string $Reason
 * @property int $ProductID
 */
class ProductPriceHistory extends DataObject
{
    private static $table_name = 'ProductPriceHistory';

    private static $singular_name = 'Price History Entry';

    private static $plural_name = 'Price History';

    private static $db = [
        'Price' => 'Currency',
        'ShelfPrice' => 'Currency',
        'Reason' => 'Varchar(30)',
    ];

    private static $has_one = [
        'Product' => Product::class,
    ];

    private static $indexes = [
        'ProductAndDate' => [
            'type' => 'index',
            'columns' => ['ProductID', 'Created'],
        ],
    ];

    private static $default_sort = [
        'ID' => 'DESC',
    ];

    private static $summary_fields = [
        'Created' => 'When',
        'Price' => 'Selling price',
        'ShelfPrice' => 'Shelf price',
        'Reason' => 'Why',
    ];

    public function canCreate($member = null, $context = [])
    {
        return false;
    }

    public function canEdit($member = null)
    {
        return false;
    }

    public function canDelete($member = null)
    {
        return false;
    }

    /**
     * Adds a row if the selling price or the shelf price differs from the last row of the product.
     *
     * @param string|null $when date and time, now if empty
     *
     * @return bool true if a row was added
     */
    public static function record(int $productId, float $price, float $shelfPrice, string $reason, ?string $when = null): bool
    {
        if ($productId <= 0 || $price <= 0) {
            return false;
        }
        $last = self::get_last_rows([$productId])[$productId] ?? null;
        if ($last && self::is_same_price($last['Price'], $price) && self::is_same_price($last['ShelfPrice'], $shelfPrice)) {
            return false;
        }
        self::create(
            [
                'ProductID' => $productId,
                'Price' => $price,
                'ShelfPrice' => $shelfPrice,
                'Reason' => $reason,
                'Created' => $when ?: DBDatetime::now()->getValue(),
            ]
        )->write();

        return true;
    }

    public static function is_same_price(float|string $a, float|string $b): bool
    {
        return round((float) $a, 2) === round((float) $b, 2);
    }

    /**
     * @param int[] $productIds
     *
     * @return array<int, array{Price: float, ShelfPrice: float, Created: string}> product ID => its last row
     */
    public static function get_last_rows(array $productIds): array
    {
        $productIds = array_values(array_filter(array_map('intval', $productIds)));
        if ($productIds === []) {
            return [];
        }
        $rows = DB::query(
            'SELECT "ProductPriceHistory"."ProductID", "Price", "ShelfPrice", "Created" FROM "ProductPriceHistory"'
            . ' INNER JOIN (SELECT MAX("ID") AS "LastID" FROM "ProductPriceHistory"'
            . ' WHERE "ProductID" IN (' . implode(',', $productIds) . ') GROUP BY "ProductID") AS "Latest"'
            . ' ON "Latest"."LastID" = "ProductPriceHistory"."ID"'
        );
        $last = [];
        foreach ($rows as $row) {
            $last[(int) $row['ProductID']] = [
                'Price' => (float) $row['Price'],
                'ShelfPrice' => (float) $row['ShelfPrice'],
                'Created' => (string) $row['Created'],
            ];
        }

        return $last;
    }

    /**
     * The lowest price in a period: the rows in the period, plus the price that was already in force
     * when it started (the last row before it).
     *
     * @param string   $field    Price or ShelfPrice
     * @param string   $from     start of the period (date and time)
     * @param int|null $beforeId only the rows added before the row with this ID, all rows if empty
     *
     * @return float|null null if there is nothing to compare with
     */
    public static function get_lowest_price(int $productId, string $field, string $from, ?int $beforeId = null): ?float
    {
        if ($field !== 'Price' && $field !== 'ShelfPrice') {
            throw new InvalidArgumentException('Unknown price field: ' . $field);
        }
        $where = '"ProductID" = ? AND "Created" >= ?';
        $parameters = [$productId, $from];
        if ($beforeId) {
            $where .= ' AND "ID" < ?';
            $parameters[] = $beforeId;
        }
        // not MIN(): without rows, that is read as 0 rather than null
        $inPeriod = DB::prepared_query(
            'SELECT "' . $field . '" FROM "ProductPriceHistory" WHERE ' . $where . ' ORDER BY "' . $field . '" ASC LIMIT 1',
            $parameters
        )->value();
        $atStart = DB::prepared_query(
            'SELECT "' . $field . '" FROM "ProductPriceHistory" WHERE "ProductID" = ? AND "Created" < ? ORDER BY "Created" DESC, "ID" DESC LIMIT 1',
            [$productId, $from]
        )->value();
        $prices = array_filter([$inPeriod, $atStart], static fn($price): bool => null !== $price);

        return $prices === [] ? null : (float) min($prices);
    }
}
