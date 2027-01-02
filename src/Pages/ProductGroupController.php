<?php

namespace Sunnysideup\Ecommerce\Pages;

use PageController;
use SilverStripe\Control\Director;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Core\Config\Config;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\ORM\ArrayList;
use SilverStripe\ORM\DataList;
use SilverStripe\ORM\PaginatedList;
use SilverStripe\ORM\SS_List;
use SilverStripe\Security\Permission;
use SilverStripe\View\Requirements;
use Sunnysideup\Ecommerce\Api\ArrayMethods;
use Sunnysideup\Ecommerce\Api\ClassHelpers;
use Sunnysideup\Ecommerce\Api\EcommerceCache;
use Sunnysideup\Ecommerce\Api\ShoppingCart;
use Sunnysideup\Ecommerce\Config\EcommerceConfig;
use Sunnysideup\Ecommerce\Forms\ProductSearchForm;
use Sunnysideup\Ecommerce\Model\Config\EcommerceDBConfig;
use Sunnysideup\Ecommerce\ProductsAndGroups\Applyers\BaseApplyer;
use Sunnysideup\Ecommerce\ProductsAndGroups\Applyers\ProductSearchFilter;
use Sunnysideup\Ecommerce\ProductsAndGroups\Builders\FinalProductList;
use Sunnysideup\Vardump\Vardump;

/**
 * Class \Sunnysideup\Ecommerce\Pages\ProductGroupController
 *
 * @property \Sunnysideup\Ecommerce\Pages\ProductGroup $dataRecord
 * @method \Sunnysideup\Ecommerce\Pages\ProductGroup data()
 * @mixin \Sunnysideup\Ecommerce\Pages\ProductGroup
 */
class ProductGroupController extends PageController
{
    /**
     * the exact list of products that is going to be shown (excluding pagination).
     *
     * @var DataList
     */
    protected $productList;

    /**
     * number of products in $productList, see TotalCount()
     */
    protected ?int $totalCountCache = null;

    /**
     * the final product list that we use to collect products.
     *
     * @var FinalProductList
     */
    protected $finalProductList;

    /**
     * The original Title of this page before filters, etc...
     *
     * @var string
     */
    protected $originalTitle = '';

    protected $userPreferencesObject;

    /**
     * form for searching.
     *
     * @var ProductSearchForm
     */
    protected $searchForm;

    /**
     * Is this a product search?
     *
     * @var bool
     */
    protected $isSearchResults = false;

    protected $secondaryTitle = '';

    protected $hasManyProductsCache;

    protected $totalRawCountCache;

    private static $minimum_number_of_pages_to_show_filters_and_sort = 3;

    /**
     * Combinations of group filters (e.g. ?groupfilter=a.1,b.2) can be POSTed, but
     * if they are requested using GET, then redirect to the page without group filter.
     * This stops robots from crawling every possible combination.
     * A single group filter (e.g. ?groupfilter=a.1) can always be requested using GET.
     *
     * @var bool
     */
    private static $redirect_group_filter_combinations_requested_via_get = false;

    /**
     * Lists with this number of products (or less) are sent to the browser in one go
     * (every product with data attributes for the group filter, filter and sort options)
     * and the browser does the group filtering, filtering, sorting and paging.
     * This means that there are no filter / sort URLs for robots to crawl.
     * Lists with more products (and search results) are still filtered, sorted and paged by the server.
     * Set to zero to turn this off. This only works if clientSideListIsSupported returns true.
     *
     * @var int
     */
    private static $client_side_list_max_products = 0;

    /**
     * In the client side list mode: only put the current page in the html (the rest is loaded by the
     * browser), and leave `start` in the url. Otherwise every product of the list is in the page.
     */
    private static bool $client_side_list_first_page_only = false;

    /**
     * The highest `start` (offset of the first product shown) that is accepted. There are fewer products than this.
     *
     * @var int
     */
    private static $maximum_start = 50000;

    /**
     * @var null|bool
     */
    protected $clientSideListModeCache;

    /**
     * @var null|array
     */
    protected $clientListGroupMap;

    private static $allowed_actions = [
        'debug' => 'ADMIN',
        'ProductSearchForm' => true,
    ];

    //#######################################
    // actions
    //#######################################

    public function index()
    {
        return $this->defaultReturn();
    }

    //##################################
    // template methods
    //##################################

