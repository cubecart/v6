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
    <p>CubeCart 6.8.8 follows <a href="?_g=release_notes&amp;node=6.8.7">6.8.7</a>. It is a security release: it fixes 16 security vulnerabilities, two of them critical, and one of those is already being used against stores. It makes no other changes. <strong>Every store should upgrade now.</strong></p>

    <p><strong>After upgrading:</strong></p>
    <ul>
        <li>Everyone is logged out once, admins and customers. A signed-in customer gets their saved basket back when they log in again. A guest's basket is emptied.</li>
        <li>Change the password of every admin account, and set up two-factor authentication again where it is used, if your store was on 6.6.0 or later and you have any doubt about who has had access to it.</li>
        <li>Saving Store Settings needs edit permission for Settings. Staff with read access only can no longer save them.</li>
        <li>A paid order whose gift certificate or limited coupon no longer covers it is left as Pending, with a note on the order. Check the payment before you fulfil it.</li>
        <li>The file manager refuses more file names that a web server could run, including those ending .php7, .php8, .pht, .phtm, .phps and .ini, and names that start with a dot.</li>
        <li>Storefront skins and extensions are not changed by this release.</li>
    </ul>
END;

$features = array(
    // Security fixes: critical
    'GHSA-2xjc-rv98-5c45' => 'A visitor can no longer be given an administrator session without logging in. Session data is stored exactly as it was written, and data that does not read back starts an empty session',
    'GHSA-2vvv-g6xj-rg2p' => 'A customer\'s password can only be reset with the code that was emailed to them',

    // Security fixes: high
    'GHSA-6gwj-7wpc-g6qq' => 'An order can only be viewed without logging in by giving its exact order number and the exact email address it was placed with',
    'GHSA-87jq-qmg7-2hj3' => 'A coupon code and the shopper\'s email address are read as plain text when a per-customer limit is checked, closing an SQL injection at checkout',
    'GHSA-86gf-px33-jc6x' => 'A gift certificate or limited coupon can no longer be spent in full on several unpaid orders. A paid order takes only what it used, and a code that has been used up is removed from the basket before payment starts',
    'GHSA-qv5h-277c-6pjg' => 'The file manager\'s download link only serves files from the files and images/source folders',
    'GHSA-j55x-v5gg-gh99' => 'The file manager, file replace and the REST files resource share one list of refused file names, and the upload folders refuse to run the same names',
    'GHSA-qw34-p36j-qw3c' => 'The email log shows every subject as plain text, so a contact form message can no longer run script in the admin',

    // Security fixes: medium
    'GHSA-5fgg-272f-q65r' => 'The order number prefix and suffix are read as plain text, closing an SQL injection open to staff who can view Settings. A preview no longer saves anything',
    'GHSA-hwcc-6mvm-m37q' => 'The email test only uses the saved SMTP password with the saved server, port and username, and needs edit permission for Settings',
    'GHSA-hw6h-jxm5-gwh5' => 'A product review always waits for approval. It takes only the fields its form offers',
    'GHSA-r986-7rrg-373m' => 'Every use of a coupon is recorded, so a per-customer limit holds for every coupon a customer uses',
    'GHSA-46gx-572g-fphh' => 'A staff permission check passes only when every level it asks for is held',
    'GHSA-jrw6-g65w-r6fw' => 'An email template is only checked and saved for staff who may edit documents',

    // Security fixes: low
    'GHSA-f3h6-v6gh-82qg' => 'A coupon\'s per-customer limit is checked against the coupon\'s own code, however the code was typed',
    'GHSA-pg3p-f2gg-cq36' => 'A newsletter sign-up can only be confirmed with the code that was emailed',

    // Hardening
    'GHSA-4c85-57x7-h46q' => 'The sale listing checks its sort field in the same way as search'
);
$security = array_values(array_filter(array_keys($features), function ($id) { return strpos($id, 'GHSA-') === 0; }));
$page_content = $GLOBALS['main']->newFeatures($_GET['node'], $features, count($features) - count($security), $notes, $security);
