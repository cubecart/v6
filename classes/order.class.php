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
 * Order controller
 */
class Order
{
    private $_order_id;
    private $_basket;

    ## Compatibility mode
    private $_order_inventory;
    private $_order_summary;

    private $_email_enabled   = true;
    private $_email_admin_enabled = true;
    private $_email_details = array();

    private $_skip_order_complete_email = false;

    /**
     * Line items the last _manageStock() call could not take stock for
     *
     * @var array
     */
    private $_stock_shortfall = array();
    /**
     * Line items the last _manageStock() call did take stock for
     *
     * @var array
     */
    private $_stock_taken = array();

    private static $_instance;

    ## Order status constants
    const ORDER_PENDING  = 1;
    const ORDER_PROCESS  = 2;
    const ORDER_COMPLETE = 3;
    const ORDER_DECLINED = 4;
    const ORDER_FAILED  = 5; # Fraudulent
    const ORDER_CANCELLED = 6;

    ## Payment Constants
    const PAYMENT_PENDING = 1;
    const PAYMENT_PROCESS = 2;
    const PAYMENT_SUCCESS = 3;
    const PAYMENT_DECLINE = 4;
    const PAYMENT_FAILED = 5;
    const PAYMENT_CANCEL = 6;

    const TRADITIONAL_ORDER_FORMAT = '/^[0-9]{6}-[0-9]{6}-[0-9]{4}$/i';

    ##############################################

    public function __construct()
    {
        // Define some order-status constants
        // These are deprecated, in favour of the static constants, and can probably be removed
        if (!defined('ORDER_PENDING')) {
            define('ORDER_PENDING', self::ORDER_PENDING);
        }
        if (!defined('ORDER_PROCESS')) {
            define('ORDER_PROCESS', self::ORDER_PROCESS);
        }
        if (!defined('ORDER_COMPLETE')) {
            define('ORDER_COMPLETE', self::ORDER_COMPLETE);
        }
        if (!defined('ORDER_DECLINED')) {
            define('ORDER_DECLINED', self::ORDER_DECLINED);
        }
        if (!defined('ORDER_FAILED')) {
            define('ORDER_FAILED', self::ORDER_FAILED);
        }
        if (!defined('ORDER_CANCELLED')) {
            define('ORDER_CANCELLED', self::ORDER_CANCELLED);
        }

        // Load the cart class
        if(isset($GLOBALS['cart'])) {
            $this->_basket = &$GLOBALS['cart']->basket;
            if (isset($this->_basket['cart_order_id'])) {
                $this->_order_id = $this->_basket['cart_order_id'];
            }
        }
        // Expire old orders
        $this->_tidyOrders();
    }

    /**
     * Setup the instance (singleton)
     *
     * @return Order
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
     * Add order note
     *
     * @param string $order_id
     * @param string $note
     * @return bool
     */
    public function addNote($order_id = null, $note = null, $print = true)
    {
        if (!empty($order_id) && !empty($note)) {
            $record = array(
                'cart_order_id' => $order_id,
                'time'   => time(),
                'content'  => $note,
                'print' => $print ? '1' : '0'  
            );
            // Check for duplicates...
            if ($GLOBALS['db']->select('CubeCart_order_notes', 'note_id', array('cart_order_id' => $order_id, 'content' => $note))) {
                return false;
            }

            return (bool)$GLOBALS['db']->insert('CubeCart_order_notes', $record);
        }
        return false;
    }

    /**
     * Assign order details to smarty template
     *
     * @param array $values
     * @param any $admin
     */
    public function assignOrderDetails($values = null, $admin = null)
    {
        $this->_email_details = (is_null($values)) ? $this->_email_details : $values;
        $field = $GLOBALS['config']->get('config', 'oid_mode') == 'i' ? $GLOBALS['config']->get('config', 'oid_col') : 'cart_order_id';
        $order_id = $this->_email_details['order_summary'][$field];
        $this->_email_details['order_summary']['link'] = (is_null($admin)) ? $GLOBALS['storeURL'].'/index.php?_a=vieworder&cart_order_id='.$order_id : $GLOBALS['storeURL'].'/'.$GLOBALS['config']->get('config', 'adminFile').'?_g=orders&action=edit&order_id='.$order_id;
        if(!empty($this->_email_details['order_summary']['ship_tracking'])) {
            $this->_email_details['order_summary']['ship_tracking'] = nl2br(parseUrlToLink($this->_email_details['order_summary']['ship_tracking']));
        }

        foreach ($GLOBALS['hooks']->load('class.order.assign_order_details') as $hook) {
            include $hook;
        } // custom made details

        $GLOBALS['smarty']->assign('DATA', $this->_email_details['order_summary']);
        $GLOBALS['smarty']->assign('BILLING', $this->_email_details['billing']);
        $GLOBALS['smarty']->assign('SHIPPING', $this->_email_details['shipping']);
        $GLOBALS['smarty']->assign('TAXES', $this->_email_details['taxes']);
        $GLOBALS['smarty']->assign('PRODUCTS', $this->_email_details['products']);
    }

    /**
     * Create digital download for order ready to be sent later (Public)
     *
     * @param int $product_id
     * @param int $order_inv_id
     * @param int $customer_id
     * @return bool
     */
    public function createDownload($product_id, $order_inv_id, $customer_id = '', $order_id = '')
    {
        if (!empty($order_id)) {
            $this->_order_id = 	$order_id;
        }
        if (empty($product_id) || empty($order_inv_id)) {
            return false;
        }
        $this->_order_summary['customer_id'] = $customer_id;
        return $this->_createDownload($product_id, $order_inv_id);
    }

    /**
     * Create the order number
     *
     * @param bool $return
     * @param bool $set_basket
     * @return string/true
     */
    public function createOrderId($return = false, $set_basket = true)
    {
        // Self explanatory really...
        $this->_order_id = date('ymd-His-').rand(1000, 9999);

        if ($set_basket) {
            $this->_basket['cart_order_id'] = $this->_order_id;
            /* fix for admin generated orders */
            if (method_exists(Cart::getInstance(), 'save')) {
                Cart::getInstance()->save();
            }
        }
        return ($return) ? $this->_order_id : true;
    }

    /**
     * Delete encrypted credit card
     *
     * @param string $cart_order_id
     * @return bool
     */
    public function deleteCard($cart_order_id)
    {
        return (bool)$GLOBALS['db']->update('CubeCart_order_summary', array('offline_capture' => null), array('cart_order_id' => $cart_order_id));
    }

    /**
     * Delete order
     *
     * @param string $order_id
     * @return bool
     */
    public function deleteOrder($order_id)
    {
        if((int)$GLOBALS['config']->get('config', 'stock_change_time') == 2) {
            $this->_manageStock(self::ORDER_CANCELLED, $order_id);
        }
        // Delete the order from the system
        $deleted = false;
        if (!empty($order_id)) {
            $where = array('cart_order_id' => $order_id);
            if ($GLOBALS['db']->delete('CubeCart_order_summary', $where)) {
                $deleted = true;

                // No checking required, because they would be useless without order summary anyway
                $GLOBALS['db']->delete('CubeCart_order_inventory', $where);
                $GLOBALS['db']->delete('CubeCart_downloads', $where);
                $GLOBALS['db']->delete('CubeCart_order_tax', $where);
                $GLOBALS['db']->delete('CubeCart_order_notes', $where);
                $GLOBALS['db']->delete('CubeCart_order_history', $where);
                foreach ($GLOBALS['hooks']->load('class.order.delete') as $hook) {
                    include $hook;
                }
            }
        }

        return $deleted;
    }

    /**
     * Pin order to unsettled orders
     *
     * @param string $order_id
     * @param int $pin
     * @return bool
     */
    public function pinOrder($order_id, $pin = 1) {
        return $GLOBALS['db']->update('CubeCart_order_summary', array('dashboard' => (int)$pin), array('cart_order_id' => $order_id));
    }

    /**
     * Disable admin email notification
     */
    public function disableAdminEmail()
    {
        $this->_email_admin_enabled = false;
    }

    /**
     * Get order details (summary & line items)
     *
     * @param string $order_id
     * @return array
     */
    public function getOrderDetails($order_id)
    {
        $order_summary = $this->getSummary($order_id);
        $this->_getInventory($order_id);

        $hide_prices = $GLOBALS['session']->has('hide_prices') ? $GLOBALS['session']->get('hide_prices') : false;
        $GLOBALS['session']->set('hide_prices', false);

        // Preserve raw numeric values for JSON-LD schema
        $order_summary['raw_subtotal'] = $order_summary['subtotal'];
        $order_summary['raw_total'] = $order_summary['total'];
        $order_summary['raw_discount'] = $order_summary['discount'];
        $order_summary['raw_shipping'] = $order_summary['shipping'];
        $order_summary['raw_order_date'] = $order_summary['order_date'];

        // Emails have to agree with the basket and the receipt: on an inclusive
        // store the stored figures are ex tax, so gross them the same way (#4197).
        $email_presentation = self::storedPresentation($order_summary);
        $email_inclusive    = $email_presentation['inclusive'];
        $email_lines        = $email_presentation['lines'];

        // Format prices etc for order emails...
        $order_summary['subtotal']  = Tax::getInstance()->priceFormat(self::displaySubtotal($order_summary, $email_inclusive), true);
        $order_summary['show_credit']  = $order_summary['credit_used'] > 0 ? true : false;
        $order_summary['credit_used']  = Tax::getInstance()->priceFormat($order_summary['credit_used'], true);
        $order_summary['total']  = Tax::getInstance()->priceFormat($order_summary['total'], true);
        $order_summary['discount']  = Tax::getInstance()->priceFormat($order_summary['discount'], true);
        $order_summary['shipping'] = Tax::getInstance()->priceFormat(self::displayShipping($order_summary, $email_inclusive), true);
        // Get taxes
        $order_taxes = $GLOBALS['db']->select('CubeCart_order_tax', array('tax_id', 'amount'), array('cart_order_id' => $order_id));

        // Put in items
        $vars = $image_types = [];
        $skins = $GLOBALS['gui']->getSkinData();
        if (isset($skins['images'])) {
            $image_types[] = 'source';
            foreach ($skins['images'] as $name => $values) {
                $image_types[] = $name;
            }
        } else {
            $image_types[] = 'source';
        }
        foreach ($this->_order_inventory as $item) {
            if ($item['product_id']>0) {
                $existing_data = $GLOBALS['catalogue']->getProductData($item['product_id']);
                $product    = is_array($existing_data) ? array_merge($existing_data, $item) : $item;
                $product['price'] = self::displayLinePrice($product, $email_inclusive, $email_lines);
                $product['raw_price'] = $product['price'];
                $product['raw_line_total'] = $product['price'] * $product['quantity'];
                $product['item_price'] = Tax::getInstance()->priceFormat($product['price']);
                $product['price']   = Tax::getInstance()->priceFormat($product['price']*$product['quantity']);
                
                $images = array();
                if (($gallery = $GLOBALS['db']->select('`'.$GLOBALS['config']->get('config', 'dbprefix').'CubeCart_image_index` AS `i` INNER JOIN `'.$GLOBALS['config']->get('config', 'dbprefix').'CubeCart_filemanager` AS `f` ON i.file_id = f.file_id', false, 'i.product_id = '.$item['product_id'], 'ORDER BY i.main_img DESC, IF(i.position = 0, 999999, i.position) ASC, i.id ASC'))) {
                    $duplicates = array();
                    foreach ($gallery as $key => $image) {
                        if (is_array($image_types) && !in_array($image['file_id'], $duplicates)) {
                            $duplicates[] = $image['file_id'];
                            foreach ($image_types as $type) {
                                $image[$type] = $GLOBALS['catalogue']->imagePath($image['file_id'], $type, 'url');
                            }
                            $images[] = $image;
                        }
                    }
                    if (isset($images) && is_array($images) && !empty($images)) {
                        $product['images'] = $images;
                    }
                }
                $options = $this->unSerializeOptions($item['product_options']);
                $product['product_options'] = implode(' ', $options);
                $vars['products'][] = $product;
            } else {
                $item['price'] = Tax::getInstance()->priceFormat(self::displayLinePrice($item, $email_inclusive, $email_lines));
                $vars['products'][] = $item;
            }
        }

        // Put tax in
        if ($order_taxes) {
            foreach ($order_taxes as $order_tax) {
                $tax_data = Tax::getInstance()->fetchTaxDetails($order_tax['tax_id']);
                // Prefix rather than alter the layout: email templates live in the
                // database once a store has saved one, so a template change would
                // never reach them.
                $tax['tax_name']  = (self::taxRowIncluded($order_tax['tax_id'], $email_inclusive) ? $GLOBALS['language']->common['includes'].' ' : '').$tax_data['name'];
                //$tax['tax_percent'] = sprintf('%.3F',$tax_data['tax_percent']);
                $tax['tax_percent'] = floatval($tax_data['tax_percent']); // get rid of zeroes
                $tax['tax_amount']  = Tax::getInstance()->priceFormat($order_tax['amount']);
                $vars['taxes'][] = $tax;
            }
        }

        $billing = array(
            'first_name'  => $order_summary['first_name'],
            'last_name'  => $order_summary['last_name'],
            'company_name'  => $order_summary['company_name'],
            'line1'   => $order_summary['line1'],
            'line2'   => $order_summary['line2'],
            'town'    => $order_summary['town'],
            'state'   => getStateFormat($order_summary['state']),
            'postcode'   => $order_summary['postcode'],
            'country'   => getCountryFormat($order_summary['country']),
            'phone'   => $order_summary['phone'],
            'email'   => $order_summary['email'],
            'w3w'   => $order_summary['w3w']
        );
        $shipping = array(
            'first_name'  => $order_summary['first_name_d'],
            'last_name'  => $order_summary['last_name_d'],
            'company_name'  => $order_summary['company_name_d'],
            'line1'   => $order_summary['line1_d'],
            'line2'   => $order_summary['line2_d'],
            'town'    => $order_summary['town_d'],
            'state'   => getStateFormat($order_summary['state_d']),
            'postcode'   => $order_summary['postcode_d'],
            'country'   => getCountryFormat($order_summary['country_d']),
            'w3w'   => $order_summary['w3w_d']
        );

        // Format data
        $order_summary['order_date'] = formatTime($order_summary['order_date'], false, true);
        $order_summary['ship_date']  = ((int)(str_replace('-', '', (string)$order_summary['ship_date'])) > 0) ? formatDispatchDate($order_summary['ship_date']) : "";
        $order_summary['gateway']    = str_replace('_', ' ', $order_summary['gateway']);


        $values['order_summary'] = $order_summary;
        $values['billing']       = $billing;
        $values['shipping']      = $shipping;
        $values['taxes']         = isset($vars['taxes']) ? $vars['taxes'] : array();
        $values['products']      = $vars['products'];

        foreach ($GLOBALS['hooks']->load('class.order.get_order_details') as $hook) {
            include $hook;
        }
        $GLOBALS['session']->set('hide_prices', $hide_prices);
        $this->_email_details    = $values;
        return $this->_email_details;
    }