    /**
     * adds Javascript to the page to make it work when products are cached.
     */
    public function CachingRelatedJavascript(): void
    {
        if ($this->ProductGroupListAreAjaxified()) {
            Requirements::customScript(
                "
                    if(typeof EcomCartOptions === 'undefined') {
                        var EcomCartOptions = {};
                    }
                    EcomCartOptions.ajaxifyProductList = true;
                    EcomCartOptions.ajaxifiedListHolderSelector = '#" . $this->AjaxDefinitions()->ProductListHolderID() . "';
                    EcomCartOptions.ajaxifiedListAdjusterSelectors = '." . $this->AjaxDefinitions()->ProductListAjaxifiedLinkClassName() . "';
                    EcomCartOptions.hiddenPageTitleID = '#" . $this->AjaxDefinitions()->HiddenPageTitleID() . "';
                ",
                'cachingRelatedJavascript_AJAXlist'
            );
        } else {
            Requirements::customScript(
                "
                    if(typeof EcomCartOptions === 'undefined') {
                        var EcomCartOptions = {};
                    }
                    EcomCartOptions.ajaxifyProductList = false;
                ",
                'cachingRelatedJavascript_AJAXlist'
            );
        }

        $includeCurrentOrder = EcommerceConfig::get(EcommerceDBConfig::class, 'include_cart_data_in_html');
        if (! $includeCurrentOrder) {
            return;
        }
        $currentOrder = ShoppingCart::current_order();
        if ($currentOrder->TotalItems(true)) {
            $responseClass = EcommerceConfig::get(ShoppingCart::class, 'response_class');
            $obj = new $responseClass();
            $obj->setIncludeHeaders(false);
            $json = $obj->ReturnCartData();
            Requirements::customScript(
                "
                    if(typeof EcomCartOptions === 'undefined') {
                        var EcomCartOptions = {};
                    }
                    EcomCartOptions.initialData = " . $json . ';
                ',
                'cachingRelatedJavascript_JSON'
            );
        }
    }

    /**
     * get the unpaginated list. Only set once.
     *
     * @return DataList|ArrayList
     */
    public function getProductList()
    {
        if (! $this->productList) {
            $this->productList = $this->getCachedProductList();
            if (! $this->productList instanceof DataList) {
                // make sure to apply search filter first.
                $this->productList = $this->getFinalProductList()
                    ->applySearchFilter($this->getCurrentUserPreferencesKey('SEARCHFILTER'), $this->getCurrentUserPreferencesParams('SEARCHFILTER'))
                    ->applyGroupFilter($this->getCurrentUserPreferencesKey('GROUPFILTER'), $this->getCurrentUserPreferencesParams('GROUPFILTER'))
                    ->applyFilter($this->getCurrentUserPreferencesKey('FILTER'), $this->getCurrentUserPreferencesParams('FILTER'))
                    ->applySorter($this->getCurrentUserPreferencesKey('SORT'), $this->getCurrentUserPreferencesParams('SORT'))
                    ->applyDisplayer($this->getCurrentUserPreferencesKey('DISPLAY'), $this->getCurrentUserPreferencesParams('DISPLAY'))
                    ->getProducts();
                $this->setCachedProductList($this->productList);
            }

            // after the cache, as the cached list can be older than what can be purchased now
            $this->productList = $this->removeUnpurchasableProducts($this->productList);
        }
        // @return SS_List
        return $this->productList;
    }

    /**
     * Products that can not be purchased must be removed here, before they are counted and paged,
     * rather than skipped in the template (which leaves gaps in a page).
     * BaseProductList already removes them when it builds a list, so nothing happens by default.
     * Use an extension (updatePurchasableProductList) or overload this if canPurchase() can change
     * without a product being saved (e.g. stock), or for lists that BaseProductList does not build (e.g. search).
     */
    protected function removeUnpurchasableProducts(DataList $list): DataList
    {
        $this->extend('updatePurchasableProductList', $list);

        return $list;
    }

    /**
     * Return the products for this group.
     *
     * This is the call that is made from the template and has the actual final
     * products being shown.
     */
    public function Products(): ?PaginatedList
    {
        //get the list first, so that everything is calculated
        $list = $this->getProductList();

        $this->addSecondaryTitle();

        $this->CachingRelatedJavascript();

        return $this->paginateList($list);
    }

    public function ProductsPaginated(): ?PaginatedList
    {
        $list = $this->getProductList();

        return $this->paginateList($list);
    }

    /**
     * Unique caching key for the product list...
     */
    public function ProductGroupListCachingKey(?bool $withPageNumber = false): string
    {
        if ($this->ProductGroupListAreCacheable()) {
            // Another page of the same list is different html, so the start is always part of the key
            // (the template call without arguments used to leave it out, which served page 1 for every page).
            // the same goes for the get variables that are in the page links
            return $this->getUserPreferencesClass()->ProductGroupListCachingKey(true, http_build_query($this->getListGetVars()));
        }

        return '';
    }

    /**
     * The get variables that change what is listed: start and the sort, filter, etc... ones.
     */
    protected function getListGetVars(): array
    {
        $names = ['start'];
        foreach ($this->getSortFilterDisplayValues() as $values) {
            $names[] = $values['getVariable'];
        }

        // posted values win, as in UserPreference - apart from start, which is made safe in the get variables
        $posted = $this->request->postVars();
        unset($posted['start']);

        return array_intersect_key(array_merge($this->request->getVars(), $posted), array_flip($names));
    }

    /**
     * The request that the page links are built from. The links are part of the cached html of the
     * list, so anything else in the url (utm_source, gclid, ajax, etc...) would be served to every
     * other visitor.
     */
    protected function getListRequest(): HTTPRequest
    {
        return new HTTPRequest('GET', $this->request->getURL(), $this->getListGetVars());
    }

    /**
     * Important
     * Unique caching key for the product list...
     */
    public function ProductGroupListCachingKeyForTemplate(?bool $withPageNumber = false): string
    {
        return EcommerceCache::inst()->cacheKeyRefiner($this->ProductGroupListCachingKey($withPageNumber));
    }

