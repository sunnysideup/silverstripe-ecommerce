<?php

namespace Sunnysideup\Ecommerce\Forms;

use SilverStripe\Control\Controller;
use SilverStripe\Control\Director;
use SilverStripe\Core\Convert;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Forms\CheckboxField;
use SilverStripe\Forms\CompositeField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\Form;
use SilverStripe\Forms\FormAction;
use SilverStripe\Forms\HiddenField;
use SilverStripe\Forms\LiteralField;
use SilverStripe\Forms\NumericField;
use SilverStripe\Forms\TextField;
use SilverStripe\ORM\FieldType\DBField;
use Sunnysideup\Ecommerce\Api\GetVariables;
use Sunnysideup\Ecommerce\Api\Sanitizer;
use Sunnysideup\Ecommerce\Forms\Validation\ProductSearchFormValidator;
use Sunnysideup\Ecommerce\Model\Search\SearchHistory;
use Sunnysideup\Ecommerce\Pages\Product;
use Sunnysideup\Ecommerce\Pages\ProductGroup;
use Sunnysideup\Ecommerce\Pages\ProductGroupSearchPage;
use Sunnysideup\Ecommerce\Pages\ProductGroupSearchPageController;
use Sunnysideup\Ecommerce\ProductsAndGroups\Applyers\ProductSearchFilter;
use Sunnysideup\Ecommerce\ProductsAndGroups\ProductGroupSchema;

/**
 * Product search form.
 */
class ProductSearchForm extends Form
{
    /**
     * @var array
     */
    protected $rawData = [];

    /**
     * @var array
     */
    protected $cleanedData = [];

    /**
     * a product group that creates the base list.
     *
     * @var ProductGroup
     */
    protected $baseListOwner;

    /**
     * get parameters added to the link
     * you dont need to start them with & or ?
     * e.g.
     * a=23&b=234.
     *
     * @var string
     */
    protected $additionalGetParameters = '';

    private static $default_sort = ProductSearchFilter::KEY_FOR_SORTER;

    /**
     * @var bool
     */
    private static $include_price_filters = true;

    /**
     * On a page with products: search only that page, without a checkbox to search everything.
     * The keyword field is then labelled "Search in [page]" (css class: search-in-section).
     *
     * @var bool
     */
    private static $always_only_this_section = false;

    /**
     * @param Controller $controller - associated controller
     * @param string     $name       - name of form
     */
    public function __construct($controller, string $name)
    {
        $request = $controller->getRequest();
        $getVars = $request->requestVars();
        $searchVar = $this->getVariableContainingSearchParams();
        $condensedData = $request->getVar($searchVar);
        unset($getVars[$searchVar]);
        if ($condensedData && is_string($condensedData)) {
            $data = GetVariables::url_string_to_array($condensedData);
            $getVars = array_merge($getVars, $data);
        }
        // e.g. MinimumPrice[]=1 is not a valid value
        $getVars = array_filter($getVars, 'is_scalar');
        $defaults = [];
        $defaults['Keyword'] = $getVars['Keyword'] ?? $getVars['keyword'] ?? '';
        $defaults['MinimumPrice'] = $getVars['MinimumPrice'] ?? $getVars['minimumprice'] ?? 0;
        $defaults['MaximumPrice'] = $getVars['MaximumPrice'] ?? $getVars['maximumprice'] ?? 0;
        $defaults['OnlyThisSection'] = $getVars['OnlyThisSection'] ?? $getVars['onlythissection'] ?? 0;
        $defaults = [
            'Keyword' => Convert::raw2att($defaults['Keyword']),
            'MinimumPrice' => (float) str_replace(', ', '', (string) $defaults['MinimumPrice']),
            'MaximumPrice' => (float) str_replace(', ', '', (string) $defaults['MaximumPrice']),
            'OnlyThisSection' => (int) $defaults['OnlyThisSection'] !== 0 ? 1 : 0,
        ];
        $this->rawData = $defaults;

        //fields
        $fields = FieldList::create();
        //turn of security to allow caching of the form:
        $fields->push(
            TextField::create('Keyword', _t('ProductSearchForm.KEYWORDS', 'Keywords'), $defaults['Keyword'])
                ->setAttribute('autocomplete', 'off')
                ->setAttribute('autocorrect', 'off')
                ->setAttribute('auto-capitalization', 'off')
                ->setAttribute('spellcheck', 'false')
                ->setAttribute('placeholder', _t('ProductSearchForm.KEYWORD_PLACEHOLDER', 'search products ...'))
        );
        if ($this->config()->get('include_price_filters')) {
            $fields->push(
                CompositeField::create(
                    LiteralField::create('PriceHeader', '<label class="left">' . _t('ProductSearchForm.PRICE_RANGE', 'Price Range') . '</label>'),
                    CompositeField::create(
                        NumericField::create('MinimumPrice', '$', $defaults['MinimumPrice'] ?: '')->setScale(2)->setAttribute('placeholder', 'Min'),
                        LiteralField::create('PriceSeparator', '<label class="separator">' . _t('ProductSearchForm.TO', 'To') . '</label>'),
                        NumericField::create('MaximumPrice', '$', $defaults['MaximumPrice'] ?: '')->setScale(2)->setAttribute('placeholder', 'Max')
                    )
                        ->setName('PriceRangeInner')
                        ->addExtraClass('min-max-inner')
                )
                    ->setName('PriceRange')
                    ->addExtraClass('min-max-holder')
            );
        }
        $fields->push(
            HiddenField::create('OnlyThisSection', $defaults['OnlyThisSection'])
        );

        if (Director::isDev()) {
            $fields->push(CheckboxField::create('showdebug', 'Debug Search'));
            $fields->push(CheckboxField::create('showdebugkeywords', 'Debug Keywords'));
        }
        // actions
        $actions = FieldList::create(
            FormAction::create('doProductSearchForm', 'Search')
        );

        // required fields
        $requiredFields = [];
        $validator = ProductSearchFormValidator::create($requiredFields);

        $this->extend('updateFields', $fields);
        $this->extend('updateActions', $actions);
        $this->extend('updateValidator', $validator);
        parent::__construct($controller, $name, $fields, $actions, $validator);
        //make it an easily accessible form  ...
        $this->setFormMethod('get');
        $this->disableSecurityToken();
        //extensions need to be set after __construct
        //extension point
        $this
            ->setAttribute('autocomplete', 'off')
            ->setAttribute('autocorrect', 'off')
            ->setAttribute('auto-capitalization', 'off')
            ->setAttribute('spellcheck', 'false');
        $this->extend('updateProductSearchForm', $this);

    }