    /**
     * Get the order summary
     *
     * @param string $cart_order_id
     * @return array/false
     */
    public function getSummary($order_id = null)
    {
        // Returns the order summary data
        $this->_order_id = (is_null($order_id)) ? $this->_order_id : $order_id;
        $order = $GLOBALS['db']->select('CubeCart_order_summary', false, array('cart_order_id' => $order_id), false, false, false, false);

        if ($order) {
            $this->_order_summary = $order[0];
            return $this->_order_summary;
        }

        return false;
    }

    /**
     * Read the stored basket for an order
     *
     * Order rows are kept ex tax, so on an inclusive store the stored figures do not
     * match the checkout they came from (#4198). The basket saved with the order
     * records what the customer was actually shown, including whether tax was
     * inclusive and the gross price of each line, so presentation is read from there
     * rather than recalculated against today's tax configuration.
     *
     * @param array $order order summary row
     * @return array basket, inclusive flag, and lines keyed by hash
     */
    public static function storedPresentation($order)
    {
        $basket = self::basketRead($order['basket'] ?? '');
        return array(
            'basket'    => $basket,
            'inclusive' => !empty($basket['has_inclusive_tax']),
            'lines'     => (isset($basket['contents']) && is_array($basket['contents'])) ? $basket['contents'] : array(),
        );
    }

    /**
     * Price for one order line as the basket displayed it
     *
     * Prefers the stored basket line, which shares the order line's hash and stays
     * correct even where the normalised price column has gone stale.
     *
     * @param array $item order inventory row
     * @param bool $inclusive
     * @param array $lines stored basket lines keyed by hash
     * @return float
     */
    public static function displayLinePrice($item, $inclusive, $lines)
    {
        $each = (float)$item['price'];
        if (!$inclusive) {
            return $each;
        }
        $quantity = max(1, (int)$item['quantity']);
        // `tax` is the whole line, so divide before adding it to a per-unit price.
        $row = $each + ((float)$item['tax'] / $quantity);

        $line = (!empty($item['hash']) && isset($lines[$item['hash']])) ? $lines[$item['hash']] : null;
        if ($line === null || !isset($line['total_price_each'])) {
            return $row;
        }
        // A changed quantity means the line was edited after checkout, so the basket is stale.
        if (isset($line['quantity']) && (int)$line['quantity'] !== $quantity) {
            return $row;
        }
        // The basket keeps the unrounded net. Gross it at the rate this line was charged.
        $rate = isset($line['tax_each']['tax_percent'])
            ? (float)$line['tax_each']['tax_percent']
            : (float)($item['tax_percent'] ?? 0);

        return (float)$line['total_price_each'] * (1 + $rate / 100);
    }

    /**
     * Subtotal as the basket showed it
     *
     * Goods tax sits inside the prices when inclusive, so the subtotal has to carry
     * it. Shipping tax and import tariffs are charged on top and stay at the foot,
     * as the basket does (#4300).
     *
     * @param array $order
     * @param bool $inclusive
     * @return float
     */
    public static function displaySubtotal($order, $inclusive)
    {
        if (!$inclusive) {
            return (float)$order['subtotal'];
        }
        return (float)$order['subtotal'] + ((float)$order['total_tax'] - (float)$order['shipping_tax'] - self::_tariffTotal($order['cart_order_id'] ?? ''));
    }

    /**
     * Shipping as the basket showed it
     *
     * Shipping is stored ex tax. On an inclusive store the tax line reads "Includes" and
     * counts the shipping tax, so a net shipping figure leaves Subtotal + Shipping short
     * of the Total by the shipping tax. Gross it, as the basket does for inclusive shipping.
     *
     * @param array $order
     * @param bool $inclusive
     * @return float
     */
    public static function displayShipping($order, $inclusive)
    {
        if (!$inclusive) {
            return (float)$order['shipping'];
        }
        return (float)$order['shipping'] + (float)($order['shipping_tax'] ?? 0);
    }

    /**
     * Import tariffs charged on an order
     *
     * Tariff rows are stored with an 'i'-prefixed tax_id. They only ever apply to
     * goods, never to shipping, so they never overlap shipping_tax.
     *
     * @param string $order_id
     * @return float
     */
    private static function _tariffTotal($order_id)
    {
        if (empty($order_id)) {
            return 0.0;
        }
        $tariffs = 0.0;
        $rows = $GLOBALS['db']->select('CubeCart_order_tax', array('tax_id', 'amount'), array('cart_order_id' => $order_id));
        if (is_array($rows)) {
            foreach ($rows as $row) {
                if (is_string($row['tax_id']) && isset($row['tax_id'][0]) && $row['tax_id'][0] === 'i') {
                    $tariffs += (float)$row['amount'];
                }
            }
        }
        return $tariffs;
    }

    /**
     * Whether a stored tax row was inside the price
     *
     * Import tariffs ('i'-prefixed tax_id) are always charged on top.
     *
     * @param string $tax_id
     * @param bool $inclusive
     * @return bool
     */
    public static function taxRowIncluded($tax_id, $inclusive)
    {
        return $inclusive && strpos((string)$tax_id, 'i') !== 0;
    }

    /**
     * Tax label worded as the basket words it
     *
     * Tax::fetchTaxDetails() returns the bare name, so "VAT" where the basket reads
     * "VAT (Standard Rate 20%)". Compose the same label, in the same order of parts
     * as Tax::loadTaxes(), so the two cannot drift apart.
     *
     * @param array $detail as returned by Tax::fetchTaxDetails()
     * @return string
     */
    public static function displayTaxName($detail)
    {
        if (empty($detail) || !is_array($detail)) {
            return '';
        }
        $name = !empty($detail['display']) ? $detail['display'] : ($detail['name'] ?? '');
        if (isset($detail['tax_percent']) && $detail['tax_percent'] !== null) {
            $qualifier = trim(($detail['type_name'] ?? '').' '.(float)$detail['tax_percent'].'%');
            if ($qualifier !== '') {
                $name .= ' ('.$qualifier.')';
            }
        }
        return $name;
    }

    /**
     * Log payment transaction
     *
     * @param array $log
     * @param bool $force_log
     * @return bool
     */
    public function logTransaction($log, $force_log = false)
    {
        // Log the transaction data returned from the payment gateways
        if (is_array($log) && !empty($log)) {
            $log['notes'] = (isset($log['notes'])) ? $log['notes'] : '';
            $record = array(
                'time'   => time(),
                'order_id'  => isset($log['order_id']) ? $log['order_id'] : $this->_order_id,
                'gateway'  => isset($log['gateway']) ? $log['gateway'] : '',

                'trans_id'  => isset($log['trans_id']) ? $log['trans_id'] : '',
                'amount'  => isset($log['amount']) ? $log['amount'] : $this->_basket['total'],
                'status'  => isset($log['status']) ? $log['status'] : '',
                'customer_id' => isset($log['customer_id']) ? $log['customer_id'] : '',
                'extra'   => isset($log['extra']) ? $log['extra'] : '',
                'notes'   => is_array($log['notes']) ? implode('<br>', $log['notes']) : $log['notes']
            );
            $record['amount'] = preg_replace('/[^0-9.]*/', '', $record['amount']);
            if ($force_log || !empty($record['order_id']) && !empty($record['gateway'])) {
                $GLOBALS['db']->insert('CubeCart_transactions', $record);
                return true;
            }
        }
        return false;
    }

    /**
     * Change the order status
     *
     * @param int $status_id
     * @param string $order_id
     * @param bool $force
     * @return bool
     */
    public function orderStatus($status_id, $order_id, $force = false, $send_email = true)
    {
        foreach ($GLOBALS['hooks']->load('class.order.order_status_start') as $hook) {
            include $hook;
        }

        // Update order status, manage stock, and email if required
        if (!empty($status_id) && !empty($order_id)) {
            $currentStatus = $GLOBALS['db']->select('CubeCart_order_summary', array('status'), array('cart_order_id' => $order_id), false, false, false, false);

            if (!$currentStatus || (int)$currentStatus[0]['status'] == 0) {
                return false;
            } // no order record

            // A paid order takes its gift certificates and limited coupons first. If one no longer covers it, the order is held.
            $paid_statuses = array(self::ORDER_PROCESS, self::ORDER_COMPLETE);
            if (in_array((int)$status_id, $paid_statuses, true) && !in_array((int)$currentStatus[0]['status'], $paid_statuses, true) && !$this->_takeCoupons($order_id)) {
                return false;
            }

            // Insert order status if it's changed
            if ((int)$status_id !== (int)$currentStatus[0]['status'] || $force) {
                $this->_addHistory($order_id, $status_id);
                $this->_email_enabled = true;
            } else { // Don't send out emails already sent!
                $this->_email_enabled = false;
                return false;
            }

            if(!$send_email) {
                $this->_email_enabled = false;
            }

            // Retrieve order details
            $this->getOrderDetails($order_id);

            // Mark cart abandonment as recovered if applicable. Limit to rows whose
            // recovery window is still open so an unrelated order placed months
            // later doesn't over-stamp a stale abandonment.
            if ((int)$status_id !== self::ORDER_CANCELLED && !empty($this->_order_summary['customer_id'])) {
                $GLOBALS['db']->misc("UPDATE `".$GLOBALS['config']->get('config', 'dbprefix')."CubeCart_cart_abandonment` SET `recovered_at` = '".date('Y-m-d H:i:s')."' WHERE `customer_id` = ".(int)$this->_order_summary['customer_id']." AND `recovered_at` IS NULL AND `expires_at` >= NOW()");
            }

            // Paid: drop the saved basket server side, so it goes even if the buyer never reaches the receipt (#4291).
            if ((int)$currentStatus[0]['status'] === self::ORDER_PENDING && in_array((int)$status_id, array(self::ORDER_PROCESS, self::ORDER_COMPLETE), true) && !empty($this->_order_summary['customer_id'])) {
                $GLOBALS['db']->delete('CubeCart_saved_cart', array('customer_id' => (int)$this->_order_summary['customer_id']));
                if (isset($GLOBALS['cart']) && $GLOBALS['cart'] instanceof Cart) {
                    $GLOBALS['cart']->orderPaid($order_id);
                }
            }

            foreach ($GLOBALS['hooks']->load('class.order.order_status') as $hook) {
                include $hook;
            }
            $mailer = new Mailer();
            $order_summary = $this->_order_summary;

            switch ($status_id) {

                case self::ORDER_PENDING:
                    // Send email to store admins if set for pending status
                    if ($GLOBALS['config']->get('config', 'admin_notify_status')=="1" && $this->_email_admin_enabled && $admin_notify = $this->_notifyAdmins()) {
                        $admin_mailer = new Mailer();

                        $message_id = md5('admin.order_received'.$status_id.$order_id);

                        if (!$GLOBALS['session']->has($message_id, 'email') && ($content = $admin_mailer->loadContent('admin.order_received')) !== false) {
                            $this->assignOrderDetails(null, true);
                            foreach ($GLOBALS['hooks']->load('class.order.order_status.admin_notify') as $hook) {
                                include $hook;
                            }
                            $admin_mailer->sendEmailAsync($admin_notify, $content);
                            $GLOBALS['session']->set($message_id, true, 'email');
                        }
                        unset($content);
                    }

                break;

                case self::ORDER_PROCESS:
                    $complete = true;

                    // Look for digital items
                    foreach ($this->_order_inventory as $item) {
                        if ($item['digital']) {
                            continue;
                        }
                        $complete = false;
                        break;
                    }
                    $already_sent = false;
                    $cart_is_phantom = false;
                    if(!empty($order_summary['gateway']) && ($gateway = $this->_processingEmailGateway($order_summary['gateway'])) !== false) {
                        if(method_exists($gateway, 'processingEmail')) {
                            if (!isset($GLOBALS['cart'])) {
                                $GLOBALS['cart'] = (object) array('basket' => array()); // phantom object to prevent PHP 8 getting upset about calls in the gateway construct to $GLOBALS['cart']
                                $cart_is_phantom = true;
                              }
                            $already_sent = $gateway->processingEmail($order_summary['cart_order_id']);
                        }
                    }
                    if ($cart_is_phantom) unset($GLOBALS['cart']);
                    // Compose the Order Confirmation email to the customer
                    if (!$already_sent && $this->_email_enabled && ($content = $mailer->loadContent('cart.order_confirmation', $order_summary['lang'])) !== false) {
                        $this->assignOrderDetails();
                        $mailer->sendEmailAsync($this->_order_summary['email'], $content);
                    }
                    unset($content);

                    // Send email to store admins if set for processing status
                    if ($GLOBALS['config']->get('config', 'admin_notify_status')=="2" && $this->_email_enabled && $this->_email_admin_enabled && $admin_notify = $this->_notifyAdmins()) {
                        $admin_mailer = new Mailer();

                        $message_id = md5('admin.order_received'.$status_id.$order_id);

                        if (!$GLOBALS['session']->has($message_id, 'email') && ($content = $admin_mailer->loadContent('admin.order_received')) !== false) {
                            $this->assignOrderDetails(null, true);
                            foreach ($GLOBALS['hooks']->load('class.order.order_status.admin_notify') as $hook) {
                                include $hook;
                            }
                            $admin_mailer->sendEmailAsync($admin_notify, $content);
                            $GLOBALS['session']->set($message_id, true, 'email');
                        }
                        unset($content);
                    }

                    if ($this->_email_enabled) {
                        foreach ($this->_order_inventory as $item) {
                            // Send Gift Certificate
                            if (!empty($item['custom']) && !empty($item['coupon_id']) && $item['digital']) {
                                $this->_sendCoupon($item['coupon_id'], unserialize($item['custom'], ['allowed_classes' => false]));
                            }
                        }
                    }

                    // Send digital files
                    $this->_digitalDelivery($order_id, $this->_order_summary['email']);

                    // Adjust credit balance
                    if($order_summary['credit_used'] > 0 && $order_summary['credit_shift'] == 0) {
                        $GLOBALS['db']->misc('UPDATE `'.$GLOBALS['config']->get('config', 'dbprefix').'CubeCart_customer` SET `credit` = `credit` - '.(string)$order_summary['credit_used'].' WHERE `customer_id` = '.$order_summary['customer_id']);
                        $GLOBALS['db']->update('CubeCart_order_summary', array('credit_shift' => 1), array('cart_order_id' => $order_summary['cart_order_id']));
                        
                        // Any pending orders with credit applied are no longer valid
                        if($invalid_orders = $GLOBALS['db']->select('CubeCart_order_summary', array('cart_order_id'), array('status' => 1,'credit_shift' => 0, 'credit_used' => '>0', 'customer_id' => $order_summary['customer_id']))) {
                            foreach($invalid_orders as $o) {
                                $this->orderStatus(6, $o['cart_order_id']); 
                                $this->addNote($o['cart_order_id'], sprintf($GLOBALS['language']->orders['cancelled_invalid_credit'], $order_summary['cart_order_id']));
                            }
                        }
                    }
                break;

                case self::ORDER_COMPLETE:
                    // Check that we have not skipped processing if not already disabled
                    if ($GLOBALS['db']->select('CubeCart_order_history', array('status'), array('cart_order_id' => $order_id, 'status' => 2), false, false, false, false) === false) {
                        // Force order status to processing first if this status has never been met and settings don't allow it to be skipped
                        if (!$GLOBALS['config']->get('config', 'no_skip_processing_check')) {
                            $this->orderStatus(2, $order_id, $force, $send_email);
                        } else {
                            // Send digital files when order status has never been processing and we are allowed to skip processing status
                            $this->_digitalDelivery($order_id, $this->_order_summary['email']);
                        }
                    }

                    /* no need to send this email for digital only orders */
                    if (!$this->_skip_order_complete_email && $this->_email_enabled && ($content = $mailer->loadContent('cart.order_complete', $order_summary['lang'])) !== false) {
                        $this->assignOrderDetails();
                        $mailer->sendEmailAsync($this->_order_summary['email'], $content);
                    }
                    unset($content);

                break;

                case self::ORDER_DECLINED:
                    // Nothing to do, but leave the option here for hooks & such
                break;

                case self::ORDER_FAILED:
                    // Email the customer to explain their order failed fraud review
                    $content = $mailer->loadContent('cart.payment_fraud', $order_summary['lang'], $this->_order_summary);
                break;

                case self::ORDER_CANCELLED:
                    // Cancelled
                    $content = $mailer->loadContent('cart.order_cancelled', $order_summary['lang'], $this->_order_summary);
                break;
                default:
                    foreach ($GLOBALS['hooks']->load('class.order.order_status_switch') as $hook) {
                        include $hook;
                    }
            }
            if ($this->_email_enabled && isset($content)) {
                $this->assignOrderDetails();
                $mailer->sendEmailAsync($this->_order_summary['email'], $content);
            }

            // Update the status level
            $data['status'] = (int)$status_id;
            $this->updateSummary($order_id, $data);
            // When leaving Pending, compress the basket blob if it's still raw.
            // Written via the binary-safe path (see saveBasketBlob).
            if ((int)$currentStatus[0]['status'] === self::ORDER_PENDING && (int)$status_id > self::ORDER_PENDING) {
                $row = $GLOBALS['db']->select('CubeCart_order_summary', array('basket'), array('cart_order_id' => $order_id), false, false, false, false);
                if ($row && !empty($row[0]['basket']) && $row[0]['basket'][0] !== "\x78") {
                    $basket = self::basketRead($row[0]['basket']);
                    if (is_array($basket)) {
                        self::saveBasketBlob($order_id, self::basketWrite($basket, (int)$status_id));
                    }
                }
            }

            // Payment landed, so the saved cart is purchase residue. Otherwise it
            // clears only on the receipt page (CubeCart::_complete), which an async
            // callback or a closed tab never reaches, and the abandonment cron then
            // mails them what they just bought. Limited to carts untouched since the
            // order, so a basket started during a slow callback survives. Legacy
            // rows have `updated` = 0 and always clear, draining older residue.
            if ((int)$currentStatus[0]['status'] === self::ORDER_PENDING
                && in_array((int)$status_id, array(self::ORDER_PROCESS, self::ORDER_COMPLETE), true)
                && !empty($this->_order_summary['customer_id'])) {
                $GLOBALS['db']->delete('CubeCart_saved_cart', '`customer_id` = '.(int)$this->_order_summary['customer_id'].' AND `updated` <= '.(int)$this->_order_summary['order_date']);
            }

            // Update Stock Levels
            $this->_manageStock($status_id, $order_id);

            // Reached from gateway callbacks and admin actions as well as from
            // placeOrder, so there may be nobody to tell. The order stands either
            // way; the shortfall is recorded for the merchant.
            if ($this->stockShortfall()) {
                $this->_reportShortfall($order_id, false);
            }

            // Set status to complete if it is digital only
            if (isset($complete) && $complete) {
                if ($GLOBALS['config']->get('config', 'force_completed')!="1") {
                    $this->_skip_order_complete_email = true;
                }
                //$status_id = self::ORDER_COMPLETE;
                $this->orderStatus(3, $order_id);
            }
            foreach ($GLOBALS['hooks']->load('class.order.order_status_return') as $hook) {
                include $hook;
            }
            return true;
        }
        return false;
    }