    /**
     * Is the product list cache-able?
     */
    public function ProductGroupListAreCacheable(): bool
    {
        if ($this->productListsHTMLCanBeCached()) {
            $currentOrder = ShoppingCart::current_order();

            return ! $currentOrder->getHasAlternativeCurrency();
        }

        return false;
    }

    /**
     * is the product list ajaxified.
     */
    public function ProductGroupListAreAjaxified(): bool
    {
        if ($this->ClientSideListMode()) {
            // the browser does it all, see ClientSideListMode
            return false;
        }

        return (bool) Config::inst()->get(ProductGroup::class, 'ajaxify_product_list');
    }

    /**
     * Does the browser (rather than the server) filter, sort and page this list?
     */
    public function ClientSideListMode(): bool
    {
        if (null === $this->clientSideListModeCache) {
            $this->clientSideListModeCache = $this->calculateClientSideListMode();
        }

        return $this->clientSideListModeCache;
    }

    public function ClientSideListPageSize(): int
    {
        return $this->getProductsPerPageCalculated();
    }

    public function ClientSideListDefaultSort(): string
    {
        // what the page is sorted by: not the page's own default when the address says otherwise
        // (e.g. search results with ?sort=relevant)
        return (string) $this->getCurrentUserPreferencesKey('SORT') ?: $this->dataRecord->getListConfigCalculated('SORT');
    }

    /**
     * The group filter options (as used in the group filter form) that the
     * product is part of, space separated. Used as data attribute on the product in the list.
     *
     * @param int|string $productId
     */
    public function ClientListGroupSegmentsForProduct($productId): string
    {
        if (null === $this->clientListGroupMap) {
            $cacheKey = 'ClientListGroupMap_' . $this->dataRecord->ID;
            $map = EcommerceCache::inst()->retrieve($cacheKey);
            if (! is_array($map)) {
                $map = $this->calculateClientListGroupMap();
                EcommerceCache::inst()->save($cacheKey, $map);
            }

            $this->clientListGroupMap = $map;
        }

        return implode(' ', $this->clientListGroupMap[(int) $productId] ?? []);
    }

    /**
     * @return array product ID => group filter options (segments) the product is part of
     */
    protected function calculateClientListGroupMap(): array
    {
        $map = [];
        foreach ($this->GroupFilterLinks() as $link) {
            $segment = (string) $link->Segment;
            $groupId = (int) $link->ID;
            if ('' === $segment || 0 === $groupId) {
                continue;
            }

            $group = ProductGroup::get_by_id($groupId);
            if (! $group || ! $group->exists()) {
                continue;
            }

            foreach ($group->getBaseProductList()->getProductIds() as $id) {
                $map[(int) $id][] = $segment;
            }
        }

        // lets the project add groups that can be filtered for without having a checkbox
        $this->extend('updateClientListGroupMap', $map);

        return $map;
    }

    /**
     * title without additions.
     */
    public function OriginalTitle(): string
    {
        return $this->originalTitle;
    }

    /**
     * This method can be extended to show products in the side bar.
     */
    public function SidebarProducts(): ?SS_List
    {
        return null;
    }

    /**
     * Returns child product groups for use in 'in this section'. For example
     * the vegetable Product Group may have listed here: Carrot, Cabbage, etc...
     */
    public function MenuChildGroups(): ?DataList
    {
        if ($this->IsSearchResults()) {
            return null;
        }

        return $this->ChildCategories();
    }

    public function ShowGroupFilterLinks(): bool
    {
        return $this->HasManyProducts() && $this->HasGroupFilters();
    }

    public function ShowSearchFilterLinks(): bool
    {
        return $this->HasManyProducts() && $this->HasSearchFilters();
    }

    public function ShowFilterLinks(): bool
    {
        return $this->HasManyProducts() && $this->HasFilters();
    }

    public function ShowSortLinks(): bool
    {
        return $this->HasManyProducts() && $this->HasSorts();
    }

    public function ShowDisplayLinks(): bool
    {
        return $this->HasManyProducts() && $this->HasDisplays();
    }

    public function ShowGroupFilterSortDisplayLinks(): bool
    {
        return $this->ShowSearchFilterLinks() || $this->ShowGroupFilterLinks() || $this->ShowFilterLinks() || $this->ShowSortLinks() || $this->ShowDisplayLinks();
    }

    public function HasManyProducts(): bool
    {
        if (null === $this->hasManyProductsCache) {
            $this->hasManyProductsCache = $this->getBaseProductList()->hasMoreThanOne($this->Config()->get('minimum_number_of_pages_to_show_filters_and_sort'));
        }

        return $this->hasManyProductsCache;
    }

    public function HasSearchFilter(): bool
    {
        return (bool) $this->getCurrentUserPreferencesParams('SEARCHFILTER');
    }

    public function HasGroupFilter(): bool
    {
        return (bool) $this->getCurrentUserPreferencesParams('GROUPFILTER');
    }

    public function HasFilter(): bool
    {
        return $this->getCurrentUserPreferencesKey('FILTER') !== $this->getListConfigCalculated('FILTER');
    }

    public function HasSort(): bool
    {
        if ($this->IsSearchResults()) {
            return BaseApplyer::DEFAULT_NAME !== $this->getCurrentUserPreferencesKey('SORT');
        }

        return $this->getCurrentUserPreferencesKey('SORT') !== $this->getListConfigCalculated('SORT');
    }

