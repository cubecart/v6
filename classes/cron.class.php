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
class Cron
{
    public function updateExchangeRates($currency = '', $echo = true) {
        $output = array();
        $fx = array();
        $updated = 0;
        $source = 'ECB';
        $bank = (isset($GLOBALS['config']) && is_object($GLOBALS['config'])) ? strtolower(trim((string)$GLOBALS['config']->get('config', 'exchange_rate_bank'))) : '';
        if (!empty($bank)) {
            ## Official table of the central bank set in Store Settings > Currencies
            $source = 'central bank ('.$bank.')';
            if (($request = new Request('allratestoday.com', '/api/open/central-bank/'.rawurlencode($bank), 443, false, true, 10)) !== false) {
                $request->setMethod('get');
                $request->setSSL();
                if(defined('CC_IN_SETUP')) {
                    $request->skiplog(true);
                }
                $table = json_decode((string)$request->send(), true);
                if (is_array($table) && !empty($table['rates']) && is_array($table['rates'])) {
                    list($fx, $updated) = $this->_centralBankRates($table);
                }
            }
        } elseif (($request = new Request('www.ecb.europa.eu', '/stats/eurofxref/eurofxref-daily.xml')) !== false) {
            ## European Central Bank
            $request->setMethod('get');
            $request->setSSL();
            if(defined('CC_IN_SETUP')) {
                $request->skiplog(true);
            }
            $rates_xml = $request->send();

            if (!empty($rates_xml)) {
                try {
                    $xml  = new SimpleXMLElement($rates_xml);
                    foreach ($xml->Cube->Cube->Cube as $c) {
                        $rate = $c->attributes();
                        $fx[(string)$rate['currency']] = (float)$rate['rate'];
                    }
                    $fx['EUR'] = 1;
                    $updated = strtotime((string)$xml->Cube->Cube->attributes()->time);
                } catch (Exception $e) {
                    trigger_error($e->getMessage(), E_USER_WARNING);
                }
            }
        }
        if (!empty($fx)) {
            try {
                # Get the divisor
                if(empty($currency)) {
                    $currency = $GLOBALS['config']->get('config', 'default_currency');
                }
                $currency = strtoupper($currency);
                if (!isset($fx[$currency])) {
                    trigger_error('Default currency '.$currency.' is not available from the '.$source.' exchange rate feed.', E_USER_WARNING);
                    throw new Exception('Default currency '.$currency.' not in '.$source.' feed');
                }
                $base  = (1/$fx[$currency]);
                foreach ($fx as $code => $rate) {
                    $value = ($base/(1/$rate));
                    $output[] = array(
                        'currency' => $code,
                        'rate' => $value,
                        'time' => $updated
                    );
                    $GLOBALS['db']->update('CubeCart_currency', array('value' => $value, 'updated' => $updated), array('code' => $code), true);
                }
            } catch (Exception $e) {
                trigger_error($e->getMessage(), E_USER_WARNING);
            }
        }
        if($echo) {
            echo json_encode($output);
        } else {
            return $output;
        }
    }