    /**
     * Update payment status for order
     *
     * @param int $status_id
     * @param string $order_id
     */
    public function paymentStatus($status_id, $order_id)
    {
        if (!empty($status_id) && !empty($order_id)) {
            $this->getOrderDetails($order_id);

            if ((int)$this->_order_summary['status'] == 0) {
                return false;
            } // no order record

            $mailer = new Mailer();
            switch ($status_id) {
            case self::PAYMENT_PENDING:
                /* $content = $mailer->loadContent('cart.payment_pending', $this->_order_summary['lang'], $this->_order_summary);*/
                break;
            case self::PAYMENT_PROCESS:
                break;
            case self::PAYMENT_SUCCESS:
                $content = $mailer->loadContent('cart.payment_received', $this->_order_summary['lang'], $this->_order_summary);
                break;
            case self::PAYMENT_DECLINE:
                break;
            case self::PAYMENT_FAILED:
                break;
            case self::PAYMENT_CANCEL:
                break;
            }
            if ($this->_email_enabled && isset($content)) {
                $this->assignOrderDetails();
                $mailer->sendEmailAsync($this->_order_summary['email'], $content);
            }
        }
    }

    /**
     * Create order
     *
     * @param bool $force
     * @return bool
     */
    public function placeOrder($force_order = false)
    {
        foreach ($GLOBALS['hooks']->load('class.order.place_order') as $hook) {
            include $hook;
        }

        if (isset($_GET['retrieve']) && $_GET['retrieve'] && isset($_GET['cart_order_id']) && !empty($_GET['cart_order_id'])) {
            // Order retrieval
            if ($this->_retrieveOrder($_GET['cart_order_id'])) {
                httpredir(currentPage(array('cart_order_id', 'retrieve'), array('_a' => 'confirm')));
            }
        } elseif (!empty($this->_basket)) {
            // Protection against missing data from lost session data
            // For example a browser page left open past gc_maxlifetime
            if (!isset($this->_basket['contents'])) {
                $GLOBALS['gui']->setError($GLOBALS['language']->orders['expired_basket'], true);
                httpredir('index.php');
                return false;
            }
            // An order loaded to be paid as it stands is not created or updated here: the
            // basket came from it, so there is nothing to write back (#2858). It only has to
            // be payable still, as it may have been paid or cancelled since it was loaded.
            if (isset($GLOBALS['cart']) && $GLOBALS['cart'] instanceof Cart && $GLOBALS['cart']->locked()) {
                if (!self::payable((string)($this->_basket['cart_order_id'] ?? ''))) {
                    $pay_url = !empty($this->_basket['pay_url']) ? $this->_basket['pay_url'] : 'index.php';
                    $GLOBALS['cart']->unlock();
                    httpredir($pay_url);
                    return false;
                }
                return true;
            }
            // A gift certificate or coupon may have been used up since it went into the basket. Check before payment starts.
            if (isset($this->_basket['coupons']) && is_array($this->_basket['coupons']) && isset($GLOBALS['cart']) && $GLOBALS['cart'] instanceof Cart) {
                foreach ($this->_basket['coupons'] as $key => $data) {
                    if (!is_array($data) || empty($data['voucher'])) {
                        continue;
                    }
                    $live = $GLOBALS['db']->select('CubeCart_coupons', array('status', 'discount_price', 'allowed_uses', 'count'), '`code` = '.$GLOBALS['db']->sqlSafe($data['voucher'], true), false, 1, false, false);
                    $gone = ($live === false || (int)$live[0]['status'] !== 1);
                    if (!$gone && !empty($data['gc'])) {
                        $gone = (round((float)$live[0]['discount_price'], 2) < round((float)($data['value'] ?? 0), 2));
                    } elseif (!$gone) {
                        $gone = ((int)$live[0]['allowed_uses'] > 0 && (int)$live[0]['count'] >= (int)$live[0]['allowed_uses']);
                    }
                    if ($gone) {
                        $GLOBALS['cart']->discountRemove($key);
                        $GLOBALS['cart']->save();
                        $GLOBALS['gui']->setError($GLOBALS['language']->checkout['error_voucher_expired'], true);
                        httpredir(currentPage(array('cart_order_id'), array('_a' => 'basket')));
                        return false;
                    }
                }
            }
            // Order Creation/Updating
            $this->_saveAddresses();

            if (isset($this->_basket['cart_order_id']) && !empty($this->_basket['cart_order_id']) && $GLOBALS['db']->select('CubeCart_order_summary', array('id'), array('cart_order_id' => $this->_basket['cart_order_id'], 'status' => 1), false, false, false, false) && !$GLOBALS['db']->select('CubeCart_transactions', array('id'), array('order_id' => $this->_basket['cart_order_id']), false, false, false, false)) {
                // Order has already been placed, is still pending and has no payment transactions so we only need to update
                $this->_updateOrder();
                $update = true;
            } else {
                // Create a new order
                $this->createOrderId();
                // Take basket data from session, and insert into database
                foreach ($this->_basket['contents'] as $key => $item) {
                    $product = $this->_orderAddProduct($item, $key);
                    $this->_basket['contents'][$key] = (is_array($product)) ? array_merge($product, $item) : $item;
                }
                $update = false;
            }
            // Shipping - calculate taxes (if any)
            if (isset($this->_basket['shipping']) && is_array($this->_basket['shipping']) && !empty($this->_basket['shipping'])) {
                Tax::getInstance()->productTax($this->_basket['shipping']['value'], (int)$this->_basket['shipping']['tax_id'], false, 0, 'shipping');
            }

            // Insert Taxes
            $GLOBALS['db']->delete('CubeCart_order_tax', array('cart_order_id' => $this->_order_id));

            if (is_array($this->_basket['order_taxes'])) {
                foreach ($this->_basket['order_taxes'] as $order_tax) {
                    $order_tax['cart_order_id'] = $this->_order_id;
                    $GLOBALS['db']->insert('CubeCart_order_tax', $order_tax);
                }
            }
            // Log coupons used but don't use them
            if (isset($this->_basket['coupons']) && is_array($this->_basket['coupons'])) {
                $certificates_used = $vouchers_used = array();
                foreach ($this->_basket['coupons'] as $key => $data) {
                    if ($data['gc']) {
                        $certificates_used[] = $data['voucher'];
                    } else {
                        $vouchers_used[] = $data['voucher'];       
                    }
                }
                $note_content = '';
                if (!empty($certificates_used)) {
                    $note_content .= "\r\n".$GLOBALS['language']->orders['certificate_codes_used']."\r\n".implode("\r\n", $certificates_used);
                }
                if (!empty($vouchers_used)) {
                    $note_content .= "\r\n".$GLOBALS['language']->orders['discount_codes_used']."\r\n".implode("\r\n", $vouchers_used);
                }
                $this->addNote($this->_order_id, $note_content);
            }
            // Write shipping module packing note if available, and clear all others
            $module_folder = isset($this->_basket['shipping']['module_folder']) ? $this->_basket['shipping']['module_folder'] : '';
            if (!empty($module_folder)) {
                $packing_session_key = strtolower($module_folder).'_packing_note';
                if ($packing_note = $GLOBALS['session']->get($packing_session_key)) {
                    $this->addNote($this->_order_id, $packing_note, false);
                }
            }
            // Clean up all shipping packing notes from session
            if (($ship_modules = $GLOBALS['db']->select('CubeCart_modules', array('folder'), array('module' => 'shipping'))) !== false) {
                foreach ($ship_modules as $sm) {
                    $GLOBALS['session']->delete(strtolower($sm['folder']).'_packing_note');
                }
            }
            // Set order as 'Pending'
            $this->_basket['order_status'] = constant('ORDER_PENDING');
            foreach ($GLOBALS['hooks']->load('class.order.place_order.basket') as $hook) {
                include $hook;
            }
            // Insert/Update the order summary
            $this->_orderSummary($update, $force_order);
            foreach ($GLOBALS['hooks']->load('class.order.place_order.postbasket') as $hook) include $hook;

            $this->_manageStock(self::ORDER_PENDING, $this->_basket['cart_order_id']);

            // Something sold out while this customer was checking out. Give back
            // whatever this pass took and send them to the basket with the reason,
            // rather than on to a gateway to pay for stock that is not there. Only
            // reachable when stock reduces at Pending; in the other modes the
            // deduction happens after payment and _reportShortfall records it.
            if ($this->stockShortfall()) {
                $this->_rollbackStock($this->_basket['cart_order_id']);
                $this->_reportShortfall($this->_basket['cart_order_id'], true);
                httpredir(currentPage(null, array('_a' => 'basket')));
                return false;
            }

            $this->orderStatus(self::ORDER_PENDING, $this->_basket['cart_order_id'], true);

            if ($this->_basket['total'] == 0) {
                $this->orderStatus(self::ORDER_PROCESS, $this->_basket['cart_order_id']);
                httpredir(currentPage(null, array('_a' => 'complete')));
            }
            return true;
        }
        // Go back to the basket page
        httpredir(currentPage(array('cart_order_id'), array('_a' => 'basket')));
        return false;
    }