    public function HasDisplay(): bool
    {
        return $this->getCurrentUserPreferencesKey('DISPLAY') !== $this->getListConfigCalculated('DISPLAY');
    }

    public function HasGroupFilterSortDisplay(): bool
    {
        return $this->HasSearchFilter() || $this->HasGroupFilter() || $this->HasFilter() || $this->HasSort() || $this->HasDisplay();
    }

    /**
     * we can use this for pre-set search filters.
     */
    public function HasSearchFilters(): bool
    {
        return false;
    }

    /**
     * Are group filters available? we check one at the time so that we do the least
     * amount of DB queries.
     */
    public function HasGroupFilters(): bool
    {
        return $this->GroupFilterLinks()->count() > 1;
    }

    /**
     * Are filters available? we check one at the time so that we do the least
     * amount of DB queries.
     */
    public function HasFilters(): bool
    {
        return $this->FilterLinks()->count() > 1;
    }

    /**
     * Are filters available? we check one at the time so that we do the least
     * amount of DB queries.
     */
    public function HasAnyTypeOfFiltersOrSorts(): bool
    {
        return true;
        // $this->HasFilters() || $this->HasGroupFilters() || $this->HasSearchFilters() || $this->HasSorts() || $this->HasDisplays();
    }

    /**
     * Are filters available? we check one at the time so that we do the least
     * amount of DB queries.
     */
    public function HasSorts(): bool
    {
        return $this->SortLinks()->count() > 1;
    }

    /**
     * Are filters available? we check one at the time so that we do the least
     * amount of DB queries.
     */
    public function HasDisplays(): bool
    {
        return $this->DisplayLinks()->count() > 1;
    }

    /**
     * Number of entries per page limited by total number of pages available...
     */
    public function MaxNumberOfProductsPerPage(): int
    {
        if ($this->IsShowFullList()) {
            return min($this->TotalCount(), $this->MaxNumberOfProductsPerPageAbsolute());
        }
        $perPage = $this->getProductsPerPage();
        $total = $this->TotalCount();

        return $perPage > $total ? $total : $perPage;
    }

    /**
     * The number of products in the list that is shown, i.e. with search, filters, etc... applied.
     * Do not use the FinalProductList for this: when the list comes from the cache,
     * nothing has been applied to it.
     */
    public function TotalCount(): int
    {
        return $this->totalCountCache ??= $this->getProductList()->count();
    }

    public function StartLimit(): int
    {
        return ($this->pageStart()) + 1;
    }

    public function StopLimit(): int
    {
        $v = $this->StartLimit() + $this->Products()?->getPageLength() - 1;
        $totalCount = $this->TotalCount();
        if ($v > $totalCount) {
            $v = $totalCount;
        }
        return (int) $v;
    }

    public function getCurrentPageNumber(): int
    {
        $pageStart = $this->pageStart();
        if ($pageStart !== 0) {
            return (int) ($pageStart / $this->getProductsPerPageCalculated()) + 1;
        }

        return 1;
    }

    public function getProductsPerPageCalculated(): int
    {
        if ($this->IsShowFullList() && ! (int) Config::inst()->get(ProductGroup::class, 'fixed_products_per_page')) {
            // there is still pagination, but we show more of them.
            return $this->getProductsPerPage() * 4;
        } else {
            return $this->getProductsPerPage();
        }
    }

    public function AdjacentPaginationLinks(): array
    {
        $previous = null;
        $next = null;
        $current = null;
        foreach ($this->Products()?->PaginationSummary() ?? [] as $page) {
            $page = $page->toMap();
            if ($page['CurrentBool']) {
                $current = $page;
                continue;
            }
            if (!$current) {
                $previous = $page;
            } else {
                $next = $page;
                break;
            }
        }
        return [
            'Previous' => $previous['Link'] ?? null,
            'Next' => $next['Link'] ?? null,
        ];
    }

    protected function pageStart(): int
    {
        return $this->getListStart();
    }

    /**
     * the offset of the first product shown, see normaliseStartVariable.
     */
    public function getListStart(): int
    {
        return (int) $this->request->getVar('start');
    }

    public function getUserPreferencesTitle(string $type, ?string $key): string
    {
        return $this->getProductGroupSchema()->getSortFilterDisplayValues($type, 'Title');
    }

    /**
     * returns the current searcj filter applied to the list
     * in a human readable string.
     */
    public function getCurrentSearchFilterTitle(): string
    {
        if ($this->hasSearchFilter()) {
            return $this->getUserPreferencesClass()->getSearchFilterTitle($this->getCurrentUserPreferencesKey('SEARCHFILTER'));
        }

        return '';
    }

    /**
     * returns the current filter applied to the list
     * in a human readable string.
     */
    public function getCurrentGroupFilterTitle(): string
    {
        if ($this->hasGroupFilter()) {
            return $this->getUserPreferencesClass()->getGroupFilterTitle($this->getCurrentUserPreferencesKey('GROUPFILTER'));
        }

        return '';
    }

    /**
     * returns the current filter applied to the list
     * in a human readable string.
     */
    public function getCurrentFilterTitle(): string
    {
        if ($this->hasFilter()) {
            return $this->getUserPreferencesClass()->getFilterTitle($this->getCurrentUserPreferencesKey('FILTER'));
        }

        return '';
    }

