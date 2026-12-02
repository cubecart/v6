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
$GLOBALS['main']->addTabControl($lang['settings']['release_notes'], 'general');
$GLOBALS['gui']->addBreadcrumb($lang['settings']['release_notes'], currentPage(array('node')), true);

$notes = <<<END
    <p>CubeCart 6.8.7 follows <a href="?_g=release_notes&amp;node=6.8.6">6.8.6</a>. It fixes three security vulnerabilities, one of them critical and already being used against stores, and brings forward bug fixes from 6.9.0. It updates the bundled Smarty, PHPMailer and Guzzle libraries to releases with current security fixes. <strong>Every store should upgrade now.</strong></p>
END;

$features = array(
    // Security fixes: critical
    'GHSA-86w8-pwv3-4vph' => 'A visitor can no longer place PHP objects in a session and run code on the server. Sessions are only ever read back as plain data',

    // Security fixes: high
    'GHSA-jfqc-r63w-28cp' => 'The storefront search sort can only name a plain column, closing an SQL injection through the sort field',

    // Security fixes: low
    'GHSA-q5mc-p7rv-945c' => 'Digital download access keys are random, so they can no longer be predicted',

    // Fixes and improvements
    '4744' => 'Smarty 4.6.0, PHPMailer 6.12.0 and Guzzle 7.16.3 with their current security fixes. The Elasticsearch client no longer ships its development packages, and PHPMailer is kept in one folder, classes/PHPMailer',
    '4761' => 'Settings saved in the admin, such as a payment extension\'s keys, are used by the storefront at once instead of up to a day later',
    '4762' => 'Switching an extension on or off, or changing its position or default, reaches the storefront at once, so a payment method switched off is no longer offered at checkout',
    '4763' => 'An extension\'s hooks are no longer added twice when they are installed during a storefront request',
    '4750' => 'A database statement that fails is reported as failed, and two submissions of one guest checkout arriving together no longer fail',
    '4736' => 'Product Options saves on stores with thousands of option values, and a form with more fields than the server allows explains why instead of showing a security alert',
    '4737' => 'Bulk change to Processing on the order list works when the orders use different payment gateways',
    '4733' => 'Searches with filters but no keywords, such as shop by manufacturer, return the matching products, with or without Elasticsearch',
    '4724' => 'Atrium: checkout shows the "email already in use" message instead of "Invalid"',
    '4747' => 'Atrium: Quick View and the manufacturer filter work with a name that has an apostrophe in it',
    '4759' => 'Atrium: the Add to basket button no longer runs into the next product in a narrow category grid'
);
$security = array_values(array_filter(array_keys($features), function ($id) { return strpos($id, 'GHSA-') === 0; }));
$page_content = $GLOBALS['main']->newFeatures($_GET['node'], $features, count($features) - count($security), $notes, $security);