    /**
     * Turn a central bank table into units of each currency per one unit of the
     * bank's home currency, the same shape as the ECB feed with EUR = 1.
     *
     * Rows are "1 base = value quote". The home currency is the code on every row.
     * A published middle rate is used, otherwise the mean of buy and sell.
     *
     * @param array $table
     * @return array array($fx, $updated)
     */
    private function _centralBankRates($table)
    {
        $counts = array();
        $rows = array();
        foreach ($table['rates'] as $row) {
            if (!isset($row['base'], $row['quote'], $row['type'], $row['value']) || (float)$row['value'] <= 0) {
                continue;
            }
            $base = strtoupper($row['base']);
            $quote = strtoupper($row['quote']);
            $rows[] = array($base, $quote, strtolower($row['type']), (float)$row['value']);
            $counts[$base] = isset($counts[$base]) ? $counts[$base] + 1 : 1;
            $counts[$quote] = isset($counts[$quote]) ? $counts[$quote] + 1 : 1;
        }
        if (empty($rows)) {
            return array(array(), 0);
        }
        arsort($counts);
        $home = key($counts);
        $mid = array();
        $buy_sell = array();
        foreach ($rows as $row) {
            list($base, $quote, $type, $value) = $row;
            if ($quote == $home && $base != $home) {
                $code = $base;
                $per_home = 1 / $value;
            } elseif ($base == $home && $quote != $home) {
                $code = $quote;
                $per_home = $value;
            } else {
                continue;
            }
            if (in_array($type, array('reference', 'middle', 'mid', 'official'))) {
                if (!isset($mid[$code])) {
                    $mid[$code] = $per_home;
                }
            } elseif (in_array($type, array('buy', 'sell'))) {
                $buy_sell[$code][$type] = $per_home;
            }
        }
        $fx = $mid;
        foreach ($buy_sell as $code => $pair) {
            if (!isset($fx[$code]) && isset($pair['buy'], $pair['sell'])) {
                $fx[$code] = ($pair['buy'] + $pair['sell']) / 2;
            }
        }
        $fx[$home] = 1;
        $updated = !empty($table['rate_date']) ? strtotime($table['rate_date']) : time();
        return array($fx, $updated);
    }
    public function clearCache() {
        return $GLOBALS['cache']->clear();
    }
    public function rebuildSitemap() {
        return $GLOBALS['seo']->sitemap() ? 'Sitemap rebuilt' : false;
    }
    public function runSnippets() {
        foreach ($GLOBALS['hooks']->load('cron') as $hook) {
            include $hook;
        }
    }