    /**
     * returns the current sort applied to the list
     * in a human readable string.
     */
    public function getCurrentSortTitle(): string
    {
        if ($this->HasSort()) {
            return $this->getUserPreferencesClass()->getSortTitle($this->getCurrentUserPreferencesKey('SORT'));
        }

        return '';
    }

    public function getCurrentDisplayTitle(): string
    {
        if ($this->HasDisplay()) {
            return $this->getUserPreferencesClass()->getDisplayTitle($this->getCurrentUserPreferencesKey('DISPLAY'));
        }

        return '';
    }

    public function getSearchFilterHeader(): string
    {
        return _t('Ecommerce.SEARCH_PRODUCTS', 'Search in ') . $this->originalTitle;
    }

    public function getGroupFilterHeader(): string
    {
        $heading = _t('Ecommerce.FILTER_BY_CATEGORY', 'Filter by Category');
        $extendedHeading = $this->extend('getGroupFilterHeader', $extendedHeading);
        if (is_array($extendedHeading) && count($extendedHeading)) {
            $extendedHeading = $extendedHeading[0];
        }
        return $extendedHeading ?: $heading;
    }

    public function getFilterHeader(): string
    {
        return _t('Ecommerce.FILTER', 'Filter');
    }

    public function getSortHeader(): string
    {
        return _t('Ecommerce.SORT', 'Sort');
    }

    public function getDisplayHeader(): string
    {
        return _t('Ecommerce.DISPLAY', 'Display');
    }

    /**
     * short-cut for getListConfigCalculated("DISPLAY")
     * for use in templtes.
     *
     * @return string - key
     */
    public function MyDefaultDisplayStyle(): string
    {
        return $this->getListConfigCalculated('DISPLAY');
    }

    /**
     * Provides a ArrayList of links for filters products.
     *
     * @return \SilverStripe\ORM\ArrayList( ArrayData(ID, ClassName, Title, Current, Link, LinkingMode, Ajaxify, object, Key))
     */
    public function SearchFilterLinks(): ArrayList
    {
        return $this->getUserPreferencesClass()->getLinksPerType('SEARCHFILTER');
    }

    /**
     * Provides an ArrayList of links for filters products.
     *
     * @return \SilverStripe\ORM\ArrayList( ArrayData(ID, ClassName, Title, Current, Link, LinkingMode, Ajaxify, object, Key))
     */
    public function GroupFilterLinks(): SS_List
    {
        return $this->getUserPreferencesClass()->getLinksPerType('GROUPFILTER');
    }

    /**
     * Provides a DataList of links for filters products.
     * Note that this loses the special link values!
     */
    public function GroupFilterLinksAsDataList(): DataList
    {
        return ProductGroup::get()->filter(['ID' => $this->GroupFilterLinks()->column('ID')]);
    }

    /**
     * Provides a ArrayList of links for filters products.
     * Note that this loses the special link values!
     *
     * @return DataList
     */
    public function GroupFilterLinksUsingFilteredObjects(array $filter): ArrayList
    {
        $list = $this->GroupFilterLinks();
        $listIds = ArrayMethods::filter_array($list->column('ID'));
        if (isset($filter['ID'])) {
            if (! is_array($filter['ID'])) {
                $filter['ID'] = [$filter['ID']];
            }
            $filter['ID'] = array_merge($filter['ID'], $listIds);
        } else {
            $filter += ['ID' => $listIds];
        }
        $filterList = ProductGroup::get()->filter($filter)->columnUnique();
        return $list->filter(['ID' => $filterList]);
    }

    /**
     * Provides a ArrayList of links for filters products.
     *
     * @return \SilverStripe\ORM\ArrayList( ArrayData(ID, ClassName, Title, Current, Link, LinkingMode, Ajaxify, object, Key))
     */
    public function FilterLinks(): ArrayList
    {
        return $this->getUserPreferencesClass()->getLinksPerType('FILTER');
    }

    /**
     * Provides a ArrayList of links for sorting products.
     */
    public function SortLinks(): ArrayList
    {
        return $this->getUserPreferencesClass()->getLinksPerType('SORT');
    }

    /**
     * Provides a ArrayList for displaying display links.
     */
    public function DisplayLinks(): ArrayList
    {
        return $this->getUserPreferencesClass()->getLinksPerType('DISPLAY');
    }

    public function getLink($action = null): string
    {
        return $this->Link($action);
    }

    public function Link($action = null): string
    {
        return $this->getLinkTemplate($action);
    }

    public function ResetPreferencesLink($action = null): string
    {
        return parent::link() . '?reload=1';
    }

    public function ListAllLink(): string
    {
        return $this->getLinkTemplate('', 'DISPLAY', 'all');
    }

    public function ListAFewLink(): string
    {
        return $this->getLinkTemplate('', 'DISPLAY', 'default');
    }

    /**
     * After a search is conducted you may end up with a bunch
     * of recommended product groups. They will be returned here...
     * We sort the list in the order that it is provided.
     *
     * @return null|DataList (ProductGroups)
     */
    public function SearchResultsChildGroups(): ?DataList
    {
        return $this->getSearchApplyer()->getProductGroupAsList();
    }

