<?php
/**
 * CubeCart v6
 * ========================================
 * CubeCart is a registered trade mark of CubeCart Limited
 * Copyright CubeCart Limited 2026. All rights reserved.
 * UK Private Limited Company No. 5323904
 * ========================================
 * Web:   https://www.cubecart.com
 * Email:  hello@cubecart.com
 * License:  GPL-3.0 https://www.gnu.org/licenses/quick-guide-gplv3.html
 */

/**
 * Catalogue controller
 */
class Catalogue
{
    private $_category_count  = 0;
    private $_category_products  = 0;
    private $_category_status_prod_id = array();
    private $_categoryData;
    private $_productHash = array();
    private $_pathElements;
    private $_category_translations = array();
    private $_category_access_cache = array();
    private $_category_restriction_cache = array();
    private $_filemanager_cache = array();
    private $_option_lookup_cache = array();
    private $_stock_max_cache = array();
    private $_pricing_tier_cache = array();
    private $_product_row_cache = array();
    private $_option_required = false;
    private $_options_line_price = 0;
    private $_sort_by_relevance = false;
    private $_where_live_from = '';
    private $_where_live_until = '';
    private $_product_data = array();

    public $image_tags = array();
    public $sale_on = false;

    /* Ceiling on the per-combination stock level published in optionStockMap().
       A skin needs the number to say "only 2 left", but the map is public JSON
       in the page source and dumping the whole inventory there is a different
       matter. Above this, the count is simply omitted. */
    const LOW_STOCK_DISCLOSE_MAX = 10;

    const OPTION_SELECT     = 0;
    const OPTION_TEXTBOX    = 1;
    const OPTION_TEXTAREA   = 2;
    const OPTION_PASSWORD   = 3;
    const OPTION_RADIO      = 4;
    const OPTION_CHECKBOX   = 5;
    const OPTION_DATEPICKER = 6;
    const OPTION_HIDDEN     = 7;
    const OPTION_FILE       = 8;

    // CubeCart_option_group.option_required: 0 is optional and 1 is required. 2 is required and
    // the customer has to make the choice: it is never made for them, even with one value (#4796)
    const OPTION_REQUIRED_CHOOSE = 2;

    private $_options_selectable = array( // fixed values
        self::OPTION_SELECT,
        self::OPTION_RADIO,
        self::OPTION_CHECKBOX,
        self::OPTION_HIDDEN
    );
    
    private $_options_textual = array(
        self::OPTION_TEXTBOX,
        self::OPTION_TEXTAREA,
        self::OPTION_PASSWORD,
        self::OPTION_DATEPICKER,
        self::OPTION_FILE
    );

    private $_options_default = array(
        self::OPTION_SELECT,
        self::OPTION_RADIO,
        self::OPTION_TEXTBOX,
        self::OPTION_TEXTAREA
    );

    /**
     * Class instance
     *
     * @var instance
     */
    protected static $_instance;

    final protected function __construct() {
        $pre_release = $GLOBALS['db']->select('CubeCart_inventory', 'product_id', '`live_from` > UNIX_TIMESTAMP()', false, 1, false, false);
        if($pre_release) {
            $this->_where_live_from = ' AND `live_from` < UNIX_TIMESTAMP() ';
        }
        $post_close = $GLOBALS['db']->select('CubeCart_inventory', 'product_id', '`live_until` > 0 AND `live_until` < UNIX_TIMESTAMP()', false, 1, false, false);
        if($post_close) {
            $this->_where_live_until = ' AND (`live_until` = 0 OR `live_until` > UNIX_TIMESTAMP()) ';
        }
        $this->saleOn();
        if(!CC_IN_ADMIN && !$this->sale_on) {
            $GLOBALS['config']->setSessionConfig('config', array('catalogue_sale_mode' => '0'));
        }
    }

    /**
     * Setup the instance (singleton)
     *
     * @return Catalogue
     */
    public static function getInstance()
    {
        if (!(self::$_instance instanceof self)) {
            self::$_instance = new self();
        }

        return self::$_instance;
    }

    //=====[ Public ]=======================================

    /**
     * Build HTML select of categories
     *
     * @param int $parent_id
     * @param string $breakout
     * @param int $spaces
     * @return array
     */
    public function buildCategoriesDropDown($parent_id = 0, $breakout = '|', $spaces = 0, &$noLoops = array())
    {
        $out = array();
        if (($categories = $GLOBALS['db']->select('CubeCart_category', array('cat_parent_id', 'cat_id', 'cat_name'), array('cat_parent_id' => $parent_id), 'priority, cat_name ASC')) !== false) {
            foreach ($categories as $category) {
                // Prevent never-ending loops!
                if (in_array($category['cat_id'], $noLoops)) {
                    trigger_error('Cat Loop Detected! Cat Path: '.implode(' -> ', $noLoops).'.', E_USER_WARNING);
                    return false;
                }
                $noLoops[] = $category['cat_id'];
                $out[] = array(
                    'cat_id' => $category['cat_id'],
                    'name'  => ($spaces > 0) ? str_repeat('&nbsp;', $spaces).$breakout.' '.$category['cat_name'] : $category['cat_name'],
                );
                if (($children = $GLOBALS['db']->count('CubeCart_category', 'cat_id', array('cat_parent_id' => $category['cat_id']))) !== false) {
                    $out = array_merge($out, $this->buildCategoriesDropDown($category['cat_id'], $breakout, $spaces + 2, $noLoops));
                }
            }
        }

        return $out;
    }

    /**
     * Paginate categories
     *
     * @param int $page
     * @return nothing
     */
    public function categoryPagination($page)
    {
        if ($this->_category_count) {
            //Pagination
            $catalogue_products_per_page = $GLOBALS['gui']->itemsPerPage();
            if(ctype_digit((string)$page)) {
                if (($page * $catalogue_products_per_page) > $this->_category_count) {
                    $new_page = (int)ceil($this->_category_count / $catalogue_products_per_page);
                    if ($new_page < $page) {
                        httpredir(currentPage(null, array('page'=>$new_page)));
                    }
                }
            }
            if (($pages = $GLOBALS['db']->pagination($this->_category_count, $catalogue_products_per_page, $page)) !== false) {
                // Display pagination
                $GLOBALS['smarty']->assign('PAGINATION', $pages);
            }
        }
    }

    /**
     * Build category breadcrumb path
     *
     * @param int $category_id
     * @param string $glue
     * @param bool $link
     * @param bool $reverse_sort
     * @param bool $top
     * @return string
     */
    public function categoryPath($category_id, $glue = '/', $link = true, $reverse_sort = true, $top = true)
    {
        if ($top) {
            $this->_pathElements = null;
        }
        if (is_numeric($category_id) && $category_id > 0) {
            $this->getCategoryData($category_id);
            $this->_categoryTranslation();

            $result = $this->_categoryData;
            $this->_pathElements[] = ($link) ? sprintf('<a href="'.$GLOBALS['storeURL'].'/index.php?_a=viewCat&cat_id=%d">%s</a>', $result['cat_id'], htmlspecialchars($result['cat_name'], ENT_QUOTES, 'UTF-8')) : $result['cat_name'];
            if ($result['cat_parent_id'] != 0) {
                $this->categoryPath($result['cat_parent_id'], $glue, $link, $reverse_sort, false);
            }
        }
        if (is_array($this->_pathElements)) {
            ($reverse_sort) ? krsort($this->_pathElements) : ksort($this->_pathElements);
            return implode($glue, $this->_pathElements);
        }
    }

    /**
     * Create unique option combination identifier
     *
     * @param array $optionsArray
     * @return string
     */
    public function defineOptionsIdentifier($optionsArray)
    {
        if (is_array($optionsArray)) {
            $assign_ids = array();
            foreach ($optionsArray as $value) {
                if (is_numeric($value)) {
                    $assign_ids[] = (int)$value;
                }
                if (is_array($value)) {
                    foreach ($value as $val) {
                        if(!is_numeric($val)) continue;
                        $assign_ids[] = (int)$val;
                    }
                }
            }

            if (!empty($assign_ids)) {
                $query = 'SELECT `option_id`, `value_id` FROM `'.$GLOBALS['config']->get('config', 'dbprefix').'CubeCart_option_assign` WHERE `matrix_include` = 1 AND `assign_id` IN ('.implode(',', $assign_ids).') ORDER BY `option_id`, `value_id` ASC';

                $option_identifiers = $GLOBALS['db']->query($query);
                // Update product code & stock based on options matrix

                $options_identifier_string = '';
                if (!empty($option_identifiers) && is_array($option_identifiers)) {
                    foreach ($option_identifiers as $option_identifier) {
                        $options_identifier_string .= $option_identifier['option_id'].$option_identifier['value_id'];
                    }
                    return md5($options_identifier_string);
                }
            }
        }
        return '';
    }

    /**
     * Work out short description based on config length
     *
     * @param array $product
     * @return string
     */
    public function descriptionShort($product)
    {
        ## Short Description
        $product_precis = $GLOBALS['config']->get('config', 'product_precis');
        $product_precis = (is_numeric($product_precis) && $product_precis > 0) ? $product_precis : 0;
        
        if (empty($product['description_short'])) {
            $short_description = strip_tags($product['description']);
            $substr = true;
        } else {
            // Allow HTML if length without HTML is under the limit
            $short_description = strip_tags($product['description_short']);
            if ($product_precis>0 && strlen($short_description)<=$product_precis) {
                $short_description = $product['description_short'];
                $substr = false;
            } else {
                $substr = true;
            }
        }
        
        if ($substr && $product_precis>0 && strlen($short_description)>$product_precis) {
            return htmlentities(substr(html_entity_decode($short_description, ENT_QUOTES, 'UTF-8'), 0, $product_precis), ENT_QUOTES, 'UTF-8').'&hellip;';
        } else {
            return $short_description;
        }
    }

    /**
     * Display category list page
     *
     * @return bool
     */
    public function displayCategory()
    {

        // Allow hooks to see/change what will be displayed
        $catData = $this->_categoryData;
        $products = $this->_category_products;

        foreach ($GLOBALS['hooks']->load('class.cubecart.pre_display_category') as $hook) {
            include $hook;
        }

        if (isset($catData) && is_array($catData)) {
            if(isset($catData['cat_parse']) && $catData['cat_parse']=='1') {
                $catData['cat_desc'] = $GLOBALS['smarty']->fetch('string:'.$catData['cat_desc']);
            }
            $vars['category'] = $catData;

            if (!empty($catData['cat_image'])) {
                $vars['category']['image'] = $this->imagePath($catData['cat_image'], 'category', 'url');
                $vars['category']['image_tags'] = $GLOBALS['catalogue']->image_tags[$vars['category']['image']] ?? array();
            }
            $GLOBALS['smarty']->assign('category', $vars['category']);
            $meta_data = array(
                'name'   => (isset($catData['cat_name'])) ? $catData['cat_name'] : '',
                'path'   => null,
                'description' => $catData['seo_meta_description'] ?? '',
                'title'   => $catData['seo_meta_title'] ?? ''
            );
            $GLOBALS['seo']->set_meta_data($meta_data);
        } elseif ($_GET['_a'] !== 'saleitems') {
            $GLOBALS['gui']->setError($GLOBALS['language']->catalogue['error_category_error']);
            return false;
        }

        if (!empty($products)) {
            /* productAssign() fills review_score for every row below, but the
               flag that templates gate the stars on was only ever assigned on
               the product page and the homepage — so a category listing had the
               scores and could never show them. Assigned once, not per row. */
            $GLOBALS['smarty']->assign('CTRL_REVIEW', (bool)$GLOBALS['config']->get('config', 'enable_reviews'));

            $this->primeProducts($products);
            foreach ($products as $product) {
                $product = $this->getProductPrice($product);
                // ctrl_stock True when a product is considered 'in stock' for purposes of allowing a purchase, either by actually being in stock or via certain settings
                $product['ctrl_stock'] = (!$product['use_stock_level'] || $GLOBALS['config']->get('config', 'basket_out_of_stock_purchase') || ($product['use_stock_level'] && $GLOBALS['catalogue']->getProductStock($product['product_id'], null, true) > 0)) ? true : false;
                $this->productAssign($product, false);
                $product['url'] = $GLOBALS['seo']->buildURL('prod', $product['product_id'], '&');
                $product['options'] = $GLOBALS['catalogue']->getProductOptions($product['product_id']);
                $vars['products'][] = $product;
            }

            $GLOBALS['smarty']->assign('PRODUCTS', $vars['products']);
        }

        if (!empty($catData)) {
            $GLOBALS['smarty']->assign('SUBCATS', $this->displaySubCategory(isset($_GET['cat_id']) ? $_GET['cat_id'] : ''));
            // Generate Breadcrumbs
            $string = $GLOBALS['seo']->getDirectory((isset($catData['cat_id'])) ? $catData['cat_id'] : '', true, '|');
            $cats = explode('|', $string);
            if (is_array($cats)) {
                foreach ($cats as $cat) {
                    if (preg_match('#^<a href="(.*)">(.*)</a>$#', $cat, $match)) {
                        $GLOBALS['gui']->addBreadcrumb($match[2], $match[1]);
                    }
                }
            }
        }

        // Sorting
        $GLOBALS['smarty']->assign('SORTING', $this->displaySort());
                
        $GLOBALS['smarty']->assign('PAGE_SPLITS', $GLOBALS['gui']->perPageSplits());
        
        foreach ($GLOBALS['hooks']->load('class.cubecart.display_category') as $hook) {
            include $hook;
        }
        $content = $GLOBALS['smarty']->fetch('templates/content.category.php');
        $GLOBALS['smarty']->assign('PAGE_CONTENT', $content);

        return true;
    }