    /**
     * Take an order's gift certificates and coupons when it is paid
     *
     * A certificate has the amount this order used taken from its balance, and a coupon is counted, once for each order.
     * If a certificate's balance or a coupon's allowed uses no longer cover the order, nothing is taken, the order gets
     * a note and false is returned, so the order stays as it is. A status change made in the admin is never held: it
     * takes what is left and notes the shortfall.
     *
     * @param string $order_id
     * @return bool
     */
    private function _takeCoupons($order_id)
    {
        $order = $GLOBALS['db']->select('CubeCart_order_summary', array('customer_id', 'email', 'coupon_data'), array('cart_order_id' => $order_id), false, 1, false, false);
        if (!$order || empty($order[0]['coupon_data'])) {
            return true;
        }
        $coupons = json_decode($order[0]['coupon_data'], true);
        if (!is_array($coupons) || empty($coupons)) {
            return true;
        }
        $table = '`'.$GLOBALS['config']->get('config', 'dbprefix').'CubeCart_coupons`';
        $in_admin = (defined('CC_IN_ADMIN') && CC_IN_ADMIN);
        $taken = $short = array();
        foreach ($coupons as $key => $data) {
            if (!is_array($data) || empty($data['voucher']) || !empty($data['taken'])) {
                continue;
            }
            $code = $GLOBALS['db']->sqlSafe($data['voucher'], true);
            if (!empty($data['gc'])) {
                $used = sprintf('%.2F', max(0, (float)($data['value'] ?? 0) - (float)($data['remainder'] ?? 0)));
                if ((float)$used > 0) {
                    $GLOBALS['db']->misc('UPDATE '.$table.' SET `discount_price` = `discount_price` - '.$used.' WHERE `code` = '.$code.' AND `discount_price` >= '.$used, false);
                    if ($GLOBALS['db']->affected() < 1) {
                        $short[] = $data['voucher'];
                        if (!$in_admin) {
                            break;
                        }
                        $GLOBALS['db']->misc('UPDATE '.$table.' SET `discount_price` = 0 WHERE `code` = '.$code, false);
                    }
                }
                $taken[$key] = array('gc' => true, 'used' => $used, 'short' => in_array($data['voucher'], $short, true));
            } else {
                $GLOBALS['db']->misc('UPDATE '.$table.' SET `count` = `count` + 1 WHERE `code` = '.$code.' AND (`allowed_uses` = 0 OR `count` < `allowed_uses`)', false);
                if ($GLOBALS['db']->affected() < 1) {
                    $exists = $GLOBALS['db']->select('CubeCart_coupons', array('coupon_id'), '`code` = '.$code, false, 1, false, false);
                    if ($exists !== false) {
                        $short[] = $data['voucher'];
                        if (!$in_admin) {
                            break;
                        }
                        $GLOBALS['db']->misc('UPDATE '.$table.' SET `count` = `count` + 1 WHERE `code` = '.$code, false);
                    }
                }
                $this->_recordCouponUse($order[0]['customer_id'], $order[0]['email'], $data['voucher'], 1);
                $taken[$key] = array('gc' => false);
            }
        }
        if (!empty($short) && !$in_admin) {
            // Put back what this order had already taken, so nothing is half done
            foreach ($taken as $key => $done) {
                $code = $GLOBALS['db']->sqlSafe($coupons[$key]['voucher'], true);
                if ($done['gc']) {
                    if ((float)$done['used'] > 0) {
                        $GLOBALS['db']->misc('UPDATE '.$table.' SET `discount_price` = `discount_price` + '.$done['used'].' WHERE `code` = '.$code, false);
                    }
                } else {
                    $GLOBALS['db']->misc('UPDATE '.$table.' SET `count` = `count` - 1 WHERE `code` = '.$code.' AND `count` > 0', false);
                    $this->_recordCouponUse($order[0]['customer_id'], $order[0]['email'], $coupons[$key]['voucher'], -1);
                }
            }
            $this->addNote($order_id, sprintf($GLOBALS['language']->orders['voucher_held'], implode(', ', $short)), false);
            return false;
        }
        foreach ($taken as $key => $done) {
            $coupons[$key]['taken'] = 1;
        }
        if (!empty($taken)) {
            $GLOBALS['db']->update('CubeCart_order_summary', array('coupon_data' => json_encode($coupons)), array('cart_order_id' => $order_id));
        }
        if (!empty($short)) {
            $this->addNote($order_id, sprintf($GLOBALS['language']->orders['voucher_shortfall'], implode(', ', $short)), false);
        }
        return true;
    }

    /**
     * Record one use of a coupon for a customer (or take one back)
     *
     * One row for each customer and coupon: an account is matched by its id, a guest by email.
     *
     * @param int $customer_id
     * @param string $email
     * @param string $voucher
     * @param int $change 1 to record a use, -1 to take one back
     */
    private function _recordCouponUse($customer_id, $email, $voucher, $change = 1)
    {
        $used_by = ((int)$customer_id > 0) ? '`customer_id` = '.(int)$customer_id : '`customer_id` = 0 AND `email` = '.$GLOBALS['db']->sqlSafe($email, true);
        $used = $GLOBALS['db']->select('CubeCart_customer_coupon', array('id', 'used'), '`coupon` = '.$GLOBALS['db']->sqlSafe($voucher, true).' AND '.$used_by, false, 1, false, false);
        if ($used !== false) {
            $GLOBALS['db']->update('CubeCart_customer_coupon', array('used' => max(0, (int)$used[0]['used'] + (int)$change)), array('id' => (int)$used[0]['id']));
        } elseif ($change > 0) {
            $GLOBALS['db']->insert('CubeCart_customer_coupon', array('coupon' => $voucher, 'used' => 1, 'customer_id' => (int)$customer_id, 'email' => $email));
        }
    }

    /**
     * Unserialized array of product options
     *
     * @param string $option_string
     * @return array
     */
    public function unSerializeOptions($option_string) {
        if(empty($option_string)) {
            return array();
        } else if(($array = cc_unserialize($option_string)) !== false) {
            return $array;
        } else if (($array = cc_unserialize(base64_decode($option_string))) !== false) {
            return $array;
        } else if(($array = unserialize($option_string, ['allowed_classes' => false])) !== false) {
            return $array;
        } else if (($array = unserialize(base64_decode($option_string), ['allowed_classes' => false])) !== false) {
            return $array;
        } else {
            return explode("\n", $option_string);
        }  
    }

    /**
     * Create serialized array of product options
     *
     * @param array $options
     * @param int $product_id
     * @return string
     */
    public function serializeOptions($options, $product_id)
    {
        if (isset($options) && !empty($options)) {
            $option = array();
            foreach ($options as $option_id => $assign_id) {
                if (!is_array($assign_id)) {
                    if (($value = $GLOBALS['catalogue']->getOptionData((int)$option_id, (int)$assign_id)) !== false) {
                        foreach ($GLOBALS['hooks']->load('class.cart.get.product_option_prices') as $hook) {
                            include $hook;
                        }
                        $value['price_display'] = '';
                        if (isset($value['option_price']) && $value['option_price']>0) { // record option price but not zero
                            if ((bool)$value['absolute_price']) {
                                $value['price_display'] = ' (';
                            } elseif ($value['option_negative']) {
                                //$record['price'] -= $value['option_price'];
                                $value['price_display'] = ' (-';
                            } else {
                                //$record['price'] += $value['option_price'];
                                $value['price_display'] = ' (+';
                            }
                            $value['price_display'] .= Tax::getInstance()->priceFormat($value['option_price'], true, true).')';
                        }
                        $option[$assign_id] = $value['option_name'].': '.$value['value_name'].$value['price_display'];
                    }
                } else {
                    foreach ($assign_id as $id => $option_value) {
                        $textfield = $GLOBALS['db']->select('CubeCart_option_group', array('option_name', 'option_type'), array('option_id' => $option_id)); // Kill me
                        if ($textfield && in_array($textfield[0]['option_type'], array(1,2))) {
                            $option[$id] = $textfield[0]['option_name'].': '.$option_value;
                        } else {
                            if (($assign_id = $GLOBALS['db']->select('CubeCart_option_assign', array('assign_id'), array('option_id' => (int)$option_id, 'product' => $product_id))) !== false) {
                                $assign_id = (int)$assign_id[0]['assign_id'];
                            } else {
                                $assign_id = 0;
                            }

                            if (($value = $GLOBALS['catalogue']->getOptionData((int)$option_id, $assign_id)) !== false) {
                                foreach ($GLOBALS['hooks']->load('class.cart.get.product_option_prices') as $hook) {
                                    include $hook;
                                }
                                $value['price_display'] = '';
                                if (isset($value['option_price']) && $value['option_price']>0) { // record option price but not zero
                                    if ($value['option_negative']) {
                                        //$record['price'] -= $value['option_price'];
                                        $value['price_display'] = ' (-';
                                    } else {
                                        //$record['price'] += $value['option_price'];
                                        $value['price_display'] = ' (+';
                                    }
                                    $value['price_display'] .= Tax::getInstance()->priceFormat($value['option_price'], true, true).')';
                                }
                                $option[$assign_id] = $value['option_name'].': '.$option_value.$value['price_display'];
                            }
                        }
                    }
                }
            }
            if (is_array($option)) {
                return base64_encode(serialize($option));
            }
        }
        return '';
    }

    /**
     * Set custom order id
     * @param string $cart_order_id
     * @return boolean
     */
    public function setOrderCustomID($cart_order_id, $column = 'cart_order_id') {
        if(empty($cart_order_id)) {
            return false;
        }
        $concat_params = $GLOBALS['config']->get('order','oid_concat');
        if($concat_params) {
            $concat_params = base64_decode($concat_params);
            if(empty($concat_params) || !$this->_validConcat($concat_params)) {
                return false;
            } else {
                $cart_order_id = $GLOBALS['db']->sqlSafe($cart_order_id);
                $column = preg_replace('/[^a-z_]/', '', $column);
                return $GLOBALS['db']->misc("UPDATE `".$GLOBALS['config']->get('config', 'dbprefix')."CubeCart_order_summary` SET `custom_oid` = CONCAT($concat_params) WHERE `$column` = '$cart_order_id';");
            }
        }
        return false;
    }

    /**
     * Set order format
     * @param string $oid_prefix
     * @param string $oid_postfix
     * @param string $oid_zeros
     * @param string $oid_start
     * @param bool $set
     * @param string $force_past_oids
     * @param int $oid
     * @return array/string
     */
    public function setOrderFormat($oid_prefix, $oid_postfix, $oid_zeros, $oid_start, $set = false, $force_past_oids = false, $oid = 1)
    {
        // Any printable text is allowed. It is escaped where the format is built, in _formatConcat().
        $oid_prefix = substr(preg_replace('/[\x00-\x1f\x7f]/', '', (string)$oid_prefix), 0, 64);
        $oid_postfix = substr(preg_replace('/[\x00-\x1f\x7f]/', '', (string)$oid_postfix), 0, 64);
        $oid_zeros = ctype_digit($oid_zeros) ? $oid_zeros : '0';
        $oid_start = ctype_digit($oid_start) ? $oid_start : '0';

        $lpad = empty($oid_zeros) ? "`id`+$oid_start" : "LPAD(`id`+$oid_start, $oid_zeros, 0)";
        $concat_params = $this->_formatConcat($oid_prefix).", $lpad, ".$this->_formatConcat($oid_postfix);
        $concat = "CONCAT(".$concat_params.")";

        if ($set) {
            // Saved only when the settings are saved, never by a preview
            $GLOBALS['config']->set('order','oid_concat', base64_encode($concat_params));
            if (empty($oid_prefix) && empty($oid_postfix) && empty($oid_zeros) && empty($oid_start)) {
                $GLOBALS['db']->misc("DROP TRIGGER IF EXISTS `custom_oid`");
                $oid_col = 'id';
            } else {
                if ($force_past_oids) { // Not currently used
                    $GLOBALS['db']->misc("UPDATE `".$GLOBALS['config']->get('config', 'dbprefix')."CubeCart_order_summary` SET `custom_oid` = ".$concat);
                }
                $GLOBALS['db']->misc("DROP TRIGGER IF EXISTS `custom_oid`");
                $oid_col = 'custom_oid';
            }
            return array(
                    'oid_prefix' => $oid_prefix,
                    'oid_postfix' => $oid_postfix,
                    'oid_zeros' => $oid_zeros,
                    'oid_start' => $oid_start,
                    'oid_col' => $oid_col
                );
        } elseif ($oid>0) {
            $oid = $GLOBALS['db']->misc("SELECT ".str_replace('`id`', (string)$oid, $concat)." AS `oid`");
            return (string)$oid[0]['oid'];
        }
    }

    /**
     * Store transaction data for payment
     *
     * @param array $transData
     * @param bool $forceLog
     * @return bool
     */
    public function storeTrans($transData, $forceLog = false)
    {
        return $this->logTransaction($transData, $forceLog);
    }

    /**
     * Update the order summary
     *
     * @param string $order_id
     * @param array $dataArray
     * @return bool
     */
    public function updateSummary($order_id, $dataArray)
    {
        ## Add notes, update status, gateway, shipping date, courier tracking url
        if (!empty($dataArray) && is_array($dataArray)) {
            if (!in_array($dataArray['status'], array('1','2'))) {
                $dataArray['offline_capture'] = '';
            } // GitHub #1886
            $GLOBALS['db']->update('CubeCart_order_summary', $dataArray, array('cart_order_id' => $order_id));
            return true;
        }
        return false;
    }

    /**
     * Validate order ID
     *
     * @param string $order_id
     * @return bool
     */
    public static function validOrderId($order_id, $traditional = false)
    {
        $oid_mode = $GLOBALS['config']->get('config', 'oid_mode');
        if (preg_match(self::TRADITIONAL_ORDER_FORMAT, $order_id)) {
            return true;
        } elseif ($oid_mode=='i' && (ctype_digit($order_id) || preg_match('/^[-\w\_]+$/', $order_id))) {
            return true;
        }
        return false;
    }

    /**
     * Decode a CubeCart_order_summary.basket blob.
     *
     * Transparently handles both legacy uncompressed (raw serialize) and
     * compressed (zlib) rows. zlib streams always begin with 0x78; PHP
     * serialize() output starts with a type letter, so the sniff is unambiguous.
     *
     * @param  string|null $blob Raw column value
     * @return array|false       Unserialized basket, or false if empty/corrupt
     */
    public static function basketRead($blob)
    {
        if ($blob === null || $blob === '') {
            return false;
        }
        if ($blob[0] === "\x78") {
            $blob = @gzuncompress($blob);
            if ($blob === false) {
                return false;
            }
        }
        return unserialize($blob, array('allowed_classes' => false));
    }

    /**
     * Encode a basket for CubeCart_order_summary.basket.
     *
     * Compresses with zlib once the order has left Pending status (status > 1),
     * leaving live/pending baskets uncompressed because they are re-written
     * frequently during checkout/payment retries.
     *
     * @param  array $basket
     * @param  int   $status Order status the row will hold after this write
     * @return string
     */
    public static function basketWrite(array $basket, $status)
    {
        $data = serialize($basket);
        if ((int)$status > self::ORDER_PENDING) {
            $data = gzcompress($data, 6);
        }
        return $data;
    }

    /**
     * Persist a basket blob to CubeCart_order_summary via a direct UNHEX() UPDATE.
     *
     * Bypasses the standard insert/update path because Database::sqlSafe() calls
     * stripslashes() on the value (legacy magic_quotes handling), which corrupts
     * arbitrary binary content such as gzcompress() output.
     */
    public static function saveBasketBlob($order_id, $blob)
    {
        if ($order_id === null || $order_id === '' || $blob === null || $blob === '') {
            return false;
        }
        $pfx = $GLOBALS['config']->get('config', 'dbprefix');
        $hex = bin2hex($blob);
        $oid = $GLOBALS['db']->sqlSafe($order_id, true);
        return (bool)$GLOBALS['db']->misc("UPDATE `{$pfx}CubeCart_order_summary` SET `basket` = UNHEX('{$hex}') WHERE `cart_order_id` = {$oid}");
    }