    /**
     * returns a search form to search current products ready to search.
     *
     * @return ProductSearchForm object
     */
    public function ProductSearchForm()
    {
        if (null === $this->searchForm) {
            // $onlySearchTitle = $this->originalTitle;
            // if (ClassHelpers::check_for_instance_of($this->dataRecord, ProductGroupSearchPage::class, false)) {
            //     if ($this->HasSearchResults()) {
            //         $onlySearchTitle = 'Last Search Results';
            //     }
            // }
            $this->searchForm = ProductSearchForm::create(
                $this,
                'ProductSearchForm',
            );
            //load previous data.
            $this->searchForm->setBaseListOwner($this->dataRecord);
            // $sortGetVariable = $this->getSortFilterDisplayValues('SORT', 'getVariable');
            // $additionalGetParameters = $sortGetVariable . '=' . Config::inst()->get(ProductGroupSearchPage::class, 'best_match_key');
            // $form->setAdditionalGetParameters($additionalGetParameters);
            // $form->setSearchHash($this->searchKeyword);
        }

        return $this->searchForm;
    }

    /**
     * Does this page have any search results?
     * If search was carried out without returns
     * then it returns zero (false).
     *
     * @todo: to cleanup
     */
    public function HasSearchResults(): bool
    {
        return $this->getSearchApplyer()->getHasResults();
    }

    public function createLinkFromProductList($link, ?array $filter = [], ?bool $noReturnIfNoVars = false): string
    {
        /** @var DataList $list */
        $list = $this->getProductList();
        if ($filter && count($filter)) {
            $list = $list->filter($filter);
        }
        if ($list && $list->exists()) {
            $vars = implode(',', $list->column('InternalItemID'));
        } else {
            if ($noReturnIfNoVars) {
                return '';
            }
            $vars = '';
        }
        $glue = strpos($link, '?') === false ? '?' : '&';
        return $link . $glue . 'codes=' . $vars;
    }

    /**
     * Should the product search form be shown immediately?
     */
    public function ShowSearchFormImmediately(): bool
    {
        if ($this->ShowSearchFormAtAll()) {
            if ($this->IsSearchResults()) {
                return true;
            }

            /** @var DataList $list */
            $list = $this->getProductList();
            return ! (bool) $list->exists();
        }

        return false;
    }

    /**
     * Show a search form on this page?
     */
    public function ShowSearchFormAtAll(): bool
    {
        return true;
    }

    /**
     * Is the current page a display of search results.
     */
    public function IsSearchResults(): bool
    {
        return $this->HasSearchFilter();
    }

    public function getCurrentUserPreferencesKey(?string $type = '')
    {
        return $this->getUserPreferencesClass()->getCurrentUserPreferencesKey($type);
    }

    public function getCurrentUserPreferencesParams(?string $type = '')
    {
        return $this->getUserPreferencesClass()->getCurrentUserPreferencesParams($type);
    }

    /**
     * Retrieve a list of products, based on the given parameters.
     *
     * This method is usually called by the various controller methods.
     *
     * The extraFilter helps you to select different products depending on the
     * method used in the controller.
     *
     * To paginate this
     *
     * @param array|string $extraFilter     OPTIONAL Additional SQL filters to apply to the Product retrieval
     * @param array|string $alternativeSort OPTIONAL Additional SQL for sorting
     *
     * @return FinalProductList
     */
    public function getFinalProductList($extraFilter = null, $alternativeSort = null)
    {
        if (! $this->finalProductList) {
            $className = $this->getProductGroupSchema()->getFinalProductListClassName();
            $this->finalProductList = $className::inst($this, $this->dataRecord);
            ClassHelpers::check_for_instance_of($this->finalProductList, FinalProductList::class, true);
        }
        if ($extraFilter) {
            $this->finalProductList->setExtraFilter($extraFilter);
        }
        if ($alternativeSort) {
            $this->finalProductList->setAlternativeSort($alternativeSort);
        }

        return $this->finalProductList;
    }

    public function DebugSearchString(): string
    {
        return $this->getSearchApplyer()->getDebugOutputString();
    }

    public function VardumpMe(string $method)
    {
        return Vardump::inst()->vardumpMe($this->{$method}(), $method, static::class);
    }

    /**
     * must be public!
     */
    public function setSecondaryTitle(string $v): static
    {
        $this->secondaryTitle = $v;
        return $this;
    }

    public function getSecondaryTitle(): string
    {
        return $this->secondaryTitle;
    }

    protected function saveUserPreferences(?array $data = [])
    {
        return $this->getUserPreferencesClass()->saveUserPreferences($data);
    }

    /**
     * Override this method to make a (type of) page work with the client side list mode.
     * The products need to provide the data attributes that are used
     * for filtering and sorting in the browser, see ClientSideListMode.
     */
    protected function clientSideListIsSupported(): bool
    {
        return false;
    }

    protected function calculateClientSideListMode(): bool
    {
        $max = (int) $this->Config()->get('client_side_list_max_products');
        if ($max < 1 || ! $this->clientSideListIsSupported()) {
            return false;
        }

        // search results are always done on the server
        $searchVariable = $this->getSortFilterDisplayValues('SEARCHFILTER', 'getVariable');
        if ($this->isSearchResults || $this->request->getVar($searchVariable) || $this->request->postVar($searchVariable)) {
            return false;
        }

        // a default filter other than "all" can not be undone in the browser
        if (BaseApplyer::DEFAULT_NAME !== $this->dataRecord->getListConfigCalculated('FILTER')) {
            return false;
        }

        return count($this->getBaseProductList()->getProductIds()) <= $max;
    }