    public function forTemplate()
    {
        $this->orderPriceRange();
        if ($this->hasOnlyThisSection()) {
            // not for search forms that do not belong to a page, e.g. the one in the header
            if ($this->baseListOwner && $this->config()->get('always_only_this_section')) {
                $this->searchOnlyThisSection();

                return parent::forTemplate();
            }
            $title = _t('ProductSearchForm.ONLY_SHOW', 'Only search in');
            if ($this->baseListOwner) {
                $title .= ' <em>' . $this->baseListOwner->Title . '</em> ';
            }
            $title = DBField::create_field('HTMLText', $title);
            $this->Fields()->replaceField(
                'OnlyThisSection',
                CheckboxField::create(
                    'OnlyThisSection',
                    $title,
                    1
                )
            );
        }

        return parent::forTemplate();
    }

    /**
     * "from 70 to 30" is searched as 30 to 70 (see ProductSearchFilter), so it is shown that way too.
     * Done when rendering, as the values may come from the url or from the session.
     */
    protected function orderPriceRange(): void
    {
        $from = $this->Fields()->dataFieldByName('MinimumPrice');
        $to = $this->Fields()->dataFieldByName('MaximumPrice');
        if (! $from || ! $to) {
            return;
        }
        $min = (float) $from->dataValue();
        $max = (float) $to->dataValue();
        if ($max > 0 && $min > $max) {
            $from->setValue($max);
            $to->setValue($min);
        }
    }

    /**
     * says in the label of the keyword field what is searched
     */
    protected function searchOnlyThisSection(): void
    {
        $this->Fields()->dataFieldByName('OnlyThisSection')->setValue(1);
        $this->Fields()->dataFieldByName('Keyword')
            ->setTitle(_t('ProductSearchForm.SEARCH_IN', 'Search in {title}', ['title' => $this->baseListOwner->Title]))
            ->addExtraClass('search-in-section');
    }

    //#######################################
    // set-ers
    //#######################################

    public function setAdditionalGetParameters(string $s): self
    {
        $this->additionalGetParameters = $s;

        return $this;
    }

    /**
     * @param ProductGroup $baseListOwner
     */
    public function setBaseListOwner($baseListOwner): self
    {
        $this->baseListOwner = $baseListOwner;

        return $this;
    }

    /**
     * saves the form into session.
     */
    public function saveDataToSession()
    {
        $data = $this->getData();
        $data = Sanitizer::remove_from_data_array($data);
        $this->setSessionData($data);
    }

    //#######################################
    // do-ers
    //#######################################

    public function doProductSearchForm($data, $form)
    {
        $this->rawData = $data;
        $keyword = $data['Keyword'] ?? $data['keyword'] ?? '';
        // an array (e.g. ?Keyword[]=x) is not a valid keyword
        $this->rawData['Keyword'] = ProductSearchFilter::keyword_sanitised(is_string($keyword) ? $keyword : '');
        SearchHistory::add_entry($this->rawData['Keyword']);
        $this->runFullProcessInner($data);
        $this->doProcessResults();
    }