    /**
     * Display product detail page
     *
     * @param int $product
     * @param bool $popularity
     * @return bool
     */
    public function displayProduct($product = false, $popularity = false, $template = 'templates/content.product.php')
    {
        if (isset($product) && is_numeric($product)) {
            if (($product = $this->getProductData($product)) !== false) {
                $condition = $product['condition'] ?? '';
                $product['condition'] = isset($GLOBALS['language']->common[$condition]) ? $GLOBALS['language']->common[$condition] : '-';
                $meta_data = array(
                    'name'   => $product['name'],
                    'path'   => null,
                    'description' => $product['seo_meta_description'] ?? '',
                    'title'   => $product['seo_meta_title'] ?? ''
                );
                $GLOBALS['seo']->set_meta_data($meta_data);

                // Update popularity
                if ($popularity) {
                    $this->_productPopularity($product['product_id']);
                }

                if (isset($_GET['error']) && !empty($_GET['error'])) {
                    switch (strtolower($_GET['error'])) {
                    case 'option':
                        $GLOBALS['gui']->setError($GLOBALS['language']->catalogue['error_option_required']);
                        break;
                    default:
                        // No error defined
                        break;
                    }
                }
                $this->productAssign($product);

                // Show manufacturer
                if (($manufacturer = $this->getManufacturer($product['manufacturer'])) !== false) {
                    $GLOBALS['smarty']->assign('MANUFACTURER', $manufacturer);
                    $GLOBALS['smarty']->assign('MANUFACTURER_GPSR', $this->getManufacturerGPSR($product['manufacturer']));
                }

                // Display gallery
                $GLOBALS['smarty']->assign('GALLERY', ($this->_productGallery($product['product_id'])) ?: array());
                $product_options = $this->displayProductOptions($product['product_id']);
                $GLOBALS['smarty']->assign('OPTIONS', $product_options);

                $allow_purchase = true;
                $out = $hide = false;

                if ((bool)$product['use_stock_level']) {
                    // Get Stock Level
                    $stock_level = ($product_options) ? $this->getProductStock($product['product_id'], null, true) : $product['stock_level'];

                    $product['stock_level'] = ($stock_level>0) ? $stock_level : 0;
                    if ((int)$stock_level <= 0) {
                        // Out of Stock
                        if (!$GLOBALS['config']->get('config', 'basket_out_of_stock_purchase')) {
                            // Not Allowed
                            $allow_purchase = false;
                            $out = true;
                        }
                    }
                }

                if ($GLOBALS['session']->get('hide_prices')) {
                    $allow_purchase = false;
                    $hide = true;
                }

                $GLOBALS['smarty']->assign('CTRL_ALLOW_PURCHASE', $allow_purchase);
                $GLOBALS['smarty']->assign('CTRL_HIDE_PRICES', $hide);
                $GLOBALS['smarty']->assign('CTRL_OUT_OF_STOCK', $out);

                $GLOBALS['smarty']->assign('REVIEW_SCORE_MAX', 5);

                /* Per-combination availability, so the storefront can say a
                   size/colour is sold out BEFORE the customer adds it and gets
                   bounced back. Every skin can use it; see optionStockMap(). */
                $GLOBALS['smarty']->assign('OPTION_STOCK', json_encode($this->optionStockMap((int)$product['product_id'])));
                //Are we displaying reviews, or the "tell-a-friend" form?

                $GLOBALS['smarty']->assign('CTRL_REVIEW', (bool)$GLOBALS['config']->get('config', 'enable_reviews'));
                // Display Reviews
                $page  = (isset($_GET['page']) && !empty($_GET['page'])) ? $_GET['page'] : 1;
                $per_page = 5;
                if (($reviews = $GLOBALS['db']->select('CubeCart_reviews', false, array('approved' => 1, 'product_id' => $product['product_id']), 'time DESC', $per_page, $page)) !== false) {
                    if (($paginate = $GLOBALS['db']->select('CubeCart_reviews', 'SUM(`rating`) AS Score, COUNT(`id`) as Count', array('approved' => 1, 'product_id' => $product['product_id']))) !== false) {
                        $review_count = (int)$paginate[0]['Count'];
                        $review_score = $paginate[0]['Score'];
                        // Anchor the review pager to the reviews block, otherwise page 2
                        // lands the customer back at the top of the product page. All
                        // shipped skins mark it up as id="element-reviews"; an unknown
                        // fragment is harmless, so a custom skin without it is unaffected.
                        $GLOBALS['smarty']->assign('PAGINATION', $GLOBALS['db']->pagination($review_count, $per_page, $page, 5, 'page', 'element-reviews'));
                    }
                    $skin_data = GUI::getInstance()->getSkinData();
                    foreach ($reviews as $review) {
                        if ($review['anon']=='1') {
                            $review['name'] = $GLOBALS['language']->catalogue['review_anon'];
                        }
                        $review['date']  = formatTime($review['time']);
                        $review['date_schema'] = formatTime($review['time'], 'o-m-d', true);
                        if($GLOBALS['config']->get('config', 'enable_reviews')==='1') {
                            $review['gravatar'] = md5(strtolower(trim($review['email'])));
                            if($skin_data['info']['gravatar_ajax']) {
                                $review['gravatar_exists'] = true;
                            } else {
                                $gravatar_url = 'gravatar.com';
                                $gravatar_path = '/avatar/'.$review['gravatar'].'?d=404&r=g';
                                $review['gravatar_src'] = 'https://'.$gravatar_url.$gravatar_path;
                                
                                $request = new Request($gravatar_url, $gravatar_path, 443, true, false, 3, true);
                                $request->skiplog(true);
                                $request->setMethod('get');
                                $request->cache(true);
                                $request->customOption(CURLOPT_NOBODY, true);
                                $request->setSSL();
                                ob_start();
                                $request->send();
                                $result = ob_get_contents();
                                ob_end_clean();
                                $review['gravatar_exists'] = $result ? true : false;
                            }
                        } else {
                            $review['gravatar_exists'] = false;
                        }
                        $vars[] = $review;
                    }
                    $GLOBALS['smarty']->assign('REVIEWS', $vars);
                    $GLOBALS['smarty']->assign('REVIEW_COUNT', (int)$review_count);
                    $GLOBALS['smarty']->assign('REVIEW_AVERAGE', round($review_score/$review_count, 1));
                }
                for ($i = 1; $i <= 5; ++$i) {
                    $star = array(
                        'value'  => $i,
                        'checked' => (isset($_POST['rating']['rating']) && $_POST['rating']['rating'] == $i) ? 'checked="checked"' : '',
                    );
                    $vars['rating_stars'][] = $star;
                    $GLOBALS['smarty']->assign('RATING_STARS', $vars['rating_stars']);
                }

                $product['url'] = $GLOBALS['seo']->buildURL('prod', $product['product_id'], '&');
                $product['options'] = $GLOBALS['catalogue']->getProductOptions($product['product_id']);

                // Get stock level variations for options
                if ($product_options && $stock_variations = $GLOBALS['db']->select('CubeCart_option_matrix', 'MAX(stock_level) AS max_stock, MIN(stock_level) AS min_stock', array('product_id' => $product['product_id'], 'use_stock' => 1, 'status' => 1), false, 1, false, false)) {
                    if (is_numeric($stock_variations[0]['min_stock']) && is_numeric($stock_variations[0]['max_stock'])) {
                        $product['stock_level'] =  ($stock_variations[0]['min_stock'] == $stock_variations[0]['max_stock']) ? $stock_variations[0]['max_stock'] : $stock_variations[0]['min_stock'].' - '.$stock_variations[0]['max_stock'];
                    }
                }
                // Capture the real figure BEFORE the display setting blanks it.
                // These were the other way round, which made
                // unsuppressed_stock_level never actually unsuppressed.
                $product['unsuppressed_stock_level'] = $product['stock_level'];
                $product['stock_level'] = ($GLOBALS['config']->get('config', 'stock_level')=='1') ? $product['stock_level'] : false;
                $GLOBALS['smarty']->assign('PRODUCT', $product);
            }
            if (($category = $GLOBALS['db']->select('CubeCart_category_index', false, array('product_id' => (int)$product['product_id'], 'primary' => 1), array('priority' => 'DESC'), 1)) !== false) {
                $string = $GLOBALS['seo']->getDirectory($category[0]['cat_id'], true, '|');
                $cats = explode('|', $string);
                if (is_array($cats)) {
                    foreach ($cats as $cat) {
                        if (preg_match('#^<a href="(.*)">(.*)</a>$#', $cat, $match)) {
                            $GLOBALS['gui']->addBreadcrumb($match[2], $match[1]);
                        }
                    }
                }
                $GLOBALS['gui']->addBreadcrumb($product['name'], 'index.php?_a=product&product_id='.(string)$product['product_id']);
            }

            // Output to main GUI
            foreach ($GLOBALS['hooks']->load('class.cubecart.display_product') as $hook) {
                include $hook;
            }
            if (isset($contentDefined) && $contentDefined === true) {
                return true;
            }
            # $template lets a caller render the same product variables through a
            # different file. The quick-view endpoint in Cubecart::loadPage() uses
            # it for a fragment; everything else gets the default page.
            $content = $GLOBALS['smarty']->fetch($template);
            $GLOBALS['smarty']->assign('SECTION_NAME', 'product');
            $GLOBALS['smarty']->assign('PAGE_CONTENT', $content);

            return true;
        }

        return false;
    }

    /**
     * Display product option
     *
     * @param int $product_id
     * @param array $selected_options_array
     * @return array/false
     */
    /**
     * Availability of every option combination of a product, for the storefront.
     *
     * Returns:
     *   participants  the assign_ids that take part in a combination
     *   combinations  keyed by those assign_ids, ascending, joined with "|"
     *
     * Keyed on ASSIGN_ID because that is what the form posts and therefore all a
     * browser can see; the matrix's own options_identifier is an md5 of the
     * option/value ids (getOptionsIdentifier) and there is no md5 in a browser.
     * `participants` lets a skin ignore any option that is not part of the
     * matrix, which would otherwise poison the key.
     *
     * Deliberately NOT the stock level: a quantity is competitive information
     * and nothing on the page needs it. Each entry is:
     *   ok    bool    can this combination be added to the basket
     *   note  string  the row's restock note, when it has one
     *
     * A combination missing from the matrix is absent, and callers must treat
     * absent as "no opinion" — the server stays the authority either way.
     *
     * @param int $product_id
     * @return array
     */
    public function optionStockMap($product_id)
    {
        $product_id = (int)$product_id;
        $empty = array('participants' => array(), 'combinations' => array());
        if ($product_id < 1) {
            return $empty;
        }

        // Only options flagged matrix_include take part in a combination.
        $assigned = $GLOBALS['db']->select(
            'CubeCart_option_assign',
            array('assign_id', 'option_id', 'value_id'),
            array('product' => $product_id, 'matrix_include' => 1),
            array('option_id' => 'ASC', 'value_id' => 'ASC')
        );
        if (!$assigned) {
            return $empty;
        }

        $by_option = array();
        $participants = array();
        foreach ($assigned as $row) {
            $by_option[(int)$row['option_id']][] = array('assign_id' => (int)$row['assign_id'], 'value_id' => (int)$row['value_id']);
            $participants[] = (int)$row['assign_id'];
        }
        ksort($by_option);

        /* The cartesian product is what the matrix rows are, so this is normally
           small — but a product with several many-valued options could produce
           thousands. Bail rather than bloat the page; the page then behaves as
           it always has and the server still catches it on submit. */
        $combinations = 1;
        foreach ($by_option as $values) {
            $combinations *= count($values);
            if ($combinations > 500) {
                return $empty;
            }
        }

        $matrix = array();
        if (($rows = $GLOBALS['db']->select('CubeCart_option_matrix', array('options_identifier', 'stock_level', 'use_stock', 'status', 'restock_note'), array('product_id' => $product_id))) !== false) {
            foreach ($rows as $row) {
                $matrix[$row['options_identifier']] = $row;
            }
        }
        if (empty($matrix)) {
            return $empty;
        }

        $sets = array(array());
        foreach ($by_option as $option_id => $values) {
            $expanded = array();
            foreach ($sets as $set) {
                foreach ($values as $value) {
                    $expanded[] = $set + array($option_id => $value);
                }
            }
            $sets = $expanded;
        }

        $allow_out_of_stock = (bool)$GLOBALS['config']->get('config', 'basket_out_of_stock_purchase');
        $map = array();

        foreach ($sets as $set) {
            ksort($set);
            $identifier = '';
            $assign_ids = array();
            foreach ($set as $option_id => $value) {
                // Must match getOptionsIdentifier(): ids concatenated, in this order.
                $identifier .= $option_id.$value['value_id'];
                $assign_ids[] = $value['assign_id'];
            }
            $identifier = md5($identifier);
            if (!isset($matrix[$identifier])) {
                continue;
            }
            $row = $matrix[$identifier];

            if (!$row['status']) {
                $ok = false;
            } elseif (!$row['use_stock']) {
                $ok = true;                       // stock is not tracked for this row
            } else {
                $ok = ($row['stock_level'] > 0) || $allow_out_of_stock;
            }

            $entry = array('ok' => $ok);
            if ($row['use_stock'] && $row['stock_level'] > 0 && $row['stock_level'] <= self::LOW_STOCK_DISCLOSE_MAX) {
                $entry['stock'] = (int)$row['stock_level'];
            }
            if (!empty($row['restock_note'])) {
                $entry['note'] = (string)$row['restock_note'];
            }
            sort($assign_ids, SORT_NUMERIC);
            $map[implode('|', $assign_ids)] = $entry;
        }

        sort($participants, SORT_NUMERIC);
        return array('participants' => $participants, 'combinations' => $map);
    }

    public function displayProductOptions($product_id = null, $selected_options_array = null)
    {
        if (isset($product_id) && is_numeric($product_id)) {
            if (is_array($selected_options_array)) {
                foreach ($selected_options_array as $selected_assign_id => $value) {
                    if (is_array($value)) {
                        foreach ($value as $selected_assign_id => $value) {
                            $selected[$selected_assign_id] = $value;
                        }
                    } else {
                        $selected[$value] = $value;
                    }
                }
            }

            $optionArray = $this->getProductOptions($product_id);
            $this->_options_line_price = 0;
            $option_list = array(); // FIX: initialise before use
            
            if (is_array($optionArray)) {
                if(!isset($this->_product_data[$product_id])) {
                    $this->_product_data[$product_id] = $this->getProductData($product_id);
                }
                foreach ($optionArray as $type => $group) {
                    if (in_array($type, $this->_options_selectable)) {
                        foreach ($group as $key => $option) {
                            $group_priority = $option['priority'];
                            unset($option['priority']);
                            foreach ($option as $value) {
                                if (!isset($option_list[$value['option_id']])) {
                                    $option_list[$value['option_id']] = array(
                                        'type'               => $value['option_type'],
                                        'option_id'          => $value['option_id'],
                                        'option_name'        => $value['option_name'],
                                        'option_weight'      => $value['option_weight'],
                                        'option_description' => $value['option_description'],
                                        'option_default'     => (bool)($value['option_default'] ?? false),
                                        'required'           => (bool)($value['option_required'] ?? false),
                                        'must_choose'        => ((int)($value['option_required'] ?? 0) === self::OPTION_REQUIRED_CHOOSE),
                                        'selected'           => isset($selected[$value['assign_id']]) ? true : false
                                    );
                                }

                                $decimal_price_sign = $value['option_negative'] ? '-' : '';
                                $symbol = (isset($value['option_price']) && $value['option_price']!=0 && $value['option_negative'] == 0) ? '+' : '-';

                                $original_price = isset($value['option_price_original']) ? $value['option_price_original'] : $value['option_price'];
                                $option_list[$value['option_id']]['values'][] = array(
                                    'assign_id'      => $value['assign_id'],
                                    'decimal_price'  => ($value['option_price'] > 0 ? (string)$decimal_price_sign.$value['option_price'] : '0.00'),
                                    'decimal_price_original' => ($original_price > 0 ? (string)$decimal_price_sign.$original_price : '0.00'),
                                    'price'          => (isset($value['option_price']) && $value['option_price']!=0) ? Tax::getInstance()->priceFormat($value['option_price'], true) : false,
                                    'symbol'         => ($value['absolute_price']=='1' && $symbol=='+') ? '' : $symbol,
                                    'value_id'       => $value['value_id'],
                                    'value_name'     => $value['value_name'],
                                    'option_weight'  => $value['option_weight'],
                                    'option_default' => (bool)($value['option_default'] ?? false),
                                    'selected'       => isset($selected[$value['assign_id']]) ? true : false,
                                    'absolute_price' => $value['absolute_price'],
                                    'image'          => (ctype_digit($value['image_id']) && $value['image_id']>0) ? $GLOBALS['catalogue']->imagePath($value['image_id']) : ''
                                );

                                if (isset($selected[$value['assign_id']]) && $selected[$value['assign_id']] > 0) {
                                    if ($value['absolute_price']=='1') {
                                        $this->_options_line_price += $value['option_price'] - $this->_product_data[$product_id]['price_to_pay'];
                                    } else {
                                        if ($value['option_price']>0 && $value['option_negative'] == 0) {
                                            $this->_options_line_price += $value['option_price'];
                                        } elseif ($value['option_price']>0) {
                                            $this->_options_line_price -= $value['option_price'];
                                        }
                                    }
                                }

                                // FIX: moved inside foreach so $value is always a valid array
                                $option_list[$value['option_id']]['priority'] = $group_priority;
                            }
                        }
                    } else if (in_array($type, $this->_options_textual)) {
                        
                        foreach ($group as $key => $option) {
                            $price = (isset($option[0]['option_price']) && $option[0]['option_price']>0) ? Tax::getInstance()->priceFormat($option[0]['option_price']) : false;
                            $symbol = (isset($option[0]['option_price']) && $option[0]['option_negative'] == 0) ? '+' : '-';
                            if(isset($selected[$option[0]['assign_id']]) && !empty($selected[$option[0]['assign_id']])) {
                                $description = trim(str_replace(array($option[0]['option_name'].':','('.$symbol.$price.')'), '', $selected[$option[0]['assign_id']]));
                            } else {
                                $description = '';
                            }

                            $decimal_price_sign = $option[0]['option_negative'] ? '-' : '';
                            $original_price = isset($option[0]['option_price_original']) ? $option[0]['option_price_original'] : $option[0]['option_price'];

                            $option_list[$option[0]['option_id']] = array(
                                'type'               => $option[0]['option_type'],
                                'option_id'          => $option[0]['option_id'],
                                'assign_id'          => $option[0]['assign_id'],
                                'option_name'        => $option[0]['option_name'],
                                'option_description' => $option[0]['option_description'],
                                'required'           => (bool)$option[0]['option_required'],
                                'must_choose'        => ((int)$option[0]['option_required'] === self::OPTION_REQUIRED_CHOOSE),
                                'price'              => $price,
                                'decimal_price'      => (string)$decimal_price_sign.$option[0]['option_price'],
                                'decimal_price_original' => (string)$decimal_price_sign.$original_price,
                                'symbol'             => ($option[0]['absolute_price']=='1' && $symbol=='+') ? '' : $symbol,
                                'priority'           => $option['priority'],
                                'value'              => $description,
                                'absolute_price'     => $option[0]['absolute_price']
                            );

                            if ($option[0]['absolute_price']=='1') {
                                $this->_options_line_price += ($option[0]['option_price'] - $this->_product_data[$product_id]['price_to_pay']);
                            } else {
                                if ($option[0]['option_price']>0 && $option[0]['option_negative'] == 0) {
                                    $this->_options_line_price += $option[0]['option_price'];
                                } elseif ($option[0]['option_price']>0) {
                                    $this->_options_line_price -= $option[0]['option_price'];
                                }
                            }
                        }
                    }
                }
                uasort($option_list, 'cmpmc');
                foreach ($GLOBALS['hooks']->load('class.catalogue.display_product_options') as $hook) {
                    include $hook;
                }
                return $option_list;
            }
        }
        return false;
    }

    /**
     * Display sort on category list
     *
     * @param string $search
     * @return array
     */
    public function displaySort($search = false)
    {
        // Default sort order
        $default = array('field'=>$GLOBALS['config']->get('config', 'product_sort_column'), 'sort'=>$GLOBALS['config']->get('config', 'product_sort_direction'));
        // Sort
        if ($search || $this->_sort_by_relevance) {
            $sorters['Relevance'] = $GLOBALS['language']->common['relevance'];
            $default['field'] = 'Relevance'; // default search order is always 'Relevance'
        }
        $sorters['name']  = $GLOBALS['language']->common['name'];
        $sorters['date_added'] = $GLOBALS['language']->category['sort_date'];

        if (!$GLOBALS['session']->get('hide_prices')) {
            $sorters['price'] = $GLOBALS['language']->common['price'];
        }
        if ($GLOBALS['config']->get('config', 'stock_level')) {
            $sorters['stock_level'] = $GLOBALS['language']->category['sort_stock'];
        }
        
        foreach ($GLOBALS['hooks']->load('class.catalogue.product_sort') as $hook) {
            include $hook;
        }

        $directions = array(
            'DESC' => $GLOBALS['language']->category['sort_high_low'],
            'ASC' => $GLOBALS['language']->category['sort_low_high'],
        );
        $data = [];
        foreach ($sorters as $field => $name) {
            foreach ($directions as $order => $direction) {
                $direction = (isset($GLOBALS['language']->category[strtolower('sort_'.$field.'_'.$order)])) ? $GLOBALS['language']->category[strtolower('sort_'.$field.'_'.$order)] : $direction;
                $assign = array('name' => $name, 'field' => $field, 'order' => $order, 'direction' => $direction);

                if ((isset($_GET['sort'][$field]) && strtoupper($_GET['sort'][$field]) == $order) || (!isset($_GET['sort']) && $field == $default['field'] && $order == $default['sort'])) {
                    $assign['selected'] = 'selected="selected"';
                } else {
                    $assign['selected'] = '';
                }

                $data[] = $assign;
            }
        }
        return $data;
    }