    /**
     * Send cart abandonment notification emails
     */
    public function sendAbandonmentEmails() {
        if (!$GLOBALS['config']->get('config', 'abandoned_cart_enabled')) {
            return 'Disabled';
        }

        // Use the default when unconfigured; clamp to the 1-hour floor when set
        // too low (admin's 30-minute setting shouldn't silently become 24 hours).
        $delay = (int)$GLOBALS['config']->get('config', 'abandoned_cart_delay');
        if ($delay <= 0) {
            $delay = 86400; // Default 24 hours
        } elseif ($delay < 3600) {
            $delay = 3600;
        }
        $cutoff = time() - $delay;

        $notify_cooldown = (int)$GLOBALS['config']->get('config', 'abandoned_cart_notify_cooldown');
        if ($notify_cooldown <= 0) {
            $notify_cooldown = 604800; // Default 7 days
        } elseif ($notify_cooldown < 3600) {
            $notify_cooldown = 3600;
        }
        $notify_cutoff = time() - $notify_cooldown;
        // Cap the lookback at the Pending auto-cancel horizon (basket_order_expire,
        // read by _tidyOrders in order.class.php). Beyond that, a Pending order will
        // already have been cancelled, so the recovery URL would land on a dead
        // checkout. Fall back to 7 days when the expiry isn't configured.
        $pending_expire = (int)$GLOBALS['config']->get('config', 'basket_order_expire');
        $max_age_cutoff = time() - ($pending_expire > 0 ? $pending_expire : 604800);

        // Drive off saved_cart so we catch both pre-checkout abandonment (no
        // order_summary row) and checkout abandonment (Pending order at gateway).
        // A Processing/Complete order at or after the cart last changed means the
        // cart is residue from that purchase, not a live basket. Anchor on the
        // cart, not the session: a repeat buyer's session keeps moving forward
        // while the order date does not, so a session-relative window would mail
        // them what they already bought (#4145). Legacy rows have `updated` = 0
        // and so are always suppressed, which fails safe.
        $pfx = $GLOBALS['config']->get('config', 'dbprefix');
        $query = "SELECT sc.customer_id, sc.basket, c.email, c.first_name, c.last_name, c.language, c.currency, c.country
            FROM `{$pfx}CubeCart_saved_cart` sc
            JOIN `{$pfx}CubeCart_customer` c ON sc.customer_id = c.customer_id
            WHERE c.abandon_optout = 0
              AND c.status = 1
              AND NOT EXISTS (
                SELECT 1 FROM `{$pfx}CubeCart_sessions` s
                WHERE s.customer_id = sc.customer_id AND s.session_last >= ".(int)$cutoff."
              )
              AND EXISTS (
                SELECT 1 FROM `{$pfx}CubeCart_sessions` s2
                WHERE s2.customer_id = sc.customer_id AND s2.session_last >= ".(int)$max_age_cutoff."
              )
              AND NOT EXISTS (
                SELECT 1 FROM `{$pfx}CubeCart_cart_abandonment` ca
                WHERE ca.customer_id = sc.customer_id AND ca.notified_at > '".date('Y-m-d H:i:s', $notify_cutoff)."'
              )
              AND NOT EXISTS (
                SELECT 1 FROM `{$pfx}CubeCart_order_summary` os
                WHERE os.customer_id = sc.customer_id
                  AND os.status IN (2, 3)
                  AND os.order_date >= sc.updated
              )";

        $results = $GLOBALS['db']->query($query);
        if (!$results) {
            return '0 emails sent';
        }

        $sent = 0;
        $mailer = Mailer::getInstance();
        $store_name = $GLOBALS['config']->get('config', 'store_name');

        // Look up configured discount coupon for abandoned cart emails
        $coupon_code = '';
        $coupon_description = '';
        $coupon_id = (int)$GLOBALS['config']->get('config', 'abandoned_cart_coupon');
        if ($coupon_id > 0) {
            $coupon_row = $GLOBALS['db']->select('CubeCart_coupons', array('code', 'discount_percent', 'discount_price'), "`coupon_id` = ".$coupon_id." AND `status` = 1 AND `archived` = 0 AND (`expires` = '0000-00-00' OR `expires` >= CURDATE())", false, 1, false, false);
            if ($coupon_row) {
                $coupon_code = $coupon_row[0]['code'];
                if ($coupon_row[0]['discount_percent'] > 0) {
                    $coupon_description = $coupon_row[0]['discount_percent'].'% off your order';
                } else {
                    $coupon_description = Tax::getInstance()->priceFormat($coupon_row[0]['discount_price']).' off your order';
                }
            }
        }

        $tax = Tax::getInstance();
        $default_currency = $GLOBALS['config']->get('config', 'default_currency');
        $store_country = (int)$GLOBALS['config']->get('config', 'store_country');
        $basket_tax_by_delivery = (bool)$GLOBALS['config']->get('config', 'basket_tax_by_delivery');

        // Snapshot tax/currency singleton state — per-customer overrides below
        // would otherwise leak into other cron tasks sharing the same process.
        $saved_currency_code = isset($tax->_currency_vars['code']) ? $tax->_currency_vars['code'] : $default_currency;
        $saved_tax_table = $tax->_tax_table;

        // Batch image lookup: one image_index query for all product_ids in a
        // recipient's basket, then one imagePath() per unique file_id (which
        // generates the cached thumbnail on demand).
        $batch_image_urls = function($product_ids) use ($pfx) {
            if (empty($product_ids)) {
                return array();
            }
            $ids = array_values(array_unique(array_map('intval', $product_ids)));
            if (empty($ids)) {
                return array();
            }
            $rows = $GLOBALS['db']->query("SELECT product_id, file_id FROM `{$pfx}CubeCart_image_index` WHERE product_id IN (".implode(',', $ids).") ORDER BY product_id, main_img DESC");
            $file_ids = array();
            if (is_array($rows)) {
                foreach ($rows as $r) {
                    $pid = (int)$r['product_id'];
                    if (!isset($file_ids[$pid])) {
                        $file_ids[$pid] = (int)$r['file_id'];
                    }
                }
            }
            $urls = array();
            foreach ($file_ids as $pid => $fid) {
                $url = Catalogue::getInstance()->imagePath($fid, 'thumbnail', 'url', false);
                $urls[$pid] = is_string($url) ? $url : '';
            }
            return $urls;
        };

        try {
        foreach ($results as $row) {
            $customer_id = (int)$row['customer_id'];

            // Prefer the Pending order's snapshot when one exists — that's what
            // the customer will resume. Fall back to saved_cart for pre-checkout.
            // Only a recent one: stores that never expire Pending orders keep years-old abandoned checkouts (#ISSUE).
            $pending = $GLOBALS['db']->select('CubeCart_order_summary', array('cart_order_id', 'currency', 'country', 'country_d'), '`customer_id` = '.$customer_id.' AND `status` = 1 AND `order_date` >= '.(int)$max_age_cutoff, array('order_date' => 'DESC'), 1, false, false);

            // Load currency + tax zone for this recipient. Prefer the Pending
            // order's stored values (customer will resume in that currency);
            // otherwise fall back to the customer record's preferences.
            if ($pending) {
                $cust_currency = !empty($pending[0]['currency']) ? $pending[0]['currency'] : $default_currency;
                $cust_country = (int)($basket_tax_by_delivery ? $pending[0]['country_d'] : $pending[0]['country']);
            } else {
                $cust_currency = !empty($row['currency']) ? $row['currency'] : $default_currency;
                $cust_country = (int)$row['country'];
            }
            if ($cust_country <= 0) {
                $cust_country = $store_country;
            }
            $tax->loadCurrencyVars($cust_currency);
            $tax->_tax_table = array();
            $tax->loadTaxes($cust_country);

            $products = array();
            $item_count = 0;

            // Try the Pending order's snapshot first; fall through to saved_cart
            // if there's no Pending row or its order_inventory is unexpectedly empty.
            $used_pending = false;
            if ($pending) {
                $items = $GLOBALS['db']->select('CubeCart_order_inventory', array('product_id', 'name', 'price', 'quantity', 'product_options'), array('cart_order_id' => $pending[0]['cart_order_id']), false, false, false, false);
                if ($items) {
                    $used_pending = true;
                    $product_ids = array();
                    foreach ($items as $item) {
                        $product_ids[] = (int)$item['product_id'];
                    }
                    $image_map = $batch_image_urls($product_ids);

                    foreach ($items as $item) {
                        $qty = (int)$item['quantity'];
                        $item_count += $qty;
                        $opts = Order::getInstance()->unSerializeOptions($item['product_options']);
                        $options_text = is_array($opts) ? implode(', ', array_filter(array_map('strval', $opts))) : '';
                        $pid = (int)$item['product_id'];
                        $products[] = array(
                            'name' => $item['name'],
                            'price' => $tax->priceFormat($item['price']),
                            'raw_price' => $item['price'],
                            'quantity' => $qty,
                            'options' => $options_text,
                            'image' => isset($image_map[$pid]) ? $image_map[$pid] : '',
                        );
                    }
                }
            }

            if (!$used_pending) {
                $contents = @unserialize($row['basket'], array('allowed_classes' => false));
                if (empty($contents) || !is_array($contents)) {
                    continue;
                }
                $product_ids = array();
                $value_ids = array();
                $cert_hashes = array();
                foreach ($contents as $hash => $item) {
                    if (!isset($item['id'])) {
                        continue;
                    }
                    if (isset($item['certificate'])) {
                        // Gift certificate items carry their own face value and
                        // customisation — the inventory row is just the SKU shell.
                        $cert_hashes[$hash] = true;
                        continue;
                    }
                    $product_ids[] = (int)$item['id'];
                    if (!empty($item['options']) && is_array($item['options'])) {
                        foreach ($item['options'] as $opt_val) {
                            if (is_numeric($opt_val)) {
                                $value_ids[] = (int)$opt_val;
                            }
                        }
                    }
                }
                if (empty($product_ids) && empty($cert_hashes)) {
                    continue;
                }

                $inv_map = array();
                $opt_map = array();
                $image_map = array();
                if (!empty($product_ids)) {
                    $product_ids = array_values(array_unique($product_ids));
                    $inv_rows = $GLOBALS['db']->query("SELECT product_id, name, price, sale_price FROM `{$pfx}CubeCart_inventory` WHERE product_id IN (".implode(',', $product_ids).")");
                    if (is_array($inv_rows)) {
                        foreach ($inv_rows as $r) {
                            $inv_map[(int)$r['product_id']] = $r;
                        }
                    }
                    if (!empty($value_ids)) {
                        $value_ids = array_values(array_unique($value_ids));
                        $opt_rows = $GLOBALS['db']->query("SELECT value_id, value_name FROM `{$pfx}CubeCart_option_value` WHERE value_id IN (".implode(',', $value_ids).")");
                        if (is_array($opt_rows)) {
                            foreach ($opt_rows as $r) {
                                $opt_map[(int)$r['value_id']] = $r['value_name'];
                            }
                        }
                    }
                    $image_map = $batch_image_urls($product_ids);
                }

                $gc_label = isset($GLOBALS['language']->catalogue['gift_certificate']) ? $GLOBALS['language']->catalogue['gift_certificate'] : 'Gift Certificate';

                foreach ($contents as $hash => $item) {
                    if (!isset($item['id'])) {
                        continue;
                    }
                    if (isset($cert_hashes[$hash])) {
                        $cert_value = isset($item['certificate']['value']) ? (float)$item['certificate']['value'] : 0;
                        $qty = isset($item['quantity']) ? (int)$item['quantity'] : 1;
                        $item_count += $qty;
                        $products[] = array(
                            'name' => sprintf('%s (%s)', $gc_label, $tax->priceFormat($cert_value)),
                            'price' => $tax->priceFormat($cert_value),
                            'raw_price' => $cert_value,
                            'quantity' => $qty,
                            'options' => '',
                            'image' => '',
                        );
                        continue;
                    }
                    if (!isset($inv_map[(int)$item['id']])) {
                        continue;
                    }
                    $p = $inv_map[(int)$item['id']];
                    $price = ($p['sale_price'] > 0 && $p['sale_price'] < $p['price']) ? $p['sale_price'] : $p['price'];
                    $qty = isset($item['quantity']) ? (int)$item['quantity'] : 1;
                    $item_count += $qty;

                    $opt_parts = array();
                    if (!empty($item['options']) && is_array($item['options'])) {
                        foreach ($item['options'] as $opt_val) {
                            $vid = (int)$opt_val;
                            if (isset($opt_map[$vid])) {
                                $opt_parts[] = $opt_map[$vid];
                            }
                        }
                    }

                    $pid = (int)$item['id'];
                    $products[] = array(
                        'name' => $p['name'],
                        'price' => $tax->priceFormat($price),
                        'raw_price' => $price,
                        'quantity' => $qty,
                        'options' => implode(', ', $opt_parts),
                        'image' => isset($image_map[$pid]) ? $image_map[$pid] : '',
                    );
                }
            }

            if (empty($products)) {
                continue;
            }

            $token = bin2hex(random_bytes(32));
            $expires = date('Y-m-d H:i:s', time() + 604800); // 7 days

            $recovery_link = $GLOBALS['storeURL'].'/index.php?_a=recover&token='.$token;
            $optout_link = $GLOBALS['storeURL'].'/index.php?_a=recover&action=optout&token='.$token;

            $data = array(
                'first_name' => $row['first_name'],
                'last_name' => $row['last_name'],
                'store_name' => $store_name,
                'item_count' => $item_count,
                'recovery_link' => $recovery_link,
                'optout_link' => $optout_link,
                'coupon_code' => $coupon_code,
                'coupon_description' => $coupon_description,
            );

            $GLOBALS['smarty']->assign('PRODUCTS', $products);

            $language = !empty($row['language']) ? $row['language'] : $GLOBALS['config']->get('config', 'default_language');
            $email_content = $mailer->loadContent('cart.abandoned', $language, $data);
            if (!$email_content || !$mailer->sendEmail($row['email'], $email_content)) {
                continue;
            }

            // Only record the notification after a successful send so a transient
            // mailer failure doesn't burn the cooldown window.
            $abandon_data = array(
                'customer_id' => $customer_id,
                'token' => $token,
                'notified_at' => date('Y-m-d H:i:s'),
                'expires_at' => $expires,
            );
            if (!empty($coupon_code)) {
                $abandon_data['coupon_code'] = $coupon_code;
            }
            $GLOBALS['db']->insert('CubeCart_cart_abandonment', $abandon_data);

            $sent++;
        }
        } finally {
            // Restore the tax/currency singleton state we mutated per-recipient.
            // try/finally so an exception in the loop doesn't leave the singleton
            // polluted for subsequent cron tasks in the same process.
            $tax->_tax_table = $saved_tax_table;
            $tax->loadCurrencyVars($saved_currency_code);
        }

        return $sent.' email(s) sent';
    }