    /**
     * Whether an order can be paid on the store as it stands, and if not, why (#2858)
     *
     * An order raised in the admin or through the API has no basket to go back to, so it
     * is paid exactly as it was raised: from a payment link, or from the customer's own
     * account. Only a Pending order with something to pay can be.
     *
     * @param array|string $order The order's summary row, or its order number
     * @return string payable, paid, cancelled, declined, nothing (no balance) or unknown
     */
    public static function payState($order)
    {
        if (!is_array($order)) {
            $rows  = $GLOBALS['db']->select('CubeCart_order_summary', array('status', 'total'), array('cart_order_id' => (string)$order), false, 1, false, false);
            $order = $rows ? $rows[0] : array();
        }
        if (!isset($order['status'], $order['total'])) {
            return 'unknown';
        }
        switch ((int)$order['status']) {
            case self::ORDER_PENDING:
                return ((float)$order['total'] > 0) ? 'payable' : 'nothing';
            case self::ORDER_PROCESS:
            case self::ORDER_COMPLETE:
                return 'paid';
            case self::ORDER_CANCELLED:
                return 'cancelled';
            case self::ORDER_DECLINED:
            case self::ORDER_FAILED:
                return 'declined';
        }
        return 'unknown';
    }

    /**
     * Whether an order can be paid on the store as it stands
     *
     * @param array|string $order The order's summary row, or its order number
     * @return bool
     */
    public static function payable($order)
    {
        return self::payState($order) === 'payable';
    }

    /**
     * The key in an order's payment link, made the first time it is asked for
     *
     * @param string $order_id
     * @param bool $renew Replace the key, which ends the link given out before
     * @return string|false False when there is no such order
     */
    public static function payKey($order_id, $renew = false)
    {
        $rows = $GLOBALS['db']->select('CubeCart_order_summary', array('cart_order_id', 'pay_key'), array('cart_order_id' => (string)$order_id), false, 1, false, false);
        if (!$rows) {
            return false;
        }
        if (!$renew && !empty($rows[0]['pay_key'])) {
            return $rows[0]['pay_key'];
        }
        $key = bin2hex(random_bytes(16));
        $GLOBALS['db']->update('CubeCart_order_summary', array('pay_key' => $key), array('cart_order_id' => $rows[0]['cart_order_id']));
        return $key;
    }

    /**
     * The link a customer pays an order from
     *
     * @param string $order_id
     * @param bool $renew Make a new link, which ends the one given out before
     * @return string|false False when there is no such order
     */
    public static function payUrl($order_id, $renew = false)
    {
        $key = self::payKey($order_id, $renew);
        if ($key === false) {
            return false;
        }
        return $GLOBALS['storeURL'].'/index.php?_a=pay&cart_order_id='.rawurlencode((string)$order_id).'&key='.$key;
    }

    /**
     * An order as a basket, so that it can be paid exactly as it stands (#2858)
     *
     * Payment gateways take what they charge from the session basket. This builds that
     * basket from the order as stored, in the shape a checkout basket has: nothing is
     * priced from the catalogue, and a line with no product behind it is kept.
     *
     * @param string $order_id
     * @return array|false False when there is no such order
     */
    public static function basketFromOrder($order_id)
    {
        $rows = $GLOBALS['db']->select('CubeCart_order_summary', false, array('cart_order_id' => (string)$order_id), false, 1, false, false);
        if (!$rows) {
            return false;
        }
        $order = $rows[0];

        $contents = array();
        $digital_only = true;
        $lines = $GLOBALS['db']->select('CubeCart_order_inventory', false, array('cart_order_id' => $order['cart_order_id']), array('id' => 'ASC'), false, false, false);
        if (is_array($lines)) {
            foreach ($lines as $line) {
                // The hash ties a line to the basket it came from; a line added in the admin has none
                $hash = !empty($line['hash']) ? $line['hash'] : md5('order-line-'.$line['id']);
                $contents[$hash] = array(
                    'id'                 => (int)$line['product_id'],
                    'quantity'           => max(1, (int)$line['quantity']),
                    'name'               => (string)$line['name'],
                    'product_code'       => (string)$line['product_code'],
                    'digital'            => (int)$line['digital'],
                    'options_identifier' => (string)$line['options_identifier'],
                    'total_price_each'   => $line['price'],
                    'option_line_price'  => 0,
                    'cost_price'         => $line['cost_price'],
                    'tax_each'           => array('amount' => $line['tax'], 'tax_percent' => $line['tax_percent']),
                );
                if (empty($line['digital'])) {
                    $digital_only = false;
                }
            }
        }

        $billing  = self::_basketAddress($order, '');
        $delivery = self::_basketAddress($order, '_d');
        if (empty($order['line1_d']) && empty($order['postcode_d']) && empty($order['country_d'])) {
            // No delivery address was given: gateways and their country rules fall back on the billing one
            $delivery = $billing;
        }

        $basket = array(
            'cart_order_id'     => $order['cart_order_id'],
            'order_status'      => (int)$order['status'],
            'contents'          => $contents,
            'subtotal'          => sprintf('%.2F', $order['subtotal']),
            'discount'          => sprintf('%.2F', $order['discount']),
            'discount_type'     => (string)$order['discount_type'],
            'total_tax'         => sprintf('%.2F', $order['total_tax']),
            'total'             => sprintf('%.2F', $order['total']),
            'weight'            => sprintf('%.4F', $order['weight']),
            'shipping'          => array(),
            'order_taxes'       => array(),
            'billing_address'   => $billing,
            'delivery_address'  => $delivery,
            'customer'          => array(
                'customer_id' => (int)$order['customer_id'],
                'first_name'  => (string)$order['first_name'],
                'last_name'   => (string)$order['last_name'],
                'email'       => (string)$order['email'],
                'phone'       => (string)$order['phone'],
                'mobile'      => (string)$order['mobile'],
            ),
            'register'          => false,
            'confirm_addresses' => true,
            'comments'          => (string)$order['customer_comments'],
        );
        if (!empty($order['ship_method']) || (float)$order['shipping'] > 0) {
            $basket['shipping'] = array(
                'name'    => (string)$order['ship_method'],
                'product' => (string)$order['ship_product'],
                'value'   => sprintf('%.2F', $order['shipping']),
                'tax'     => array('amount' => $order['shipping_tax'], 'tax_percent' => $order['shipping_tax_rate']),
            );
        }
        if ($digital_only && !empty($contents)) {
            $basket['digital_only'] = true;
        }
        if ((float)$order['credit_used'] > 0) {
            $basket['credit_used'] = sprintf('%.2F', $order['credit_used']);
        }
        $taxes = $GLOBALS['db']->select('CubeCart_order_tax', array('tax_id', 'amount'), array('cart_order_id' => $order['cart_order_id']), false, false, false, false);
        if (is_array($taxes)) {
            $basket['order_taxes'] = $taxes;
        }
        return $basket;
    }

    /**
     * One of an order's addresses as a checkout basket holds it
     *
     * @param array $order The order's summary row
     * @param string $suffix '' for billing, '_d' for delivery
     * @return array
     */
    private static function _basketAddress($order, $suffix)
    {
        $state       = (string)$order['state'.$suffix];
        $state_field = is_numeric($state) ? 'id' : 'name';
        $state_id    = getStateFormat($state, $state_field, 'id');
        $country     = (int)$order['country'.$suffix];
        $name        = ($country > 0) ? (string)getCountryFormat($country) : '';
        return array(
            'user_defined' => true,
            'first_name'   => (string)$order['first_name'.$suffix],
            'last_name'    => (string)$order['last_name'.$suffix],
            'company_name' => (string)$order['company_name'.$suffix],
            'line1'        => (string)$order['line1'.$suffix],
            'line2'        => (string)$order['line2'.$suffix],
            'town'         => (string)$order['town'.$suffix],
            'postcode'     => (string)$order['postcode'.$suffix],
            'state_id'     => $state_id,
            'state'        => (string)getStateFormat($state_id),
            'state_abbrev' => (string)getStateFormat($state, $state_field, 'abbrev'),
            'country'      => $name,
            'country_id'   => $country,
            'country_iso'  => ($country > 0) ? (string)getCountryFormat($country, 'numcode', 'iso') : '',
            'country_iso3' => ($country > 0) ? (string)getCountryFormat($country, 'numcode', 'iso3') : '',
            'country_name' => $name,
            'w3w'          => (string)$order['w3w'.$suffix],
            'email'        => (string)$order['email'],
            'phone'        => (string)$order['phone'],
        );
    }

    /**
     * A saved order, ready for a payment gateway to charge (#4757)
     *
     * The order as stored is the record of what the customer agreed to pay. This returns
     * it in the shape a checkout basket has, so a gateway reads the same keys it always
     * has, with what a gateway needs besides: the currency the total is in, the order
     * number as the customer knows it, and whether the order can be paid at all.
     *
     * @param string $order_id
     * @return array|false False when there is no such order
     */
    public static function forPayment($order_id)
    {
        $order = self::basketFromOrder($order_id);
        if ($order === false) {
            return false;
        }
        // Orders are always kept and charged in the store's default currency
        $order['currency'] = strtoupper((string)$GLOBALS['config']->get('config', 'default_currency'));
        $order['reference'] = (string)$order['cart_order_id'];
        if ($GLOBALS['config']->get('config', 'oid_mode') == 'i') {
            $column = (string)$GLOBALS['config']->get('config', 'oid_col');
            if (in_array($column, array('id', 'custom_oid'), true)) {
                $rows = $GLOBALS['db']->select('CubeCart_order_summary', array($column), array('cart_order_id' => (string)$order['cart_order_id']), false, 1, false, false);
                if ($rows && !empty($rows[0][$column])) {
                    $order['reference'] = (string)$rows[0][$column];
                }
            }
        }
        $order['pay_state'] = self::payState(array('status' => $order['order_status'], 'total' => $order['total']));
        $order['payable']   = ($order['pay_state'] === 'payable');
        return $order;
    }

    /**
     * Record a payment a gateway says was made for an order (#4757)
     *
     * The one call a gateway makes when a payment comes back. The order, the amount and
     * the currency are confirmed here before anything changes, so no gateway carries its
     * own version of that: a payment in another currency, or for less than the order's
     * total, is logged and the order stays unpaid. A payment already recorded is not
     * recorded twice, as a gateway often reports one both when the customer returns and
     * in a notification.
     *
     * A payment is applied to an order that is Pending, and to one that was Declined or
     * Cancelled before the payment arrived, because the money has been taken either way.
     * An order marked as Failed (fraudulent) is left for the merchant to decide.
     *
     * The transaction is logged before the order's status changes. A logged transaction
     * stops a checkout confirmed again in another tab from rewriting the order, so the
     * order that is marked as paid is the order that was checked.
     *
     * $payment holds:
     *   gateway   (required) the gateway's name, as it logs transactions
     *   amount    (required) what was paid, in whole units of the currency: 47.94
     *   currency  (required) the ISO code it was paid in
     *   trans_id  the gateway's reference for the payment
     *   reserved  true when the money is authorised but not yet taken: the transaction is
     *             logged and the order stays Pending until the gateway reports it taken
     *   status    what the transaction log should say, 'Success' unless given
     *   notes     a line, or a list of lines, for the transaction log
     *   extra     anything else the gateway keeps with its transactions
     *   order_status  the status a paid order moves to, Processing unless given
     *
     * @param string $order_id
     * @param array $payment
     * @return array ok (bool), code (paid, reserved, repeat, already_paid, no_order, not_payable,
     *               currency, amount or invalid) and message, a line saying what happened
     */
    public function settlePayment($order_id, array $payment)
    {
        $result = function ($ok, $code, $message) {
            return array('ok' => $ok, 'code' => $code, 'message' => $message);
        };
        // The wording, in the language of the request: the "settle_" strings of the orders group. A translation
        // whose placeholders do not fit must not stop a payment being recorded, so it falls back to the bare words
        $strings = $GLOBALS['language']->orders;
        $say = function ($key, array $with = array()) use ($strings) {
            $text = isset($strings['settle_'.$key]) ? (string)$strings['settle_'.$key] : '';
            if (!$with) {
                return $text;
            }
            try {
                $out = @vsprintf($text, $with);
            } catch (Throwable $e) {
                $out = false;
            }
            return is_string($out) ? $out : trim($text.' '.implode(' ', $with));
        };
        $gateway  = isset($payment['gateway']) ? trim((string)$payment['gateway']) : '';
        $trans_id = isset($payment['trans_id']) ? trim((string)$payment['trans_id']) : '';
        $currency = isset($payment['currency']) ? strtoupper(trim((string)$payment['currency'])) : '';
        if ($gateway === '' || $currency === '' || !isset($payment['amount']) || !is_numeric($payment['amount']) || (float)$payment['amount'] < 0) {
            return $result(false, 'invalid', $say('invalid'));
        }
        $amount = round((float)$payment['amount'], 2);
        $rows = $GLOBALS['db']->select('CubeCart_order_summary', array('cart_order_id', 'status', 'total', 'customer_id'), array('cart_order_id' => (string)$order_id), false, 1, false, false);
        if (!$rows) {
            return $result(false, 'no_order', $say('no_order'));
        }
        $order    = $rows[0];
        $order_id = (string)$order['cart_order_id'];
        $reserved = !empty($payment['reserved']);
        $status   = (isset($payment['status']) && $payment['status'] !== '') ? (string)$payment['status'] : ($reserved ? 'Authorised' : 'Success');
        $notes    = isset($payment['notes']) ? (is_array($payment['notes']) ? array_values($payment['notes']) : array((string)$payment['notes'])) : array();
        $log = function ($status, array $notes) use ($order, $order_id, $gateway, $trans_id, $amount, $payment) {
            return $this->logTransaction(array(
                'order_id'    => $order_id,
                'gateway'     => $gateway,
                'trans_id'    => $trans_id,
                'amount'      => sprintf('%.2F', $amount),
                'status'      => $status,
                'customer_id' => $order['customer_id'],
                'extra'       => isset($payment['extra']) ? $payment['extra'] : '',
                'notes'       => array_values(array_filter($notes, 'strlen')),
            ));
        };

        // A gateway often reports one payment twice in the same second, on the customer's return and in a notification.
        // One at a time per order, so the second sees what the first recorded. The lock goes when the request ends.
        $GLOBALS['db']->query("SELECT GET_LOCK('cc_settle_".md5($order_id)."', 10)", false, 0, false);
        // The same payment, reported a second time: recorded once, whether it was applied or refused
        if ($trans_id !== '') {
            $seen = $GLOBALS['db']->select('CubeCart_transactions', array('status'), array('order_id' => $order_id, 'gateway' => $gateway, 'trans_id' => $trans_id), array('id' => 'ASC'), false, false, false);
            $seen = is_array($seen) ? array_column($seen, 'status') : array();
            if (in_array('Refused', $seen, true)) {
                return $result(false, 'repeat', $say('repeat_refused'));
            }
            if (in_array($status, $seen, true)) {
                return $result(true, 'repeat', $say('repeat'));
            }
        }

        $default = strtoupper((string)$GLOBALS['config']->get('config', 'default_currency'));
        $paid_statuses = array(self::ORDER_PROCESS, self::ORDER_COMPLETE);
        if (in_array((int)$order['status'], $paid_statuses, true)) {
            // A second, different payment for an order already paid: kept on record for the merchant to refund
            $log($status, array_merge($notes, array($say('already_paid'))));
            return $result(true, 'already_paid', $say('already_paid'));
        }
        // What stands in the way of this payment being applied to the order as a row shows it: its code and the words for it, or false
        $refusal = function ($row) use ($amount, $currency, $default, $say) {
            $total = round((float)$row['total'], 2);
            // Declined or Cancelled before the payment arrived is no bar: the money has been taken either way
            if (!in_array((int)$row['status'], array(self::ORDER_PENDING, self::ORDER_DECLINED, self::ORDER_CANCELLED), true) || $total <= 0) {
                return array('not_payable', $say('not_payable'));
            }
            if ($currency !== $default) {
                return array('currency', $say('currency', array($currency, $default)));
            }
            // Half a penny of tolerance, for a gateway that reports the amount as a rounded figure
            if ($amount + 0.005 < $total) {
                return array('amount', $say('amount', array(sprintf('%.2F', $amount), sprintf('%.2F', $total))));
            }
            return false;
        };
        if (($why = $refusal($order)) !== false) {
            $log('Refused', array_merge($notes, array($why[1])));
            return $result(false, $why[0], $why[1]);
        }
        $total = round((float)$order['total'], 2);
        if ($amount > $total + 0.005) {
            $notes[] = $say('overpaid', array(sprintf('%.2F', $amount), sprintf('%.2F', $total)));
        }
        if ((int)$order['status'] !== self::ORDER_PENDING) {
            $state_names = $GLOBALS['language']->order_state;
            $notes[] = $say('order_was', array(isset($state_names['name_'.(int)$order['status']]) ? $state_names['name_'.(int)$order['status']] : (string)(int)$order['status']));
        }

        // The money first. Once a transaction is logged, a checkout confirmed again in another tab starts a new
        // order instead of rewriting this one, so the order read next is the order that is marked as paid.
        $log($status, $notes);
        $rows = $GLOBALS['db']->select('CubeCart_order_summary', array('status', 'total'), array('cart_order_id' => $order_id), false, 1, false, false);
        if (!$rows) {
            $log('Refused', array($say('order_removed')));
            return $result(false, 'no_order', $say('no_order'));
        }
        if (in_array((int)$rows[0]['status'], $paid_statuses, true)) {
            return $result(true, 'already_paid', $say('already_paid'));
        }
        if (($why = $refusal($rows[0])) !== false) {
            // It changed in the moment between the check and the log
            $log('Refused', array($why[1], $say('order_changed')));
            return $result(false, $why[0], $why[1]);
        }
        if ($reserved) {
            return $result(true, 'reserved', $say('reserved'));
        }
        $to = (isset($payment['order_status']) && in_array((int)$payment['order_status'], $paid_statuses, true)) ? (int)$payment['order_status'] : self::ORDER_PROCESS;
        $this->orderStatus($to, $order_id);
        $this->paymentStatus(self::PAYMENT_SUCCESS, $order_id);
        return $result(true, 'paid', $say('paid'));
    }