    /**
     * Display subcategories on category list
     *
     * @param int $category_id
     * @return array/false
     */
    public function displaySubCategory($category_id)
    {
        if (!empty($category_id) && is_numeric($category_id)) {
            if (($subcats = $GLOBALS['db']->select('CubeCart_category', false, array('cat_parent_id' => $category_id, 'status' => '1', 'hide' => '0'), array('priority'=>'ASC'))) !== false) {
                $return = array();
                foreach ($subcats as $cat) {
                    if (!$this->categoryAccessAllowed($cat['cat_id'])) {
                        continue;
                    }
                    // Translate
                    $GLOBALS['language']->translateCategory($cat);
                    $products = $this->productCount($cat['cat_id']);
                    
                    if ($products || $GLOBALS['config']->get('config', 'catalogue_show_empty') == '1') {
                        $cat['cat_image'] = $this->imagePath($cat['cat_image'], 'subcategory', 'url');
                        $cat['image_tags'] = $GLOBALS['catalogue']->image_tags[$cat['cat_image']] ?? array();
                        $cat['url'] = $GLOBALS['seo']->buildURL('cat', $cat['cat_id'], '&');
                        $cat['products_number'] = $products;
                        $return[] = $cat;
                    }
                }
                return $return;
            }
        }
        return false;
    }

    /**
     * Convert parameter to int
     *
     * @param undefined $input
     * @return int
     */
    public function get_int($input)
    {
        return (int)$input;
    }

    /**
     * Convert array values to int
     *
     * @param array $input
     * @return array
     */
    public function get_int_array($inputArray)
    {
        return array_map(array(&$this, 'get_int'), $inputArray);
    }

    /**
     * Get specific category data
     *
     * @param int $category_id
     * @return array/false
     */
    public function getCategoryData($category_id)
    {
        if (($result = $GLOBALS['db']->select('CubeCart_category', false, array('cat_id' => $category_id, 'status' => 1))) !== false) {
            if (!$this->categoryAccessAllowed($category_id)) {
                return false;
            }
            $GLOBALS['language']->translateCategory($result[0]);
            $this->_categoryData = $result[0];
            return $this->_categoryData;
        }

        return false;
    }

    /**
     * Get products of specific category
     *
     * @param int $category_id
     * @param int $page
     * @param int $per_page
     * @param bool $hidden
     * @return array/false
     */
    public function getCategoryProducts($category_id, $page = 1, $per_page = 10, $hidden = false)
    {
        if (strtolower($page) == 'all') {
            httpredir(currentPage(array('page')), '', false, $status = 301);
        }

        $where2 = $this->outOfStockWhere(false, 'INV', true);

        if (($result = $GLOBALS['db']->select('`'.$GLOBALS['config']->get('config', 'dbprefix').'CubeCart_category_index` AS `I` INNER JOIN `'.$GLOBALS['config']->get('config', 'dbprefix').'CubeCart_inventory` AS `INV`', '`I`.`product_id`','`I`.`cat_id` = '.(int)$category_id.' AND `I`.`product_id` = `INV`.`product_id` AND `INV`.`status` = 1 '.$where2)) !== false) {
            $this->_category_count = $GLOBALS['db']->numrows();
            if (isset($_GET['sort']) && is_array($_GET['sort'])) {
                foreach ($_GET['sort'] as $field => $direction) {
                    $order[$field] = (strtolower($direction) == 'asc') ? 'ASC' : 'DESC';
                    break;
                }
            } else {
                $order_column = $GLOBALS['config']->get('config', 'product_sort_column');
                $order_direction = $GLOBALS['config']->get('config', 'product_sort_direction');
                $order[$order_column] = $order_direction;
            }
            foreach ($result as $product) {
                $list[] = $product['product_id'];
            }
            foreach ($GLOBALS['hooks']->load('class.catalogue.category_product_list') as $hook) {
                include $hook;
            }
            $productList = $this->getProductData($list, 1, $order, $per_page, $page, true);
        }
        foreach ($GLOBALS['hooks']->load('class.catalogue.category_product_list_return') as $hook) {
            include $hook;
        }
        return (isset($productList) && is_array($productList)) ? $productList : false;
    }


    /**
     * Get status of category from product ID
     *
     * @param int $product_id
     * @return array
     */
    public function getCategoryStatusByProductID($product_id)
    {
        if (is_numeric($product_id) && $product_id>0) {
            if (empty($this->_category_status_prod_id[$product_id])) {
                $query = sprintf("SELECT CI.* , C.status FROM `%1\$sCubeCart_category_index` AS CI, `%1\$sCubeCart_category` AS C WHERE CI.product_id = %2\$d AND CI.cat_id = C.cat_id ORDER BY CI.primary DESC", $GLOBALS['config']->get('config', 'dbprefix'), (int)$product_id);
                if (($data = $GLOBALS['db']->query($query)) !== false) {
                    foreach ($data as $cat_data) {
                        $this->_category_status_prod_id[$cat_data['product_id']][] = $cat_data;
                    }
                }
            }
            if (isset($this->_category_status_prod_id[$product_id])) {
                return $this->_category_status_prod_id[$product_id];
            }
            return array();
        }
        return array();
    }

    /**
     * Get tree of categories & subcategories for navigation
     *
     * @param int $parent_id
     * @return array/false
     */
    public function getCategoryTree($parent_id = 0, $level = 0)
    {
        $level++;
        if (($categories = $GLOBALS['db']->select('CubeCart_category', array('cat_parent_id', 'cat_id', 'cat_name'), array('cat_parent_id' => $parent_id, 'status' => 1, 'hide' => 0), 'priority, cat_name ASC')) !== false) {

            // Write over with translations
            if (!$this->_category_translations && ($translations = $GLOBALS['db']->select('CubeCart_category_language', array('cat_id', 'cat_name'), array('language' => $GLOBALS['language']->current()))) !== false) {
                foreach ($translations as $translation) {
                    $this->_category_translations[$translation['cat_id']] = $translation['cat_name'];
                }
            }

            foreach ($categories as $category) {
                if (!$this->categoryAccessAllowed($category['cat_id'])) {
                    continue;
                }
                $sql = 'SELECT C.`product_id`, I.`use_stock_level` FROM `'.$GLOBALS['config']->get('config', 'dbprefix').'CubeCart_category_index` AS C INNER JOIN `'.$GLOBALS['config']->get('config', 'dbprefix').'CubeCart_inventory` AS I ON I.`product_id` = C.`product_id` WHERE C.cat_id = '.$category['cat_id'].' AND I.status = 1';
                $available_products = $GLOBALS['db']->misc($sql);

                if ($available_products && $GLOBALS['config']->get('config', 'hide_out_of_stock')) {
                    
                    // Hide products out of stock
                    $in_stock = array();
                    foreach ($available_products as $key => $product) {
                        if ($product['use_stock_level']=='1') {
                            if ($options = $GLOBALS['db']->select('CubeCart_option_matrix', array('stock_level', 'use_stock'), array('product_id' => $product['product_id'], 'status' => 1), false, false, false, false)) {
                                $oos_combos = array();
                                foreach ($options as $option) {
                                    if ($option['use_stock']==1 && $option['stock_level']<=0) {
                                        $oos_combos[] = true;
                                    }
                                }
                                // If ALL matrix options are out of stock and all use stock levels
                                if (count($options)==count($oos_combos)) {
                                    unset($available_products[$key]);
                                } else {
                                    $in_stock[] = $product['product_id'];
                                }
                            }
                        }
                    }
                    
                    // Check stock at main level
                    $product_dataset = $GLOBALS['db']->misc($sql.' AND I.use_stock_level = 1 AND I.stock_level <= 0');

                    if ($product_dataset) {
                        foreach ($product_dataset as $key => $product) {
                            if (!in_array($product['product_id'], $in_stock)) {
                                foreach ($available_products as $master_key => $master_product) {
                                    if ($master_product['product_id']==$product['product_id']) {
                                        unset($available_products[$master_key]);
                                    }
                                }
                            }
                        }
                    }
                }

                $products = $available_products ? count($available_products) : 0;

                $children = $GLOBALS['db']->count('CubeCart_category', 'cat_id', array('cat_parent_id' => $category['cat_id'], 'status' => '1'));
                if (($products> 0 || $GLOBALS['config']->get('config', 'catalogue_show_empty')) || $children) {
                    $result = array(
                        'name'  => (isset($this->_category_translations[$category['cat_id']]) && !empty($this->_category_translations[$category['cat_id']])) ? $this->_category_translations[$category['cat_id']] : $category['cat_name'],
                        'cat_id' => $category['cat_id'],
                        'cat_level' => $level,
                        'product_count' => $products
                    );
                    if ($GLOBALS['config']->get('config', 'catalogue_expand_tree') && $children = $this->getCategoryTree($category['cat_id'], $level)) {
                        $result['children'] = $children;
                    }
                    $tree_data[] = $result;
                }
            }
        }
        return (isset($tree_data)) ? $tree_data : false;
    }

    /**
     * Check if the current visitor is allowed to access a category
     *
     * @param int $cat_id
     * @return bool
     */
    public function categoryAccessAllowed($cat_id)
    {
        if (CC_IN_ADMIN) {
            return true;
        }

        $cat_id = (int)$cat_id;
        if (isset($this->_category_access_cache[$cat_id])) {
            return $this->_category_access_cache[$cat_id];
        }

        $restrictions = $this->_getCategoryRestrictions($cat_id);

        // No restrictions found (including ancestors) — unrestricted
        if ($restrictions === null) {
            $this->_category_access_cache[$cat_id] = true;
            return true;
        }

        // Check logged-in user's group memberships
        if (isset($GLOBALS['user']) && $GLOBALS['user']->is()) {
            $memberships = $GLOBALS['user']->getMemberships();
            if ($memberships) {
                foreach ($memberships as $membership) {
                    if (in_array((int)$membership['group_id'], $restrictions['groups'])) {
                        $this->_category_access_cache[$cat_id] = true;
                        return true;
                    }
                }
            }
            $this->_category_access_cache[$cat_id] = false;
            return false;
        }

        // Guest — check guest_access flag
        $allowed = (bool)$restrictions['guest_access'];
        $this->_category_access_cache[$cat_id] = $allowed;
        return $allowed;
    }

    /**
     * Get group restrictions for a category, walking up the parent chain (inheritance)
     *
     * @param int $cat_id
     * @return array|null  null if unrestricted, otherwise ['groups' => [...], 'guest_access' => 0|1]
     */
    private function _getCategoryRestrictions($cat_id)
    {
        $current = (int)$cat_id;
        if (array_key_exists($current, $this->_category_restriction_cache)) {
            return $this->_category_restriction_cache[$current];
        }

        // Siblings share ancestors, and every node on the way up resolves to the
        // same answer, so cache the whole chain rather than just the leaf.
        $chain = array();
        $visited = array();
        $result = null;

        while ($current > 0 && !isset($visited[$current])) {
            $visited[$current] = true;

            if (array_key_exists($current, $this->_category_restriction_cache)) {
                $result = $this->_category_restriction_cache[$current];
                break;
            }
            $chain[] = $current;

            $groups = $GLOBALS['db']->select('CubeCart_category_group', array('group_id'), array('cat_id' => $current));
            if ($groups) {
                $group_ids = array();
                foreach ($groups as $g) {
                    $group_ids[] = (int)$g['group_id'];
                }
                $cat = $GLOBALS['db']->select('CubeCart_category', array('guest_access'), array('cat_id' => $current));
                $guest_access = ($cat) ? (int)$cat[0]['guest_access'] : 1;
                $result = array('groups' => $group_ids, 'guest_access' => $guest_access);
                break;
            }

            // No restrictions on this category — walk up to parent
            $parent = $GLOBALS['db']->select('CubeCart_category', array('cat_parent_id'), array('cat_id' => $current));
            if (!$parent || (int)$parent[0]['cat_parent_id'] === 0) {
                break;
            }
            $current = (int)$parent[0]['cat_parent_id'];
        }

        foreach ($chain as $node) {
            $this->_category_restriction_cache[$node] = $result;
        }

        return $result;
    }

    /**
     * Return the list of option types that carry fixed value attributes (select, radio, checkbox, hidden + hook additions)
     *
     * @return array
     */
    public function getSelectableTypes() {
        return $this->_options_selectable;
    }

    /**
     * Get default product options
     *
     * @return array
     */
    public function getDefaultOptions() {
        $output = array();
        $descriptions = $this->_optionDescriptions();
        foreach($this->_options_default as $key) {
            $output[$key] = $descriptions[$key];
        }
        return $output;
    }

    /**
     * Get specific manufacturer data
     *
     * @param int $manufacturer_id
     * @param bool $placeholder
     * @return string/false
     */
    public function getManufacturer($manufacturer_id, $placeholder = false)
    {
        if (($manufacturers = $GLOBALS['db']->select('CubeCart_manufacturers', false, array('id' => $manufacturer_id))) !== false) {
            if (filter_var($manufacturers[0]['URL'], FILTER_VALIDATE_URL)) {
                return '<a href="'.$manufacturers[0]['URL'].'" target="_blank">'.($placeholder ? '%s' : htmlspecialchars($manufacturers[0]['name'], ENT_QUOTES, 'UTF-8')).'</a>';
            } else {
                return $manufacturers[0]['name'];
            }
        } else {
            return false;
        }
    }

    /**
     * Get specific manufacturer GPSR data
     *
     * @param int $id
     * @return array/false
     */
    public function getManufacturerGPSR($id)
    {
        if (($manufacturer = $GLOBALS['db']->select('CubeCart_manufacturers', false, array('id' => $id))) !== false) {
            $manufacturer[0]['contact_url'] = filter_var($manufacturer[0]['contact_url'], FILTER_VALIDATE_URL) ? $manufacturer[0]['contact_url'] : '';
            $manufacturer[0]['eu_contact_url'] = filter_var($manufacturer[0]['eu_contact_url'], FILTER_VALIDATE_URL) ? $manufacturer[0]['eu_contact_url'] : '';
            $manufacturer[0]['email'] = filter_var($manufacturer[0]['email'], FILTER_VALIDATE_EMAIL) ? $manufacturer[0]['email'] : '';
            $manufacturer[0]['eu_email'] = filter_var($manufacturer[0]['eu_email'], FILTER_VALIDATE_EMAIL) ? $manufacturer[0]['eu_email'] : '';
            $manufacturer[0]['country'] = ctype_digit($manufacturer[0]['country']) ? getCountryFormat($manufacturer[0]['country']) : $manufacturer[0]['country'];
            $manufacturer[0]['eu_country'] = ctype_digit($manufacturer[0]['eu_country']) ? getCountryFormat($manufacturer[0]['eu_country']) : $manufacturer[0]['eu_country'];
            $manufacturer[0]['state'] = ctype_digit($manufacturer[0]['state']) ? getStateFormat($manufacturer[0]['state']) : $manufacturer[0]['state'];
            $manufacturer[0]['eu_state'] = ctype_digit($manufacturer[0]['eu_state']) ? getStateFormat($manufacturer[0]['eu_state']) : $manufacturer[0]['eu_state'];
            return $manufacturer[0];
        } else {
            return false;
        }
    }

    /**
     * Get specific product option data
     *
     * @param int $option_id
     * @param int $assign_id
     * @return array/false
     */
    public function getOptionData($option_id, $assign_id)
    {
        if (($category = $GLOBALS['db']->select('CubeCart_option_group', false, array('option_id' => (int)$option_id))) !== false) {
            // Is it assigned, or was it from an option set?
            if (is_int($assign_id) && $assign_id < 0) {
                // Option Set
                if (($value = $GLOBALS['db']->select('CubeCart_option_value', false, array('value_id' => abs($assign_id)))) !== false) {
                    return array_merge($category[0], $value[0]);
                }
            } else {
                $assigned = $GLOBALS['db']->select('CubeCart_option_assign', false, array('assign_id' => (int)$assign_id));

                foreach ($GLOBALS['hooks']->load('class.catalogue.option_data') as $hook) {
                    include $hook;
                }
                
                if ($assigned) {
                    if ($GLOBALS['config']->get('config', 'catalogue_sale_mode') == 2 && $GLOBALS['config']->get('config', 'catalogue_sale_percentage')>0) {
                        $assigned[0]['option_price'] = $assigned[0]['option_price'] - ($assigned[0]['option_price'] / 100) * $GLOBALS['config']->get('config', 'catalogue_sale_percentage');
                    }
                }
                
                if (is_array($assigned) && in_array($category[0]['option_type'], $this->_options_selectable)) {
                    // Select
                    if (($value = $GLOBALS['db']->select('CubeCart_option_value', false, array('option_id' => $category[0]['option_id'], 'value_id' => $assigned[0]['value_id']))) !== false) {
                        return array_merge($category[0], $assigned[0], $value[0]);
                    }
                } else {
                    // Text
                    if (is_array($assigned) && isset($assigned[0])) {
                        return array_merge($category[0], $assigned[0]);
                    } else {
                        return $category[0];
                    }
                }
            }
        }
        return false;
    }

    /**
     * Get product option price
     *
     * @return float
     */
    public function getOptionsLinePrice()
    {
        return (float)$this->_options_line_price;
    }