    /**
     * Process queued newsletters in throttled batches.
     *
     * Picks the oldest queued/sending newsletter, sends up to per-tick or hourly-remaining
     * (whichever is smaller), and updates the cursor + sent_count. Resumable across ticks:
     * a half-finished newsletter just continues on the next run. Hourly throttle is
     * computed from CubeCart_newsletter_send_log so it covers everything sent in the last
     * 60 minutes regardless of which newsletter it belonged to.
     */
    public function processNewsletters() {
        // Defaults baked in. Override per-install via $glob in includes/global.inc.php
        // (see global.inc.php-dist for the documented example).
        $per_tick     = (int)$GLOBALS['config']->get('config', 'newsletter_per_tick');
        $hourly_limit = (int)$GLOBALS['config']->get('config', 'newsletter_hourly_limit');
        if ($per_tick     <= 0) { $per_tick     = 50;  }
        if ($hourly_limit <= 0) { $hourly_limit = 200; }
        $pfx = $GLOBALS['config']->get('config', 'dbprefix');

        // Prune old send-log rows opportunistically (only the last hour matters for throttling)
        $GLOBALS['db']->misc(sprintf("DELETE FROM `%sCubeCart_newsletter_send_log` WHERE `sent_at` < (NOW() - INTERVAL 7 DAY)", $pfx));

        // Pick the oldest queued/sending newsletter. One with a time to send at waits for it.
        $queued = $GLOBALS['db']->select('CubeCart_newsletter', false, "`status` IN (2, 3) AND (`send_at` = 0 OR `send_at` <= ".time().")", array('date_saved' => 'ASC'), 1, false, false);
        if (!$queued) {
            return 'Idle (no queued newsletters)';
        }
        $newsletter_id = (int)$queued[0]['newsletter_id'];

        // Hourly quota: count every outgoing email (newsletter + transactional) in the
        // last 60 minutes. Host SMTP caps don't distinguish between message types, so the
        // throttle has to consider everything the mailer has sent.
        $rows = $GLOBALS['db']->misc(sprintf("SELECT COUNT(*) AS c FROM `%sCubeCart_email_log` WHERE `date` >= (NOW() - INTERVAL 1 HOUR)", $pfx));
        $sent_last_hour = isset($rows[0]['c']) ? (int)$rows[0]['c'] : 0;
        $remaining_quota = $hourly_limit - $sent_last_hour;
        if ($remaining_quota <= 0) {
            return sprintf('Throttled — %d/%d sent in last hour', $sent_last_hour, $hourly_limit);
        }

        $batch = min($per_tick, $remaining_quota);
        $sent = Newsletter::getInstance()->processQueue($newsletter_id, $batch);
        if ($sent === false) {
            return sprintf('Newsletter %d: send failed', $newsletter_id);
        }
        return sprintf('Newsletter %d: sent %d (hourly used %d/%d)', $newsletter_id, $sent, $sent_last_hour + $sent, $hourly_limit);
    }