    /**
     * Is the group filter in the url part of this page (a page of its own), rather than a choice of
     * the visitor? Then it stays in the url, it is not moved to the hash.
     */
    protected function clientSideListPageHasGroupFilter(): bool
    {
        return false;
    }

    /**
     * Group filter, filter, sort and page are kept in the "hash" of the URL
     * (the part after the #, which is not sent to the server) for the client side list mode.
     * If any of these are requested using GET variables, then this returns the
     * link to redirect to (with those variables in the hash instead).
     */
    protected function getClientSideListLinkIfRequestedViaGet(): string
    {
        $getVars = $this->request->getVars();
        $hashVars = [];
        $types = $this->clientSideListPageHasGroupFilter() ? ['FILTER', 'SORT'] : ['GROUPFILTER', 'FILTER', 'SORT'];
        foreach ($types as $type) {
            $name = $this->getSortFilterDisplayValues($type, 'getVariable');
            if (isset($getVars[$name])) {
                if (is_string($getVars[$name]) && '' !== $getVars[$name]) {
                    $hashVars[$name] = $getVars[$name];
                }

                unset($getVars[$name]);
            }
        }

        // with only the first page in the html, ?start= is a real page, unless the list is also sorted etc...
        $keepStart = [] === $hashVars && $this->config()->get('client_side_list_first_page_only');
        if (! $keepStart && isset($getVars['start'])) {
            $start = (int) $getVars['start'];
            $perPage = max(1, $this->getProductsPerPageCalculated());
            $page = (int) ($start / $perPage) + 1;
            if ($page > 1) {
                $hashVars['page'] = $page;
            }

            unset($getVars['start']);
        }

        if ($hashVars === [] && ($keepStart || ! isset($this->request->getVars()['start']))) {
            return '';
        }

        $link = $this->Link();
        if (count($getVars)) {
            $link .= '?' . http_build_query($getVars);
        }

        return $hashVars === [] ? $link : $link . '#' . http_build_query($hashVars);
    }

    /**
     * Is more than one group filter being requested using GET variables?
     * Combinations of group filters are meant to be POSTed (see
     * UserPreference::saveUserPreferences), a single group filter can still be linked to.
     */
    protected function isGroupFilterCombinationRequestedViaGet(): bool
    {
        $getVar = $this->getSortFilterDisplayValues('GROUPFILTER', 'getVariable');
        $value = $this->request->getVar($getVar);
        if (is_array($value)) {
            return true;
        }

        if (! is_string($value)) {
            return false;
        }

        $tokens = array_filter(array_map('trim', explode(',', $value)));

        return count($tokens) > 1;
    }

    /**
     * the current page, without the group filter and page number
     * (the page number makes no sense for a different list), but with any other GET variables.
     */
    protected function getLinkWithoutGroupFilter(): string
    {
        $getVars = $this->request->getVars();
        unset($getVars[$this->getSortFilterDisplayValues('GROUPFILTER', 'getVariable')], $getVars['start']);
        $link = $this->Link();

        return count($getVars) ? $link . '?' . http_build_query($getVars) : $link;
    }

    protected function setSearchString()
    {
        //do nothing here, but on ProductGroupSearchPage, we set it as the baselist....
    }

    protected function afterHandleRequest()
    {
        if ($this->request->getVar('showdebug') && (Permission::check('ADMIN') || Director::isDev())) {
            $this->getProductGroupSchema()->getDebugProviderAsObject($this, $this->dataRecord)->print();
            die();
        }
        parent::afterHandleRequest();
    }

    protected function getCachedProductList(): ?DataList
    {
        $key = $this->ProductGroupListCachingKey();
        if ($key && EcommerceCache::inst()->hasCache($key)) {
            $ids = EcommerceCache::inst()->retrieve($key);
            $ids = ArrayMethods::filter_array($ids);
            $buyableClassName = $this->getBuyableClassName();
            return $buyableClassName::get()
                ->filter(['ID' => $ids])
                ->orderBy(ArrayMethods::create_sort_statement_from_id_array($ids, Product::class))
            ;
        }

        return null;
    }

    protected function setCachedProductList($productList)
    {
        if ($productList) {
            $key = $this->ProductGroupListCachingKey();
            $ids = ArrayMethods::filter_array($productList->columnUnique());
            EcommerceCache::inst()->save($key, $ids);
        }
    }

    /**
     * returns the current page with get variables. If a type is specified then
     * instead of the value for that type, we add: '[[INSERT_HERE]]'.
     *
     * @param string $action             e.g. filterfor
     * @param string $type               e.g. FILTER|SORT|DISPLAY
     * @param string $replacementForType e.g. 'all'
     */
    protected function getLinkTemplate(?string $action = null, ?string $type = '', ?string $replacementForType = ''): string
    {
        return $this->getUserPreferencesClass()->getLinkTemplate($action, $type, $replacementForType);
    }