    //=====[ Private ]=======================================

    /**
     * Log order status history with timestamp
     *
     * @param string $order_id
     * @param int $status_id
     * @return bool
     */
    private function _addHistory($order_id, $status_id, $initiator = '')
    {
        if (filter_var($status_id, FILTER_VALIDATE_INT, array("options" => array("min_range"=>1))) === false) {
            return false;
        }

        if (empty($initiator)) {
            if (defined('CC_IN_ADMIN') && CC_IN_ADMIN) {
                $initiator = 'S'; // Staff
            } elseif ($GLOBALS['user']->is() && (isset($_GET['_a']) && $_GET['_a'] == "vieworder") && isset($_GET['cancel'])) {
                $initiator = 'C'; // Customer
            } else {
                $initiator = 'G'; // Gateway
            }
        } elseif (!preg_match('/^[A-Z]$/', $initiator)) {
            return false;
        }

        if (!empty($order_id) && !empty($status_id)) {
            $record = array(
                'cart_order_id' => $order_id,
                'updated'  => time(),
                'status'  => $status_id,
                'initiator' => $initiator
            );
            return (bool)$GLOBALS['db']->insert('CubeCart_order_history', $record);
        }
        return false;
    }

    /**
     * Create gift certificate
     *
     * @param float $value
     * @param int $blocks
     * @param int $bsize
     * @param string $glue
     * @return bool
     */
    private function _createCertificate($value, $blocks = 5, $bsize = 4, $glue = '-')
    {
        // Create Certificate Code
        $length = ($blocks*$bsize)+($blocks-1);
        $seed = hash('whirlpool', time().rand().microtime());
        $code = '';
        for ($i = 1; $i <= $length; ++$i) {
            $code .= ($i%($bsize+1)) ? substr($seed, rand(0, strlen($seed)-1), 1) : trim($glue);
        }
        $gc = $GLOBALS['config']->get('gift_certs');
        ## Insert the Certificate Record
        $record = array(
            'cart_order_id'  => $this->_order_id,
            'discount_price' => $value,
            'code'    => strtoupper($code),
        );
        if (isset($gc['expires']) && (int)$gc['expires'] > 0) {
            $record['expires'] = date('Y-m-d', strtotime((int)$gc['expires'].' months'));
        }
        return (int)$GLOBALS['db']->insert('CubeCart_coupons', $record);
    }

    /**
     * Create digital download for order ready to be sent later
     *
     * @param int $product_id
     * @param string $order_inv_id
     * @return bool
     */
    private function _createDownload($product_id, $order_inv_id)
    {
        // Create a reference for a download
        $accesskey = bin2hex(random_bytes(16));

        $expire = ($GLOBALS['config']->get('config', 'download_expire')>0) ? time() + $GLOBALS['config']->get('config', 'download_expire') : 0;

        if (isset($this->_order_summary['customer_id']) && $this->_order_summary['customer_id']>0) {
            $customer_id = $this->_order_summary['customer_id'];
        } elseif (isset($GLOBALS['cart']->basket['customer']['customer_id']) && $GLOBALS['cart']->basket['customer']['customer_id'] > 0) {
            $customer_id = $GLOBALS['cart']->basket['customer']['customer_id'];
        } else {
            // The admin has no storefront user: an order made there for an unregistered customer has no customer id
            $customer_id = (isset($GLOBALS['user']) && is_object($GLOBALS['user'])) ? $GLOBALS['user']->getId() : 0;
        }
        $record		= array(
            'cart_order_id' => (isset($this->_order_summary['cart_order_id'])) ? $this->_order_summary['cart_order_id'] : $this->_order_id,
            'order_inv_id'	=> $order_inv_id,
            'customer_id' 	=> $customer_id,
            'product_id'	=> (int)$product_id,
            'expire'		=> $expire,
            'accesskey'		=> $accesskey,
        );
        return $GLOBALS['db']->insert('CubeCart_downloads', $record);
    }

    /**
     * Deliver digital download from _createDownload
     *
     * @param string $order_id
     * @param string $email
     * @return bool
     */
    private function _digitalDelivery($order_id, $email)
    {
        if (!empty($order_id) && !empty($email)) {
            if (($digital = $GLOBALS['db']->select('CubeCart_downloads', false, array('cart_order_id' => $order_id), false, false, false, false)) !== false) {
                $dkeys = array();
                $downloads = array();
                foreach ($digital as $offset => $download) {
                    // Get product name
                    $product = $GLOBALS['db']->select('CubeCart_order_inventory', array('name'), array('id' => $download['order_inv_id']));
                    // Set minimum expiry time (min 30 mins = 1800 seconds)
                    if (!$GLOBALS['config']->isEmpty('config', 'download_expire')) {
                        $validity_time = ($GLOBALS['config']->get('config', 'download_expire') > 1800) ? $GLOBALS['config']->get('config', 'download_expire') : 1800;
                        $expire = time() + $validity_time;
                    } else {
                        $expire = 0;
                    }
                    $GLOBALS['db']->update('CubeCart_downloads', array('expire' => $expire), array('digital_id' => $download['digital_id']));
                    $filemanager = new FileManager();
                    $data = $filemanager->getFileInfo($download['product_id']);
                    $dkeys[] = array(
                        'stream' => $data['stream'],
                        'accesskey' => $download['accesskey'],
                        'name'  => $product[0]['name'],
                        'expire'    => ($expire > 0) ? formatTime($expire, false, true) : $GLOBALS['language']->common['never']
                    );
                }

                $mailer = new Mailer();
                if ($this->_email_enabled && ($contents = $mailer->loadContent('cart.digital_download', $this->_order_summary['lang'], $this->_order_summary))) {
                    foreach ($dkeys as $dkey) {
                        $download['url']  = $GLOBALS['storeURL'].'/index.php?_a=download&s='.(string)$dkey['stream'].'&accesskey='.$dkey['accesskey'];
                        $download['stream']  = $dkey['stream'];
                        $download['name']  = $dkey['name'];
                        $download['expire'] = $dkey['expire'];
                        $downloads[] = $download;
                    }
                    $GLOBALS['smarty']->assign('DOWNLOADS', $downloads);
                    return $mailer->sendEmailAsync($email, $contents);
                }
            }
        }
        return false;
    }

    /**
     * Format concat string for order format trigger
     *
     * @param string $string
     * @return string
     */
    private function _formatConcat($string)
    {
        $text = $GLOBALS['db']->sqlSafe((string)$string, true);
        if (strstr($string, '%')) {
            return "DATE_FORMAT(NOW(), $text)";
        } else {
            return $text;
        }
    }

    /**
     * Is a saved order number format in the shape setOrderFormat() builds?
     *
     * @param string $concat_params
     * @return bool
     */
    private function _validConcat($concat_params)
    {
        $text = "(?:DATE_FORMAT\\(NOW\\(\\), '(?:[^'\\\\]|\\\\.)*'\\)|'(?:[^'\\\\]|\\\\.)*')";
        $number = "(?:LPAD\\(`id`\\+\\d+, \\d+, 0\\)|`id`\\+\\d+)";
        return (bool)preg_match('/^'.$text.', '.$number.', '.$text.'$/D', (string)$concat_params);
    }

    /**
     * Get order line items only
     *
     * @param string $order_id
     * @param bool $force_db
     * @return bool
     */
    private function _getInventory($order_id = null)
    {
        if (!is_null($order_id)) {
            if (($products = $GLOBALS['db']->select('CubeCart_order_inventory', false, array('cart_order_id' => $order_id), false, false, false, false)) !== false) {
                $this->_order_inventory = $products;
                return $this->_order_inventory;
            }
        }
        return false;
    }

    /**
     * Manage stock level for order inventory items
     *
     * @param int $status_id
     * @param string $order_id
     * @return bool
     */
    /**
     * Take or return stock for the line items on an order
     *
     * Deductions are conditional single statements. A line is claimed by moving
     * its own stock_updated flag from 0 to 1, then stock is taken only if enough
     * is still on hand. Either step matching no rows ends that line's attempt, so
     * two checkouts racing for the last unit cannot both succeed (#4224).
     *
     * Lines that are not stock tracked are skipped by the SELECTs below exactly as
     * they always were: a gift certificate, a product with stock control off, a
     * deleted product or a disabled option matrix row never reaches the guarded
     * write, and so is never mistaken for a shortfall.
     *
     * Shortfalls are recorded rather than thrown. The caller decides what to do
     * with them, because that depends on whether a customer is still present.
     *
     * @param int $status_id
     * @param string $order_id
     * @return bool
     */
    private function _manageStock($status_id, $order_id)
    {
        if($GLOBALS['config']->get('config', 'elasticsearch')=='1') {
            $es = new ElasticsearchHandler;
        }
        foreach ($GLOBALS['hooks']->load('class.order.manage_stock') as $hook) {
            include $hook;
        }

        $matrix_prod = array();
        $this->_stock_shortfall = array();
        $this->_stock_taken     = array();

        if (($items = $GLOBALS['db']->select('CubeCart_order_inventory', false, array('cart_order_id' => $order_id), false, false, false, false)) === false) {
            return false;
        }

        $stock_change_time = (int)$GLOBALS['config']->get('config', 'stock_change_time');
        // Stores that allow out of stock purchases sell below zero deliberately, so
        // for them the deduction stays atomic but is never refused.
        $refuse_short = !$GLOBALS['config']->get('config', 'basket_out_of_stock_purchase');
        // What the audit log shows against every line this pass moves.
        $note = sprintf($this->_stockLogPhrase('stock_log_status', 'Order status: %1$s'), $this->_statusName($status_id));

        foreach ($items as $item) {
            $quantity = (int)$item['quantity'];
            if ($quantity < 1) {
                continue;
            }

            // Find the row holding this line's stock. Matching neither means the
            // line is not stock tracked, and it is skipped as before.
            $table = false;
            $where = '';
            $matrix_id = null;
            if (!empty($item['options_identifier']) && $options_stock = $GLOBALS['db']->select('CubeCart_option_matrix', array('stock_level', 'matrix_id'), array('product_id' => (int)$item['product_id'], 'options_identifier' => $item['options_identifier'], 'status' => 1, 'use_stock' => 1), false, false, false, false)) {
                // Key the write on the primary key. The product/options pair the old
                // code used has no unique index, so it could span rows the SELECT
                // above never looked at.
                $table = 'CubeCart_option_matrix';
                $where = '`matrix_id` = '.(int)$options_stock[0]['matrix_id'];
                $matrix_id = (int)$options_stock[0]['matrix_id'];
                $matrix_prod[] = (int)$item['product_id'];
            } elseif ($GLOBALS['db']->select('CubeCart_inventory', array('stock_level'), array('product_id' => (int)$item['product_id'], 'use_stock_level' => 1), false, false, false, false) !== false) {
                $table = 'CubeCart_inventory';
                $where = '`product_id` = '.(int)$item['product_id'].' AND `use_stock_level` = 1';
            }
            if ($table === false) {
                continue;
            }

            $action = false;
            switch ($status_id) {
            case self::ORDER_PENDING:
                $action = ($stock_change_time === 2) ? 'take' : false;
                break;
            case self::ORDER_PROCESS:
                $action = ($stock_change_time === 1) ? 'take' : false;
                break;
            case self::ORDER_COMPLETE:
                $action = ($stock_change_time === 0) ? 'take' : false;
                break;
            case self::ORDER_DECLINED:
            case self::ORDER_FAILED:
                // Only option stock comes back on a declined or failed payment.
                // Traditional stock does not. That inconsistency predates this
                // change and is left as it was rather than altered here (#4258).
                $action = ($table === 'CubeCart_option_matrix') ? 'give' : false;
                break;
            case self::ORDER_CANCELLED:
                $action = 'give';
                break;
            }

            if ($action === 'take') {
                if (!$this->_stockClaim($item['id'], $order_id, 1)) {
                    // Already claimed, which means an earlier pass in this same
                    // request took it. Not a shortfall.
                    continue;
                }
                if ($this->_stockAdjust($table, $where, -$quantity, $refuse_short)) {
                    $this->_stock_taken[] = array(
                        'id'         => $item['id'],
                        'table'      => $table,
                        'where'      => $where,
                        'quantity'   => $quantity,
                        'product_id' => (int)$item['product_id'],
                        'matrix_id'  => $matrix_id,
                    );
                    $this->_stockLog($table, $where, (int)$item['product_id'], $matrix_id, -$quantity, $order_id, $note);
                } else {
                    $this->_stockClaim($item['id'], $order_id, 0);
                    $this->_stock_shortfall[] = array(
                        'name'       => $item['name'],
                        'product_id' => (int)$item['product_id'],
                        'quantity'   => $quantity,
                    );
                    continue;
                }
            } elseif ($action === 'give') {
                if (!$this->_stockClaim($item['id'], $order_id, 0)) {
                    // Nothing held against this line, so nothing to return.
                    continue;
                }
                if ($this->_stockAdjust($table, $where, $quantity, false)) {
                    $this->_stockLog($table, $where, (int)$item['product_id'], $matrix_id, $quantity, $order_id, $note);
                }
            } else {
                continue;
            }

            if (isset($es)) {
                $es->update($item['product_id'], 'stock_level');
            }
        }

        if ($GLOBALS['config']->get('config', 'update_main_stock')) {
            foreach (array_unique($matrix_prod) as $prod_id) {
                $this->_rollupMatrixStock((int)$prod_id, $order_id);
                if (isset($es)) {
                    $es->update($prod_id, 'stock_level');
                }
            }
        }

        return true;
    }