    /**
     * Ensure default cron tasks exist in the database
     */
    public static function ensureDefaults() {
        $defaults = array(
            array('method' => 'updateExchangeRates', 'label' => 'Update Exchange Rates', 'enabled' => 1, 'frequency' => 86400),
            array('method' => 'clearCache', 'label' => 'Clear Cache*', 'enabled' => 0, 'frequency' => 21600),
            array('method' => 'runSnippets', 'label' => 'Run Code Snippets / Hooks**', 'enabled' => 0, 'frequency' => 3600),
            array('method' => 'sendAbandonmentEmails', 'label' => 'Send Cart Abandonment Emails', 'enabled' => 0, 'frequency' => 3600),
            array('method' => 'rebuildSitemap', 'label' => 'Rebuild Sitemap', 'enabled' => 1, 'frequency' => 86400),
            array('method' => 'processNewsletters', 'label' => 'Process Newsletter Queue', 'enabled' => 1, 'frequency' => 600),
        );
        foreach ($defaults as $task) {
            $exists = $GLOBALS['db']->select('CubeCart_cron_tasks', 'id', array('method' => $task['method']), false, false, false, false);
            if (!$exists) {
                $GLOBALS['db']->insert('CubeCart_cron_tasks', $task);
            }
        }
    }

    /**
     * Per-task wall-clock budget. Each task gets a fresh allowance via set_time_limit()
     * so one slow job can't burn the whole cron window. Also acts as the staleness
     * threshold for the started_at lock — a task marked running for longer than this
     * is treated as crashed and may be re-claimed.
     */
    const TASK_TIMEOUT = 600;