    /**
     * See if product option is required
     *
     * @return bool/array
     */
    public function getOptionRequired()
    {
        // If there is only one value OR a default value for every option assign them
        if (isset($_POST['add'])) {
            $single_fixed_options = false;

            $assigned_options = $GLOBALS['db']->select('CubeCart_option_assign', false, array('product' => (int)$_POST['add']));

            if ($assigned_options) {
                $single_fixed_options = true;
                $forced_options = array();
                $default_options = array();
                // First find any default option values
                foreach ($assigned_options as $assigned_option) {
                    // If the store owner set multiple defaults for the same option, only the last one will be used
                    if (!empty($assigned_option['option_default'])) {
                        $default_options[$assigned_option['option_id']] = $assigned_option;
                    }
                }
                foreach ($assigned_options as $assigned_option) {
                    // Always use the default option value if it exists
                    if (isset($default_options[$assigned_option['option_id']])) {
                        $assigned_option = $default_options[$assigned_option['option_id']];
                    }
                    if (isset($forced_options[$assigned_option['option_id']])) {
                        if (empty($default_options[$assigned_option['option_id']])) {
                            $single_fixed_options = false;
                            break;
                        } else {
                            continue; // this option was already handled
                        }
                    }

                    $forced_options[$assigned_option['option_id']] = $assigned_option['assign_id'];

                    $group = $GLOBALS['db']->select('CubeCart_option_group', array('option_type', 'option_required'), array('option_id' => $assigned_option['option_id']));
                
                    if ($group[0]['option_required']=="0") {
                        $single_fixed_options = false;
                        break;
                    }

                    // The customer has to make this choice themselves, so it is never made here (#4796)
                    if ((int)$group[0]['option_required'] === self::OPTION_REQUIRED_CHOOSE) {
                        $single_fixed_options = false;
                        break;
                    }

                    if ($group && in_array($group[0]['option_type'], array(1, 2))) {
                        $single_fixed_options = false;
                        break;
                    }
                }
            }
            if ($single_fixed_options && is_array($forced_options) && count($forced_options)>0) {
                return $forced_options;
            }
        }

        return $this->_option_required;
    }

    /**
     * Get product data
     *
     * @param int $product_id
     * @param int $quantity
     * @param bool $order
     * @param int $per_page
     * @param int $page
     * @param bool $category
     * @param string $options_identifier
     * @param int $assign_id
     * @return array/false
     */
    public function getProductData($product_id, $quantity = 1, $order = false, $per_page = 10, $page = 1, $category = false, $options_identifier = null, $check_category_status = true)
    {
        if ($check_category_status && !is_array($product_id)) {
            $category_data = $this->getCategoryStatusByProductID($product_id);
            $category_status = false;
            if (is_array($category_data)) {
                foreach ($category_data as $trash => $data) {
                    if ($data['status'] == 1) {
                        $category_status = true;
                    }
                }
            }
            if (!$category_status) {
                return false;
            }
        }

        $where = $this->outOfStockWhere(array('product_id' => $product_id, 'status' => 1));

        if (is_array($order) && isset($order['price']) && $GLOBALS['config']->get('config', 'catalogue_sale_mode')) {
            $query = 'SELECT *, IF(`sale_price`> 0 AND `sale_price` < `price`,`sale_price`,`price`) AS `price_sort` FROM '.$GLOBALS['config']->get('config', 'dbprefix').'CubeCart_inventory WHERE '.$where.' ORDER BY `price_sort` '.$order['price'];
            if (!empty($page) && is_numeric($page)) {
                $query = $query.' LIMIT '.$per_page.' OFFSET '.(int)($page-1)*$per_page;
            }
            $result = $GLOBALS['db']->query($query);
        } else {
            /* Called three times per product page (_product, displayProduct,
               displayProductOptions). Only the two reads are cached; the parse,
               pricing and product_data hook below still run every call.
               flushProductCache() clears this when stock moves. */
            $row_key = !CC_IN_ADMIN ? serialize(array($where, $order, $per_page, $page)) : null;
            if ($row_key !== null && array_key_exists($row_key, $this->_product_row_cache)) {
                $result = $this->_product_row_cache[$row_key];
            } else {
                $result = $GLOBALS['db']->select('CubeCart_inventory', false, $where, $order, $per_page, $page, false, false);
                if ($row_key !== null) {
                    $this->_product_row_cache[$row_key] = $result;
                }
            }
        }

        // Get product option specific data
        /* Key by the SQL, not the PHP type: callers pass the id as both '152' and
           152. null and '' stay distinct - IS NULL vs = ''. */
        $matrix_key = null;
        if (!CC_IN_ADMIN) {
            $matrix_key = 'm|'
                .(is_array($product_id) ? implode(',', array_map('strval', $product_id)) : (string)$product_id)
                .'|'.($options_identifier === null ? 'NULL' : 'S'.(string)$options_identifier);
        }
        if ($matrix_key !== null && array_key_exists($matrix_key, $this->_product_row_cache)) {
            $products_matrix_data = $this->_product_row_cache[$matrix_key];
        } else {
            $products_matrix_data = $GLOBALS['db']->select('CubeCart_option_matrix', array('stock_level' , 'product_code', 'upc', 'jan', 'isbn', 'image'), array('product_id' => $product_id, 'options_identifier' => $options_identifier, 'status' => 1), false, false, false, false);
            if ($matrix_key !== null) {
                $this->_product_row_cache[$matrix_key] = $products_matrix_data;
            }
        }
        if ($products_matrix_data) {
            foreach ($products_matrix_data[0] as $key => $value) {
                if (!is_null($value) && !empty($value)) {
                    $result[0][$key] = $value;
                }
            }
        }
        if ($result !== false) {
            $count = count($result);
            $data = array();
            foreach ($result as $product) {
                $product['spec_array'] = self::decodeSpecArray($product['spec_array']);
                $product['product_weight'] = (float)$product['product_weight'];
                $GLOBALS['language']->translateProduct($product);
                $product['description'] = ($product['product_parse']==1) ? $GLOBALS['smarty']->fetch('string:'.$product['description']) : $product['description'];
                $this->getProductPrice($product, $quantity);
                if (!$category && $count == 1) {
                    $data = $product;
                    break;
                } else {
                    $data[$product['product_id']] = $product;
                }
            }
            foreach ($GLOBALS['hooks']->load('class.catalogue.product_data') as $hook) {
                include $hook;
            }
            return $data;
        }

        return false;
    }
    /**
     * Get product hash identifier
     *
     * @param int $product_id
     * @param int $id
     * @return string/false
     */
    public function getProductHash($product_id, $id)
    {
        $inventory = $GLOBALS['db']->select('CubeCart_inventory', array('-updated'), array('product_id' => $product_id));

        if ($inventory == false) {
            return false;
        }

        $data = array(
            $inventory,
            $this->_sortHashData($GLOBALS['db']->select('CubeCart_category_index', array('cat_id','primary'), array('product_id' => $product_id))),
            $this->_sortHashData($GLOBALS['db']->select('CubeCart_option_assign', array('-assign_id', '-product'), array('product' => $product_id))),
            $this->_sortHashData($GLOBALS['db']->select('CubeCart_option_matrix', array('-matrix_id', '-product_id'), array('product_id' => $product_id))),
            $GLOBALS['db']->select('CubeCart_reviews', false, array('product_id' => $product_id)),
            $this->_sortHashData($GLOBALS['db']->select('CubeCart_image_index', array('-id', '-product_id'), array('product_id' => $product_id))),
            $this->_sortHashData($GLOBALS['db']->select('CubeCart_pricing_group', array('-price_id', '-product_id'), array('product_id' => $product_id))),
            $this->_sortHashData($GLOBALS['db']->select('CubeCart_pricing_quantity', array('-discount_id', '-product_id'), array('product_id' => $product_id))),
            $GLOBALS['db']->select('CubeCart_inventory_language', false, array('product_id' => $product_id)),
            $this->_sortHashData($GLOBALS['db']->select('CubeCart_options_set_product', array('-set_product_id', '-product_id'), array('product_id' => $product_id))),
            $GLOBALS['db']->select('CubeCart_seo_urls', false, array('type' => 'prod', 'item_id' => $product_id))
        );
        return $this->_productHash[$id] = md5(serialize($data));
    }

    /**
     * Sort hash data for consistent comparison regardless of row order
     */
    private function _sortHashData($data)
    {
        if (is_array($data)) {
            foreach ($data as &$row) {
                if (is_array($row)) ksort($row);
            }
            unset($row);
            usort($data, function($a, $b) {
                return strcmp(serialize($a), serialize($b));
            });
        }
        return $data;
    }

