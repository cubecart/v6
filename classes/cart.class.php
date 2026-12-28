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
 * Cart controller
 */
class Cart
{
    /**
     * Highest quantity accepted for a single basket line
     */
    const MAX_QUANTITY = 9999;

    /**
     * Current basket
     *
     * @var array
     */
    public $basket    = array();
    /**
     * Basket data
     *
     * @var array
     */
    public $basket_data   = array();
    /**
     * Digital basket
     *
     * @var bool
     */
    public $basket_digital  = false;

    /**
     * Cart discount
     *
     * @var float
     */
    private $_discount   = 0;
    /**
     * Cart item discount flag
     *
     * @var bool
     */
    private $_item_discount  = false;
    /**
     * Shipping cost
     *
     * @var float
     */
    private $_shipping   = 0;
    /**
     * Gross inclusive subtotal (original inc-tax prices × qty, before tax stripping)
     * Used to reconstruct an accurate total for tax-inclusive baskets.
     *
     * @var float
     */
    private $_subtotal_inc_gross = 0;
    /**
     * Raw sums for tax-inclusive items used to round tax once at the basket
     * level rather than per line (prevents sum-of-rounds drift when the same
     * inc-tax product appears on multiple lines, e.g. 2 x £5.60 added
     * twice with qty=1 each showing subtotal £11.21 instead of £11.20).
     *
     * @var float
     */
    private $_inc_line_sum_raw = 0;
    private $_inc_tax_sum_raw = 0;
    /**
     * Cart subtotal
     *
     * @var float
     */
    private $_subtotal   = 0;
    /**
     * Cart total
     *
     * @var float
     */
    private $_total    = 0;
    /**
     * Cart weight
     *
     * @var float
     */
    private $_weight   = 0;

    /**
     * This request marked the basket's order paid, so don't persist it again
     *
     * @var bool
     */
    private $_paid_in_request = false;

    /**
     * Class instance
     *
     * @var instance
     */
    protected static $_instance;

    ##############################################

    final protected function __construct() { }
    public function init() {
        foreach ($GLOBALS['hooks']->load('class.cart.construct.pre') as $hook) {
            include $hook;
        }
        if ($GLOBALS['user']->is()) {
            $currency = $GLOBALS['user']->get('currency');
            $default_currency = $GLOBALS['config']->get('config', 'default_currency');
            if (!empty($currency) && strlen($currency) == 3 && $currency != $default_currency) {
                $GLOBALS['tax']->loadCurrencyVars($currency);
            }
        }

        //If the user just logged in try to autoload the cart
        if ($GLOBALS['session']->get('check_autoload')) {
            $GLOBALS['session']->delete('check_autoload');
            $this->autoload();
        }

        $tax_on = ($GLOBALS['config']->get('config', 'basket_tax_by_delivery')) ? 'delivery_address' : 'billing_address';
        if (isset($this->basket[$tax_on])) {
            $tax_country = (int)$this->basket[$tax_on]['country_id'];
        } else {
            $tax_country = $GLOBALS['config']->get('config', 'store_country');
        }

        // Load Basket contents
        $this->load();
        $this->_refreshLocked();

        if (!$GLOBALS['config']->get('config', 'basket_allow_non_invoice_address') && isset($_POST['delivery_address']) && is_numeric($_POST['delivery_address'])) {
            $this->basket['delivery_address'] = $GLOBALS['user']->getAddress((int)$_POST['delivery_address']);
        }

        if (isset($_POST['add'])) {
            // Check if productOptions SHOULD be present. i.e. add from category page
            if (!isset($_POST['productOptions'])) {
                if (is_array($_POST['add'])) {
                    foreach ($_POST['add'] as $key => $value) {
                        $required_options = $GLOBALS['catalogue']->getOptionRequired();
                        if ($GLOBALS['catalogue']->getProductOptions($key) && $required_options) {
                            if (is_array($required_options)) {
                                $_POST['productOptions'] = $required_options;
                            } else {
                                $GLOBALS['gui']->setError($GLOBALS['language']->catalogue['error_option_required']);
                                $this->redirectToProductPage($key);
                            }
                        }
                    }
                }
                if (is_int($_POST['add'])) {
                    $key = (int)$_POST['add'];
                    $required_options = $GLOBALS['catalogue']->getOptionRequired();
                    if ($GLOBALS['catalogue']->getProductOptions($key) && $required_options) {
                        if (is_array($required_options)) {
                            $_POST['productOptions'] = $required_options;
                        } else {
                            $GLOBALS['gui']->setError($GLOBALS['language']->catalogue['error_option_required']);
                            $this->redirectToProductPage($key);
                        }
                    }
                }
            }

            // Add item to basket
            if (is_array($_POST['add'])) {
                foreach ($_POST['add'] as $key => $value) {
                    // Multi-product adding from category page
                    if (is_numeric($value['quantity']) && $value['quantity'] > 1) {
                        $quantity = (int)$value['quantity'];
                    } else {
                        $quantity = 1;
                    }

                    $this->add((is_numeric($value)) ? $value : $key, null, $quantity);
                }
            } else {
                $this->add((int)$_POST['add'], isset($_POST['productOptions']) ? $_POST['productOptions'] : null, (int)$_POST['quantity']);
            }
        }

        if (isset($_GET['remove-item']) && !empty($_GET['remove-item'])) {
            // Remove item from basket
            $this->remove($_GET['remove-item']);
            httpredir(currentPage(array('remove-item')));
        }
    }

    public function __destruct()
    {
        $this->save();
    }