    /**
     * Collect cron tasks contributed by plugins.
     *
     * A hook file adds to $tasks, keyed by the `method` value of its row in
     * CubeCart_cron_tasks:
     *
     *   $tasks['myPluginSync'] = array('My_Plugin', 'runSync');
     *
     * Toggle, frequency, locking and result capture then apply as for a core
     * task, which previously meant bolting everything onto "Run Code Snippets"
     * (#4177). Core methods win on a name clash so a plugin cannot shadow them.
     *
     * @return array  method name => callable
     */
    public function registeredTasks() {
        $tasks = array();
        foreach ($GLOBALS['hooks']->load('class.cron.tasks') as $hook) {
            include $hook;
        }
        foreach (array_keys($tasks) as $method) {
            if (method_exists($this, $method)) {
                unset($tasks[$method]);
            }
        }
        return $tasks;
    }

    /**
     * Unified cron entry point - runs all enabled tasks that are due
     */
    public function run() {
        $tasks = $GLOBALS['db']->select('CubeCart_cron_tasks', false, array('enabled' => 1), false, false, false, false);
        $output = array();
        $registered = $this->registeredTasks();
        if ($tasks) {
            $now = time();
            foreach ($tasks as $task) {
                $method = $task['method'];
                $callable = null;
                if (method_exists($this, $method)) {
                    $callable = array($this, $method);
                } elseif (isset($registered[$method]) && is_callable($registered[$method])) {
                    $callable = $registered[$method];
                } else {
                    // Skipping silently left an unrunnable row looking healthy.
                    $output[] = $task['label'] . ': skipped (no such task)';
                    continue;
                }

                // Concurrency guard: another invocation already claimed this task.
                // Stale locks (older than TASK_TIMEOUT) are treated as crashed and re-claimable.
                if (!empty($task['started_at'])) {
                    $age = $now - strtotime($task['started_at']);
                    if ($age >= 0 && $age < self::TASK_TIMEOUT) {
                        $output[] = $task['label'] . ': skipped (in progress since ' . $task['started_at'] . ')';
                        continue;
                    }
                }

                // Due check: cadence is keyed off last_run, which we now stamp at start
                // (not completion). A task that crashes still gets its last_run advanced,
                // so the dispatcher won't re-fire it every tick — it'll wait its full frequency.
                if (!empty($task['last_run']) && (int)$task['frequency'] > 0) {
                    if (($now - strtotime($task['last_run'])) < (int)$task['frequency']) {
                        $output[] = $task['label'] . ': skipped (not due)';
                        continue;
                    }
                }

                // Claim the task before invocation. Stamp last_run + started_at together;
                // last_run is the dispatcher cadence anchor, started_at is the running-lock.
                $start_str = date('Y-m-d H:i:s');
                $GLOBALS['db']->update('CubeCart_cron_tasks', array(
                    'last_run'   => $start_str,
                    'started_at' => $start_str,
                ), array('id' => $task['id']));

                @set_time_limit(self::TASK_TIMEOUT);

                try {
                    if ($method === 'updateExchangeRates') {
                        $ret = $this->$method('', false);
                    } else {
                        $ret = call_user_func($callable);
                    }
                    $result = is_string($ret) ? $ret : 'OK';
                } catch (Exception $e) {
                    $result = substr($e->getMessage(), 0, 255);
                } catch (Error $e) {
                    // A fatal in third-party code must not strand every later task's lock.
                    $result = substr($e->getMessage(), 0, 255);
                }

                $GLOBALS['db']->update('CubeCart_cron_tasks', array(
                    'last_completed' => date('Y-m-d H:i:s'),
                    'started_at'     => 'NULL',
                    'last_result'    => $result,
                ), array('id' => $task['id']));
                $output[] = $task['label'] . ': ' . $result;
            }
        }
        echo implode("\n", $output);
    }
}