    /**
     * Claim or release an order line's stock deduction
     *
     * Moving stock_updated between 0 and 1 conditionally is what makes the whole
     * operation safe to repeat: placeOrder can reach _manageStock several times in
     * one request, and only the pass that wins this statement acts on the line.
     *
     * @param int $line_id
     * @param string $order_id
     * @param int $to 1 to claim, 0 to release
     * @return bool true when this call made the change
     */
    private function _stockClaim($line_id, $order_id, $to)
    {
        $GLOBALS['db']->misc(sprintf(
            "UPDATE `%sCubeCart_order_inventory` SET `stock_updated` = %d WHERE `id` = %d AND `cart_order_id` = '%s' AND `stock_updated` = %d;",
            $GLOBALS['config']->get('config', 'dbprefix'),
            (int)$to,
            (int)$line_id,
            $GLOBALS['db']->sqlSafe((string)$order_id),
            $to ? 0 : 1
        ), false);

        return ($GLOBALS['db']->statementErrno() === 0 && $GLOBALS['db']->statementAffected() === 1);
    }

    /**
     * Move a stock level by a relative amount in one statement
     *
     * The read, the test and the write are the same statement, so there is no
     * window for a concurrent checkout to interleave.
     *
     * @param string $table
     * @param string $where already-escaped key condition
     * @param int $change negative to take stock, positive to return it
     * @param bool $refuse_short refuse rather than go below zero
     * @return bool true when a row moved
     */
    private function _stockAdjust($table, $where, $change, $refuse_short)
    {
        $change = (int)$change;
        // COALESCE because CubeCart_inventory.stock_level is nullable. NULL - 1 is
        // NULL, so the row would match but never change value, and a zero row count
        // would be read as a shortfall on a legacy NULL row that simply has no stock.
        $guard  = ($refuse_short && $change < 0) ? ' AND COALESCE(`stock_level`, 0) >= '.abs($change) : '';

        $GLOBALS['db']->misc(sprintf(
            'UPDATE `%s%s` SET `stock_level` = COALESCE(`stock_level`, 0) %s %d WHERE %s%s;',
            $GLOBALS['config']->get('config', 'dbprefix'),
            $table,
            ($change < 0) ? '-' : '+',
            abs($change),
            $where,
            $guard
        ), false);

        $adjusted = ($GLOBALS['db']->statementErrno() === 0 && $GLOBALS['db']->statementAffected() > 0);

        // Stock just moved; Catalogue's per-request memo is now wrong.
        if ($adjusted && isset($GLOBALS['catalogue']) && is_object($GLOBALS['catalogue'])) {
            $GLOBALS['catalogue']->flushProductCache();
        }

        return $adjusted;
    }

    /**
     * Recalculate a product's main stock level from its option matrix
     *
     * One statement rather than a SELECT SUM followed by an absolute write, which
     * would otherwise clobber a concurrent deduction it never read.
     *
     * @param int $product_id
     */
    private function _rollupMatrixStock($product_id, $order_id = null)
    {
        // The rollup writes an absolute value, so the only way to log it as a
        // movement is to see the row either side.
        $where  = '`product_id` = '.(int)$product_id;
        $before = $this->_stockLevel('CubeCart_inventory', $where);

        $GLOBALS['db']->misc(sprintf(
            'UPDATE `%1$sCubeCart_inventory` SET `stock_level` = (SELECT COALESCE(SUM(`stock_level`), 0) FROM `%1$sCubeCart_option_matrix` WHERE `product_id` = %2$d AND `status` = 1 AND `use_stock` = 1) WHERE `product_id` = %2$d;',
            $GLOBALS['config']->get('config', 'dbprefix'),
            (int)$product_id
        ), false);

        // As _stockAdjust(): the level just changed under the memo.
        if (isset($GLOBALS['catalogue']) && is_object($GLOBALS['catalogue'])) {
            $GLOBALS['catalogue']->flushProductCache();
        }

        if ($before === null) {
            return;
        }
        $after = $this->_stockLevel('CubeCart_inventory', $where);
        if ($after !== null && $after !== $before) {
            StockLog::record((int)$product_id, null, $after - $before, $after, StockLog::SOURCE_ROLLUP, $order_id, $this->_stockLogPhrase('stock_log_rollup', 'Recalculated from the option matrix'));
        }
    }

    /**
     * Write one stock movement to the audit log
     *
     * The resulting level is read back rather than worked out from the change, so
     * the log reports what the row actually holds. The read only happens when the
     * merchant has the log switched on.
     *
     * @param string $table
     * @param string $where already-escaped key condition
     * @param int $product_id
     * @param int|null $matrix_id
     * @param int $change signed
     * @param string $order_id
     * @param string $note
     */
    private function _stockLog($table, $where, $product_id, $matrix_id, $change, $order_id, $note)
    {
        StockLog::record($product_id, $matrix_id, $change, $this->_stockLevel($table, $where), StockLog::SOURCE_ORDER, $order_id, $note);
    }

    /**
     * Read a stock level straight back after moving it
     *
     * @param string $table
     * @param string $where already-escaped key condition
     * @return int|null null when the row cannot be read
     */
    private function _stockLevel($table, $where)
    {
        $result = $GLOBALS['db']->misc(sprintf(
            'SELECT `stock_level` FROM `%s%s` WHERE %s LIMIT 1;',
            $GLOBALS['config']->get('config', 'dbprefix'),
            $table,
            $where
        ), false);

        return (is_array($result) && isset($result[0]['stock_level'])) ? (int)$result[0]['stock_level'] : null;
    }

    /**
     * Log wording, with a fallback for a language pack that predates the feature
     *
     * These run on the checkout path, so a missing key must not raise a warning
     * or hand sprintf() a null.
     *
     * @param string $key
     * @param string $fallback
     * @return string
     */
    private function _stockLogPhrase($key, $fallback)
    {
        return isset($GLOBALS['language']->orders[$key]) ? $GLOBALS['language']->orders[$key] : $fallback;
    }

    /**
     * Readable name for an order status
     *
     * @param int $status_id
     * @return string
     */
    private function _statusName($status_id)
    {
        $key = 'name_'.(int)$status_id;
        return isset($GLOBALS['language']->order_state[$key]) ? $GLOBALS['language']->order_state[$key] : $key;
    }

    /**
     * Did the last _manageStock() call fail to take stock for anything?
     *
     * @return array line items it could not take, empty when all was well
     */
    public function stockShortfall()
    {
        return $this->_stock_shortfall;
    }

    /**
     * Give back everything the last _manageStock() call took
     *
     * Only for the pre-payment abort. Once a customer has paid, the lines that did
     * come out of stock are theirs and stay deducted.
     *
     * @param string $order_id
     */
    private function _rollbackStock($order_id)
    {
        $matrix_prod = array();
        foreach ($this->_stock_taken as $taken) {
            if ($this->_stockClaim($taken['id'], $order_id, 0)) {
                if ($this->_stockAdjust($taken['table'], $taken['where'], $taken['quantity'], false)) {
                    $this->_stockLog($taken['table'], $taken['where'], $taken['product_id'], $taken['matrix_id'], $taken['quantity'], $order_id, $this->_stockLogPhrase('stock_log_rollback', 'Returned because the order could not be completed'));
                }
                if ($taken['table'] === 'CubeCart_option_matrix') {
                    $matrix_prod[] = $taken['product_id'];
                }
            }
        }
        if ($GLOBALS['config']->get('config', 'update_main_stock')) {
            foreach (array_unique($matrix_prod) as $prod_id) {
                $this->_rollupMatrixStock((int)$prod_id, $order_id);
            }
        }
        $this->_stock_taken = array();
    }

    /**
     * Record a stock shortfall
     *
     * With a customer still on the page they get the message and the order does not
     * proceed. Without one the order has already been paid for, so the shortfall is
     * written to the order and to the store error log for the merchant to act on;
     * refusing an order after the card has been charged helps nobody.
     *
     * @param string $order_id
     * @param bool $customer_present
     */
    private function _reportShortfall($order_id, $customer_present)
    {
        if (empty($this->_stock_shortfall)) {
            return;
        }

        $names = array();
        foreach ($this->_stock_shortfall as $short) {
            $names[] = $short['name'].' ('.$short['quantity'].')';
        }
        $summary = sprintf($GLOBALS['language']->orders['stock_shortfall'], implode(', ', $names));

        $this->addNote($order_id, $summary, false);

        if ($customer_present) {
            $GLOBALS['gui']->setError($GLOBALS['language']->checkout['stock_availability_changed']);
            foreach ($this->_stock_shortfall as $short) {
                $GLOBALS['gui']->setError(sprintf($GLOBALS['language']->checkout['error_item_not_available'], $short['name']));
            }
        } elseif (class_exists('Debug')) {
            Debug::writeSystemErrorLog('Order '.$order_id.': '.$summary);
        }

        $this->_stock_shortfall = array();
    }

    /**
     * Get list of admin email addresses to receive order notification
     *
     * @return string
     */
    private function _notifyAdmins()
    {
        if (($admins = $GLOBALS['db']->select('CubeCart_admin_users', array('email'), array('status' => 1, 'order_notify' => 1))) !== false) {
            ## Get their email addresses
            $list = array();
            foreach ($admins as $admin) {
                if (filter_var($admin['email'], FILTER_VALIDATE_EMAIL)) {
                    $list[] = $admin['email'];
                }
            }
            ## Add master email, while avoiding duplications
            $list = array_merge($list, array($GLOBALS['config']->get('config', 'email_address')));
            return implode(',', array_unique($list));
        } else {
            return $GLOBALS['config']->get('config', 'email_address');
        }
    }