    /**
     * Get options for specific product
     *
     * @param int $product_id
     * @return array/false
     */
    /**
     * Forget remembered product rows and stock figures. Called by anything that
     * moves stock: order processing deducts, then reads the level back.
     */
    /**
     * A page is about to show these products. Fetch what each one's listing needs in a single
     * statement apiece, where there would otherwise be one for every product (#4756): its SEO
     * path, and the highest stock level among its option combinations. Neither can be left to
     * the query cache: a stale path is a broken link, and stock has to be current.
     *
     * @param array $products Product rows (each with a product_id), or product ids
     */
    public function primeProducts($products)
    {
        if (!is_array($products) || count($products) < 2) {
            return;
        }
        $ids = array();
        foreach ($products as $product) {
            $id = is_array($product) ? (isset($product['product_id']) ? (int)$product['product_id'] : 0) : (int)$product;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        if (isset($GLOBALS['seo']) && is_object($GLOBALS['seo'])) {
            $GLOBALS['seo']->primeItems('prod', $ids);
        }
        // Option stock. The admin does not remember it, being where stock is edited (getProductStock())
        if (CC_IN_ADMIN) {
            return;
        }
        $ids = array_diff_key($ids, $this->_stock_max_cache);
        if (count($ids) < 2) {
            return;
        }
        $prefix = $GLOBALS['config']->get('config', 'dbprefix');
        foreach (array_chunk($ids, 500) as $some) {
            $rows = $GLOBALS['db']->query('SELECT `product_id`, MAX(`stock_level`) AS `stock_level` FROM `'.$prefix.'CubeCart_option_matrix` WHERE `product_id` IN ('.implode(',', $some).') AND `status` = 1 AND `use_stock` = 1 GROUP BY `product_id`', false, 0, false);
            if ($rows === false && $GLOBALS['db']->statementErrno()) {
                return; // left to the lookup each product makes for itself
            }
            foreach ($some as $id) {
                // What that lookup gives a product with no option stock: one row holding nothing
                $this->_stock_max_cache[$id] = array(array('stock_level' => null));
            }
            if (is_array($rows)) {
                foreach ($rows as $row) {
                    $this->_stock_max_cache[(int)$row['product_id']] = array(array('stock_level' => $row['stock_level']));
                }
            }
        }
    }

    public function flushProductCache()
    {
        $this->_product_row_cache = array();
        $this->_stock_max_cache   = array();
    }

    /**
     * Read option definition rows, remembered for this request only.
     *
     * Products share option sets, so a listing issued the same group/value
     * SELECT once per product. Reference data; admin skips it, being where
     * options are edited.
     *
     * @param string $table
     * @param array|false $columns
     * @param array $where
     * @param array|false $order
     * @return array|false
     */
    private function _optionLookup($table, $columns, $where, $order = false)
    {
        if (CC_IN_ADMIN) {
            return $GLOBALS['db']->select($table, $columns, $where, $order);
        }

        $key = $table.'|'.serialize($columns).'|'.serialize($where).'|'.serialize($order);
        if (!array_key_exists($key, $this->_option_lookup_cache)) {
            $this->_option_lookup_cache[$key] = $GLOBALS['db']->select($table, $columns, $where, $order);
        }
        return $this->_option_lookup_cache[$key];
    }

    public function getProductOptions($product_id = null)
    {
        $sale_percent = ($GLOBALS['config']->get('config', 'catalogue_sale_mode') == 2 && $GLOBALS['config']->get('config', 'catalogue_sale_percentage')>0) ? $GLOBALS['config']->get('config', 'catalogue_sale_percentage') : false;

        if (($setlist = $this->_optionLookup('CubeCart_options_set_product', array('set_id'), array('product_id' => (int)$product_id))) !== false) {
            // Fetch Option Sets
            foreach ($setlist as $set_data) {
                if (($sets = $this->_optionLookup('CubeCart_options_set_member', false, array('set_id' => (int)$set_data['set_id']))) !== false) {
                    foreach ($sets as $set) {
                        $set_members[] = $set['set_member_id'];
                        $set_groups[] = $set['option_id'];
                        $set_values[$set['option_id']][] = $set['value_id'];
                    }
                    // As above: same rows, shareable cache key.
                    $set_members = array_values(array_unique($set_members));
                    $set_groups  = array_values(array_unique($set_groups));
                    foreach ($set_values as $k => $v) {
                        $set_values[$k] = array_values(array_unique($v));
                    }
                    if (($groups = $this->_optionLookup('CubeCart_option_group', false, array('option_id' => $set_groups), array('priority' => 'ASC', 'option_name' => 'ASC'))) !== false) {
                        foreach ($groups as $group) {
                            if ($group['option_required']) {
                                $this->_option_required = true;
                            }
                            if (in_array($group['option_type'], $this->_options_selectable)) {
                                if (isset($set_values[$group['option_id']]) && !empty($set_values[$group['option_id']])) {
                                    $value_id = $set_values[$group['option_id']];
                                }
                                if (is_array($value_id) && ($values = $this->_optionLookup('CubeCart_option_value', false, array('value_id' => $value_id), array('priority' => 'ASC', 'value_name' => 'ASC'))) !== false) {
                                    foreach ($values as $value) {
                                        if (($assigns = $this->_optionLookup('CubeCart_option_assign', false, array('value_id' => $value['value_id'], 'option_id' => $value['option_id'], 'product' => (int)$product_id, 'set_member_id' => $set_members))) !== false) {
                                            foreach ($assigns as $assign) {
                                                if (!$assign['set_enabled']) {
                                                    continue;
                                                }
                                                if ($sale_percent) {
                                                    $assign['option_price_original'] = $assign['option_price'];
                                                    $assign['option_price'] = $assign['option_price'] - ($assign['option_price'] / 100) * $sale_percent;
                                                }
                                                $option_array[$group['option_type']][$value['option_id']][] = array_merge($group, $value, $assign);
                                            }
                                        } else {
                                            ## Unassigned, default option from set
                                            $option_array[$group['option_type']][$value['option_id']][] = array_merge($group, $value, array('assign_id' => (int)($value['value_id']*(-1))));
                                        }
                                    }
                                }
                            } else {
                                // Text option
                                if (($assigns = $this->_optionLookup('CubeCart_option_assign', false, array('option_id' => $group['option_id'], 'product' => (int)$product_id))) !== false) {
                                    if ($sale_percent) {
                                        $assigns[0]['option_price_original'] = $assigns[0]['option_price'];
                                        $assigns[0]['option_price'] = $assigns[0]['option_price'] - ($assigns[0]['option_price'] / 100) * $sale_percent;
                                    }
                                    $assign = $assigns[0];
                                } else {
                                    $assign = array();
                                }
                                $assign['assign_id'] = $product_id.$set_data['set_id'].$group['option_id'];
                                $option_array[$group['option_type']][$group['option_id']][] = array_merge($group, $assign);
                            }
                            $option_array[$group['option_type']][$group['option_id']]['priority'] = $group['priority'];
                            unset($group);
                        }
                    }
                    unset($set_members, $set_groups, $set_values);
                }
            }
        }

        if (($products = $this->_optionLookup('CubeCart_option_assign', false, array('product' => (int)$product_id, 'set_member_id' => 0, 'set_enabled' => '1'))) !== false) {
            $option = array();

            $sale_percent = ($GLOBALS['config']->get('config', 'catalogue_sale_mode') == 2 && $GLOBALS['config']->get('config', 'catalogue_sale_percentage')>0) ? $GLOBALS['config']->get('config', 'catalogue_sale_percentage') : false;

            foreach ($products as $assigned) {
                if ($sale_percent) {
                    $assigned['option_price_original'] = $assigned['option_price'];
                    $assigned['option_price'] = $assigned['option_price'] - ($assigned['option_price'] / 100) * $sale_percent;
                }

                if ($assigned['option_id'] > 0) {
                    $option[$assigned['option_id']][] = $assigned;
                    $top[] = $assigned['option_id'];
                    $mid[] = $assigned['value_id'];
                }
            }
            // Built one row per assigned value: `IN (1,1,1,1,1,1,3,3,3)`. Same rows
            // either way, but the deduped list is what makes the cache key shared.
            if (isset($top)) {
                $top = array_values(array_unique($top));
            }
            if (isset($mid)) {
                $mid = array_values(array_unique($mid));
            }
            if (($categories = $this->_optionLookup('CubeCart_option_group', false, array('option_id' => $top), array('priority' => 'ASC', 'option_name' => 'ASC'))) !== false) {
                foreach ($categories as $category) {
                    $array = false;
                    if ($category['option_required']) {
                        $this->_option_required = true;
                    }
                    if (in_array($category['option_type'], $this->_options_selectable)) {
                        // Get Option Values
                        if (($values = $this->_optionLookup('CubeCart_option_value', false, array('option_id' => $category['option_id'], 'value_id' => $mid), array('priority' => 'ASC', 'value_name' => 'ASC'))) !== false) {
                            foreach ($values as $value) {
                                foreach ($option[$value['option_id']] as $opt) {
                                    if ($opt['value_id'] == $value['value_id']) {
                                        $option_array[$category['option_type']][$category['option_id']][] = array_merge($category, $value, $opt);
                                    }
                                }
                            }
                        }
                    } else {
                        // Text Options
                        foreach ($option[$category['option_id']] as $opt) {
                            $option_array[$category['option_type']][$category['option_id']][] = array_merge($category, $opt);
                            break;
                        }
                    }
                    $option_array[$category['option_type']][$category['option_id']]['priority'] = $category['priority'];
                }
            }
        }
        // Sort option values
        if (isset($option_array) && is_array($option_array)) {
            foreach ($option_array as $type => $option_list) {
                if (is_array($option_list)) {
                    foreach ($option_list as $oid => $array) {
                        uasort($array, 'cmpmc');
                        $option_array[$type][$oid] = $array;
                    }
                }
            }
        }


        if (isset($option_array) && is_array($option_array)) {
            foreach ($GLOBALS['hooks']->load('class.catalogue.product_options') as $hook) {
                include $hook;
            }
            return $option_array;
        }

        return false;
    }

    /**
     * Get product price
     *
     * @param array $product_data
     * @return array/false
     */
    public function getProductPrice(&$product_data, $quantity = 1, $retail_only = false)
    {
        if (isset($product_data['product_id']) && is_numeric($product_data['product_id'])) {
            $product_id = (int)$product_data['product_id'];
            $group_id = 0;

            // Check for group pricing
            if ($retail_only === false && empty($product_data['ctrl_priced'])) {
                if (isset($GLOBALS['user']) && $GLOBALS['user']->is() && ($memberships = $GLOBALS['user']->getMemberships()) !== false) {
                    $group_id = array();
                    foreach ($memberships as $membership) {
                        $group_id[] = $membership['group_id'];
                    }
                    // Comparison data for best price
                    $prices = array(
                        'standard' => array(
                            'price' => $product_data['price'],
                            'sale_price' => $product_data['sale_price']
                        ),
                        'category' => array(
                            'price' => $product_data['price'],
                            'sale_price' => $product_data['sale_price']
                        ),
                        'product' => array(
                            'price' => $product_data['price'],
                            'sale_price' => $product_data['sale_price']
                        )
                    );
                    // Check category discounts
                    if(($pricing_group = $GLOBALS['db']->select('CubeCart_category_discount', false, array('cat_id' => $product_data['cat_id'], 'group_id' => $group_id), array('percent' => 'DESC'), 1)) !== false) {
                        if($pricing_group[0]['percent']>0) {
                            $prices['category']['price'] = $product_data['price']*((100-$pricing_group[0]['percent'])/100);
                            $prices['category']['sale_price'] = $product_data['sale_price']*((100-$pricing_group[0]['percent'])/100);
                        }
                    }
                    // Check specific product group pricing
                    if (($pricing_group = $GLOBALS['db']->select('CubeCart_pricing_group', false, array('product_id' => $product_id, 'group_id' => $group_id), array('price' => 'ASC'), 1)) !== false) {
                        $prices['product']['price'] = $pricing_group[0]['price'];
                        $prices['product']['sale_price'] = $pricing_group[0]['sale_price'];
                        $product_data['tax_inclusive'] = $pricing_group[0]['tax_inclusive']; # do not rely on retail price setting!
                        $product_data['tax_type'] = $pricing_group[0]['tax_type'];
                    }
                    // Give the customer the lowest price but sale price can't be 0.00 if there is one of value
                    $sale_price = '0.00';
                    foreach($prices as $type => $price) {
                        $product_data['price'] = $price['price'] < $product_data['price'] ? $price['price'] : $product_data['price'];
                        if($sale_price == '0.00' && $price['sale_price'] > 0) {
                            $sale_price = $price['sale_price'];
                        }
                        if($sale_price > 0 && $price['sale_price'] < $sale_price) {
                            $sale_price = $price['sale_price'];
                        }
                        $product_data['sale_price'] = $sale_price;
                    }
                    unset($prices, $price);
                }
                // Mark priced so a second pricing pass cannot re-apply
                // (and compound) the percentage group/category discount.
                $product_data['ctrl_priced'] = true;
            }

            foreach ($GLOBALS['hooks']->load('class.cubecart.product_postgroup_price') as $hook) {
                include $hook;
            }

            //Are we in sale mode?
            $sale = false;
            $product_data['ctrl_sale'] = false;
            $product_data['price_to_pay'] = $product_data['price'];
            $product_data['full_base_price'] = $product_data['price'];

            switch ((int)$GLOBALS['config']->get('config', 'catalogue_sale_mode')) {
            case 0:
                break;
            case 1:
                if ($product_data['sale_price'] && ($product_data['sale_price'] > 0 && $product_data['sale_price'] != Tax::getInstance()->priceFormatHidden())) {
                    $product_data['price_to_pay'] = $product_data['sale_price'];
                    $product_data['ctrl_sale'] = true;
                }
                $sale = true;
                break;
            case 2:
                if (!$GLOBALS['config']->isEmpty('config', 'catalogue_sale_percentage')) {
                    $product_price = $product_data['price'];
                    //Make sure the first character is a digit
                    $product_price = preg_replace('/[^0-9.]*/', '', $product_price);
                    settype($product_price, "float");
                    $product_data['sale_price'] = $product_price - ($product_price / 100) * $GLOBALS['config']->get('config', 'catalogue_sale_percentage');

                    $product_data['ctrl_sale'] = ($product_data['sale_price'] > 0 && $product_data['sale_price'] != Tax::getInstance()->priceFormatHidden()) ? true : false;
                    $product_data['price_to_pay'] = $product_data['sale_price'];
                    $sale = true;
                }
                break;
            }


            // Retail tiers (group 0) apply to everyone. Without them a logged-in customer
            // who belongs to any group searches `group_id IN (n)`, which matches nothing,
            // and the quantity discount silently disappears. Written out because where()
            // drops 0 from an IN list.
            $search = 'product_id = '.$product_id.' AND group_id IN ('.implode(',', array_map('intval', array_merge(array(0), (array)$group_id))).')';

            // Same product is priced more than once per page.
            $tier_key = serialize($search);
            if (!CC_IN_ADMIN && array_key_exists($tier_key, $this->_pricing_tier_cache)) {
                $pricing = $this->_pricing_tier_cache[$tier_key];
            } else {
                $pricing = $GLOBALS['db']->select('CubeCart_pricing_quantity', array('quantity', 'price'), $search, array('quantity' => 'ASC', 'price' => 'ASC'));
                if (!CC_IN_ADMIN) {
                    $this->_pricing_tier_cache[$tier_key] = $pricing;
                }
            }
            if ($pricing !== false) {
                foreach ($pricing as $price) {
                    $tier = ($GLOBALS['config']->get('config', 'catalogue_sale_mode')==2) ? ($price['price'] - ($price['price'] / 100) * $GLOBALS['config']->get('config', 'catalogue_sale_percentage')) : $price['price'];
                    // Retail and group tiers can both match the same quantity - keep the cheaper.
                    if (!isset($prices[$price['quantity']]) || $tier < $prices[$price['quantity']]) {
                        $prices[$price['quantity']] = $tier;
                    }
                }
                krsort($prices);
                // Ok so we need to get quantity for other items with same product ID for quantity discounts.
                // e.g. 1 x Blue Widget + 2 x Red Widget
                $original_quantity = $quantity;
                if (is_array($GLOBALS['cart']->basket) && isset($GLOBALS['cart']->basket['contents']) && is_array($GLOBALS['cart']->basket['contents'])) {
                    $quantity = 0;
                    foreach ($GLOBALS['cart']->basket['contents'] as $hash => $item) {
                        if ($item['id']==$product_id) {
                            $quantity += $item['quantity'];
                        }
                    }
                }
                $quantity = ($quantity==0) ? $original_quantity : $quantity;

                foreach ($prices as $quant => $price) {
                    if ($quant > $quantity) {
                        continue;
                    } else {
                        //If the sale price is still better than the quantity price use the sale price
                        if (!$sale || ((float)$product_data['sale_price'] == 0) || ($sale && $product_data['sale_price'] > $price)) {
                            $product_data['price'] = $price;
                            $product_data['sale_price'] = $price;
                            $product_data['price_to_pay'] = $price;
                        }
                        break;
                    }
                }
            }

            foreach ($GLOBALS['hooks']->load('class.cubecart.product_price') as $hook) {
                include $hook;
            }

            if ($sale && $product_data['sale_price'] >= $product_data['price']) {
                $product_data['ctrl_sale'] = false;
            }
            return $product_data;
        }

        return false;
    }

    /**
     * Check product stock level
     *
     * @param array $product_id
     * @param string $options_identifier_string
     * @param bool $return_max
     * @return array/false
     */
    /**
     * Has this person bought this product?
     *
     * Counts only orders tied to the customer account, because nothing today
     * proves a registered address belongs to the person using it. See the note
     * in the body before adding an email match back.
     *
     * @param int    $product_id
     * @param int    $customer_id  0 for a guest
     * @param string $email
     * @return bool
     */
    public function hasPurchased($product_id, $customer_id = 0, $email = '')
    {
        $product_id  = (int)$product_id;
        $customer_id = (int)$customer_id;
        $email       = trim((string)$email);

        if ($product_id <= 0 || $customer_id <= 0) {
            return false;
        }

        // Deliberately customer id only.
        //
        // Matching on the order email looks harmless and is not: registration
        // does not prove control of the address (verify/verify_expires on
        // CubeCart_customer serve password recovery, nothing checks an address
        // at sign up), so anyone who knows an address that placed guest orders
        // could register with it and inherit those purchases, badge included.
        // That is the exact spam route this setting exists to close.
        //
        // Re-enable the email match only once an address is proven, and gate it
        // on that proof rather than on the address alone.
        $conditions = array();
        if ($customer_id > 0) {
            $conditions[] = 'OS.`customer_id` = '.$customer_id;
        }
        if (empty($conditions)) {
            return false;
        }

        // Processing counts as well as Complete: plenty of stores never move an
        // order past Processing, and requiring Complete would silently refuse
        // reviews from people who really did buy the product.
        $statuses = implode(',', array(Order::ORDER_PROCESS, Order::ORDER_COMPLETE));

        $result = $GLOBALS['db']->query(sprintf(
            'SELECT OI.`id` FROM `%1$sCubeCart_order_inventory` AS OI
             INNER JOIN `%1$sCubeCart_order_summary` AS OS ON OS.`cart_order_id` = OI.`cart_order_id`
             WHERE OI.`product_id` = %2$d AND OS.`status` IN (%3$s) AND (%4$s) LIMIT 1',
            $GLOBALS['config']->get('config', 'dbprefix'),
            $product_id,
            $statuses,
            implode(' OR ', $conditions)
        ));

        return !empty($result);
    }

    /**
     * Who is allowed to write a review, given the store's setting?
     *
     * Returns an array of 'allowed' and, when not allowed, a 'reason' key the
     * skin can turn into a message.
     *
     * @param int $product_id
     * @return array{allowed:bool, reason:string, verified:bool, message:string}
     */
    public function reviewEligibility($product_id)
    {
        // Absent means a store that predates the setting. Default to the
        // strictest option rather than 0, so the shipped behaviour matches a
        // fresh install even if the upgrade seed did not run.
        $mode      = $GLOBALS['config']->get('config', 'review_eligibility');
        $mode      = ($mode === null || $mode === false || $mode === '') ? 2 : (int)$mode;
        $logged_in = $GLOBALS['user']->is();
        $verified  = false;

        if ($logged_in) {
            $verified = $this->hasPurchased(
                $product_id,
                $GLOBALS['user']->get('customer_id'),
                $GLOBALS['user']->get('email')
            );
        }

        switch ($mode) {
            case 2: // Verified purchasers only
                if (!$logged_in) {
                    // A guest could be asked for an email and checked against
                    // orders, but nothing proves the address is theirs, so the
                    // strict setting requires an account.
                    return $this->_reviewBlocked('purchaser');
                }
                return $verified
                    ? array('allowed' => true, 'reason' => '', 'verified' => true, 'message' => '')
                    : $this->_reviewBlocked('purchaser');
            case 1: // Logged-in customers only
                return $logged_in
                    ? array('allowed' => true, 'reason' => '', 'verified' => $verified, 'message' => '')
                    : $this->_reviewBlocked('customer');
            default: // Anyone, the shipped behaviour
                return array('allowed' => true, 'reason' => '', 'verified' => $verified, 'message' => '');
        }
    }

    /**
     * The "you cannot review this" message, with "sign in" as a real link.
     *
     * Built here rather than in each skin so the wording, the link and the
     * translation live in one place. The query string form of the login URL is
     * used deliberately: it works whether or not SEO URLs are switched on.
     *
     * @param string $reason 'customer' or 'purchaser'
     * @return array
     */
    private function _reviewBlocked($reason)
    {
        // Guest checkout means a buyer may have no account at all, so pointing
        // them only at sign in is a dead end. Registering with the address they
        // ordered with is enough: hasPurchased() matches on the order email as
        // well as the customer id, so eligibility follows immediately.
        $sign_in = sprintf(
            '<a href="%s/index.php?_a=login">%s</a>',
            $GLOBALS['storeURL'],
            $GLOBALS['language']->common['sign_in']
        );
        $register = sprintf(
            '<a href="%s/index.php?_a=register">%s</a>',
            $GLOBALS['storeURL'],
            $GLOBALS['language']->common['create_an_account']
        );
        return array(
            'allowed'  => false,
            'reason'   => $reason,
            'verified' => false,
            'message'  => sprintf($GLOBALS['language']->catalogue['error_review_'.$reason], $sign_in, $register)
        );
    }

    public function getProductStock($product_id = null, $options_identifier_string = null, $return_max = false, $check_existing = false, $quantity = false)
    {
        // Choose option combination specific stock
        if (is_numeric($product_id) && (!empty($options_identifier_string) || $return_max == true)) {
            if ($return_max) {
                $rows = 'MAX(stock_level) AS `stock_level`';
                $where = array('product_id' => (int)$product_id, 'status' => 1, 'use_stock' => 1);
            } else {
                $rows = array('stock_level', 'restock_note');
                $where = array('product_id' => (int)$product_id, 'options_identifier' => $options_identifier_string, 'status' => 1, 'use_stock' => 1);
            }
            // $return_max selects stock_level alone, so the restock_note session
            // write below cannot fire. The other branch stays uncached for that.
            if ($return_max && !CC_IN_ADMIN && array_key_exists((int)$product_id, $this->_stock_max_cache)) {
                $products_matrix = $this->_stock_max_cache[(int)$product_id];
            } else {
                $products_matrix = $GLOBALS['db']->select('CubeCart_option_matrix', $rows, $where, false, 1, false, false);
                if ($return_max && !CC_IN_ADMIN) {
                    $this->_stock_max_cache[(int)$product_id] = $products_matrix;
                }
            }
            if ($products_matrix) {
                if (is_numeric($products_matrix[0]['stock_level'])) {
                    if (!empty($products_matrix[0]['restock_note'])) {
                        $GLOBALS['session']->set('restock_note', $products_matrix[0]['restock_note']);
                    }
                    return $products_matrix[0]['stock_level'];
                }
            }
        }

        // Fall back to traditional stock check if there are no results for the combination or it is not used
        if (is_numeric($product_id) && ($products = $GLOBALS['db']->select('CubeCart_inventory', array('stock_level'), array('product_id' => (int)$product_id), false, 1, false, false)) !== false) {
            
            // Check this product id isn't already in the cart with different options identifier
            if ($check_existing) {
                if (is_array($check_existing)) {
                    foreach ($check_existing as $key => $value) {
                        if ($value['id'] == $product_id) {
                            $products[0]['stock_level'] -= 	$quantity;
                        }
                    }
                }
            }

            return $products[0]['stock_level'];
        }

        return false;
    }

    /**
     * Build the JSON-ready payload for the admin image picker.
     *
     * @param array  $file_ids ordered list of file_ids that are currently
     *                         selected (main first); missing rows are skipped.
     * @param string $mode     'images' (default) or 'digital'. Digital files
     *                         have no thumbnail; the JS falls back to an icon.
     * @return array  [{file_id, filename, filepath, thumb}, ...]
     */
    public function imagePickerPayload(array $file_ids, $mode = 'images')
    {
        $file_ids = array_values(array_filter(array_map('intval', $file_ids)));
        if (empty($file_ids)) {
            return array();
        }
        $pfx = $GLOBALS['config']->get('config', 'dbprefix');
        $in  = implode(',', $file_ids);
        $rows = $GLOBALS['db']->misc("SELECT `file_id`, `filename`, `filepath` FROM `{$pfx}CubeCart_filemanager` WHERE `file_id` IN ($in)", false);
        if (!is_array($rows)) {
            return array();
        }
        // Re-order by the caller's input so position 1 = main is preserved.
        $by_id = array();
        foreach ($rows as $r) {
            $by_id[(int)$r['file_id']] = $r;
        }
        $out = array();
        foreach ($file_ids as $fid) {
            if (!isset($by_id[$fid])) continue;
            $r = $by_id[$fid];
            $out[] = array(
                'file_id'  => (int)$r['file_id'],
                'filename' => (string)$r['filename'],
                'filepath' => (string)($r['filepath'] ?? ''),
                'thumb'    => ($mode === 'digital') ? '' : $this->imagePath($fid, 'small', 'url'),
            );
        }
        return $out;
    }

    /**
     * Get image path
     *
     * @param int/string $input
     * @param string $mode
     * @param string $path
     * @param bool $return_placeholder
     * @return string
     */
    public function imagePath($input, $mode = 'medium', $path = 'relative', $return_placeholder = true)
    {
        foreach ($GLOBALS['hooks']->load('class.catalogue.imagepath') as $hook) {
            include $hook;
        }
        
        if (is_numeric($input)) {
            // Asked once per skin image mode, per gallery image. Nothing on the
            // front end writes this table. Admin skips it: renames land mid-request.
            $file_id = (int)$input;
            if (!CC_IN_ADMIN && array_key_exists($file_id, $this->_filemanager_cache)) {
                $result = $this->_filemanager_cache[$file_id];
            } else {
                $result = $GLOBALS['db']->select('CubeCart_filemanager', false, array('file_id' => $file_id));
                if (!CC_IN_ADMIN) {
                    $this->_filemanager_cache[$file_id] = $result;
                }
            }
            if ($result !== false) {
                $file  = $result[0]['filepath'].$result[0]['filename'];
            } else {
                $return_placeholder = true;
            }
        } elseif (!empty($input)) {
            $file  = str_replace(array('images/cache/', 'images/uploads/'), '', (string)$input);
        }

        $skins = $GLOBALS['gui']->getSkinData();
        // Fetch a default image, just in case...
        if (is_array($mode)) {
            foreach ($mode as $mode_name) {
                if (isset($skins['images'][$mode_name])) {
                    $mode = $mode_name;
                    break;
                }
            }
        }
        $placeholder_image = '';
        if ($return_placeholder && isset($skins['images'][$mode])) {
            $default = (string)$skins['images'][$mode]['default'];
            
            if (isset($skins['styles'][$GLOBALS['gui']->getStyle()]['images']) && !empty($skins['styles'][$GLOBALS['gui']->getStyle()]['images'])) { // do we use a separate style folder for images?
                $files = cc_glob('skins/'.$GLOBALS['gui']->getSkin().'/'.'images/{common,'.$GLOBALS['gui']->getStyle().'}/'.$default);
            } else {
                $files = glob('skins/'.$GLOBALS['gui']->getSkin().'/'.'images/'.$default);
            }
            if ($files && !empty($files[0])) {
                $placeholder_image = $files[0];
            }
        }

        if (isset($file) && !empty($file) && !preg_match('/^skins\//', $file) && file_exists(CC_ROOT_DIR.'/images/source/'.$file)) {
            $source = CC_ROOT_DIR.'/images/source/'.$file;
        } else {
            $source = CC_ROOT_DIR.'/'.$placeholder_image;
            $file = $placeholder_image;
        }

        /* A vector placeholder is served where it lives. Everything below
         * assumes images/source + a GD rasterise, and neither works for an SVG
         * under skins/ — the URL builders would point at a path that does not
         * exist. Restricted to skins/: an SVG *uploaded* as a product image is
         * genuinely in images/source and already resolves. */
        if (!empty($file) && preg_match('#^skins/#', $file) && preg_match('#\.svgz?$#i', $file) && file_exists($source)) {
            switch (strtolower($path)) {
                case 'filename':
                    return basename($file);
                case 'root':
                    return CC_ROOT_DIR.'/'.$file;
                case 'url':
                    return $GLOBALS['storeURL'].'/'.$file;
                case 'rel':
                case 'relative':
                    return $GLOBALS['rootRel'].$file;
                default:
                    trigger_error('No image path set', E_USER_NOTICE);
                    return false;
            }
        }

        if (!is_dir($source) && file_exists($source)) {
            if ($mode == 'source') {
                $folder  = 'source';
                $filename = $file;
            } else {
                $folder = 'cache';
                if (isset($skins['images'][$mode])) {
                    $data = $skins['images'][$mode];
                    if (!preg_match('#(.+)(\.\w+)$#', $file, $match)) {
                        // Source filename has no usable basename + extension —
                        // serving from cache would produce ill-named files
                        // (e.g. ".500"). Fall back to the source path.
                        return $this->imagePath($input, 'source', $path, $return_placeholder);
                    }
                    $size  = (int)$data['maximum'];
                    $filename = sprintf('%s.%d%s', $match[1], $size, $match[2]);
                    ## Find the source
                    $image  = CC_ROOT_DIR.'/images/'.$folder.'/'.$filename;

                    if(!$GLOBALS['config']->get('config', 'block_thumbs')) {
                        if (!file_exists($image)) {
                            ## Only attempt a thumbnail for genuine, decodable images.
                            ## Non-image files dropped into images/source (e.g. an
                            ## index.php) would otherwise fail in GD and surface a
                            ## "not enough memory"/corrupt error - serve the source
                            ## (or placeholder) instead without the scary message.
                            if (@getimagesize($source) === false) {
                                return $this->imagePath($input, 'source', $path, $return_placeholder);
                            }
                            ## Check if the target folder exists - if not, create it!
                            if (!file_exists(dirname($image))) {
                                mkdir(dirname($image), chmod_writable(), true);
                            }
                            ## Generate the image
                            $gd  = new GD(dirname($image), $size, (int)$data['quality']);
                            if (!$gd->gdLoadFile($source)) {
                                $GLOBALS['gui']->setError(sprintf($GLOBALS['language']->catalogue['gd_memory_error'], $file), true);
                                // Return source instead
                                return $this->imagePath($input, 'source', $path, $return_placeholder);
                            }
                            $gd->gdSave(basename($image));
                        }
                        // panic for corrupt cached images
                        if(filesize($image)===0) {
                            $folder = 'source';
                            $filename = $file;
                        }
                    }
                } else {
                    trigger_error('No image mode set', E_USER_NOTICE);
                    return false;
                }
            }

            ## Generate the required path
            switch (strtolower($path)) {
                case 'filename': ## Calculate the from source folder
                    $img = $filename;
                    break;
                case 'root':  ## Calculate the absolute filesystem path
                    $img = CC_ROOT_DIR.'/images/'.$folder.'/'.$filename;
                    break;
                case 'url':   ## Calculate the absolute url
                    $img = $GLOBALS['storeURL'].'/images/'.$folder.'/'.$filename;
                    break;
                case 'rel':
                case 'relative': ## Calculate the relative web path
                    $img = $GLOBALS['rootRel'].'images/'.$folder.'/'.$filename;
                    break;
                default:
                    trigger_error('No image path set', E_USER_NOTICE);
                    return false;
            }
            if(!empty($result[0]['alt']) && !isset($this->image_tags[$img]['alt'])) {
                $this->image_tags[$img]['alt'] = $result[0]['alt'];
            }
            if(!empty($result[0]['title']) && !isset($this->image_tags[$img]['title'])) {
                $this->image_tags[$img]['title'] = $result[0]['title'];
            }
            return $img;
        } else {
            return '';
        }
    }

    /**
     * Decode a product's stored specifications
     *
     * The admin used to base64 the JSON straight from btoa(), which writes
     * characters such as × and ° as single Latin-1 bytes. That JSON is not
     * valid UTF-8, so it is read again as Latin-1 before giving up (#4303).
     *
     * @param string $encoded base64 encoded JSON
     * @return array
     */
    public static function decodeSpecArray($encoded)
    {
        if (empty($encoded) || !is_string($encoded)) {
            return array();
        }
        $json = base64_decode($encoded);
        $specs = json_decode((string)$json, true);
        if (!is_array($specs) && $json !== false && !mb_check_encoding($json, 'UTF-8')) {
            $specs = json_decode(mb_convert_encoding($json, 'UTF-8', 'ISO-8859-1'), true);
        }
        return is_array($specs) ? $specs : array();
    }

    /**
     * Work out SQL where clause
     *
     * @param bool $original
     * @param bool $label
     * @param bool $force
     * @return string
     */
    public function outOfStockWhere($original = false, $label = false, $force = false)
    {
        $def = $original ? str_replace('WHERE ', '', $GLOBALS['db']->where('CubeCart_inventory', $original, $label)) : '';
        $def .= $this->_where_live_from;
        $def .= $this->_where_live_until;

        if ($GLOBALS['config']->get('config', 'hide_out_of_stock') && !Admin::getInstance()->is()) {
            $def .= ($force || $def) ? ' AND' : '';
            $oos = sprintf('%1$s ((%2$s.stock_level > 0 AND %2$s.use_stock_level = 1) OR %2$s.use_stock_level = 0)', $def, ($label ? $label : sprintf('%sCubeCart_inventory', $GLOBALS['config']->get('config', 'dbprefix'))));
        }
        return ($GLOBALS['config']->get('config', 'hide_out_of_stock') && !Admin::getInstance()->is()) ? $oos : $def;
    }

    /**
     * Assign product into product display
     *
     * @param int $product
     * @param bool $product_view
     */
    public function productAssign(&$product, $product_view = true)
    {
        $product['description_short'] = $this->descriptionShort($product);

        $product['price_unformatted']  = $product['price'];
        $product['sale_price_unformatted'] = $product['sale_price'];

        $product['price']  = $GLOBALS['tax']->priceFormat($product['price']);
        $product['sale_price'] = $GLOBALS['tax']->priceFormat($product['sale_price']);

        $product['ctrl_purchase'] = ($GLOBALS['session']->get('hide_prices')) ? false : true;
        $product['out'] = false;
        if ($product['use_stock_level']) {
            // Get Stock Level
            $stock_level = $this->getProductStock($product['product_id'], null, true);
            $product['stock_level'] = $stock_level;
            if ((int)$stock_level <= 0) {
                // Out of Stock
                if (!$GLOBALS['config']->get('config', 'basket_out_of_stock_purchase')) {
                    // Not Allowed
                    $product['ctrl_purchase'] = false;
                    $product['out'] = true;
                }
            }
        }

        $skins = $GLOBALS['gui']->getSkinData();
        if (isset($skins['images'])) {
            $image_types = $skins['images'];
            if (!isset($image_types['source'])) {
                $image_types['source'] = array();
            }
            foreach ($image_types as $image_key => $values) {
                $product[$image_key] = $GLOBALS['gui']->getProductImage($product['product_id'], $image_key);
                $product['image_tags'][$image_key] = $GLOBALS['catalogue']->image_tags[$product[$image_key]] ?? array();
                if ($image_key == 'medium') {
                    if (strpos($product[$image_key], 'noimage') !== false) {
                        $product['magnify'] = false;
                    } else {
                        $product['magnify'] = true;
                    }
                }
            }
        }

        ## Calculate average review score
        if ($GLOBALS['config']->get('config', 'enable_reviews') && ($reviews = $GLOBALS['db']->select('CubeCart_reviews', array('rating'), array('product_id' => (int)$product['product_id'], 'approved' => '1'))) !== false) {
            $score = 0;
            $count = 0;
            foreach ($reviews as $review) {
                $score += $review['rating'];
                $count++;
            }
            $product['review_score'] = round($score/$count, 1);
            if (!$product_view) {
                $link = $GLOBALS['seo']->buildURL('prod', $product['product_id'], '&') . '#reviews';
            } else {
                $link = '#reviews';
            }
            $score = number_format(($score/$count), 1);
            if ($product_view) {
                $GLOBALS['smarty']->assign('LANG_REVIEW_INFO', sprintf($GLOBALS['language']->catalogue['review_info'], $score, $count, $link));
            }
            $product['review_info'] = sprintf($GLOBALS['language']->catalogue['review_info'], $score, $count, $link);
        } else {
            $product['review_score'] = false;
        }

        if ($product_view) {
            // Price by quantity. Retail tiers (group 0) are shown to everyone; a customer's
            // own group tiers are added on top. Must match getProductPrice() or the table
            // advertises a discount the basket won't charge.
            $group_id = array(0);
            if (($memberships = $GLOBALS['user']->getMemberships()) !== false) {
                foreach ($memberships as $membership) {
                    $group_id[] = $membership['group_id'];
                }
            }
            // Limit by membership. Written out because where() drops 0 from an IN list,
            // which would remove the group filter entirely for a guest.
            $search = 'product_id = '.(int)$product['product_id'].' AND group_id IN ('.implode(',', array_map('intval', $group_id)).')';
            if (($prices = $GLOBALS['db']->select('CubeCart_pricing_quantity', false, $search, array('quantity' => 'ASC'))) !== false) {
                $tiers = array();
                foreach ($prices as $price) {
                    $price['price'] = ($GLOBALS['config']->get('config', 'catalogue_sale_mode')==2) ? ($price['price'] - ($price['price'] / 100) * $GLOBALS['config']->get('config', 'catalogue_sale_percentage')) : $price['price'];
                    // Retail and group tiers can both match the same quantity - show the cheaper.
                    if (!isset($tiers[$price['quantity']]) || $price['price'] < $tiers[$price['quantity']]['price']) {
                        $tiers[$price['quantity']] = $price;
                    }
                }
                ksort($tiers);
                foreach ($tiers as $price) {
                    $price['price'] = $GLOBALS['tax']->priceFormat($price['price'], true);
                    $product['discounts'][] = $price;
                }
            }
        }
        foreach ($GLOBALS['hooks']->load('class.catalogue.productassign') as $hook) {
            include $hook;
        }
        return true;
    }

    /**
     * Count products in a category
     *
     * @param int $cat_id
     * @return int
     */
    public function productCount($cat_id, $inc_children = true)
    {
        // Match the storefront category listing: only active products, and when
        // the store hides OOS only items with stock (or untracked stock).
        $prefix = $GLOBALS['config']->get('config', 'dbprefix');
        $sql = "SELECT COUNT(*) AS c"
             . " FROM `".$prefix."CubeCart_category_index` AS ci"
             . " INNER JOIN `".$prefix."CubeCart_inventory` AS i ON i.product_id = ci.product_id"
             . " WHERE ci.cat_id = ".(int)$cat_id." AND i.status = 1";
        if ($GLOBALS['config']->get('config', 'hide_out_of_stock') && !Admin::getInstance()->is()) {
            $sql .= " AND ((i.stock_level > 0 AND i.use_stock_level = 1) OR i.use_stock_level = 0)";
        }
        $row = $GLOBALS['db']->query($sql);
        $count = ($row && isset($row[0]['c'])) ? (int)$row[0]['c'] : 0;
        if ($inc_children) {
            $children = $GLOBALS['db']->select('CubeCart_category', array('cat_id'), array('cat_parent_id' => (int)$cat_id));
            if ($children) {
                foreach ($children as $child) {
                    $count += $this->productCount($child['cat_id']);
                }
            }
        }
        return (int)$count;
    }

    /**
     * Check two hashes match
     *
     * @param string $hash1
     * @param string $hash2
     * @return bool
     */
    public function productHashMatch($hash1, $hash2)
    {
        if ($this->_productHash[$hash1] === $this->_productHash[$hash2]) {
            return true;
        } else {
            return false;
        }
    }

    public function saleOn() {
        switch($GLOBALS['config']->get('config', 'catalogue_sale_mode')) {
            case '1':
            case '2':
                $this->sale_on = true;
                if (!empty($GLOBALS['config']->get('config', 'sale_starts')) && (strtotime($GLOBALS['config']->get('config', 'sale_starts')) > time())) {
                    // Sale has not yet started
                    $this->sale_on = false;
                }
                if (!empty($GLOBALS['config']->get('config', 'sale_expires')) && (strtotime($GLOBALS['config']->get('config', 'sale_expires')) < time())) {
                    // Sale has expired
                    $this->sale_on = false;
                }
                return $this->sale_on;
            break;
            default:
                return false;
        }  
    }
 
    /**
     * Search product catalog
     *
     * @param string $search_data
     * @param int $page
     * @param int $per_page
     * @param string $search_mode
     * @return bool
     */
    public function searchCatalogue($search_data = null, $page = 1, $per_page = 10, $search_mode = 'elastic')
    {
        if(isset($search_data['keywords']) && !empty($search_data['keywords']) && stristr('{search_term}', $search_data['keywords'])) return false;
        
        $per_page = (!is_numeric($per_page) || $per_page < 1) ? 10 : $per_page;

        $original_search_data = $search_data;

        /*	Allow plugins to add to conditions and joins or change the search_data
            Where conditions may be added to the $where variable and must be self contained (e.g. no AND prefix or suffix) since they will be ANDed together below
            $where[] = "I.price > 100";
            Joins may be added to the $joins variable - keep in mind the need for unique table aliases as appropriate
            $joins[] = "`plugin_myPlugin` as P ON P.`product_id`=I.`product_id` AND P.`my_field`='some_value'";
            The only guaranteed table alias is I for CubeCart_inventory
            G for CubeCart_pricing_group
            CI for CubeCart_category_index
            C for CubeCart_category
        */
        $where = array();
        $joins = array();
        foreach ($GLOBALS['hooks']->load('class.catalogue.pre_search') as $hook) {
            include $hook;
        }

        $sale_mode = $GLOBALS['config']->get('config', 'catalogue_sale_mode');

        if ($sale_mode == 2) {
            $sale_percentage = $GLOBALS['config']->get('config', 'catalogue_sale_percentage');
        }

        $group_id = 'WHERE group_id = 0';
        if (($memberships = $GLOBALS['user']->getMemberships()) !== false) {
            $group_id = 'WHERE ';
            foreach ($memberships as $membership) {
                $group_id .= 'group_id = '.$membership['group_id'].' OR ';
            }
            $group_id = substr($group_id, 0, -4);
        }

        if (strtolower($page) != 'all') {
            $page = (is_numeric($page)) ? $page : 1;
            $limit = sprintf('LIMIT %d OFFSET %d', (int)$per_page, $per_page*($page-1));
        } else {
            $limit = 'LIMIT 100';
        }
        
        // Presence of a join is similar to presence of a search keyword
        if (!empty($joins) || is_array($search_data)) {
            if($search_mode == 'elastic') {
                if($GLOBALS['config']->get('config', 'elasticsearch')=='1') {
                    $es = new ElasticsearchHandler;
                    $sort = isset($_REQUEST['sort']) ? $_REQUEST['sort'] : array();
                    // Without keywords query() builds no body, and an empty search would match the
                    // whole catalogue and ignore filters such as manufacturer. The MySQL path applies them.
                    if ($es->query($search_data, $sort) === false) {
                        return $this->searchCatalogue($original_search_data, $page, $per_page, 'fulltext');
                    }
                    // Match the MySQL path's "view all" cap so both return the same set.
                    $es_size = (strtolower($page) == 'all') ? 100 : $per_page;
                    $result = $es->search($page, $es_size);
                    
                    $this->_category_products = array();
                    if($result) {
                        // Array reverse for sort by relevance DESC
                        $hits = isset($_REQUEST['sort']['Relevance']) &&  $_REQUEST['sort']['Relevance'] == 'DESC' ? array_reverse($result["hits"]["hits"]) : $result["hits"]["hits"];
                        $hit_ids = array();
                        foreach($hits as $hit) {
                            $hit_ids[] = (int)$hit['_id'];
                        }
                        if (!empty($hit_ids)) {
                            // Apply pre_search hook conditions and verify active status/category
                            $whereString = '';
                            if (!empty($where)) {
                                $whereString = ' AND (' . implode(') AND (', $where) . ')';
                            }
                            $joinString = '';
                            if (!empty($joins)) {
                                $joinString = ' JOIN ' . implode(' JOIN ', $joins);
                            }
                            $prefix = $GLOBALS['config']->get('config', 'dbprefix');
                            $id_list = implode(',', $hit_ids);
                            $query = sprintf(
                                "SELECT I.* FROM %1\$sCubeCart_inventory AS I%2\$s WHERE I.product_id IN (%3\$s) AND I.product_id IN (SELECT product_id FROM `%1\$sCubeCart_category_index` as CI INNER JOIN %1\$sCubeCart_category as C WHERE CI.cat_id = C.cat_id AND C.status = 1) AND I.status = 1%4\$s",
                                $prefix,
                                $joinString,
                                $id_list,
                                $whereString
                            );
                            $products = $GLOBALS['db']->query($query);
                            if ($products) {
                                // Re-order results to match Elasticsearch relevance order
                                $products_by_id = array();
                                foreach ($products as $p) {
                                    $products_by_id[$p['product_id']] = $p;
                                }
                                foreach ($hit_ids as $id) {
                                    if (isset($products_by_id[$id])) {
                                        $this->_category_products[] = $products_by_id[$id];
                                    }
                                }
                            }
                        }
                    }
                    $this->_category_count  = $result["hits"]["total"]["value"];
                    if(!empty($this->_category_products)) {
                        $this->_sort_by_relevance = true;
                        return true;
                    } else {
                        return $this->searchCatalogue($original_search_data, $page, $per_page, 'fulltext');
                    }
                } else {
                    return $this->searchCatalogue($original_search_data, $page, $per_page, 'fulltext');
                }
                
            }
            if($GLOBALS['config']->get('config', 'hide_out_of_stock')=='1') {
                $search_data['inStock'] = true;
            }
            // Only uses expensive join if really needed
            $pg_join = '';
            $pg = false;
            if($GLOBALS['db']->select('CubeCart_pricing_group', false, false, false, 1, false, true)) {
                $pg = true;
                $pg_join = " LEFT JOIN (SELECT product_id, MAX(price) as price, MAX(sale_price) as sale_price FROM ".$GLOBALS['config']->get('config', 'dbprefix')."CubeCart_pricing_group $group_id GROUP BY product_id) as G ON G.product_id = I.product_id ";
            }
            if (!empty($search_data['priceVary'])) {
                // Allow for a 5% variance in prices
                if (!empty($search_data['priceMin']) && is_numeric($search_data['priceMin'])) {
                    $price = round($GLOBALS['tax']->priceConvertFX($search_data['priceMin'])/1.05, 3);
                    if ($sale_mode == 1) {
                        if($pg) {
                            $where[] = 'AND (IF (G.product_id IS NULL, IF (I.sale_price IS NULL OR I.sale_price = 0, I.price, I.sale_price) >= '.$price.', IF (G.sale_price IS NULL OR G.sale_price = 0, G.price, G.sale_price) >= '.$price.'))';
                        } else {
                            $where[] = 'AND (IF (I.sale_price IS NULL OR I.sale_price = 0, I.price, I.sale_price) >= '.$price.')';
                        }
                        
                    } elseif ($sale_mode == 2) {
                        if($pg) {
                            $where[] = 'AND (IF (G.price IS NULL, (I.price - ((I.price / 100) * '.$sale_percentage.')) >= '.$price.', (G.price - ((G.price / 100) * '.$sale_percentage.')) >= '.$price.'))';
                        } else {
                            $where[] = 'AND ((I.price - ((I.price / 100) * '.$sale_percentage.')) >= '.$price.')';
                        }
                    } else {
                        if($pg) {
                            $where[] = 'AND (IF (G.price IS NULL, I.price >= '.$price.', G.price >= '.$price.'))';
                        } else {
                            $where[] = 'AND (I.price >= '.$price.')';
                        }
                    }
                }

                if (!empty($search_data['priceMax']) && is_numeric($search_data['priceMax'])) {
                    $price = round($GLOBALS['tax']->priceConvertFX($search_data['priceMax'])*1.05, 3);
                    if ($sale_mode == 1) {
                        if($pg) {
                            $where[] = 'AND (IF (G.product_id IS NULL, IF (I.sale_price IS NULL OR I.sale_price = 0, I.price, I.sale_price) <= '.$price.', IF (G.sale_price IS NULL OR G.sale_price = 0, G.price, G.sale_price) <= '.$price.'))';
                        } else {
                            $where[] = 'AND (IF (I.sale_price IS NULL OR I.sale_price = 0, I.price, I.sale_price) <= '.$price.')';
                        }
                    } elseif ($sale_mode == 2) {
                        if($pg) {
                            $where[] = 'AND (IF (G.price IS NULL, (I.price - ((I.price / 100) * '.$sale_percentage.')) <= '.$price.', (G.price - ((G.price / 100) * '.$sale_percentage.')) <= '.$price.'))';
                        } else {
                            $where[] = 'AND ((I.price - ((I.price / 100) * '.$sale_percentage.')) <= '.$price.')';
                        }
                    }
                }
            } else {
                ## Basic price searching
                if (!empty($search_data['priceMin']) && is_numeric($search_data['priceMin']) &&
                    !empty($search_data['priceMax']) && is_numeric($search_data['priceMax']) &&
                    $search_data['priceMax'] == $search_data['priceMin']) {
                    $price = round($GLOBALS['tax']->priceConvertFX($search_data['priceMin']), 3);
                    if ($sale_mode == 1) {
                        if($pg) {
                            $where[] = 'AND (IF (G.product_id IS NULL, IF (I.sale_price IS NULL OR I.sale_price = 0, I.price, I.sale_price) = '.$price.', IF (G.sale_price IS NULL OR G.sale_price = 0, G.price, G.sale_price) = '.$price.'))';
                        } else {   
                            $where[] = 'AND (IF (I.sale_price IS NULL OR I.sale_price = 0, I.price, I.sale_price) = '.$price.')';
                        }
                    } elseif ($sale_mode == 2) {
                        if($pg) {
                            $where[] = 'AND (IF (G.price IS NULL, (I.price - ((I.price / 100) * '.$sale_percentage.')) = '.$price.', (G.price - ((G.price / 100) * '.$sale_percentage.')) = '.$price.'))';
                        } else {
                            $where[] = 'AND ((I.price - ((I.price / 100) * '.$sale_percentage.')) = '.$price.')';
                        }
                    } else {
                        if($pg) {
                            $where[] = 'AND (IF (G.price IS NULL, I.price = '.$price.', G.price = '.$price.'))';
                        } else {
                            $where[] = 'AND (I.price = '.$price.')';
                        }
                    }
                } else {
                    if (!empty($search_data['priceMin']) && is_numeric($search_data['priceMin'])) {
                        $price = round($GLOBALS['tax']->priceConvertFX($search_data['priceMin']), 3);
                        if ($sale_mode == 1) {
                            if($pg) {
                                $where[] = 'AND (IF (G.product_id IS NULL, IF (I.sale_price IS NULL OR I.sale_price = 0, I.price, I.sale_price) >= '.$price.', IF (G.sale_price IS NULL OR G.sale_price = 0, G.price, G.sale_price) >= '.$price.'))';
                            } else {
                                $where[] = 'AND (IF (I.sale_price IS NULL OR I.sale_price = 0, I.price, I.sale_price) >= '.$price.')';
                            }
                        } elseif ($sale_mode == 2) {
                            if($pg) {
                                $where[] = 'AND (IF (G.price IS NULL, (I.price - ((I.price / 100) * '.$sale_percentage.')) >= '.$price.', (G.price - ((G.price / 100) * '.$sale_percentage.')) >= '.$price.'))';
                            } else {
                                $where[] = 'AND ((I.price - ((I.price / 100) * '.$sale_percentage.')) >= '.$price.')';
                            }
                        } else {
                            if($pg) {
                                $where[] = 'AND (IF (G.price IS NULL, I.price >= '.$price.', G.price >= '.$price.'))';
                            } else {
                                $where[] = 'AND (I.price >= '.$price.')';
                            }
                        }
                    }
                    if (!empty($search_data['priceMax']) && is_numeric($search_data['priceMax'])) {
                        $price = round($GLOBALS['tax']->priceConvertFX($search_data['priceMax']), 3);
                        if ($sale_mode == 1) {
                            if($pg) {
                                $where[] = 'AND (IF (G.product_id IS NULL, IF (I.sale_price IS NULL OR I.sale_price = 0, I.price, I.sale_price) <= '.$price.', IF (G.sale_price IS NULL OR G.sale_price = 0, G.price, G.sale_price) <= '.$price.'))';
                            } else {
                                $where[] = 'AND (IF (I.sale_price IS NULL OR I.sale_price = 0, I.price, I.sale_price) <= '.$price.')';
                            }
                        } elseif ($sale_mode == 2) {
                            if($pg) {
                                $where[] = 'AND (IF (G.price IS NULL, (I.price - ((I.price / 100) * '.$sale_percentage.')) <= '.$price.', (G.price - ((G.price / 100) * '.$sale_percentage.')) <= '.$price.'))';
                            } else {
                                $where[] = 'AND ((I.price - ((I.price / 100) * '.$sale_percentage.')) <= '.$price.')';
                            }
                        } else {
                            if($pg) {
                                $where[] = 'AND (IF (G.price IS NULL, I.price <= '.$price.', G.price <= '.$price.'))';
                            } else {
                                $where[] = 'AND (I.price <= '.$price.')';
                            }
                        }
                    }
                }
            }
            // Manufacturer
            if (isset($search_data['manufacturer']) && is_array($search_data['manufacturer']) && count($search_data['manufacturer'])>0) {
                $where[] = 'AND I.manufacturer IN ('.implode(',', $this->get_int_array($search_data['manufacturer'])).')';
            }

            $order = array();
            
            if (isset($_GET['sort']) && is_array($_GET['sort'])) {
                foreach ($_GET['sort'] as $field => $direction) {
                    if (strtolower($field) == 'relevance' && $search_mode !== 'fulltext') {
                        break;
                    }
                    $order['field'] = preg_match('/^[a-zA-Z0-9_]+$/', (string)$field) ? $field : 'product_id';
                    if ($field == 'price') {
                        if($pg) {
                            if ($sale_mode == 1) {
                                $order['field'] = 'IF (G.product_id IS NULL, IF (I.sale_price IS NULL OR I.sale_price = 0, I.price, I.sale_price), IF (G.sale_price IS NULL OR G.sale_price = 0, G.price, G.sale_price))';
                            } else {
                                $order['field'] = 'IFNULL (G.price, I.price)';
                            }
                        } else {
                            if ($sale_mode == 1) {
                                $order['field'] = 'IF (I.sale_price IS NULL OR I.sale_price = 0, I.price, I.sale_price)';
                            } else {
                                $order['field'] = 'I.price';
                            }
                        }
                    }
                    $order['sort'] = (strtolower($direction) == 'asc') ? 'ASC' : 'DESC';
                    break;
                }
            } elseif ($search_mode == 'fulltext') {
                $order['field'] = 'Relevance';
                $order['sort'] = 'DESC';
            }
            // Use store settings for sort order if none designated
            if (empty($order)) {
                $order['field'] = $GLOBALS['config']->get('config', 'product_sort_column');
                $order['sort'] = $GLOBALS['config']->get('config', 'product_sort_direction');
                if (empty($order['field']) || empty($order['sort'])) {
                    unset($order); // store settings were somehow invalid
                }
            }
            $order_string = '';
            if (empty($search_data['keywords']) && isset($order) && $order['field'] == 'Relevance') {
                if($pg) {
                    if ($sale_mode == 1) {
                        $order['field'] = 'IF (G.product_id IS NULL, IF (I.sale_price IS NULL OR I.sale_price = 0, I.price, I.sale_price), IF (G.sale_price IS NULL OR G.sale_price = 0, G.price, G.sale_price))';
                    } else {
                        $order['field'] = 'IFNULL (G.price, I.price)';
                    }
                } else {
                    if ($sale_mode == 1) {
                        $order['field'] = 'IF (I.sale_price IS NULL OR I.sale_price = 0, I.price, I.sale_price)';
                    } else {
                        $order['field'] = 'I.price';
                    }
                }
            }
            if (is_array($order)) {
                $field_format = preg_match('/[\s\.]/', $order['field']) ? $order['field'] : '`'.$order['field'].'`';
                $order_string = 'ORDER BY '.$field_format.' '.$order['sort'];
            }

            if (isset($search_data['featured'])) {
                $where[] = "AND I.featured = '1'";
            }
            // Only look for items that are in stock
            if (isset($search_data['inStock'])) {
                $oosWhere = $this->outOfStockWhere(false, 'I');
                if(!empty($oosWhere)) {
                    $where[] = "AND $oosWhere";
                }
            }

            $manufacturer_or = '';
            if(!isset($search_data['manufacturer']) && !empty($search_data['keywords']) && $manufacturers  = $GLOBALS['db']->select('CubeCart_manufacturers', array('id'), "`name` LIKE '%".$GLOBALS['db']->sqlSafe($search_data['keywords'])."%'")) {
                $ids = array();
                foreach($manufacturers as $manufacturer) {
                    $ids[] = (int)$manufacturer['id'];
                }
                $manufacturer_or = 'OR `I`.`manufacturer` IN('.implode(',',$ids).')';
            }

            $whereString = (isset($where) && is_array($where)) ? implode(' ', $where) : '';
            $whereString .= $this->_where_live_from;
            $whereString .= $this->_where_live_until;

            $joinString = (isset($joins) && is_array($joins)) ? implode(' JOIN ', $joins) : '';
            if (!empty($joinString)) {
                $joinString = ' JOIN '.$joinString;
            }

            $indexes = $GLOBALS['db']->getFulltextIndex('CubeCart_inventory', 'I');

            // Filters without keywords (shop by manufacturer, a price range, featured) list the matching
            // products through the LIKE branch below, which then adds no keyword clause.
            $filter_only = empty($search_data['keywords']) && (!empty($search_data['manufacturer']) || !empty($search_data['priceMin']) || !empty($search_data['priceMax']) || !empty($search_data['featured']));
            if ($filter_only || !empty($joins) || (isset($search_data['keywords']) && is_array($indexes) && !empty($search_data['keywords']))) {
                if ($search_mode == 'fulltext' && !$filter_only) {
                    $fulltext_min_word_len = $GLOBALS['db']->getSearchWordLen();
                    $words = preg_split('/[\s,]+/', $search_data['keywords']);
                    if (is_array($words)) {
                        $longest_search_word_len = 0;
                        foreach ($words as $word) {
                            $longest_search_word_len = ($longest_search_word_len < strlen($word)) ? strlen($word) : $longest_search_word_len;
                        }
                    } else {
                        $longest_search_word_len = strlen($search_data['keywords']);
                    }
                }

                if ($search_mode == 'fulltext' && !$filter_only) {
                    if ($longest_search_word_len < $fulltext_min_word_len) {
                        return $this->searchCatalogue($original_search_data, $page, $per_page, 'rlike');
                    }

                    switch (true) {
                    case (preg_match('#[\+\-\>\<][\w]+#iu', $search_data['keywords'])):
                        ## Switch to boolean mode
                        $mode = 'IN BOOLEAN MODE';
                        break;
                    default:
                        $search_data['keywords'] = str_replace(' ', '*) +(*', $search_data['keywords']);
                        $search_data['keywords'] .= '*)';
                        $search_data['keywords'] = '+(*'.$search_data['keywords'];
                        $mode = 'IN BOOLEAN MODE';
                        break;
                    }
                    $words = preg_replace('/[^\p{Greek}a-zA-Z0-9\-\s]+/u', '', $search_data['keywords']);
                    $words = $GLOBALS['db']->sqlSafe($words);
                    // Score matching string
                    $match = sprintf("MATCH (%s) AGAINST('%s' %s)", implode(',', $indexes), $words, $mode);
                    $match_val = '0.5';

                    if($pg) {
                        $query_string = "SELECT I.*, %2\$s AS Relevance FROM %1\$sCubeCart_inventory AS I LEFT JOIN (SELECT product_id, MAX(price) as price, MAX(sale_price) as sale_price FROM %1\$sCubeCart_pricing_group $group_id GROUP BY product_id) as G ON G.product_id = I.product_id $joinString WHERE I.product_id IN (SELECT product_id FROM `%1\$sCubeCart_category_index` as CI INNER JOIN %1\$sCubeCart_category as C where CI.cat_id = C.cat_id AND C.status = 1) AND I.status = 1 AND ((%2\$s) >= %4\$s $manufacturer_or) %3\$s %5\$s %6\$s";
                    } else {
                        $query_string = "SELECT I.*, %2\$s AS Relevance FROM %1\$sCubeCart_inventory AS I $joinString WHERE I.product_id IN (SELECT product_id FROM `%1\$sCubeCart_category_index` as CI INNER JOIN %1\$sCubeCart_category as C where CI.cat_id = C.cat_id AND C.status = 1) AND I.status = 1 AND ((%2\$s) >= %4\$s $manufacturer_or) %3\$s %5\$s %6\$s";
                    }
                    $query = sprintf($query_string, $GLOBALS['config']->get('config', 'dbprefix'), $match, $whereString, $match_val, $order_string, $limit);
            
                    if ($search = $GLOBALS['db']->query($query)) {
                        if($pg) {
                            $query_string = "SELECT COUNT(I.product_id) as count, %2\$s AS Relevance FROM %1\$sCubeCart_inventory AS I LEFT JOIN (SELECT product_id, MAX(price) as price, MAX(sale_price) as sale_price FROM %1\$sCubeCart_pricing_group $group_id GROUP BY product_id) as G ON G.product_id = I.product_id $joinString WHERE I.product_id IN (SELECT product_id FROM `%1\$sCubeCart_category_index` as CI INNER JOIN %1\$sCubeCart_category as C where CI.cat_id = C.cat_id AND C.status = 1) AND I.status = 1 AND ((%2\$s) >= %4\$s $manufacturer_or) %3\$s GROUP BY I.product_id %5\$s";
                        } else {
                            $query_string = "SELECT COUNT(I.product_id) as count, %2\$s AS Relevance FROM %1\$sCubeCart_inventory AS I $joinString WHERE I.product_id IN (SELECT product_id FROM `%1\$sCubeCart_category_index` as CI INNER JOIN %1\$sCubeCart_category as C where CI.cat_id = C.cat_id AND C.status = 1) AND I.status = 1 AND ((%2\$s) >= %4\$s $manufacturer_or) %3\$s GROUP BY I.product_id %5\$s";
                        }
                        $q2 = sprintf($query_string, $GLOBALS['config']->get('config', 'dbprefix'), $match, $whereString, $match_val, $order_string);
                        $count = $GLOBALS['db']->query($q2);
                        $this->_category_count  = is_array($count) ? count($count) : 0;
                        $this->_category_products = $search;
                        $this->_sort_by_relevance = true;
                        if ($page == 1 && count($this->_category_products)==1 && ctype_digit($this->_category_products[0]['product_id']) && (!isset($_SERVER['HTTP_X_REQUESTED_WITH']) || $_SERVER['HTTP_X_REQUESTED_WITH']!=='XMLHttpRequest')) {
                            $GLOBALS['gui']->setNotify(sprintf($GLOBALS['language']->catalogue['notify_product_search_one'], htmlspecialchars((string)$_REQUEST['search']['keywords'], ENT_QUOTES, 'UTF-8')));
                            httpredir('?_a=product&product_id='.$this->_category_products[0]['product_id']);
                        }
                        return true;
                    } elseif ($search_mode == 'fulltext') {
                        return $this->searchCatalogue($original_search_data, $page, $per_page, 'rlike');
                    }
                } else {
                    $search_mode = in_array($search_mode, array('rlike','like')) ? $search_mode : 'rlike';
                    $this->_sort_by_relevance = false;
                    $like = array();
                    if (!empty($search_data['keywords'])) {
                        $searchwords = preg_split('/[\s,]+/', $GLOBALS['db']->sqlSafe($search_data['keywords']));
                        $searchArray = array();
                        foreach ($searchwords as $word) {
                            if (empty($word) && !is_numeric($word)) {
                                continue;
                            }
                            $searchArray[] = $word;
                        }

                        $noKeys = count($searchArray);
                        $regexp = $regexp_desc = '';
                        
                        $search_mode = in_array($search_mode, array('rlike','like')) ? $search_mode : 'rlike';
                        if($search_mode == 'rlike' && version_compare($GLOBALS['db']->serverVersion(), '8.0.0') >= 0) {
                            $like_keyword = "RLIKE";
                            $like_prefix = '\\\b';
                            $like_postfix = '\\\b';
                        } elseif ($search_mode == 'rlike') {
                            $like_keyword = "RLIKE";
                            $like_prefix = '[[:<:]]';
                            $like_postfix = '[[:>:]].*';
                        } else {
                            $like_keyword = "LIKE";
                            $like_prefix = '%';
                            $like_postfix = '%';
                        }
                        for ($i=0; $i<$noKeys; ++$i) {
                            $ucSearchTerm = strtoupper($searchArray[$i]);
                            if (($ucSearchTerm != 'AND') && ($ucSearchTerm != 'OR')) {
                                // Decode HTML entities from the raw search term first
                                $term = html_entity_decode($searchArray[$i], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                                // For RLIKE, escape MySQL regex metacharacters to prevent parse errors on input like ( ) [ ] . * etc.
                                $term_safe = ($search_mode === 'rlike') ? addcslashes($term, '\\.[]()*+?{}^$|') : $term;
                                $regexp = $like_prefix.$term_safe.$like_postfix;
                                // For the description column (stored as HTML) re-encode entities then escape regex metacharacters
                                $term_desc = htmlspecialchars($term, ENT_QUOTES, 'UTF-8', false);
                                $term_desc_safe = ($search_mode === 'rlike') ? addcslashes($term_desc, '\\.[]()*+?{}^$|') : $term_desc;
                                $regexp_desc = $like_prefix.$term_desc_safe.$like_postfix;
                            }

                        if ($search_mode == 'rlike' && strstr($like_postfix, '.*')) {
                            $regexp = substr($regexp, 0, strlen($regexp)-2);
                            $regexp_desc = substr($regexp_desc, 0, strlen($regexp_desc)-2);
                        }

                        // Use fulltext index columns so RLIKE/LIKE searches the same fields
                        $search_cols = array();
                        if (is_array($indexes)) {
                            foreach ($indexes as $col) {
                                $search_cols[] = preg_replace('/^[A-Z]+\./', '', $col);
                            }
                        }
                        if (empty($search_cols) && $GLOBALS['config']->has('config', 'search_columns')) {
                            $cfg_cols = $GLOBALS['config']->get('config', 'search_columns');
                            if (is_array($cfg_cols) && !empty($cfg_cols)) {
                                $search_cols = $cfg_cols;
                            }
                        }
                        if (empty($search_cols)) {
                            $search_cols = array('name', 'description', 'product_code');
                        }
                        $cq = array();
                        foreach($search_cols as $col) {
                            $r = ($col === 'product_code') ? $regexp : $regexp_desc;
                            $cq[] = "I.$col ".$like_keyword." '".addslashes($r)."'";
                        }
                        $like[$i] = "(".implode(' OR ', $cq).")";
                    }
                  }
                  // No keywords leaves $like empty, and "AND ( )" is invalid SQL: then the filters alone apply.
                  $likeString = !empty($like) ? ' AND ('.implode(' OR ',$like).' '.$manufacturer_or.')' : '';

                  $q2 = "SELECT I.* FROM ".$GLOBALS['config']->get('config', 'dbprefix')."CubeCart_inventory AS I".$pg_join.$joinString." WHERE I.product_id IN (SELECT product_id FROM `".$GLOBALS['config']->get('config', 'dbprefix')."CubeCart_category_index` as CI INNER JOIN ".$GLOBALS['config']->get('config', 'dbprefix')."CubeCart_category as C where CI.cat_id = C.cat_id AND C.status = 1) AND I.status = 1 ".$whereString.$likeString;
                    
                    $query = $q2.' '.$order_string.' '.$limit;
                    $search = $GLOBALS['db']->query($query);
                    if (is_array($search) && count($search)>0) {
                        $count = $GLOBALS['db']->query($q2);
                        $this->_category_count  = is_array($count) ? count($count) : 0;
                        $this->_category_products = $search;
                        if ($page == 1 && count($this->_category_products)==1 && ctype_digit($this->_category_products[0]['product_id']) && (!isset($_SERVER['HTTP_X_REQUESTED_WITH']) || $_SERVER['HTTP_X_REQUESTED_WITH']!=='XMLHttpRequest')) {
                            $GLOBALS['gui']->setNotify(sprintf($GLOBALS['language']->catalogue['notify_product_search_one'], htmlspecialchars((string)$_REQUEST['search']['keywords'], ENT_QUOTES, 'UTF-8')));
                            httpredir('?_a=product&product_id='.$this->_category_products[0]['product_id']);
                        }
                        return true;
                    } elseif ($search_mode=="rlike") {
                        return $this->searchCatalogue($original_search_data, $page, $per_page, 'like');
                    }
                }
            }
        } else {
            if (is_numeric($search_data)) {
                if (($this->getCategoryData((int)$search_data)) !== false) {
                    if (($products = $this->getCategoryProducts((int)$search_data, $page, $per_page)) !== false) {
                        $this->_category_products = $products;
                        return true;
                    }
                }
            } elseif (strtolower($search_data) == 'sale') {
                if (isset($_GET['sort']) && is_array($_GET['sort'])) {
                    foreach ($_GET['sort'] as $field => $direction) {
                        // A sort field is a plain column name
                        $field = preg_match('/^[a-zA-Z0-9_]+$/', (string)$field) ? $field : 'price';
                        $order[$field] = (strtolower($direction) == 'asc') ? 'ASC' : 'DESC';
                        break;
                    }
                } else {
                    $order['price'] = 'DESC';
                }

                if (is_array($order)) {
                    if (key($order) == "price") {
                        if ($GLOBALS['config']->get('config', 'catalogue_sale_mode') == '1') {
                            $order_string = 'ORDER BY I.sale_price '.current($order);
                        } elseif ($GLOBALS['config']->get('config', 'catalogue_sale_mode') == '2' && $GLOBALS['config']->get('config', 'catalogue_sale_percentage') > 0) {
                            $order_string = 'ORDER BY (I.price - (I.price / 100) * '.$GLOBALS['config']->get('config', 'catalogue_sale_percentage').') '.current($order);
                        }
                        $_GET['sort']['price'] = current($order);
                    } else {
                        $_GET['sort'][key($order)] = current($order);
                        $order_string = 'ORDER BY `'.key($order).'` '.current($order);
                    }
                }
                $where2 = $this->outOfStockWhere(false, 'I', true);
                if($pg) {
                    $whereString = 'IF (G.sale_price IS NULL, I.sale_price, G.sale_price) > 0'.$where2;
                } else {
                    $whereString = 'I.sale_price > 0'.$where2;
                }
                if ($GLOBALS['config']->get('config', 'catalogue_sale_mode') == '1') {
                    $query = sprintf("SELECT I.* FROM %1\$sCubeCart_inventory AS I LEFT JOIN (SELECT product_id, MAX(price) as price, MAX(sale_price) as sale_price FROM %1\$sCubeCart_pricing_group $group_id GROUP BY product_id) as G ON G.product_id = I.product_id WHERE I.product_id IN (SELECT product_id FROM `%1\$sCubeCart_category_index` as CI INNER JOIN %1\$sCubeCart_category as C where CI.cat_id = C.cat_id AND C.status = 1) AND I.status = 1 AND %2\$s %3\$s %4\$s", $GLOBALS['config']->get('config', 'dbprefix'), $whereString, $order_string, $limit);
                } elseif ($GLOBALS['config']->get('config', 'catalogue_sale_mode') == '2') {
                    $decimal_percent = $GLOBALS['config']->get('config', 'catalogue_sale_percentage')/100;
                    if($pg) {
                        $query_string = "SELECT I.* FROM %1\$sCubeCart_inventory AS I LEFT JOIN (SELECT product_id, MAX(price) as price, price*%4\$s as sale_price FROM %1\$sCubeCart_pricing_group $group_id GROUP BY product_id) as G ON G.product_id = I.product_id WHERE I.product_id IN (SELECT product_id FROM `%1\$sCubeCart_category_index` as CI INNER JOIN %1\$sCubeCart_category as C where CI.cat_id = C.cat_id AND C.status = 1) AND I.status = 1 %2\$s %3\$s";
                    } else {
                        $query_string = "SELECT I.* FROM %1\$sCubeCart_inventory AS I WHERE I.product_id IN (SELECT product_id FROM `%1\$sCubeCart_category_index` as CI INNER JOIN %1\$sCubeCart_category as C where CI.cat_id = C.cat_id AND C.status = 1) AND I.status = 1 %2\$s %3\$s";
                    }
                    $query = sprintf($query_string, $GLOBALS['config']->get('config', 'dbprefix'), $order_string, $limit, $decimal_percent);
                } else {
                    return false;
                }
                foreach ($GLOBALS['hooks']->load('class.cubecart.search_catalogue') as $hook) {
                    include $hook;
                }
                if (($sale = $GLOBALS['db']->query($query)) !== false) {
                    if($pg) {
                        $query_string = "SELECT COUNT(*) AS `Count` FROM %1\$sCubeCart_inventory AS I LEFT JOIN (SELECT product_id, MAX(price) as price, MAX(sale_price) as sale_price FROM %1\$sCubeCart_pricing_group $group_id GROUP BY product_id) as G ON G.product_id = I.product_id WHERE I.product_id IN (SELECT product_id FROM `%1\$sCubeCart_category_index` as CI INNER JOIN %1\$sCubeCart_category as C where CI.cat_id = C.cat_id AND C.status = 1) AND I.status = 1 AND %2\$s";
                    } else {
                        $query_string = "SELECT COUNT(*) AS `Count` FROM %1\$sCubeCart_inventory AS I WHERE I.product_id IN (SELECT product_id FROM `%1\$sCubeCart_category_index` as CI INNER JOIN %1\$sCubeCart_category as C where CI.cat_id = C.cat_id AND C.status = 1) AND I.status = 1 AND %2\$s";
                    }
                    
                    $q2 = sprintf($query_string, $GLOBALS['config']->get('config', 'dbprefix'), $whereString);
                    $count = $GLOBALS['db']->query($q2);
                    $this->_category_count  = (int)$count[0]['Count'];
                    $this->_category_products = $sale;
                    foreach ($GLOBALS['hooks']->load('class.catalogue.search_catalogue.sale_items.post') as $hook) {
                        include $hook;
                    }
                    if(isset($sale) && is_array($sale) && !empty($sale)){
                        foreach($sale as $k => $s){
                            $sale[$k] = $this->getProductPrice($s);
                        }
                        $this->_category_products = $sale;
                    }
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Set category cat_data_key/cat_data_value
     *
     * @param string $cat_data_key
     * @param string $cat_data_value
     */
    public function setCategory($cat_data_key, $cat_data_value)
    {
        $this->_categoryData[$cat_data_key] = $cat_data_value;
    }

    //=====[ Private ]=======================================

    /**
     * Translate a category if a translation exists
     *
     * @return bool
     */
    private function _categoryTranslation()
    {
        if (isset($GLOBALS['language']) && !empty($GLOBALS['language'])) {
            if (($result = $GLOBALS['db']->select('CubeCart_category_language', array('cat_name', 'cat_desc'), array('cat_id' => $this->_categoryData['cat_id'], 'language' => $GLOBALS['language']))) !== false) {
                $this->_categoryData['cat_name'] = $result[0]['cat_name'];
                $this->_categoryData['cat_desc'] = $result[0]['cat_desc'];
                return true;
            }
        }
        return false;
    }
    
    /**
     * Give option keys a description
     *
     * @return array
     */
    private function _optionDescriptions() {
        return array(
            self::OPTION_SELECT     => $GLOBALS['language']->catalogue['option_type_select'],
            self::OPTION_TEXTBOX    => $GLOBALS['language']->catalogue['option_type_textbox'],
            self::OPTION_TEXTAREA   => $GLOBALS['language']->catalogue['option_type_textarea'],
            self::OPTION_PASSWORD   => $GLOBALS['language']->catalogue['option_type_password'],
            self::OPTION_RADIO      => $GLOBALS['language']->catalogue['option_type_radio'],
            self::OPTION_CHECKBOX   => $GLOBALS['language']->catalogue['option_type_checkbox'],
            self::OPTION_DATEPICKER => $GLOBALS['language']->catalogue['option_type_datepicker'],
            self::OPTION_HIDDEN     => $GLOBALS['language']->catalogue['option_type_hidden'],
            self::OPTION_FILE       => $GLOBALS['language']->catalogue['option_type_file']
        );
    }

    /**
     * Get product image gallery
     *
     * @param int $product_id
     * @return array/false
     */
    private function _productGallery($product_id = false)
    {
        if (isset($product_id) && is_numeric($product_id)) {
            $skins = $GLOBALS['gui']->getSkinData();
            $image_types = ['source'];
            if (isset($skins['images'])) {
                foreach ($skins['images'] as $name => $values) {
                    $image_types[] = $name;
                }
            }

            // Look for images. Order by main first, then the staff-set drag order
            // (`position`); fall back to id for legacy rows where position = 0.
            if (($gallery = $GLOBALS['db']->select('`'.$GLOBALS['config']->get('config', 'dbprefix').'CubeCart_image_index` AS `i` INNER JOIN `'.$GLOBALS['config']->get('config', 'dbprefix').'CubeCart_filemanager` AS `f` ON i.file_id = f.file_id', false, 'i.product_id = '.$product_id, 'ORDER BY i.main_img DESC, IF(i.position = 0, 999999, i.position) ASC, i.id ASC')) !== false) {
                $duplicates = array();
                $return = [];
                $json = [];
                foreach ($gallery as $key => $image) {
                    if (is_array($image_types) && !in_array($image['file_id'], $duplicates)) {
                        $duplicates[] = $image['file_id'];
                        foreach ($image_types as $type) {
                            $image[$type] = $this->imagePath($image['file_id'], $type);
                            $image['image_tags'] = $GLOBALS['catalogue']->image_tags[$image[$type]] ?? array();
                        }
                        $return[] = $image;
                        $json['image_'.$image['id']] = $image;
                    }
                }
                foreach ($GLOBALS['hooks']->load('class.cubecart.gallery') as $hook) {
                    include $hook;
                }
                $GLOBALS['smarty']->assign('GALLERY_JSON', json_encode($json));
                return $return;
            }
        }
        $GLOBALS['smarty']->assign('GALLERY_JSON', "''");

        return array();
    }

    /**
     * Increment product views
     *
     * @param int $product_id
     * @return bool
     */
    private function _productPopularity($product_id = false)
    {
        $product_id = intval($product_id);
        if ($product_id > 0) {
            $GLOBALS['db']->update('CubeCart_inventory', array('popularity' => '+1'), array('product_id' => $product_id), false);
            return true;
        }
        return false;
    }
}