    /**
     * Setup the instance (singleton)
     *
     * @return Cart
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
     * Add item to the basket
     *
     * @param int $product_id
     * @param array $optionsArray
     * @param int $quantity
     * @return bool
     */
    public function add($product_id, $optionsArray = null, $quantity = 1, $redirect_enabled = true)
    {
        // An order being paid as it stands is not a basket to add to: shopping starts a new one (#2858)
        $this->unlock();
        foreach ($GLOBALS['hooks']->load('class.cart.add.pre') as $hook) {
            include $hook;
        }
        // Prevent quantities of less than one or non numerical user input
        if (!is_numeric($quantity) || $quantity < 1) {
            $quantity = 1;
        }
        // Cap rather than reset, so a bulk order is reduced to the limit and reported.
        if ($quantity > self::MAX_QUANTITY) {
            $quantity = self::MAX_QUANTITY;
            $GLOBALS['gui']->setError(sprintf($GLOBALS['language']->catalogue['error_maximum_quantity'], self::MAX_QUANTITY));
        }

        // Don't allow products to be added to the basket if prices are hidden AND they're not logged in
        if ($GLOBALS['session']->get('hide_prices')) {
            if (isset($_GET['_g']) && $_GET['_g'] == 'ajaxadd') {
                $path = $GLOBALS['seo']->buildURL('prod', $_POST['add']);
                $GLOBALS['debug']->supress();
                die('Redir:'.$path);
            } else {
                httpredir(currentPage());
            }
        }
        // Handle gift certs
        $gc = $GLOBALS['config']->get('gift_certs');

        if (isset($gc['product_code']) && $product_id == $gc['product_code'] && !empty($optionsArray)) {
            $hash = md5(json_encode($optionsArray));
            if (isset($this->basket['contents'][$hash])) {
                // Increment quantity
                $this->basket['contents'][$hash]['quantity'] += $quantity;

                $product = $GLOBALS['catalogue']->getProductData($this->basket['contents'][$hash]['id']);
                $this->basket['contents'][$hash]['total_price_each'] = ($product['price']+$this->basket['contents'][$hash]['option_line_price']);
            } else {
                // Add to basket
                $this->basket['contents'][$hash] = array(
                    'id'   => $product_id,
                    'quantity'  => $quantity,
                    'digital'  => ($optionsArray['method'] == 'e') ? true : false,
                    'certificate' => array(
                        'value'   => $optionsArray['value'],
                        'name'   => $optionsArray['name'],
                        'email'   => $optionsArray['email'],
                        'message'  => $optionsArray['message'],
                        'method' => $optionsArray['method']
                    ),
                );
                $GLOBALS['gui']->setNotify($GLOBALS['language']->catalogue['success_gc_added']);
            }
            $this->save();
            if ($redirect_enabled === true) {
                httpredir(($GLOBALS['config']->get('config', 'basket_jump_to')) ? $GLOBALS['rootRel'].'index.php?_a=basket' : currentPage(null));
                return true;
            }
        } elseif (!is_null($product_id) && is_numeric($product_id)) {
            $proceed = true;

            $options_identifier_string = $GLOBALS['catalogue']->defineOptionsIdentifier($optionsArray);

            $product = $GLOBALS['catalogue']->getProductData($product_id, 1, false, 10, 1, false, $options_identifier_string);

            if ($product) {
                foreach ($GLOBALS['hooks']->load('class.cart.add.check') as $hook) {
                    include $hook;
                }
                // Check for options
                $options = $GLOBALS['catalogue']->getProductOptions($product_id);

                $required_options = $GLOBALS['catalogue']->getOptionRequired();

                if ($required_options && ($options && empty($optionsArray))) {
                    // Options needed - Redirect to product page
                    // Set GUI_MESSAGE error, then redirect
                    if (is_array($required_options)) {
                        $this->add($product_id, $required_options, $quantity);
                    } else {
                        $GLOBALS['gui']->setError($GLOBALS['language']->catalogue['error_option_required']);
                        $this->redirectToProductPage($product_id);
                        return true;
                    }
                } else {

                    // Check required options have a value!
                    $quantity = (is_numeric($quantity) && $quantity > 0) ? $quantity : 1;
                    $stock_warning = false;
                    $stock_level = $GLOBALS['catalogue']->getProductStock($product['product_id'], $options_identifier_string, false, ((isset($this->basket['contents']) && is_array($this->basket['contents'])) ? $this->basket['contents'] : false), $quantity);

                    // Check stock level
                    if ($product['use_stock_level'] && !$GLOBALS['config']->get('config', 'basket_out_of_stock_purchase')) {
                        if ($stock_level <= 0) {
                            $max_stock = 0;
                        } else {
                            $max_stock = $stock_level;
                        }
                    }

                    foreach ($GLOBALS['hooks']->load('class.cart.add.max_stock') as $hook) {
                        include $hook;
                    }

                    if (isset($max_stock) && $max_stock <= 0) {
                        if (is_array($optionsArray)) {
                            $stock_note = $GLOBALS['session']->has('restock_note') ? $GLOBALS['session']->get('restock_note') : '';
                            $GLOBALS['session']->delete('restock_note');
                            $GLOBALS['gui']->setError($GLOBALS['language']->catalogue['error_no_stock_available_options'].' '.$stock_note);
                        } else {
                            $GLOBALS['gui']->setError($GLOBALS['language']->catalogue['error_no_stock_available']);
                        }

                        $this->redirectToProductPage($product_id);
                        return false;
                    }

                    // Add item to basket
                    $hash = md5($product['product_id'].json_encode($optionsArray));
                    // Min/max apply to the line total, not just this addition
                    $this->checkMinimumProductQuantity($product_id, $quantity + ($this->basket['contents'][$hash]['quantity'] ?? 0), true);
                    if (isset($this->basket['contents'][$hash])) {
                        // Update quantity
                        if (isset($max_stock)) {
                            $current = $this->basket['contents'][$hash]['quantity'];
                            $request = $current + $quantity;
                            if ($request > $max_stock+1) {
                                $GLOBALS['gui']->setError($GLOBALS['language']->checkout['error_too_many_added']);
                                $quantity = ($max_stock+1)-$current;
                                $stock_warning = true;
                            }
                        }
                        $this->basket['contents'][$hash]['quantity'] += $quantity;
                    } else {
                        // Add to basket
                        if (isset($max_stock) && $quantity > $max_stock) {
                            $GLOBALS['gui']->setError($GLOBALS['language']->checkout['error_too_many_added']);
                            $quantity = $max_stock;
                            $stock_warning = true;
                        }
                        if(!$this->basket) {
                            $this->basket = array();
                        }
                        $this->basket['contents'][$hash] = array(
                            'id'  => $product_id,
                            'quantity' => $quantity,
                            'digital' => $product['digital'],
                        );
                        if ($options && !empty($optionsArray)) {
                            // Add options to the basket item

                            foreach ($optionsArray as $option_id => $option_value) {
                                $required = $GLOBALS['db']->select('CubeCart_option_group', array('option_type', 'option_required'), array('option_id' => (int)$option_id));
                                $require = ($required) ? (bool)$required[0]['option_required'] : false;
                                $add_option = true;
                                if (is_array($option_value)) {
                                    foreach (array_values($option_value) as $value) {
                                        if ($add_option && !$this->_checkOption($value, $require)) {
                                            $add_option = false;
                                            $proceed  = false;
                                        } elseif (empty($option_value)) {
                                            $add_option = false;
                                        } else {
                                            $imploded = implode('', $option_value);
                                            if (empty($imploded)) {
                                                $add_option = false;
                                            }
                                        }
                                    }
                                } else {
                                    if ($add_option && !$this->_checkOption($option_value, $require)) {
                                        $add_option = false;
                                        $proceed  = false;
                                    } elseif (empty($option_value) && !is_numeric($option_value)) {
                                        $add_option = false;
                                    }
                                }
                                if ($add_option) {
                                    $this->basket['contents'][$hash]['options'][$option_id] = $option_value;
                                } elseif (!$proceed) {
                                    // Product can't be added without required option
                                    unset($this->basket['contents'][$hash]);
                                    break;
                                }
                            }

                            $this->basket['contents'][$hash]['options_identifier'] = $options_identifier_string;

                            if (!$proceed) {
                                // No required options selected
                                if (isset($_GET['_g']) && $_GET['_g'] == 'ajaxadd') {
                                    $GLOBALS['gui']->setError($GLOBALS['language']->catalogue['error_option_required']);
                                    $this->redirectToProductPage($product_id);
                                } else {
                                    httpredir(currentPage(null, array('error' => 'option')));
                                }

                                return false;
                            }
                        }
                    }

                    foreach ($GLOBALS['hooks']->load('class.cart.add.save') as $hook) {
                        include $hook;
                    }

                    //Save before the jump
                    $this->save();

                    foreach ($GLOBALS['hooks']->load('class.cart.add.preredirect') as $hook) {
                        include $hook;
                    }

                    // Jump to basket, or return to product page?
                    $jumpto = ($GLOBALS['config']->get('config', 'basket_jump_to')) ? $GLOBALS['rootRel'].'index.php?_a=basket' : currentPage(null);
                    foreach ($GLOBALS['hooks']->load('class.cart.add.postredirect') as $hook) {
                        include $hook;
                    }
                    if (isset($_GET['_g']) && $_GET['_g'] == 'ajaxadd' && $GLOBALS['config']->get('config', 'basket_jump_to') && $redirect_enabled === true) {
                        $GLOBALS['debug']->supress();
                        die("Redir:".$jumpto);
                    } elseif (isset($_GET['_g']) && $_GET['_g'] == 'ajaxadd' && $redirect_enabled === true) {
                        $GLOBALS['debug']->supress();
                        if ($stock_warning) {
                            die('Redir:'.$GLOBALS['rootRel'].'index.php?_a=basket');
                        }
                    } elseif ($redirect_enabled === true) {
                        httpredir($jumpto);
                    }

                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Autoload saved cart
     *
     * If the cart already has items in it then we will not autoload as we assume
     * they have what they want already
     */
    public function autoload()
    {
        if ($result = $GLOBALS['db']->select('CubeCart_saved_cart', array('basket'), array('customer_id' => $GLOBALS['user']->getId()), false, false, false, false)) {
            $basket = $GLOBALS['session']->get('', 'basket');
            if (empty($basket) || !isset($basket['contents'])) {
                $this->basket['contents'] = unserialize($result[0]['basket'], ['allowed_classes' => false]);
                $this->save();
            }
        }
    }

    /**
     * Check - Minimum Quantity
     */
    public function checkMinimumProductQuantity($productID, $quantity, $redirect=true)
    {
        $data = $GLOBALS['catalogue']->getProductData($productID);
        $min_q = (int)$data['minimum_quantity'];
        $max_q = (int)$data['maximum_quantity'];

        if ($min_q && $min_q > $quantity) {
            $GLOBALS['gui']->setError(sprintf($GLOBALS['language']->catalogue['error_minimum_quantity'], $min_q));

            if ($redirect) {
                $this->redirectToProductPage($productID);
            }
        }
        if ($max_q && $max_q < $quantity) {
            $GLOBALS['gui']->setError(sprintf($GLOBALS['language']->catalogue['error_maximum_quantity'], $max_q));
        
            if ($redirect) {
                $this->redirectToProductPage($productID);
            }
        }

        return false;
    }

    /**
     * Check shipping method is allowed for country
     *
     * @return bool
     */
    public function checkShippingModuleCountry($countries, $zone)
    {
        $_country = $country_match = false;

        if (is_array($countries)) {
            foreach ($countries as $country) {
                if ($this->basket['delivery_address']['country_id'] == $country || $this->basket['delivery_address']['country'] == $country) {
                    $country_match = true;
                }
            }
            $_country = (($zone=='enabled' && !$country_match) || ($zone=='disabled' && $country_match)) ? true : false;
        }

        return $_country;
    }

    /**
     * Stop this request writing the saved basket once its order is paid
     *
     * @param string $cart_order_id
     */
    public function orderPaid($cart_order_id)
    {
        if (!empty($this->basket['cart_order_id']) && $this->basket['cart_order_id'] === $cart_order_id) {
            $this->_paid_in_request = true;
        }
    }

    /**
     * Clear basket
     *
     * @return bool
     */
    public function clear()
    {
        $locked = $this->locked();
        $this->basket = array();
        $GLOBALS['session']->delete('', 'basket');

        // An order paid as it stands was never the customer's saved basket (#2858)
        if (!$locked) {
            $GLOBALS['db']->delete('CubeCart_saved_cart', array('customer_id' => $GLOBALS['user']->getId()));
        }
        foreach ($GLOBALS['hooks']->load('class.cart.clear') as $hook) {
            include $hook;
        }
        return true;
    }

    /**
     * Add a discount to the cart
     *
     * @param int $code
     * @return bool
     */
    public function discountAdd($code)
    {
        if ($this->locked()) {
            return false;
        }
        if (!is_null($code) && !empty($code)) {
            if (($coupon = $GLOBALS['db']->select('CubeCart_coupons', '*', "`code` = '".preg_replace('/[^\w\-\_]/u', '', $code)."' AND `status` = 1", false, 1, false, false)) !== false) {
                if (!empty($coupon[0]['cart_order_id'])) {
                    $order = $GLOBALS['db']->select('CubeCart_order_summary', 'status', array('cart_order_id' => $coupon[0]['cart_order_id']));
                } else {
                    $order = false;
                }

                $coupon = $coupon[0];

                $customer_id = isset($this->basket['customer']['customer_id']) ? $this->basket['customer']['customer_id'] : $this->basket['billing_address']['customer_id'];
                $email = isset($this->basket['customer']['email']) ? $this->basket['customer']['email'] : $GLOBALS['user']->get('email');
                
                if($coupon['coupon_per_customer']>0) {
                    if (!empty($customer_id) || !empty($email)) {
                        // Look the use up by the coupon's own code, with the email and customer matched exactly
                        $used_by = array();
                        if (!empty($email)) {
                            $used_by[] = '`email` = '.$GLOBALS['db']->sqlSafe($email, true);
                        }
                        if ((int)$customer_id > 0) {
                            $used_by[] = '`customer_id` = '.(int)$customer_id;
                        }
                        $usage = empty($used_by) ? false : $GLOBALS['db']->select('CubeCart_customer_coupon', array('used'), '`coupon` = '.$GLOBALS['db']->sqlSafe($coupon['code'], true).' AND ('.implode(' OR ', $used_by).')', array('used' => 'DESC'), 1, false, false);
                        if($usage && $usage[0]['used']>= $coupon['coupon_per_customer']) {
                            // Coupon is no longer valid
                            $GLOBALS['gui']->setError($GLOBALS['language']->checkout['error_voucher_used_already']);
                            return false;
                        }
                    }
                }
                if ($coupon['free_shipping_excluded']=='1' && isset($this->basket['shipping']) && floatval($this->basket['shipping']['value'])==0) {
                    // Cart already has free shipping — coupon is configured to be disallowed in this case.
                    // Defer the check until a shipping method has actually been selected; rejecting on
                    // an unset basket['shipping'] confused customers who applied the coupon before
                    // reaching the shipping picker.
                    $GLOBALS['gui']->setError($GLOBALS['language']->checkout['error_voucher_free_shipping']);
                    return false;
                }
                if ($coupon['starts']!=='0000-00-00' && (strtotime($coupon['starts']) > time())) {
                    // Coupon is not yet valid
                    $GLOBALS['gui']->setError($GLOBALS['language']->checkout['error_voucher_not_ready']);
                    return false;
                }
                if ($coupon['expires']!=='0000-00-00' && (strtotime($coupon['expires']) < time())) {
                    // Coupon is no longer valid
                    $GLOBALS['gui']->setError($GLOBALS['language']->checkout['error_voucher_expired']);
                    return false;
                }
                if ($order && !in_array($order[0]['status'], array(2, 3))) {
                    // Check order is still valid!
                    $GLOBALS['gui']->setError($GLOBALS['language']->checkout['error_voucher_order_status']);
                    return false;
                }
                if ($coupon['allowed_uses'] > 0 && ($coupon['count'] >= $coupon['allowed_uses'])) {
                    // Coupon is no longer valid
                    $GLOBALS['gui']->setError($GLOBALS['language']->checkout['error_voucher_exceeded']);
                    return false;
                }
                if ((float)$coupon['min_subtotal'] > 0 && $this->basket['subtotal'] < (float)$coupon['min_subtotal']) {
                    // Minimum subtotal for voucher has not been met
                    $GLOBALS['gui']->setError($GLOBALS['language']->checkout['error_voucher_product']);
                    return false;
                }

                $proceed = false;

                foreach ($GLOBALS['hooks']->load('class.cart.discount_preadd') as $hook) {
                    include $hook;
                }

                $include = array();

                // Check shipping is allowed. Defer the check until a shipping method has been
                // selected — rejecting on an unset basket['shipping'] meant customers applying
                // the coupon on the basket page (before the shipping picker) saw a misleading
                // "shipping method not allowed" error.
                if (!empty($coupon['shipping_id']) && isset($this->basket['shipping']['folder'])) {
                    $qualifying_shipping = unserialize($coupon['shipping_id'], ['allowed_classes' => false]);
                    if(is_array($qualifying_shipping) && count($qualifying_shipping)>0) {
                        if(!in_array($this->basket['shipping']['folder'], $qualifying_shipping)) {
                            $GLOBALS['gui']->setError($GLOBALS['language']->checkout['error_voucher_shipping']);
                            return false;
                        }
                    }
                }

                // Check the delivery country is allowed. Like the shipping check, defer
                // until a delivery country is known so applying the coupon on the basket
                // page (before an address is chosen) doesn't reject it prematurely.
                if (!empty($coupon['country_id'])) {
                    $qualifying_countries = unserialize($coupon['country_id'], ['allowed_classes' => false]);
                    if (is_array($qualifying_countries) && count($qualifying_countries) > 0) {
                        $d_country_id = isset($this->basket['delivery_address']['country_id']) ? $this->basket['delivery_address']['country_id'] : null;
                        $d_country    = isset($this->basket['delivery_address']['country']) ? $this->basket['delivery_address']['country'] : null;
                        if (!empty($d_country_id) || !empty($d_country)) {
                            if (!in_array($d_country_id, $qualifying_countries) && !in_array($d_country, $qualifying_countries)) {
                                $GLOBALS['gui']->setError($GLOBALS['language']->checkout['error_voucher_country']);
                                return false;
                            }
                        }
                    }
                }

                // Check manufacturer is allowed
                if (!empty($coupon['manufacturer_id'])) {
                    $qualifying_manufacturers = unserialize($coupon['manufacturer_id'], ['allowed_classes' => false]);
                    if(is_array($qualifying_manufacturers) && count($qualifying_manufacturers)>0) {
                        $proceed = false;
                        $qualifying_manufacturers = array_flip($qualifying_manufacturers);
                        foreach ($this->basket['contents'] as $key => $data) {
                            $m_id = $GLOBALS['db']->select('CubeCart_inventory', 'manufacturer', array('product_id' => $data['id']));
                            if(isset($qualifying_manufacturers[$m_id[0]['manufacturer']])) {
                                $proceed = true;
                                $include[$data['id']] = true;
                            }
                        }
                        if(!$proceed) {
                            $GLOBALS['gui']->setError($GLOBALS['language']->checkout['error_voucher_manufacturer']);
                        }
                    }
                }
            
                // Check category is allowed
                if (!empty($coupon['category_id'])) {
                    $qualifying_categories = unserialize($coupon['category_id'], ['allowed_classes' => false]);
                    if(is_array($qualifying_categories) && count($qualifying_categories)>0) {
                        $proceed = false;
                        foreach ($this->basket['contents'] as $key => $data) {
                            if($c_ids = $GLOBALS['db']->select('CubeCart_category_index', 'cat_id', array('product_id' => $data['id']))) {
                                foreach($c_ids as $c_id) {
                                    if(in_array($c_id['cat_id'], $qualifying_categories)) {
                                        $proceed = true;
                                        $include[$data['id']] = true;
                                    }
                                }
                            }
                        }
                        if(!$proceed) {
                            $GLOBALS['gui']->setError($GLOBALS['language']->checkout['error_voucher_category']);
                        }
                    }
                }

                $qualifying_products = array();
                $incexc = '';
                if (!empty($coupon['product_id'])) {
                    $qualifying_products = unserialize($coupon['product_id'], ['allowed_classes' => false]);

                    // pull the first item off as it's our orders to be inclusive or exclusive
                    $incexc = array_shift($qualifying_products);
                    // this will handle legacy coupons so we don't lose any products from them
                    if (is_numeric($incexc)) {
                        array_unshift($qualifying_products, $incexc);
                        $incexc = 'include';
                    }
                }

                if ($incexc!=='shipping_only' && is_array($qualifying_products) && count($qualifying_products)>0) {
                    $product_ids = array();
                    foreach ($qualifying_products as $id) {
                        $product_ids[$id] = true;
                    }

                    if ($incexc == 'include') {
                        // If product IS in qualifying ids coupon is allowed
                        foreach ($this->basket['contents'] as $key => $data) {
                            if (!empty($product_ids[$data['id']])) {
                                $include[$data['id']] = true;
                                $proceed = true;
                            }
                        }
                    } elseif ($incexc == 'exclude') {
                        foreach ($this->basket['contents'] as $key => $data) {
                            if (isset($qualifying_manufacturers) && !empty($product_ids[$data['id']]) && isset($include[$data['id']])) {
                                unset($include[$data['id']]);
                            } elseif(!empty($product_ids[$data['id']])) {
                                continue;
                            } else {
                                $include[$data['id']] = true;
                                $proceed = true;
                            }
                        }
                    }

                    if (!$proceed || count($include)==0) {
                        $GLOBALS['gui']->setError($GLOBALS['language']->checkout['error_voucher_wrong_product']);
                        return false;
                    }
                } else {
                    $proceed = true;
                }

                if((bool)$coupon['exclude_sale_items']) {
                    $proceed = false;
                    $add_to_include = array();
                    $has_restriction = isset($include) && is_array($include) && count($include) > 0;
                    foreach ($this->basket['contents'] as $key => $data) {
                        // If we have a specific list of product already we ignore this
                        if($has_restriction && !isset($include[$data['id']])) {
                            continue;
                        } elseif(isset($include[$data['id']]) && (bool)$data['in_sale']) {
                            unset($include[$data['id']]);
                        } elseif(!(bool)$data['in_sale']) {
                            $proceed = true;
                            $add_to_include[$data['id']] = true;
                            
                        }
                    }
                    if(count($add_to_include)>0) {
                        foreach($add_to_include as $k => $v) {
                            $include[$k] = $v;
                        }
                    }
                    
                    if(!$proceed) {
                        $GLOBALS['gui']->setError($GLOBALS['language']->checkout['error_voucher_sales_items_excluded']);
                    }
                }
                foreach ($GLOBALS['hooks']->load('class.cart.discount_add') as $hook) {
                    include $hook;
                }
                if ($proceed) {

                    // only allow multiple discount codes for gift certificates!
                    if (empty($coupon['cart_order_id'])) {
                        if (isset(($this->basket['coupons'])) && is_array($this->basket['coupons'])) {
                            foreach ($this->basket['coupons'] as $key => $item) {
                                if (!$item['gc']) {
                                    unset($this->basket['coupons'][$key]);
                                }
                            }
                        }
                    }

                    // Add a coupon to the array
                    $type = ($coupon['discount_percent'] > 0) ? 'percent' : 'fixed';
                    $value = ($coupon['discount_percent'] > 0) ? $coupon['discount_percent'] : $coupon['discount_price'];
                    if ($value>0 || (bool)$coupon['free_shipping']) {
                        $this->basket['coupons'][strtoupper($coupon['code'])] = array(
                            'voucher' => $coupon['code'],
                            'gc'  => (!empty($coupon['cart_order_id'])) ? true : false,
                            'type'  => $type,
                            'value'  => $value,
                            'available' => ($coupon['allowed_uses'] > 0) ? $coupon['allowed_uses']-$coupon['count'] : 0,
                            'include' => $include,
                            'shipping_only' => $incexc == 'shipping_only' ? true : false,
                            'shipping' => (bool)$coupon['shipping'],
                            'free_shipping' => (bool)$coupon['free_shipping']
                        );
                        if ((bool)$coupon['free_shipping']) {
                            // Unset shipping so that free shipping is selected
                            unset($this->basket['shipping'], $this->basket['default_shipping_set']);
                        }
                        $this->basket['free_coupon_shipping'] = (bool)$coupon['free_shipping'];
                        return true;
                    } else {
                        $GLOBALS['gui']->setError($GLOBALS['language']->checkout['error_voucher_expired']);
                        return false;
                    }
                }
            } else {
                $GLOBALS['gui']->setError($GLOBALS['language']->checkout['error_voucher_none']);
            }
        }

        return false;
    }

    /**
     * Remove discount from cart
     *
     * @param int $code
     * @return bool
     */
    public function discountRemove($code)
    {
        if ($this->locked()) {
            return false;
        }
        if ($code && isset($this->basket['coupons'][strtoupper($code)])) {
            unset($this->basket['coupons'][strtoupper($code)], $this->basket['discount_type']);
            if ($this->basket['free_coupon_shipping']==1) {
                unset($this->basket['shipping']);
            }
            unset($this->basket['free_coupon_shipping']);
            $this->save();
            return true;
        }

        return false;
    }

    /**
     * Get the current basket
     *
     * @return basket/false
     */
    public function get()
    {
        if ($GLOBALS['session']->get('hide_prices')) {
            return false;
        }
        // An order being paid as it stands is never priced from the catalogue (#2858)
        if ($this->locked()) {
            return false;
        }

        if (!empty($this->basket['contents']) && is_array($this->basket['contents'])) {
            $this->_discount = $this->_subtotal = $this->_subtotal_inc_gross = $this->_weight = 0;
            $this->_inc_line_sum_raw = $this->_inc_tax_sum_raw = 0;
            $this->basket['has_inclusive_tax'] = false;
            // Include inline shipping maths for Per Category Shipping
            $ship_by_cat = $GLOBALS['config']->get('Per_Category');

            $sbc_path = CC_ROOT_DIR.'/modules/shipping/Per_Category/line.inc.php';
            if (isset($this->basket['delivery_address']) && file_exists($sbc_path) && isset($ship_by_cat['status']) && $ship_by_cat['status']) {
                require_once $sbc_path;
                $line_shipping = new Per_Category_Line($ship_by_cat, $this->basket);
            } else {
                $ship_by_cat = array('status' => false);
            }

            $tax_on = ($GLOBALS['config']->get('config', 'basket_tax_by_delivery')) ? 'delivery_address' : 'billing_address';
            $tax_country = 0;

            if (isset($this->basket[$tax_on])) {
                $tax_country = (int)$this->basket[$tax_on]['country_id'];
            }

            if (empty($tax_country)) {
                $tax_country = $GLOBALS['config']->get('config', 'store_country');
            }

            $GLOBALS['tax']->loadTaxes($tax_country);

            foreach ($this->basket['contents'] as $hash => $item) {
                if (empty($item) || !is_array($item)) {  ## Keep things tidy
                    unset($this->basket['contents'][$hash]);
                    continue;
                }
                // Basket Contents
                $inc_unit_price_pre_strip = 0; // reset each iteration; set only for tax-inclusive products
                if (is_numeric($item['id'])) {
                    $item['options_identifier'] = isset($item['options_identifier']) ? $item['options_identifier'] : '';
                    $product = $GLOBALS['catalogue']->getProductData($item['id'], $item['quantity'], false, 10, 1, false, $item['options_identifier']);

                    foreach ($GLOBALS['hooks']->load('class.cart.get.product_prices') as $hook) {
                        include $hook;
                    }

                    if (!$product) {
                        // Warn that the product has been removed
                        if (!empty($item['name'])) {
                            $GLOBALS['gui']->setError(sprintf($GLOBALS['language']->checkout['error_item_not_available'], $item['name']));
                        }
                        unset($this->basket['contents'][$hash]);
                        continue;
                    }

                    $product['quantity'] = $item['quantity'];
                    $product['in_sale'] = 0;
                    if ($GLOBALS['tax']->salePrice($product['price'], $product['sale_price'])) {
                        $product['price'] = $product['sale_price'];
                        $product['in_sale'] = 1;
                    }
                    $product['price_display'] = $product['price'];
                    $product['base_price_display'] = $GLOBALS['tax']->priceFormat($product['price'], true);
                    $product['remove_options_tax'] = false;
                    $inc_unit_price_pre_strip = 0;
                    if ($product['tax_inclusive']) {
                        // Remove tax from the items by default, everything internally should be sans-tax
                        $inc_unit_price_pre_strip = $product['price']; // save original inclusive unit price
                        $GLOBALS['tax']->inclusiveTaxRemove($product['price'], $product['tax_type']);
                        $product['tax_inclusive'] = false;
                        $product['remove_options_tax'] = true;
                        $this->basket['has_inclusive_tax'] = true;
                    }
                    $product['option_line_price'] = $product['option_price_ignoring_tax'] = 0;
                    if (isset($item['options']) && is_array($item['options'])) {
                        foreach ($item['options'] as $option_id => $option_data) {
                            if (is_array($option_data)) {
                                // Text option
                                foreach ($option_data as $trash => $option_value) {
                                    if (($assign_id = $GLOBALS['db']->select('CubeCart_option_assign', false, array('product' => (int)$item['id'], 'option_id' => $option_id))) !== false) {
                                        $assign_id = $assign_id[0]['assign_id'];
                                    } else {
                                        $assign_id = 0;
                                    }
                                    $value = $GLOBALS['catalogue']->getOptionData((int)$option_id, $assign_id);
                                    foreach ($GLOBALS['hooks']->load('class.cart.get.product_option_prices') as $hook) {
                                        include $hook;
                                    }
                                    if ($value) {
                                        Cart::updateProductDataWithOption($product, $value);
                                        $value['value_name'] = $option_value;
                                        $product['options'][] = $value;
                                    }
                                }
                            } elseif (is_numeric($option_data)) {
                                // Select option
                                $value = $GLOBALS['catalogue']->getOptionData((int)$option_id, (int)$option_data);
                                foreach ($GLOBALS['hooks']->load('class.cart.get.product_option_prices') as $hook) {
                                    include $hook;
                                }
                                if ($value) {
                                    Cart::updateProductDataWithOption($product, $value);
                                    $product['options'][] = $value;
                                }
                            }
                        }
                    } else {
                        $product['options'] = false;
                    }

                    $this->basket['contents'][$hash]['digital'] = $product['digital'];
                    $this->basket['contents'][$hash]['in_sale'] = $product['in_sale'];
                    // Add the total product price inc options etc for payment gateways
                    $this->basket['contents'][$hash]['cost_price'] = round($product['cost_price']*$item['quantity'],2);
                    $this->basket['contents'][$hash]['option_line_price'] = $product['option_line_price'];
                    $this->basket['contents'][$hash]['total_price_each'] = $product['price'];
                    $this->basket['contents'][$hash]['description']   = substr(strip_tags($product['description']), 0, 255);
                    $this->basket['contents'][$hash]['name']     = $product['name'];
                    $this->basket['contents'][$hash]['dimension_unit']   = $product['dimension_unit'];
                    $this->basket['contents'][$hash]['product_code']   = $product['product_code'];
                    $this->basket['contents'][$hash]['product_weight']   = $product['product_weight'];
                    $this->basket['contents'][$hash]['product_width']   = $product['product_width'];
                    $this->basket['contents'][$hash]['product_height']   = $product['product_height'];
                    $this->basket['contents'][$hash]['product_depth']   = $product['product_depth'];
                } else {
                    if (!isset($item['certificate'])) {
                        continue;
                    }
                    $gc = $GLOBALS['config']->get('gift_certs');
                    if (isset($item['certificate']['method']) && !empty($item['certificate']['method'])) {
                        switch ($item['certificate']['method']) {
                            case 'm':
                                $method = $GLOBALS['language']->common['postal'];
                            break;
                            case 'e':
                                $method = $GLOBALS['language']->common['email'];
                            break;
                            default:
                                $method = '';
                        }
                    }
                    $product = array(
                        'quantity'  => $item['quantity'],
                        'product_code' => $gc['product_code'],
                        'price'   => $item['certificate']['value'],
                        'name'   => sprintf('%s %s (%s)', $method, $GLOBALS['language']->catalogue['gift_certificate'], $GLOBALS['tax']->priceFormat($item['certificate']['value'], true)),
                        'digital'  => (bool)$item['digital'],
                        'tax_type'  => 0, // Gift certificates are MPV - no VAT at point of sale
                        'tax_inclusive' => 0,
                        'options'  => array(),
                        'option_price_ignoring_tax' => 0,
                    );
                    $product['price_display'] = $product['price'];
                }
                if ($product['digital']) {
                    $this->basket_digital = true;
                }

                if (!empty($product['absolute_price'])) {
                    $product['line_price_display'] = $product['option_price_ignoring_tax'];
                    $product['price_display']  = $product['option_price_ignoring_tax']*$item['quantity'];
                } else {
                    $product['line_price_display'] = $product['price_display']+$product['option_price_ignoring_tax'];
                    $product['price_display']  = ($product['price_display']+$product['option_price_ignoring_tax'])*$item['quantity'];
                }

                ## Update Subtotals
                if ($product['price']<0) {
                    $product['price'] = 0;
                }
                $product['line_price'] = $product['price'];
                $product['price']  = $product['price'] * $item['quantity'];

                $this->_weight   += $product['quantity'] * $product['product_weight'];

                $this->basket_data[$hash] = $product;

                // Calculate Taxes
                if (isset($this->basket[$tax_on])) $tax_state_id = is_numeric($this->basket[$tax_on]['state_id']) ? $this->basket[$tax_on]['state_id'] : getStateFormat($this->basket[$tax_on]['state_id'], 'name', 'id');
                if (isset($tax_state_id)) {
                    $product_tax =  $GLOBALS['tax']->productTax($product['price'], array('tax_type' => (int)$product['tax_type'], 'manufacture' => $product['manufacture_country']), (bool)$product['tax_inclusive'], $tax_state_id, 'goods', true, $product['digital']);
                } else {
                    $product_tax =  $GLOBALS['tax']->productTax($product['price'], array('tax_type' => (int)$product['tax_type'], 'manufacture' => $product['manufacture_country']), (bool)$product['tax_inclusive'], 0, 'goods', true, $product['digital']);
                }
                $this->basket['contents'][$hash]['tax_each'] = $product_tax;
                $this->basket['contents'][$hash]['option_absolute_price'] = isset($product['absolute_price'])?true:false;

                // Accumulate subtotal. For originally tax-inclusive products without option
                // price adjustments, use (inc_line - rounded_tax) instead of the raw ex-tax
                // line price to prevent floating-point drift from inclusiveTaxRemove's division
                // accumulating into the basket total (e.g. 3 x £7.49 inc 20%% VAT showing £22.48
                // instead of the correct £22.47).
                if ($inc_unit_price_pre_strip > 0 && $product_tax !== false && $product['option_line_price'] == 0) {
                    $inc_line = $inc_unit_price_pre_strip * $item['quantity'];
                    $this->_subtotal_inc_gross += $inc_line;
                    // Defer: accumulate raw inc-line and raw tax; resolve once
                    // after the loop via round-of-sum to avoid per-line drift.
                    $this->_inc_line_sum_raw += $inc_line;
                    // Strip at the STORE rate the price was entered inclusive of (gross - net),
                    // NOT the destination tax rate - otherwise cross-border orders where the
                    // customer's VAT rate differs over/under-strip the ex-tax subtotal (#127021).
                    $this->_inc_tax_sum_raw  += ($inc_line - $product['price']);
                } else {
                    $this->_subtotal_inc_gross += $product['price'];
                    $this->_subtotal  += $product['price'];
                }

                // Calculate Line Shipping Price if enabled
                if (isset($product['product_id']) && !empty($product['product_id']) && isset($ship_by_cat['status']) && (bool)$ship_by_cat['status']) {
                    $assigned_categories = $GLOBALS['catalogue']->getCategoryStatusByProductID($product['product_id']);
                    foreach ($assigned_categories as $assigned_category) {
                        if ($assigned_category['primary']) {
                            $assigned_category_id = $assigned_category['cat_id'];
                            continue;
                        }
                    }
                    $category = $GLOBALS['catalogue']->getCategoryData($assigned_category_id);
                    $line_shipping->lineCalc($product, $category);
                }
            }
            // Resolve deferred inclusive-items subtotal keeping the ex-tax value RAW
            // (unrounded). Rounding the stripped tax here lost a penny on tax-inclusive
            // baskets (e.g. $325 inc @10% -> subtotal $324.99): the rounded ex-subtotal
            // was grossed back up for display and re-summed into the total. Rounding now
            // happens once at display and once in the grand total (round-of-sum) below.
            if ($this->_inc_line_sum_raw > 0) {
                $this->_subtotal += $this->_inc_line_sum_raw - $this->_inc_tax_sum_raw;
            }
            // Put By_Cat shipping prices into basket for calc class
            if (isset($product['product_id']) && !empty($product['product_id']) && isset($ship_by_cat['status']) && (bool)$ship_by_cat['status']) {
                $this->basket['By_Category_Shipping'] =  $line_shipping->_lineShip + $line_shipping->_perShipPrice;
            }
            // Shipping
            $this->_shipping = (isset($this->basket['shipping']) && !empty($this->basket['shipping'])) ? $this->basket['shipping']['value'] : 0;

            if (isset($this->basket[$tax_on]['state_id']) && ($this->basket['shipping']['tax_id'] ?? false)) {
                $GLOBALS['tax']->productTax($this->_shipping, $this->basket['shipping']['tax_id'], false, $this->basket[$tax_on]['state_id'], 'shipping');
            }

            // Apply Discounts
            $this->_applyDiscounts();

            $this->basket['weight']  = sprintf('%.4F', $this->_weight);
            $this->basket['discount'] = sprintf('%.2F', $this->_discount);
            $this->basket['subtotal'] = sprintf('%.2F', $this->_subtotal);
            $this->basket['available_credit'] = $available_credit = (float)$GLOBALS['user']->get('credit');
            $GLOBALS['smarty']->assign('CREDIT_AVAILABLE', $available_credit);
            $GLOBALS['smarty']->assign('AVAILABLE_CREDIT', $GLOBALS['tax']->priceFormat($available_credit));
            $taxes = $GLOBALS['tax']->fetchTaxAmounts();
            foreach ($GLOBALS['hooks']->load('class.cart.get.fetchtaxes') as $hook) {
                include $hook;
            }
            $this->basket['total_tax'] = sprintf('%.2F', $taxes['applied']);

            // Tax-inclusive baskets: add the RAW tax so the grand total rounds once
            // (round-of-sum), fixing the penny loss on e.g. $325 inc + $10 inc. Exclusive
            // baskets keep the rounded basket['total_tax'] so their totals are unchanged.
            $tax_for_total = !empty($this->basket['has_inclusive_tax']) ? $taxes['applied'] : (float)$this->basket['total_tax'];
            $this->_total = (($this->_subtotal + $this->_shipping) + $tax_for_total);
            if(isset($this->basket['use_credit']) && $this->basket['use_credit']==1) {
                $total_balance = $this->_total - $available_credit;
                if($total_balance < 0) {
                    $credit_used = $this->_total;
                    $this->_total = 0;
                    $this->basket['credit_used'] = $credit_used;
                } else {
                    $this->_total = $total_balance;
                    $this->basket['credit_used'] = $available_credit;
                }
                $GLOBALS['smarty']->assign('CREDIT_USED', $GLOBALS['tax']->priceFormat($this->basket['credit_used']));
            }
            // if we are using per-product coupon, the prices are already reduced, so the total is fine
            if (!$this->_item_discount) {
                $this->_total -= $this->_discount;
            }

            if ($this->_total < 0) {
                $this->_total = 0;
            }
            if($this->_total == 0) {
                $GLOBALS['smarty']->assign('DISABLE_GATEWAYS', true);
            }
            $this->basket['total'] = sprintf('%.2F', $this->_total);

            foreach ($GLOBALS['hooks']->load('class.cart.get') as $hook) {
                include $hook;
            }

            $this->save();

            return $this->basket_data;
        }

        return false;
    }

    /**
     * Is it a digital basket
     *
     * @return bool
     */
    public function getBasketDigital()
    {
        return $this->basket_digital;
    }

    /**
     * Current subtotal
     *
     * @return float
     */
    public function getSubTotal()
    {
        return $this->_subtotal;
    }

    /**
     * Current total
     *
     * @return float
     */
    public function getTotal()
    {
        return $this->_total;
    }

    /**
     * Current weight
     *
     * @return float
     */
    public function getWeight()
    {
        return $this->_weight;
    }

    /**
     * Whether the basket is an order loaded to be paid exactly as it stands (#2858)
     *
     * Such a basket is a copy of the order, made by Order::basketFromOrder(). Nothing here
     * prices, changes or saves it as the customer's own basket, and it is read from the
     * order again on every request.
     *
     * @return bool
     */
    public function locked()
    {
        return is_array($this->basket) && !empty($this->basket['locked']);
    }

    /**
     * Put an order in the basket to be paid exactly as it stands
     *
     * @param array $basket As built by Order::basketFromOrder()
     * @param string $pay_url The page the customer pays it from, to send them back to
     * @param string $gateway The payment gateway they chose there, if they have
     * @return bool
     */
    public function loadOrder($basket, $pay_url = '', $gateway = '')
    {
        if (!is_array($basket) || empty($basket['cart_order_id'])) {
            return false;
        }
        $basket['locked']  = true;
        $basket['pay_url'] = (string)$pay_url;
        if ($gateway !== '') {
            $basket['gateway'] = (string)$gateway;
        }
        $this->basket = $basket;
        $this->save();
        return true;
    }

    /**
     * Let go of an order loaded to be paid. The order itself is not touched.
     */
    public function unlock()
    {
        if ($this->locked()) {
            $this->basket = array();
            $GLOBALS['session']->delete('', 'basket');
        }
    }

    /**
     * Read a locked basket's order again, so that a gateway is always given the order as
     * it stands now. An order that can no longer be paid is left as it was loaded: the
     * receipt still needs its number, and the payment step turns it away.
     */
    private function _refreshLocked()
    {
        if (!$this->locked()) {
            return;
        }
        $fresh = Order::basketFromOrder((string)($this->basket['cart_order_id'] ?? ''));
        if ($fresh === false || !Order::payable(array('status' => $fresh['order_status'], 'total' => $fresh['total']))) {
            return;
        }
        $before = $this->basket;
        // What the order no longer has must not linger from the copy before
        unset($this->basket['digital_only'], $this->basket['credit_used']);
        $this->basket = array_merge($this->basket, $fresh);
        // Kept in the session too when the order has changed, so that both always agree
        if ($this->basket != $before) {
            $this->save();
        }
    }

    /**
     * Load current basket
     *
     * @return bool
     */
    public function load()
    {
        // Load previously saved basket
        if (is_array($this->basket = $GLOBALS['session']->get('', 'basket'))) {
            return true;
        }

        return false;
    }

    /**
     * Load shipping modules
     *
     * @return array / false
     */
    public function loadShippingModules()
    {
        if (($shipping = $GLOBALS['db']->select('CubeCart_modules', array('folder', 'countries', 'position'), array('module' => 'shipping', 'status' => '1'), array('position' => 'asc'))) !== false) {
            $tax_on = ($GLOBALS['config']->get('config', 'basket_tax_by_delivery')) ? 'delivery_address' : 'billing_address';

            // Fetch the basket data
            $basket_data = ($this->basket) ? $this->basket : array();
            if (!isset($basket_data['delivery_address'])) {
                $basket_data['delivery_address'] = $GLOBALS['user']->formatAddress('', false);
                $this->basket['delivery_address'] = $basket_data['delivery_address'];
            }
            // Is this delivery address allowed?
            $country_status = $GLOBALS['db']->select('CubeCart_geo_country', array('status'), array('iso' => $basket_data['delivery_address']['country_iso']));
            $block = false;
            if(!$country_status || $country_status[0]['status']=='0') {
                $block = true;
            }
            if (!isset($basket_data['billing_address'])) {
                $basket_data['billing_address'] = $GLOBALS['user']->formatAddress('', false);
                $this->basket['billing_address'] = $basket_data['billing_address'];
            }
            foreach ($basket_data['contents'] as $hash => $item) {
                if ($item['digital']) {
                    unset($basket_data['contents'][$hash]);
                }
            }
            if (!empty($basket_data['contents']) && $block == false) {
                foreach ($shipping as $module) {
                    $module['countries'] = Config::getInstance()->get($module['folder'], 'countries');
                    $countries = (!empty($module['countries'])) ? unserialize($module['countries'], ['allowed_classes' => false]) : false;

                    $module['disabled_countries'] = Config::getInstance()->get($module['folder'], 'disabled_countries');
                    $disabled_countries = (!empty($module['disabled_countries'])) ? unserialize($module['disabled_countries'], ['allowed_classes' => false]) : false;

                    if ($this->checkShippingModuleCountry($countries, 'enabled') || $this->checkShippingModuleCountry($disabled_countries, 'disabled')) {
                        continue;
                    }

                    $class = CC_ROOT_DIR.'/modules/shipping/'.$module['folder'].'/shipping.class.php';
                    if (file_exists($class)) {
                        if (!class_exists($module['folder'])) {
                            include $class;
                        }

                        if (class_exists($module['folder']) && method_exists((string)$module['folder'], 'calculate')) {
                            $shippingClass[$module['folder']] = new $module['folder']($basket_data);
                            $packages = $shippingClass[$module['folder']]->calculate();
                            // $group_name will overwrite the folder name to make the shipping group on the dropdown configurable
                            $group_name = method_exists($shippingClass[$module['folder']], 'groupName') ? $shippingClass[$module['folder']]->groupName() : $module['folder'];
                            if ($packages) {
                                uasort($packages, 'price_sort');
                                // work out tax amount on shipping
                                foreach ($packages as $package) {
                                    $package['value'] = sprintf('%.2F', $package['value']);
                                    $packages_with_tax[] = array_merge(
                                        $package,
                                        array(
                                            'tax' => $GLOBALS['tax']->productTax($package['value'],
                                            $package['tax_id'], 
                                            (bool)($package['tax_inclusive']??false), 
                                            $this->basket[$tax_on]['state_id'], 
                                            'shipping', 
                                            false
                                            ),
                                            'position' => $module['position'],
                                            'module_folder' => $module['folder']
                                        )
                                    );

                                }

                                $shipArray[$group_name]	= $packages_with_tax;
                                unset($packages_with_tax);
                            }
                        }
                    } else {
                        // Version 4 Shipping Calculators
                        $calculator = CC_ROOT_DIR.'/modules/shipping/'.$module['folder'].'/calc.php';
                        if (file_exists($calculator)) {
                            include $calculator;
                        }
                    }
                }

                foreach ($GLOBALS['hooks']->load('class.cart.load_shipping') as $hook) {
                    include $hook;
                }

                if (isset($shipArray) && is_array($shipArray)) {
                    $this->save();
                    return $shipArray;
                } else {
                    // No shipping option is available due to Allowed/Disabled zones restriction
                    $this->save();
                    return false;
                }
            } else {
                // No shipping is required due to nothing tangible in cart to ship
                $this->save();
                return false;
            }
        } else {
            $this->set('shipping', array());
            $this->save();
            return false;
        }
    }

    /**
     * Remove an item from the basket
     *
     * @param int $identifier
     * @return bool
     */
    public function remove($identifier)
    {
        // Remove an item from the basket
        if (!$this->locked() && !is_null($identifier) && isset($this->basket['contents'][$identifier])) {
            unset($this->basket['contents'][$identifier]);
            $this->save();
            return $this->update();
        }
        return false;
    }

    /**
     * Save basket
     */
    public function save()
    {
        Session::getInstance()->set('', $this->basket, 'basket', true);
        //Only care about auto saving the cart if there is something in there
        //An order being paid as it stands is not the customer's own basket, so it is not kept as one (#2858)
        if (!empty($this->basket) && isset($this->basket['contents']) && !$this->locked()) {
            if (User::getInstance()->is()) {
                static $old_basket = null;
                $id = User::getInstance()->getId();
                $basket = serialize($this->basket['contents']);
                if (empty($old_basket) || $old_basket != $basket) {
                    $old_basket = $basket;
                    // The request that took payment keeps running (async mail) after the receipt clears the basket (#4291).
                    if ($this->_paid_in_request) {
                        return;
                    }
                    // `updated` is when the contents last changed; the abandonment cron
                    // compares it against orders to spot post-purchase residue.
                    $stored = Database::getInstance()->select('CubeCart_saved_cart', array('basket'), array('customer_id' => $id), false, false, false, false);
                    if ($stored !== false) {
                        if ($stored[0]['basket'] !== $basket) {
                            Database::getInstance()->update('CubeCart_saved_cart', array('basket' => $basket, 'updated' => time()), array('customer_id' => $id));
                        }
                    } else {
                        Database::getInstance()->insert('CubeCart_saved_cart', array('customer_id' => $id, 'basket' => $basket, 'updated' => time()));
                    }
                }
            }
        }
    }

    /**
     * Set basket item
     *
     * @param mixed $identifier
     * @param mixed $value
     */
    public function set($identifier, $value)
    {
        $this->basket[$identifier] = $value;
        $this->save();
    }

    /**
     * Stock already reserved by this basket's own pending order.
     *
     * With stock reduced at Pending, a customer returning to Complete Payment
     * is revalidated against the level their own order just reduced, so the
     * item drops out as unavailable (#4223). The caller credits this back
     * first, measuring the order against stock as it stood before it.
     *
     * Keyed both ways stock is checked: options_identifier for matrix stock,
     * product_id for traditional.
     *
     * @return array  ['oid' => [id => qty], 'pid' => [product_id => qty]]
     */
    private function _reservedByOwnPendingOrder()
    {
        $reserved = array('oid' => array(), 'pid' => array());
        if (empty($this->basket['cart_order_id'])) {
            return $reserved;
        }
        // Only a still-pending order holds a live reservation.
        if (!$GLOBALS['db']->select('CubeCart_order_summary', array('id'), array('cart_order_id' => $this->basket['cart_order_id'], 'status' => 1), false, 1, false, false)) {
            return $reserved;
        }
        $rows = $GLOBALS['db']->select('CubeCart_order_inventory', array('product_id', 'quantity', 'options_identifier'), array('cart_order_id' => $this->basket['cart_order_id'], 'stock_updated' => 1), false, false, false, false);
        if ($rows) {
            foreach ($rows as $row) {
                $pid = (int)$row['product_id'];
                $qty = (int)$row['quantity'];
                $reserved['pid'][$pid] = ($reserved['pid'][$pid] ?? 0) + $qty;
                if (!empty($row['options_identifier'])) {
                    $oid = $row['options_identifier'];
                    $reserved['oid'][$oid] = ($reserved['oid'][$oid] ?? 0) + $qty;
                }
            }
        }
        return $reserved;
    }

    /**
     * Update basket
     */
    public function update($verify = array())
    {
        if ($this->locked()) {
            return;
        }
        // Update basket values and such - possibly to the database too
        $quantities = isset($_POST['quan']) && is_array($_POST['quan']) ? $_POST['quan'] : $verify;
        if (count($quantities) > 0) {
            $this->_subtotal = 0;
            $reserved = $this->_reservedByOwnPendingOrder();
            foreach ($quantities as $hash => $quantity) {

                // We can't update an item that doesn't exist or set imcomplete data
                if (!isset($this->basket['contents'][$hash]['id'])) {
                    continue;
                }

                if ($quantity <= 0) {
                    unset($this->basket['contents'][$hash]);
                } elseif (($product = $GLOBALS['catalogue']->getProductData($this->basket['contents'][$hash]['id'])) !== false) {

                    $this->checkMinimumProductQuantity($product['product_id'], $quantity, false);
                    // Hold the line within the product's min/max, not just warn
                    $min_q = (int)$product['minimum_quantity'];
                    $max_q = (int)$product['maximum_quantity'];
                    if ($min_q && (int)$quantity < $min_q) {
                        $quantity = $min_q;
                    } elseif ($max_q && $max_q >= $min_q && (int)$quantity > $max_q) {
                        $quantity = $max_q;
                    }

                    $stock_level = $GLOBALS['catalogue']->getProductStock($product['product_id'], $this->basket['contents'][$hash]['options_identifier'] ?? null);
                    // Credit back what this basket's own pending order reserved, so
                    // the item is not judged against a level it reduced (#4223).
                    $item_oid = $this->basket['contents'][$hash]['options_identifier'] ?? null;
                    if (!empty($item_oid) && isset($reserved['oid'][$item_oid])) {
                        $stock_level += $reserved['oid'][$item_oid];
                    } elseif (empty($item_oid) && isset($reserved['pid'][(int)$product['product_id']])) {
                        $stock_level += $reserved['pid'][(int)$product['product_id']];
                    }
                    if ($product['use_stock_level'] && !$GLOBALS['config']->get('config', 'basket_out_of_stock_purchase')) {
                        if ($stock_level <= 0) {
                            $max_stock = 0;
                        } else {
                            $max_stock = $stock_level;
                        }
                        foreach ($GLOBALS['hooks']->load('class.cart.update.max_stock') as $hook) {
                            include $hook;
                        }
                        if ($quantity > $max_stock) {
                            if(count($verify)>0) $GLOBALS['gui']->setError($GLOBALS['language']->checkout['stock_availability_changed']);
                            if ($max_stock <=0) {
                                $GLOBALS['gui']->setError(sprintf($GLOBALS['language']->checkout['error_item_not_available'], $this->basket['contents'][$hash]['name']));
                                $this->remove($hash);
                                continue;
                            } else {
                                $GLOBALS['gui']->setError($GLOBALS['language']->checkout['error_too_many_added']);
                                $quantity = $max_stock;
                            }
                        }
                    }
                    foreach ($GLOBALS['hooks']->load('class.cart.update.post_max_stock') as $hook){
                        include $hook;
                    }
                    $this->basket['contents'][$hash]['quantity'] = (int)$quantity; // or ceil($quantity);
                    $product_data['product_id'] = (int)$this->basket['contents'][$hash]['id'];
                    
                    $pprice = $product['ctrl_sale'] ? $product['sale_price'] : $product['price'];
                    $this->basket['contents'][$hash]['total_price_each'] = ($pprice+$this->basket['contents'][$hash]['option_line_price']);
                }
                $this->_subtotal += $this->basket['contents'][$hash]['total_price_each'] * $quantity;
                $this->basket['subtotal'] = $this->_subtotal;
            }
            foreach ($GLOBALS['hooks']->load('class.cart.update') as $hook) {
                include $hook;
            }
            $this->save();

            $this->_applyDiscounts();
        }

        //We need to check the coupons to make sure they are still valid
        if (isset($this->basket['coupons']) && is_array($this->basket['coupons'])) {
            foreach ($this->basket['coupons'] as $key => $data) {
                $this->discountRemove($key);
                $this->discountAdd($key);
            }
            $this->save();
        }

        //If the cart is empty
        if (isset($this->basket['contents']) && is_array($this->basket['contents']) && count($this->basket['contents']) == 0) {
            $this->clear();
        }
    }

    /**
     * Redirect to product page
     */
    public function redirectToProductPage($productID)
    {
        if (isset($_GET['_g']) && $_GET['_g'] == 'ajaxadd') {
            $GLOBALS['debug']->supress();
            die('Redir:'.$GLOBALS['seo']->buildURL('prod', $productID));
        } else {
            httpredir("index.php?_a=product&product_id=$productID");
        }
    }

    //=====[ Private ]=======================================

    /**
     * Apply a discount to the cart
     *
     * @return bool
     */
    private function _applyDiscounts()
    {
        foreach ($GLOBALS['hooks']->load('class.cart.applydiscounts.pre') as $hook) {
            include $hook;
        }

        if (isset($this->basket['coupons']) && is_array($this->basket['coupons']) && count($this->basket['coupons'])>0) {
            $subtotal = 0;
            $coupon = false;
            // Anything the coupon does not discount. Initialised because the
            // guards below read them whether or not a coupon populated them.
            $excluded_products = array();
            $excluded_shipping = false;

            // COUPONS FIRST!!
            foreach ($this->basket['coupons'] as $key => $data) {
                if (!$data['gc']) {
                    $coupon = true;

                    // A hook can replace this record and omit 'include'; count(null) is fatal on PHP 8.
                    $all = (count($data['include'] ?? array()) == 0) ? true : false;

                    // A shipping_only coupon discounts no products, so every line is
                    // excluded. The walk still has to happen: the tax adjustment below
                    // works out the discounted share from $subtotal and $excluded_*, and
                    // goods left out of both buckets had the shipping discount ratio
                    // applied to their tax as well (#4244). $all cannot carry the test,
                    // as a shipping_only coupon has no assigned products and so is $all.
                    foreach ($this->basket['contents'] as $hash => $item) {
                        if (!$data['shipping_only'] && ($all || isset($data['include'][$item['id']]))) {
                            if ($item['total_price_each']>0) {
                                $subtotal += ($item['total_price_each'] * $item['quantity']);
                            }
                        } elseif ($item['total_price_each']>0) { // excluded items CAN be used against gift certificates!!
                            $excluded_products[$hash] = $item;
                        }
                    }

                    if (isset($this->basket['shipping']) && $data['shipping'] && $this->basket['shipping']['value']>0) {
                        $subtotal += $this->basket['shipping']['value'];
                    } elseif (isset($this->basket['shipping']) && $this->basket['shipping']['value']>0) {
                        $excluded_shipping = $this->basket['shipping'];
                    }

                    $discount = ($data['type']=='percent') ? $subtotal*($data['value']/100) : $data['value'];

                    if ($discount<$subtotal) {
                        $subtotal -= $discount;
                        $this->_discount = $discount;
                        $this->basket['coupons'][$key]['value_display'] = sprintf('%.2F', $discount);
                    } elseif ($discount>=$subtotal) {
                        $this->_discount = $subtotal;
                        $this->basket['coupons'][$key]['value_display'] = sprintf('%.2F', $subtotal);
                        $subtotal = 0;
                        if (empty($excluded_products) && empty($excluded_shipping)) {
                            $GLOBALS['tax']->adjustTax(0);
                            foreach ($this->basket['coupons'] as $key => $data) {
                                if ($data['gc']) {
                                    unset($this->basket['coupons'][$key]);
                                }
                            }
                            $this->save();
                            return true; // nothing else to check.. return
                        }
                    }
                }
            }

            $excluded_subtotal = 0;
            $excluded_tax = 0;

            if (!$coupon) {
                foreach ($this->basket['contents'] as $hash => $item) {
                    if ($item['total_price_each']>0) {
                        $subtotal += ($item['total_price_each'] * $item['quantity']);
                    }
                }

                if (isset($this->basket['shipping']) && $this->basket['shipping']['value']>0) {
                    $subtotal += $this->basket['shipping']['value'];
                }
            } else {
                if (!empty($excluded_products) || !empty($excluded_shipping)) {
                    if (!empty($excluded_products)) {
                        foreach ($excluded_products as $hash => $item) {
                            if ($item['total_price_each']>0) {
                                $excluded_subtotal += ($item['total_price_each'] * $item['quantity']);
                            }
                            if ($item['tax_each']['amount']>0) {
                                $excluded_tax += $item['tax_each']['amount_raw'] ?? $item['tax_each']['amount'];
                            }
                        }
                    }
                    if (!empty($excluded_shipping) && $excluded_shipping['value']>0) {
                        $excluded_subtotal += $excluded_shipping['value'];
                        if ($excluded_shipping['tax']['amount']>0) {
                            $excluded_tax += $excluded_shipping['tax']['amount_raw'] ?? $excluded_shipping['tax']['amount'];
                        }
                    }
                    $subtotal += $excluded_subtotal;
                }
            }

            // Full subtotal = remaining + discount (i.e. original before coupon)
            $full_subtotal = $subtotal + $this->_discount;

            // Weighted blended tax rate from totalTax (only needed for GC face-value conversion)
            $ave_tax_rate = ($full_subtotal > 0) ? $GLOBALS['tax']->totalTax() / $full_subtotal : 0;

            // GIFT CERTS SECOND!!
            foreach ($this->basket['coupons'] as $key => $data) {
                if ($data['gc'] && $subtotal==0) {
                    // Gift cert not needed so remove
                    unset($this->basket['coupons'][$key]);
                } elseif ($data['gc'] && $subtotal>0) {
                    // GC face value is tax-inclusive; convert to ex-tax equivalent for internal calculation
                    $inclusive_subtotal = $subtotal * (1 + $ave_tax_rate);
                    $discount = ($inclusive_subtotal > 0) ? ($data['value'] * $subtotal / $inclusive_subtotal) : $data['value'];

                    if ($discount<$subtotal) {
                        $subtotal -= $discount;
                        $this->_discount += $discount;
                        $this->basket['coupons'][$key]['value_display'] = sprintf('%.2F', $data['value']); // face value
                        $remainder = 0;
                    } elseif ($discount>=$subtotal) {
                        $remainder = max(0, $data['value'] - $inclusive_subtotal); // remaining balance in face-value terms
                        $this->basket['coupons'][$key]['value_display'] = sprintf('%.2F', $inclusive_subtotal);
                        $this->_discount += $subtotal;
                        $subtotal = 0;
                    }
                    $this->basket['coupons'][$key]['remainder'] = $remainder;
                }
            }
            // Adjust tax: reduce discounted items' tax proportionally, keep excluded items' tax at 100%
            $full_subtotal = $subtotal + $this->_discount;
            if ($subtotal > 0 && $full_subtotal > 0) {
                $discounted_remaining = $subtotal - $excluded_subtotal;
                $discounted_original = $discounted_remaining + $this->_discount;
                $discounted_ratio = ($discounted_original > 0) ? $discounted_remaining / $discounted_original : 0;
                $adjusted_tax = ($GLOBALS['tax']->totalTax() - $excluded_tax) * $discounted_ratio + $excluded_tax;
                $GLOBALS['tax']->adjustTax($adjusted_tax);
            } else {
                $GLOBALS['tax']->adjustTax(0);
            }

            foreach ($GLOBALS['hooks']->load('class.cart.apply_discounts') as $hook) {
                include $hook;
            }

            $this->save();
            return true;
        }

        return false;
    }

    /**
     * Check option choice
     *
     * @param mixed $value
     * @param bool $require
     * return bool
     */
    private function _checkOption($value, $require)
    {
        if (empty($value)) {
            if ($require) {
                return false;
            }
        }
        return true;
    }

    /**
     * Applies option modifiers (e.g. to price, weight, etc) to the product's data array.
     *
     * @param array $product product to modify, as retreived from Catalogue->getProductData
     *        Elements modified:
     *        'price' => option price modifiers are applied, with absolute pricing taking precedence over any previous modifiers
     *        'option_line_price' => calculated the same as 'price'
     *        'option_price_ignoring_tax' => calculated the same as 'price' but does not remove any included tax
     *        'absolute_price' => added and set to true if any option uses absolute pricing
     *        'product_weight' => option modifier (may be negative), if any, is added to product weight
     *
     * @param array $option option to apply, as retrieved from Catalogue->getOptionData; $option['option_price'] should not be negative
     *        Elements modified:
     *        'price_display' => formatted string containing the price of this option, e.g. '-$1.00' or '$5.00'
     */
    public static function updateProductDataWithOption(array &$product, array &$option)
    {
        if (($option['option_price'] ?? 0) > 0) {
            $option['price_display'] = '';
            $display_option_tax = $option['option_price'];
            if (!empty($product['remove_options_tax'])) {
                $exTax = $GLOBALS['tax']->inclusiveTaxRemove($option['option_price'], $product['tax_type']);
            }
            $price_value = $option['option_price'] * (isset($option['option_negative']) && $option['option_negative'] ? -1 : 1);
            $display_option_tax *= (isset($option['option_negative']) && $option['option_negative'] ? -1 : 1);
            $product['price'] += $price_value;
            $product['option_line_price'] += $price_value;
            $product['option_price_ignoring_tax'] += $display_option_tax;
            if($option['absolute_price'] && !empty($product['remove_options_tax'])) {
                $product['price'] = $exTax;
                $product['option_line_price'] = $exTax;
                $product['absolute_price'] = true;
            } elseif ($option['absolute_price']) {
                $product['price'] -= $product['price_to_pay'];
                $product['option_line_price'] -= $product['price_to_pay'];
                $product['absolute_price'] = true;
            } else {
                $option['price_display'] = ($price_value < 0 ? '-' : '+');
            }
            $option['price_display'] .= $GLOBALS['tax']->priceFormat(abs($display_option_tax), true);
        }
        $product['product_weight'] += (isset($option['option_weight'])) ? $option['option_weight'] : 0;
        if (($option['option_weight'] ?? 0)>0) {
            $product['digital'] = false;
        }
    }

    public function verifyBasket() {
        if(isset($_POST['quan'])) return false;
        if(isset($this->basket['contents'])) {
            $verify = array();
            foreach($this->basket['contents'] as $hash => $item_data) {
                $verify[$hash] = $item_data['quantity'];
            }
            $this->update($verify);
        }
        return;
    }
}