    /**
     * Add product to order line items
     *
     * @param array $item
     * @param string $hash
     * @return array/false
     */
    private function _orderAddProduct($item, $hash = '')
    {
        // Add an item to the order - fetch the details from the database
        if (is_array($item)) {
            if (isset($item['certificate'])) {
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
                    'name'   => $method.' '.$GLOBALS['language']->catalogue['gift_certificate'],
                    'price'   => $item['certificate']['value'],
                    'product_code' => $gc['product_code'],
                    'digital'  => (bool)$item['digital'],
                    'tax_type'  => 0, // Gift certificates are MPV - no VAT at point of sale
                    'coupon_id'  => $this->_createCertificate($item['certificate']['value']),
                    'custom'  => serialize($item['certificate']),
                    'hash'   => $hash
                );
            } else {
                $product = $GLOBALS['catalogue']->getProductData($item['id'], 1, false, 10, 1, false, $item['options_identifier'] ?? '');
            }

            $record = array(
                'cart_order_id'  => $this->_order_id,
                'product_id'  => (int)$item['id'],
                'quantity'   => $item['quantity'],
                'cost_price'   => number_format((float)$item['cost_price'], 2, '.', ''),
                'price'    => (!isset($item['certificate'])) ? $item['total_price_each'] : $item['certificate']['value'],
                'tax' => $item['tax_each']['amount'],
                'tax_percent' => $item['tax_each']['tax_percent'],
                'product_code'  => (!empty($product['product_code'])) ? $product['product_code'] : $item['product_code'],
                'name'    => (!empty($product['name'])) ? $product['name'] : $item['name'],
                'digital'   => (!empty($product['digital']) || !empty($product['digital_path'])) ? 1 : 0,
                'custom'   => (isset($product['custom'])) ? $product['custom'] : null,
                'coupon_id'   => (isset($product['coupon_id'])) ? $product['coupon_id'] : 0,
                'hash'    => $hash,
                'options_identifier' => $item['options_identifier'] ?? '',
                'options_array' => serialize($item['options'] ?? array()),
                'product_options' => $this->serializeOptions($item['options'] ?? array(), $item['id'])
            );


            foreach ($GLOBALS['hooks']->load('class.order.products.add.pre') as $hook) {
                include $hook;
            }

            $insert_id = $GLOBALS['db']->insert('CubeCart_order_inventory', $record);

            // Taxes
            $tax_on = ($GLOBALS['config']->get('config', 'basket_tax_by_delivery')) ? 'delivery_address' : 'billing_address';
            $tax_state_id = is_numeric($this->_basket[$tax_on]['state_id']) ? $this->_basket[$tax_on]['state_id'] : getStateFormat($this->_basket[$tax_on]['state_id'], 'name', 'id');

            $tax_amount = ($record['price'] * $record['quantity']);
            // By this stage product prices will always be excluding tax!
            if (isset($tax_state_id)) {
                Tax::getInstance()->productTax($tax_amount, (int)$product['tax_type'], false, $tax_state_id);
            } else {
                Tax::getInstance()->productTax($tax_amount, (int)$product['tax_type'], false);
            }

            if ($record['digital'] && !isset($item['certificate'])) {
                // If digital, create a download code
                $this->_createDownload($item['id'], (int)$insert_id);
            }
            return $product;
        }
        return false;
    }

    /**
     * Update or insert order summary
     *
     * @param bool $update
     * @param bool $force_order
     * @param bool $suppress_email
     * @return nothing/false
     */
    private function _orderSummary($update = false, $force_order = false, $suppress_email = false)
    {
        // Populate the order summary table
        $userdata = $GLOBALS['user']->get();

        if (isset($userdata) && !empty($userdata)) {
            $customer_id = $userdata['customer_id'];
            $email   = $userdata['email'];
            $phone   = $userdata['phone'];
            $mobile    = $userdata['mobile'];
        } elseif (isset($this->_basket['customer'])) {
            $customer_id = $this->_basket['customer']['customer_id'];
            $email    = $this->_basket['customer']['email'];
            $phone    = $this->_basket['customer']['phone'];
            $mobile    = $this->_basket['customer']['mobile'];
        } else {
            // Erm, oops?
            if (!$force_order) {
                trigger_error('No customer information detected. Order summary was not built or inserted.', E_USER_WARNING);
                return false;
            }
        }
        // This will make life easier for some payment modules
        $this->_basket['billing_address']['email'] = $email;
        $this->_basket['billing_address']['phone'] = $phone;
        $GLOBALS['cart']->save();
        $currency = $GLOBALS['session']->get('currency', 'client');
        $record = array(
            ## Order Details
            'cart_order_id' => $this->_order_id,
            'order_date' => time(),
            'customer_id' => (int)$customer_id,
            'status'  => (int)$this->_basket['order_status'],
            # Prices
            'subtotal'  => $this->_basket['subtotal'],
            'discount'  => (isset($this->_basket['discount'])) ? $this->_basket['discount'] : 0,
            'discount_type' => (isset($this->_basket['discount_type'])) ? $this->_basket['discount_type'] : '',
            'total_tax'  => $this->_basket['total_tax'],
            'total'   => $this->_basket['total'],
            ## Shipping
            'ship_method' => $this->_basket['shipping']['name'] ?? '',
            'weight' => $this->_basket['weight'],
            'ship_product' => $this->_basket['shipping']['product'] ?? 0,
            'shipping'  => (($this->_basket['shipping']['value'] ?? 0)>0) ? $this->_basket['shipping']['value'] : '0.00',
            'shipping_tax'  => $this->_basket['shipping']['tax']['amount'] ?? 0,
            'shipping_tax_rate'  => $this->_basket['shipping']['tax']['tax_percent'] ?? 0,
            # Misc
            'phone'   => $phone,
            'mobile'   => $mobile,
            'email'   => $email,
            'customer_comments' => (isset($this->_basket['comments'])) ? $this->_basket['comments'] : null,
            ## Billing Details
            'first_name' => $this->_basket['billing_address']['first_name'],
            'last_name'  => $this->_basket['billing_address']['last_name'],
            'company_name' => $this->_basket['billing_address']['company_name'],
            'line1'   => $this->_basket['billing_address']['line1'],
            'line2'   => $this->_basket['billing_address']['line2'],
            'town'   => $this->_basket['billing_address']['town'],
            'state'   => $this->_basket['billing_address']['state_id'],
            'postcode'  => $this->_basket['billing_address']['postcode'],
            'country'  => $this->_basket['billing_address']['country_id'],
            'w3w'  => $this->_basket['billing_address']['w3w'],
            ## Delivery Details
            'first_name_d' => $this->_basket['delivery_address']['first_name'],
            'last_name_d' => $this->_basket['delivery_address']['last_name'],
            'company_name_d'=> $this->_basket['delivery_address']['company_name'],
            'line1_d'  => $this->_basket['delivery_address']['line1'],
            'line2_d'  => $this->_basket['delivery_address']['line2'],
            'town_d'  => $this->_basket['delivery_address']['town'],
            'state_d'  => $this->_basket['delivery_address']['state_id'],
            'postcode_d' => $this->_basket['delivery_address']['postcode'],
            'country_d'  => $this->_basket['delivery_address']['country_id'],
            'w3w_d'  => $this->_basket['delivery_address']['w3w'],
            // basket written separately via saveBasketBlob() — Database::sqlSafe()
            // calls stripslashes() which corrupts binary (gzcompress) content
            'lang'   => $GLOBALS['language']->current(),
            'ip_address' => get_ip_address(),
            'currency' => empty($currency) ? $GLOBALS['config']->get('config', 'default_currency') : $currency,
            'credit_used' => (isset($this->_basket['credit_used']) && $this->_basket['credit_used']>0) ? $this->_basket['credit_used'] : 0,
            'coupon_data' => (isset($this->_basket['coupons']) && is_array($this->_basket['coupons'])) ? json_encode($this->_basket['coupons']) : null
        );
        if(!empty($this->_basket['gateway'])) {
            $record['gateway'] = $this->_basket['gateway'];
        }

        if (($orderNotes = $GLOBALS['session']->get(null,'OrderNotes')) !== false) {
            foreach ($orderNotes as $note_source => $note_msg) {
                if ($this->addNote($this->_order_id, $note_source.':'.$note_msg)) {
                    $GLOBALS['session']->set($note_source,null,'OrderNotes');
                }
            }
        }

        foreach ($GLOBALS['hooks']->load('class.order.order_summary') as $hook) {
            include $hook;
        }

        if ($GLOBALS['db']->select('CubeCart_order_summary', array('cart_order_id'), array('cart_order_id' => $this->_order_id), false, false, false, false)) {
            $update = true;
        }

        if ($update) {
            // Update Summary
            $this->updateSummary($this->_basket['cart_order_id'], $record);
        } else {
            // Insert Summary
            if ($GLOBALS['db']->insert('CubeCart_order_summary', $record)) {
                $this->setOrderCustomID($this->_basket['cart_order_id']);
                $GLOBALS['user']->addOrder($customer_id);
            }
        }
        // Write basket blob via binary-safe path (see saveBasketBlob).
        self::saveBasketBlob($this->_basket['cart_order_id'], self::basketWrite($this->_basket, (int)$this->_basket['order_status']));
        // Add notes if credit has been used
        if($record['credit_used']>0) {
            $this->addNote($this->_basket['cart_order_id'], sprintf($GLOBALS['language']->orders['credit_note_usage'], Tax::getInstance()->priceFormat($record['credit_used'])));
        }
    }

    /**
     * Load an order's gateway so orderStatus() can call its optional processingEmail()
     *
     * Every gateway declares a class called Gateway, so only one can be loaded per
     * request, and a bulk status change covers orders from several gateways (#4737).
     * A gateway whose source never mentions processingEmail() is not loaded, which keeps
     * the one slot free for gateways that have it. Encoded files can't be read, so they
     * are loaded as before. If another gateway's class is already loaded, false is
     * returned and the caller sends the standard confirmation email.
     *
     * @param string $folder Gateway folder name
     * @return object|false
     */
    private function _processingEmailGateway($folder)
    {
        $file = CC_ROOT_DIR.'/modules/gateway/'.$folder.'/gateway.class.php';
        if (!is_file($file)) {
            return false;
        }
        if (!class_exists('Gateway', false)) {
            $source = (string)file_get_contents($file);
            $encoded = (stripos($source, 'ioncube') !== false || stripos($source, 'sg_load') !== false);
            if (!$encoded && stripos($source, 'processingEmail') === false) {
                return false;
            }
            require_once $file;
        }
        if (!class_exists('Gateway', false)) {
            return false;
        }
        $loaded = new ReflectionClass('Gateway');
        if (realpath((string)$loaded->getFileName()) !== realpath($file)) {
            return false;
        }
        return new Gateway($GLOBALS['config']->get($folder));
    }

    /**
     * Repurchase an existing order
     *
     * @param string $order_id
     * @return bool
     */
    private function _retrieveOrder($order_id)
    {
        foreach ($GLOBALS['hooks']->load('class.order.retrieveorder') as $hook) {
            include $hook;
        }
        // Retrieve one of the customer's own orders from the database, and put it back into the session
        $customer_id = (int)$GLOBALS['user']->getId();
        if (!empty($order_id) && $customer_id > 0) {
            // Fetch summary
            if (($summary = $GLOBALS['db']->select('CubeCart_order_summary', array('cart_order_id', 'basket', 'status', 'total'), array('cart_order_id' => (string)$order_id, 'customer_id' => $customer_id), false, 1, false, false)) !== false) {
                $basket = self::basketRead($summary[0]['basket']);
                if (is_array($basket) && !empty($basket)) {
                    $this->_basket = $basket;
                    $GLOBALS['cart']->save();
                    return true;
                }
                // No basket was kept, as for an order raised in the admin: it is paid as it stands (#2858)
                if (self::payable($summary[0])) {
                    httpredir('index.php?_a=pay&cart_order_id='.rawurlencode($summary[0]['cart_order_id']));
                }
            }
        }
        return false;
    }

    /**
     * Save customers billing/delivery address
     */
    private function _saveAddresses()
    {
        if (($addresses = $GLOBALS['user']->getAddresses()) !== false) {
            if (isset($_POST['delivery_address']) && is_numeric($_POST['delivery_address'])) {
                $selected = (int)$_POST['delivery_address'];
            } elseif (isset($this->_basket['delivery_address']) && isset($this->_basket['delivery_address']['address_id'])) {
                $selected = (is_array($this->_basket['delivery_address'])) ? (int)$this->_basket['delivery_address']['address_id'] : (int)$this->_basket['delivery_address'];
            } else {
                $selected = false;
            }
            foreach ($addresses as $address) {
                ## Billing address?
                if ($address['billing']) {
                    $this->_basket['billing_address'] = $address;
                }
                ## Delivery address
                if ($selected && (int)$selected === (int)$address['address_id'] || !$selected && $address['default']) {
                    $this->_basket['delivery_address'] = $address;
                }
            }
            ## Shipping lock enabled?
            if (!$GLOBALS['config']->get('config', 'basket_allow_non_invoice_address')) {
                $this->_basket['delivery_address'] = $this->_basket['billing_address'];
            }
        }
    }

    /**
     * Send gift certificate via email
     *
     * @param int $coupon_id
     * @param array $data
     * @return bool
     */
    private function _sendCoupon($coupon_id, $data)
    {
        if (!empty($coupon_id)) {
            if (($coupon = $GLOBALS['db']->select('CubeCart_coupons', false, array('coupon_id' => (int)$coupon_id, 'email_sent' => 0))) !== false) {
                $mailer = new Mailer();
                if (isset($data['value'])) {
                    $data['value'] = Tax::getInstance()->priceFormat($data['value']);
                }
                $data['storeURL']  = $GLOBALS['storeURL'];
                if (($content = $mailer->loadContent('cart.gift_certificate', $this->_order_summary['lang'], array_merge($this->_order_summary, $data, $coupon[0]))) !== false) {
                    if (($return = $mailer->sendEmail($data['email'], $content)) !== false) {
                        $GLOBALS['db']->update('CubeCart_coupons', array('email_sent' => 1), array('coupon_id' => (int)$coupon_id));
                    } else {
                        if (isset($mailer->ErrorInfo) && !empty($mailer->ErrorInfo)) {
                            trigger_error($mailer->ErrorInfo, E_USER_WARNING);
                            $GLOBALS['gui']->setError($GLOBALS['language']->catalogue['gc_failed'].' '.$GLOBALS['language']->catalogue['gc_specific_error'], true);
                        } else {
                            $GLOBALS['gui']->setError($GLOBALS['language']->catalogue['gc_failed'], true);
                        }
                    }
                    return $return;
                }
            }
        }
        return false;
    }

    /**
     * Auto cancel orders over x seconds of age
     */
    private function _tidyOrders()
    {
        $expire = $GLOBALS['config']->get('config', 'basket_order_expire');
        if (!empty($expire) && is_numeric($expire)) {
            $expire = time()-$expire;
            if (($orders = $GLOBALS['db']->select('CubeCart_order_summary', array('cart_order_id'), array('status' => 1, 'order_date' => '<'.$expire), false, false, false, false)) !== false) {
                foreach ($orders as $order) {
                    // Manage stock
                    $this->_manageStock(self::ORDER_CANCELLED, $order['cart_order_id']);
                    // Cancel the order
                    $GLOBALS['db']->update('CubeCart_order_summary', array('status' => self::ORDER_CANCELLED), array('cart_order_id' => $order['cart_order_id']));

                    $log = array(
                        'notes' => 'Order cancelled automatically as it has been left in a pending state longer than allowed. See &quot;Time (in seconds) before expiring pending orders&quot; in the &quot;Features&quot; tab of the stores settings to adjust or disable this time limit.',
                        'order_id' => $order['cart_order_id']
                    );
                    $this->logTransaction($log, true);
                    $this->_addHistory($order['cart_order_id'], self::ORDER_CANCELLED, 'E');
                }
            }
        }
    }

    /**
     * Update order inventory from basket changes
     *
     * @return bool
     */
    private function _updateOrder()
    {
        // Add new items to the order, as long as its only 'Pending'
        if (!isset($this->_basket['order_status']) || $this->_basket['order_status'] < self::ORDER_PROCESS) {
            $order_items = $GLOBALS['db']->select('CubeCart_order_inventory', array('id', 'digital', 'hash', 'quantity'), array('cart_order_id' => $this->_order_id), false, false, false, false);
            $digital = array();
            if ($order_items) {
                foreach ($order_items as $order_item) {
                    $stored_items[$order_item['hash']] = array(
                        'id'    => $order_item['id'],
                        'digital'   => $order_item['digital'],
                        'quantity'   => $order_item['quantity']
                    );
                    if ($order_item['digital']) {
                        $digital[] = $order_item['hash'];
                    }
                }
            }

            // Add products
            foreach ($this->_basket['contents'] as $hash => $item) {
                $basket_items[] = $hash;
                if (is_array($stored_items[$hash]) && $stored_items[$hash]['quantity']!==$item['quantity']) {
                    // A changed quantity can cross a quantity or group pricing tier, so the
                    // unit price must be rewritten too. Stored ex tax, as _orderAddProduct writes it.
                    $record = array('quantity' => $item['quantity'], 'tax' => ($item['tax_each'] !== false ? $item['tax_each']['amount'] : 0), 'price' => (!isset($item['certificate'])) ? $item['total_price_each'] : $item['certificate']['value']);
                    foreach ($GLOBALS['hooks']->load('class.order.products.update.pre') as $hook) include $hook;
                    $GLOBALS['db']->update('CubeCart_order_inventory', $record, array('id' => $stored_items[$hash]['id'], 'cart_order_id' => $this->_order_id));
                } elseif (!isset($stored_items[$hash])) {
                    $product = $this->_orderAddProduct($item, $hash);
                    $this->_basket['contents'][$hash] = (is_array($product)) ? array_merge($product, $item) : $item;
                }
            }
            ## Remove products
            foreach ($stored_items as $hash => $data) {
                if (!in_array($hash, $basket_items)) {
                    if (in_array($hash, $digital)) {
                        ## Remove digital download record
                        $GLOBALS['db']->delete('CubeCart_downloads', array('order_inv_id' => $data['id'], 'cart_order_id' => $this->_order_id));
                    }
                    ## Remove product order record
                    $GLOBALS['db']->delete('CubeCart_order_inventory', array('id' => $data['id'], 'cart_order_id' => $this->_order_id));
                }
            }
            return true;
        }
        return false;
    }
}