    protected function init()
    {
        parent::init();
        $this->normaliseStartVariable();
        if ($this->request->getVar('reload')) {
            return $this->redirect($this->Link());
        }

        if ($this->ClientSideListMode()) {
            $link = $this->getClientSideListLinkIfRequestedViaGet();
            if ($link) {
                return $this->redirect($link, 301);
            }
        } elseif ($this->Config()->get('redirect_group_filter_combinations_requested_via_get') && $this->isGroupFilterCombinationRequestedViaGet()) {
            return $this->redirect($this->getLinkWithoutGroupFilter(), 301);
        }
        $this->originalTitle = $this->MenuTitle;
        Requirements::themedCSS('client/css/ProductGroup');
        Requirements::themedCSS('client/css/ProductGroupPopUp');
        Requirements::javascript('sunnysideup/ecommerce: client/javascript/EcomProducts.js');
        //we save data from get variables...
        $this->saveUserPreferences();
        $this->setSearchString();
        //makes sure best match only applies to search -i.e. reset otherwise.
    }

    /**
     * `start` must be a whole number between 1 and `maximum_start`, anything else is dropped.
     * It ends up in cache keys and in the OFFSET of the product query.
     */
    protected function normaliseStartVariable(): void
    {
        // start can be POSTed, like the sort and filter options: from here on only the get variable is used
        $posted = $this->request->postVar('start');
        if (null !== $posted) {
            $this->request['start'] = $posted;
        }

        $start = $this->request->getVar('start');
        if (null === $start) {
            return;
        }

        $start = is_scalar($start) ? (int) $start : 0;
        if ($start < 1) {
            unset($this->request['start']);

            return;
        }

        $this->request['start'] = min($start, max(1, (int) $this->config()->get('maximum_start')));
    }

    protected function setIdArrayDefaultSort($idArray, $alternativeSort = null)
    {
        return $this->getUserPreferencesClass()->setIdArrayDefaultSort($idArray, $alternativeSort);
    }

    /**
     * Overload this function of ProductGroup Extensions.
     */
    protected function returnAjaxifiedProductList(): bool
    {
        return Director::is_ajax();
    }

    /**
     * Overload this function of ProductGroup Extensions.
     */
    protected function productListsHTMLCanBeCached(): bool
    {
        //todo: FIX!
        $canBeCached = ! (bool) EcommerceConfig::inst()->OnlyShowProductsThatCanBePurchased;
        $this->extend('updateProductListsHTMLCanBeCached', $canBeCached);

        return $canBeCached;
    }

    /**
     * turns full list into paginated list.
     *
     * @param DataList $list
     */
    protected function paginateList($list): ?PaginatedList
    {
        $obj = null;
        if ($list->exists()) {
            $obj = PaginatedList::create($list, $this->getListRequest());
            if ($this->ClientSideListMode() && ! $this->config()->get('client_side_list_first_page_only')) {
                // everything on one page, the browser does the paging
                $obj->setPageStart(0);
                $obj->setPageLength(max(1, $list->count()));
            } else {
                $obj->setPageLength($this->getProductsPerPageCalculated());
                $this->moveStartBackToLastPage($obj);
            }
        }

        return $obj;
    }

    /**
     * A start beyond the last item would only show an empty page, so show the last page instead.
     */
    protected function moveStartBackToLastPage(PaginatedList $paginatedList): void
    {
        $length = $paginatedList->getPageLength();
        $total = $paginatedList->getTotalItems();
        if ($length > 0 && $paginatedList->getPageStart() >= $total) {
            $paginatedList->setPageStart((int) (floor(max(0, $total - 1) / $length) * $length));
        }
    }

    protected function MaxNumberOfProductsPerPageAbsolute(): int
    {
        return EcommerceConfig::get(ProductGroup::class, 'maximum_number_of_products_to_list') + 1;
    }

    protected function IsShowFullList(): bool
    {
        return $this->getUserPreferencesClass()->IsShowFullList();
    }

    /**
     * @return BaseApplyer|ProductSearchFilter
     */
    protected function getSearchApplyer()
    {
        return $this->getFinalProductList()->getApplyer('SEARCHFILTER');
    }

    protected function defaultReturn()
    {
        // important - because we want to get all the details loaded before we start with
        // building template
        $this->Products();
        if ($this->returnAjaxifiedProductList()) {
            return $this->renderWith('Sunnysideup\Ecommerce\Includes\AjaxProductList');
        }

        return [];
    }

    protected function getUserPreferencesClass()
    {
        if (null === $this->userPreferencesObject) {
            $className = $this->getProductGroupSchema()->getUserPreferencesClassName();
            $this->userPreferencesObject = Injector::inst()->get($className)
                ->setRootGroup($this->dataRecord)
                ->setRootGroupController($this)
                ->setRequest($this->getRequest());
        }

        return $this->userPreferencesObject;
    }

    protected function addSecondaryTitle(?string $secondaryTitle = '')
    {
        $this->getUserPreferencesClass()->addSecondaryTitle($secondaryTitle);
    }

    public function cacheControlCanCacheAjax(): bool
    {
        return true;
    }

    public function cacheControlCanCacheGetVars(array $getVars): bool
    {
        return true;
    }

    public function getListNote(): string
    {
        return '';
    }

}