    protected function runFullProcessInner($data)
    {
        $this->saveDataToSession();
        foreach ($this->Fields()->dataFields() as $field) {
            $name = $field->getName();
            if (! empty($this->rawData[$name])) {
                $this->cleanedData[$name] = $this->rawData[$name];
            }
        }
    }

    /**
     * finalise results.
     */
    protected function doProcessResults()
    {
        //you can add more details here in extensions of this form.
        $this->extend('updateProcessResults');
        $doSearchAtAll = false;
        if (! empty($this->rawData['OnlyThisSection'])) {
            $doSearchAtAll = true;
        } elseif (! $this->checkForInternalItemID()) {
            if (! $this->checkForOneProductTitleMatch() && ! $this->checkForOneCategoryTitleMatch()) {
                $doSearchAtAll = true;
            }
        }
        if ($doSearchAtAll) {
            $link = $this->getResultsPageLink();
            $searchData = $this->getSearchDataForLink();
            $parameters = [];
            if ($searchData !== []) {
                $parameters[] = $this->getVariableContainingSearchParams() . '=' . GetVariables::array_to_url_string($searchData);
            }
            if ($this->additionalGetParameters) {
                $parameters[] = trim((string) $this->additionalGetParameters, '&');
            }
            //important - sort by relevancy (without keywords there is nothing to be relevant to)
            if (! empty($searchData['Keyword'])) {
                $parameters[] = $this->getVariableContainingSortParam() . '=' . $this->defaultSort();
            }
            if ($parameters !== []) {
                $link .= (str_contains($link, '?') ? '&' : '?') . implode('&', $parameters);
            }
            $this->controller->redirect($link);
        }
    }

    /**
     * what goes in the address of the results: only what narrows the list down
     */
    protected function getSearchDataForLink(): array
    {
        $data = $this->cleanedData;
        foreach (['MinimumPrice', 'MaximumPrice'] as $name) {
            // an empty price comes in as "0.00"
            $price = (float) str_replace(',', '', (string) ($data[$name] ?? ''));
            if ($price > 0) {
                $data[$name] = $price;
            } else {
                unset($data[$name]);
            }
        }
        // says nothing if it is always so, or if there is nothing else to search for
        if ($this->config()->get('always_only_this_section') || array_keys($data) === ['OnlyThisSection']) {
            unset($data['OnlyThisSection']);
        }

        return $data;
    }

    //#######################################
    // get-ers
    //#######################################

    protected function getVariableContainingSearchParams(): string
    {
        return Injector::inst()->get(ProductGroupSchema::class)->getSortFilterDisplayValues('SEARCHFILTER', 'getVariable');
    }

    protected function getVariableContainingSortParam(): string
    {
        return Injector::inst()->get(ProductGroupSchema::class)->getSortFilterDisplayValues('SORT', 'getVariable');
    }

    protected function hasOnlyThisSection(): bool
    {
        if ($this->controller instanceof ProductGroupSearchPageController) {
            return false;
        }
        if ($this->baseListOwner instanceof ProductGroupSearchPage) {
            return false;
        }
        if ($this->baseListOwner) {
            return $this->baseListOwner->getProducts()->exists();
        }

        return true;
    }

    /**
     * @return ProductGroup
     */
    protected function getResultsPage()
    {
        if (empty($this->rawData['OnlyThisSection'])) {
            return ProductGroupSearchPage::main_search_page();
        }
        //if no specific section is being searched then we redirect to search page:
        return $this->controller->dataRecord;
    }

    protected function defaultSort(): string
    {
        return $this->Config()->get('default_sort');
    }

    protected function getResultsPageLink(): string
    {
        $redirectToPage = $this->getResultsPage();

        return $redirectToPage->Link();
    }

    protected function getProductClassName(): string
    {
        return Product::class;
    }

    protected function getProductGroupClassName(): string
    {
        return ProductGroup::class;
    }

    protected function checkForInternalItemID()
    {
        return $this->checkForOneInner($this->getProductClassName(), ['InternalItemID' => $this->rawData['Keyword']]);
    }

    protected function checkForOneProductTitleMatch()
    {
        return $this->checkForOneInner($this->getProductClassName(), ['Title' => $this->rawData['Keyword']]);
    }

    protected function checkForOneCategoryTitleMatch()
    {
        return $this->checkForOneInner($this->getProductGroupClassName(), ['Title' => $this->rawData['Keyword']]);
    }

    protected function checkForOneInner(string $className, array $filterArray)
    {
        if ($this->rawData['Keyword']) {
            $filterArray['ShowInSearch'] = 1;
            $productList = $className::get()->filter($filterArray);
            if ($productList->count() === 1) {
                $obj = $productList->first();
                return $this->controller->redirect($obj->Link());
            }
        }

        return false;
    }
}
