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
 * GUI controller
 */
class GUI
{

    /**
     * Bread crumbs
     *
     * @var array of strings
     */
    private $_breadcrumb = array();

    /**
     * Is useragent mobile or not
     *
     * @var bool
     */
    public $mobile   = false;

    /**
     * Product Images
     *
     * @var array
     */
    public $_product_images = array();

    /** @var bool Captcha solved on THIS request. Not persisted: each submission must solve again. */
    private $_recaptcha_confirmed = false;
    
    /**
     * Do we have any sale items?
     *
     * @var bool
     */
    private $_sale_items = false;

    /**
     * Current skin
     *
     * @var string
     */
    private $_skin   = '';
    /**
     * Current skin data
     *
     * @var array
     */
    private $_skin_data  = array();
    /**
     * Current available skins
     *
     * @var array
     */
    private $_skins   = array();
    /**
     * Current style
     *
     * @var string
     */
    private $_style   = '';
    /**
     * Template directory for smarty
     *
     * @var string
     */
    private $_logo   = '';
    /**
     * Document root relative path to the store logo
     *
     * @var string
     */
    private $_template_dir = '';
    /**
     * Postfix string for mobile config variables
     *
     * @var string
     */
    private $_skin_config_postfix = '';

    /**
     * Class instance
     *
     * @var instance
     */
    protected static $_instance;

    /**
     * Ceiling for the products per page setting. A category page builds every
     * product it lists, so an unbounded value is a slow page at best.
     */
    const MAX_ITEMS_PER_PAGE = 100;

    ##############################################

    final protected function __construct($admin = false)
    {
        $this->recaptchaValidate();

        //Get current skins
        $this->_skins = $this->listSkins();

        if (!$admin) {
            $this->_detectMobile();

            if ($GLOBALS['config']->get('config', 'skin_change')) {
                // Switch Skins
                if (isset($_POST['select_skin']) && !empty($_POST['select_skin']) && ($switch = $_POST['select_skin']) || isset($_GET['select_skin']) && !empty($_GET['select_skin']) && ($switch = $_GET['select_skin'])) {
                    list($skin, $style) = explode('|', $switch);
                    if (isset($this->_skins[$skin])) {
                        $GLOBALS['session']->set('skin', $skin, 'client');
                        $GLOBALS['session']->set('style', $style, 'client');
                    }
                    // Return to the pretty URL, as the language switch does. This runs before the SEO
                    // path is resolved, and currentPage() would rebuild the address from $_GET, which
                    // still holds select_skin, so the redirect pointed back at itself.
                    if (!empty($_GET['seo_path'])) {
                        $query = $_GET;
                        unset($query['select_skin'], $query['seo_path'], $query['token']);
                        $destination = $GLOBALS['storeURL'].'/'.ltrim(str_replace(array("\r", "\n"), '', (string)$_GET['seo_path']), '/');
                        if (!empty($query)) {
                            $destination .= '?'.http_build_query($query);
                        }
                    } else {
                        $destination = currentPage(array('select_skin'));
                    }
                    httpredir($destination);
                }
            }

            //Setup skin and style
            $this->_setSkin();
            $this->_setStyle();

            //Setup current skin data
            $this->_skin_data = $this->_skins[$this->_skin];

            // CSRF follows the skin serving this visitor, never the store-wide setting
            $csrf = $this->_skin_data['info']['csrf'] ? '1' : '0';
            $GLOBALS['config']->merge('config', 'csrf', $csrf);
            $GLOBALS['session']->set('csrf', $csrf);

            //Set smarty to the skin
            $GLOBALS['smarty']->template_dir = CC_ROOT_DIR.'/skins/'.$this->_skin.'/';
            $this->_template_dir = CC_ROOT_DIR.'/skins/'.$this->_skin.'/';

            //Give smarty the logo
            $this->_setLogo();
            if (empty($this->_logo)) {
                $this->rebuildLogos();
                $this->_setLogo();
            }
            if (empty($this->_logo)) {
                $this->_logo = $this->_getLogoDefault();
            }
            $GLOBALS['smarty']->assign('STORE_LOGO', !empty($this->_logo) ? CC_STORE_URL.'/'.$this->_logo : '');

            //CSS hooks
            /**
             * Append the $css array with paths to the CSS.
             * The store URL gets appended to the beginning
             * ie $css[] = 'skins/test/syles/style.css';
             */
            $css = array();
            foreach ($GLOBALS['hooks']->load('class.gui.css') as $hook) {
                include $hook;
            }
            $GLOBALS['smarty']->assign('CSS', $css);

            // <head> JS
            $head_js = array();
            foreach ($GLOBALS['hooks']->load('class.gui.head_js') as $hook) {
                include $hook;
            }
            $GLOBALS['smarty']->assign('HEAD_JS', $head_js);

            // <body> JS (Top)
            $body_js_top = array();
            foreach ($GLOBALS['hooks']->load('class.gui.body_js_top') as $hook) {
                include $hook;
            }
            // Set JS cookie to prove browser capability (bot protection)
            if (!isset($_COOKIE['cc_browser'])) {
                $ccb_path = $GLOBALS['session']->getCookiePath();
                $ccb_domain = $GLOBALS['session']->getCookieDomain();
                $ccb_domain_attr = !empty($ccb_domain) ? ';Domain='.$ccb_domain : '';
                $body_js_top[] = '<script>document.cookie="cc_browser=1;Path='.$ccb_path.$ccb_domain_attr.';SameSite=None;Secure;Max-Age=31536000";</script>';
            }
            $GLOBALS['smarty']->assign('BODY_JS_TOP', $body_js_top);

            // <body> JS
            $body_js = array();
            foreach ($GLOBALS['hooks']->load('class.gui.body_js') as $hook) {
                include $hook;
            }
            $GLOBALS['smarty']->assign('BODY_JS', $body_js);

            //Put in the javascripts
            $js = cc_glob('skins/'.$this->_skin.'/'.'{js,scripts}/*.js');
            foreach ($GLOBALS['hooks']->load('class.gui.javascripts') as $hook) {
                include $hook;
            }

            $GLOBALS['smarty']->assign('JS_SCRIPTS', $js);

            //Put in the live help
            if (($livehelp_plugins = $GLOBALS['db']->select('CubeCart_modules', array('folder'), array('module' => 'livehelp', 'status' => '1'))) !== false) {
                $livehelp_html = array();
                foreach ($livehelp_plugins as $plugin) {
                    $file_path = CC_ROOT_DIR.'/modules/livehelp/'.$plugin['folder'].'/livehelp.class.php';
                    if (file_exists($file_path)) {
                        if (!class_exists($plugin['folder'])) {
                            include $file_path;
                        }
                        $livehelp_plugin = new $plugin['folder']($GLOBALS['config']->get($plugin['folder']));
                        $livehelp_html[] = $livehelp_plugin->invocationHTML();
                    }
                }
                $GLOBALS['smarty']->assign('LIVE_HELP', implode("\r\n", $livehelp_html));
            }


            //Setup copyright
            $copyright = $GLOBALS['smarty']->fetch('string:'.stripslashes($GLOBALS['config']->get('config', 'store_copyright')));
            $GLOBALS['smarty']->assign('COPYRIGHT', $copyright);

        } else {
            $skin_folder = 'default';
            $admin_folder  = (!$GLOBALS['config']->isEmpty('config', 'adminFolder')) ? $GLOBALS['config']->get('config', 'adminFolder') : 'admin';
            $admin_file  = (!$GLOBALS['config']->isEmpty('config', 'adminFile')) ? $GLOBALS['config']->get('config', 'adminFile') : 'admin.php';
            $skin_root  = $admin_folder.'/'.'skins';
            if (strstr($skin_root, CC_ROOT_DIR)) {
                $skindir = $skin_root;
            } else {
                $skindir = CC_ROOT_DIR.'/'.$skin_root.'/'.$skin_folder.'/';
            }

            if (substr($skindir, -1) != '/' && substr($skindir, -1) != '\\') {
                $skindir .= '/';
            }

            // Assign global admin skin variables
            $skin_data['admin_folder']   = $admin_folder;
            $skin_data['admin_file']   = $admin_file;
            $skin_data['skin_folder']   = $skin_folder;
            $skin_data['clear_cache_link']   = currentPage(null, array('clear_cache' => 'true'));
            $skin_data['max_input_vars'] = (int)ini_get('max_input_vars');
            $GLOBALS['smarty']->assign('SKIN_VARS', $skin_data);
            $GLOBALS['smarty']->template_dir = $this->_template_dir = $skindir;
        }

        //Assign common GUI parts
        $GLOBALS['smarty']->assign('VAL_SELF', currentPage());
        $GLOBALS['smarty']->assign('STORE_URL', $GLOBALS['storeURL']);
        $GLOBALS['smarty']->assign('ROOT_PATH', $GLOBALS['rootRel']);
        $GLOBALS['smarty']->assign('CURRENT_PAGE', currentPage());
        define('SESSION_TOKEN', $GLOBALS['session']->getToken());
        $GLOBALS['smarty']->assign('SESSION_TOKEN', SESSION_TOKEN);
        $GLOBALS['smarty']->assign('CATALOGUE_MODE', $GLOBALS['config']->get('config', 'catalogue_mode'));
        $config = $GLOBALS['config']->get('config');
        $config['store_country_name'] = getCountryFormat($config['store_country']);
        $GLOBALS['smarty']->assign('CONFIG', $config);
        ## Version hash to refresh CSS on each version load (storeURL added to prevent possible version disclosure)
        $GLOBALS['smarty']->assign('VERSION_HASH', md5(CC_ROOT_DIR.CC_VERSION));
    }

    /**
     * Setup the instance (singleton)
     *
     * @param bool
     * @return GUI
     */
    public static function getInstance($admin = false)
    {
        if (!(self::$_instance instanceof self)) {
            self::$_instance = new self($admin);
        }

        return self::$_instance;
    }

    //=====[ Public ]=======================================

    /**
     * Add a breadcrumb
     *
     * @param string $name
     * @param array $url
     */
    public function addBreadcrumb($name, $url = array(), $replace = false)
    {
        if ($replace) {
            $this->_breadcrumb = array();
        }

        if (is_array($url) && !empty($url)) {
            $href = '?'.http_build_query($url);
        } else {
            if (empty($url)) {
                $url = array(
                    '_g' => $_GET['_g'],
                    'node' => (!empty($this->_breadcrumb) && isset($_GET['node'])) ? $_GET['node'] : 'index',
                );
                if (isset($_GET['mode'])) {
                    $url = array_merge($url, array('mode' => $_GET['mode']));
                }
                $href = '?'.http_build_query($url);
            } else {
                $href = $url;
            }
        }

        if (!empty($name)) {
            $this->_breadcrumb[] = array(
                'url' => $GLOBALS['seo']->SEOable($href),
                'title' => ucfirst(strip_tags(str_replace('_', ' ', $name)))
            );
            foreach ($GLOBALS['hooks']->load('class.gui.add_breadcrumb_post') as $hook) {
                include $hook;
            }
        }
    }

    /**
     * Change template location
     *
     * @param string $directory
     */
    public function changeTemplateDir($directory = '')
    {
        if (empty($directory)) {
            $GLOBALS['smarty']->template_dir = $this->_template_dir;
        } else {
            $GLOBALS['smarty']->template_dir = $directory;
        }
    }

    /**
     * Display output
     *
     * @param string $file
     */
    public function display($file)
    {
        $this->_setCanonical();
        $GLOBALS['debug']->stream_into_session = false;
        if ($GLOBALS['config']->get('config', 'csrf')=='1' || CC_IN_ADMIN) {
            // Read the token again: a login during this request rotates it after SESSION_TOKEN was defined
            $token = $GLOBALS['session']->getToken();
            $GLOBALS['smarty']->assign('SESSION_TOKEN', $token);
            die(preg_replace('#</form>#i', '<input type="hidden" name="token" class="cc_session_token" value="'.$token.'"></form>', $GLOBALS['smarty']->fetch($file)));
        } else {
            $GLOBALS['smarty']->display($file);
        }
    }

    /**
     * Display common GUI parts like the boxes
     *
     * @param bool $admin
     * @param array $url
     */
    public function displayCommon()
    {
        if (!CC_IN_ADMIN) {
            if (!isset($_GET['_a']) || $_GET['_a'] != 'template') {
                $this->_displayLanguageSwitch();
                $this->_displayCurrencySwitch();
                $this->_displaySessionBox();
                if (!isset($_GET['_a']) || !in_array($_GET['_a'], array('basket', 'cart', 'complete', 'checkout', 'confirm', 'gateway')) && !$GLOBALS['config']->get('config', 'catalogue_mode')) {
                    $this->displaySideBasket();
                }
            }
            $this->_displaySearchBox();
            $this->_displaySaleItems();
            $this->_displayMailingList();
            $this->_displayDocuments();
            $this->_displayRandomProduct();
            $this->_displayPopularProducts();
            $this->_displaySkinSelect();
            $this->_displaySocial();
            $this->_displayNavigation();
            /*! display common hooks */
            foreach ($GLOBALS['hooks']->load('class.gui.display') as $hook) {
                include $hook;
            }
            if (isset($display_html) && is_array($display_html)) {
                foreach ($display_html as $html) {
                    $GLOBALS['smarty']->assign($html['macro_name'], $html['html']);
                }
            }
            $GLOBALS['seo']->displayMetaData();
        }

        //Setup HTML lang
        $GLOBALS['smarty']->assign('HTML_LANG', $GLOBALS['language']->getLanguage());

        //Setup bread crumbs
        $GLOBALS['smarty']->assign('CRUMBS', $this->_breadcrumb);
        //Show any errors or warnings
        $this->_displayErrors();
        // Display admin tools
        $this->_displayAdminToolBar();
    }

    /**
     * Display / Generate Side Basket
     *
     * @return string/bool
     */
    public function displaySideBasket()
    {

        // Display the basket sidebar
        $basket_total = 0;
        $basket_items = 0;

        if (($contents = $GLOBALS['cart']->get()) !== false) {
            $gc = $GLOBALS['config']->get('gift_certs');
            $vars = array();
            $GLOBALS['seo']->primeItems('prod', array_column($contents, 'product_id'));
            foreach ($contents as $hash => $product) {
                $product['name_abbrev'] = (strlen($product['name']) >= 15) ? substr($product['name'], 0, 15).'&hellip;' : $product['name'];
                $product['total']  = $GLOBALS['tax']->priceFormat($product['price_display']);
                if (isset($gc['product_code']) && $product['product_code'] == $gc['product_code']) {
                    $product['link'] = $GLOBALS['seo']->buildURL('certificates');
                } else {
                    $product['link'] = $GLOBALS['seo']->buildURL('prod', $product['product_id']);
                }
                $product['image'] = $this->getProductImage($product['product_id']);
                $vars['contents'][$hash] = $product;
                $basket_total += $product['price_display'];
                $basket_items += $product['quantity'];
            }
            $GLOBALS['smarty']->assign('CONTENTS', array_reverse($vars['contents'], true));
            $GLOBALS['smarty']->assign('CART_ITEMS', $basket_items);
        }
        $GLOBALS['smarty']->assign('CART_TOTAL', isset($this->_total) ? Tax::getInstance()->priceFormat($this->_total) : $GLOBALS['tax']->priceFormat($basket_total));
        $button = array(
            'link'  => $GLOBALS['storeURL'].'/index.php?_a=basket',
            'text'  => $GLOBALS['language']->basket['view_basket']
        );
        $GLOBALS['smarty']->assign('BUTTON', $button);
        foreach ($GLOBALS['hooks']->load('class.gui.display_side_basket') as $hook) {
            include $hook;
        }
        $content = $GLOBALS['smarty']->fetch('templates/box.basket.php');
        $GLOBALS['smarty']->assign('SHOPPING_CART', $content);

        if (isset($_GET['_g']) && $_GET['_g'] == 'ajaxadd') {
            return $content;
        } else {
            return true;
        }
    }

    /**
     * Get current bread crumbs
     *
     * @return string/false
     */
    public function getBreadcrumbs()
    {
        return (!empty($this->_breadcrumb)) ? $this->_breadcrumb : false;
    }

    /**
     * Get custom template for module from default skin
     *
     * @param string $type
     * @param string $dirname
     * @param string $file_name
     * @return string
     */
    public function getCustomModuleSkin($type = 'gateway', $dirname = '', $file_name = '')
    {
        $root_path  = CC_ROOT_DIR.'/skins/'.$GLOBALS['config']->get('config', 'skin_folder').'/'.'templates/modules/'.$type.'/'.basename($dirname);
        return file_exists($root_path.'/'.$file_name) ? $root_path : $dirname.'/'.'skin';
    }

    /**
     * Get current logo
     *
     * @param bool $absolute
     * @param string $type
     * @return string
     */
    public function getLogo($absolute = false, $type = '')
    {
        if (!empty($type)) {
            $this->_setLogo($type);
        } elseif (empty($this->_logo)) {
            $this->_setLogo();
        }

        // An uninstalled skin leaves its logos entry pointing at a missing file.
        $logo = $this->_logo;
        if (empty($logo) || !file_exists(CC_ROOT_DIR.'/'.$logo)) {
            $logo = $this->_getLogoDefault();
        }

        return ($absolute) ? $GLOBALS['storeURL'].'/'.$logo : $logo;
    }

    /**
     * Get a product image
     *
     * @param int $product_id
     * @param string $mode
     *
     * @return image path/false
     */
    public function getProductImage($product_id = false, $mode = 'small', $path_type = 'url')
    {
        
        // If array take first key that exists (This is for backward compatibility to ensure old skins still work).
        if (is_array($mode)) {
            foreach ($mode as $mode_name) {
                if (isset($this->_skin_data['images'][$mode_name])) {
                    $mode = $mode_name;
                    break;
                }
            }
        }

        if (is_numeric($product_id)) {
            $this->_product_images[$product_id] = isset($this->_product_images[$product_id]) ? $this->_product_images[$product_id] : $GLOBALS['db']->select('CubeCart_image_index', false, array('product_id' => $product_id), array('main_img' => 'DESC'), 1);

            if ($this->_product_images[$product_id]) {
                return $GLOBALS['catalogue']->imagePath($this->_product_images[$product_id][0]['file_id'], $mode, $path_type);
            }
        }

        if (isset($this->_skin_data['images'][$mode])) {
            $default = $this->_skin_data['images'][$mode]['default'];
            
            if ($this->_style !== '' && $this->_skin_data['styles'][$this->_style]['images']) { // do we use a separate style folder for images?
                $files = cc_glob('skins/'.$this->_skin.'/'.'images/{common,'.$this->_style.'}/'.$default);
            } else {
                $files = glob('skins/'.$this->_skin.'/'.'images/'.$default);
            }
            if ($files) {
                //echo str_replace(array('//', '/'), '/', $files[0]);
                return $GLOBALS['catalogue']->imagePath(str_replace(array('//', '/'), '/', $files[0]), $mode);
            }
        }
        return false;
    }

    /**
     * Get current skin
     *
     * @return string
     */
    public function getSkin()
    {
        if (empty($this->_skin)) {
            $this->_setSkin();
        }
        return $this->_skin;
    }

    /**
     * Get current skin data
     *
     * @return array
     */
    public function getSkinData()
    {
        if ($this->_skin_data) {
            return $this->_skin_data;
        } else {
            //Setup skin and style
            $this->_setSkin();
            $this->_setStyle();

            //Setup current skin data
            return $this->_skin_data = $this->_skins[$this->_skin];
        }
    }

    /**
     * Get current style
     *
     * @return string
     */
    public function getStyle()
    {
        if (empty($this->_style)) {
            $this->_setStyle();
        }
        return $this->_style;
    }
    
    /**
     * Get number items per page
     *
     * @param string $list_id
     * @param string $page_key
     * @return int
     */
    /**
     * The products per page figure set in the store settings, bounded
     *
     * Zero when unset or unusable, so callers can treat that as "fall back to the
     * skin". Only the products listing has a setting behind it.
     *
     * @param string $list_id
     * @return int
     */
    public function configuredItemsPerPage($list_id = 'products')
    {
        if ($list_id !== 'products') {
            return 0;
        }
        $configured = $GLOBALS['config']->get('config', 'catalogue_products_per_page');
        if (!is_numeric($configured) || (int)$configured < 1) {
            return 0;
        }
        return min((int)$configured, self::MAX_ITEMS_PER_PAGE);
    }

    public function itemsPerPage($list_id = 'products', $page_key = 'perpage', $list_amount = 'default')
    {
        if (isset($_GET[$page_key]) && (int)$_GET[$page_key]>0) {
            return (int)$_GET[$page_key];
        }

        // Products per page set in the store settings wins over the skin's default,
        // so it survives a skin update instead of needing config.xml edited again
        // every time (#4195). Only the default is overridden: 'last' drives the
        // view all link and has to stay on the largest amount the skin offers.
        if ($list_amount === 'default' && ($configured = $this->configuredItemsPerPage($list_id)) > 0) {
            return $configured;
        }

        if (isset($this->_skin_data['layout'][$list_id]['perpage'])) {
            ksort($this->_skin_data['layout'][$list_id]['perpage'], SORT_NUMERIC);
            if($list_amount == 'default') {
                foreach ($this->_skin_data['layout'][$list_id]['perpage'] as $amount => $default) {
                    if ($default) return (int)$amount;
                }
            } else if ($list_amount == "last") {
                return (int)array_key_last($this->_skin_data['layout'][$list_id]['perpage']);
            } else if ($list_amount == "first") { // for some future reason
                return (int)array_key_first($this->_skin_data['layout'][$list_id]['perpage']);
            }
        }

        if (is_numeric($GLOBALS['config']->get('config', 'catalogue_products_per_page'))) {
            return $GLOBALS['config']->get('config', 'catalogue_products_per_page');
        } else { // Last ditch ..
            return 10;
        }
    }

    public function getSkinConfig($path = '', $foldername = '')
    {
        if (!empty($foldername)) {
            $path = CC_ROOT_DIR.'/skins/'.$foldername.'/config.xml';
        }
        if (!empty($path) && file_exists($path)) {
            $xml = file_get_contents($path, true);
            try {
                return new SimpleXMLElement($xml);
            } catch (Exception $e) {
                trigger_error($e->getMessage(), E_USER_WARNING);
                return false;
            }
        }
        return false;
    }

    /**
     * The settings a skin declares in the <settings> block of its config.xml.
     *
     * Returns the DEFINITIONS in document order, keyed by name, each:
     *   name type default label description options
     * `type` is one of bool|select|text|color and anything else is coerced to
     * text, so an unrecognised type can never render an uncontrolled field.
     *
     * The presence of at least one setting is what puts the config cog on the
     * skin's card in Manage Extensions (plugins.index.inc.php).
     *
     * @param string $skin  folder name; defaults to the active skin
     * @return array
     */
    public function getSkinSettingsSchema($skin = '')
    {
        $skin = !empty($skin) ? $skin : $this->_skin;
        if (empty($skin)) {
            return array();
        }

        $xml = $this->getSkinConfig('', $skin);
        if (!is_object($xml) || !isset($xml->settings)) {
            return array();
        }

        $schema = array();
        foreach ($xml->settings->children() as $node) {
            if ($node->getName() !== 'setting') {
                continue;
            }
            $name = (string)$node['name'];
            // The name becomes a config_key and a Smarty key, so keep it boring.
            if ($name === '' || !preg_match('/^[a-z0-9_]{1,64}$/i', $name)) {
                trigger_error(sprintf('Skin "%s" declares a setting with an unusable name and it was skipped.', $skin), E_USER_NOTICE);
                continue;
            }

            $type = strtolower((string)$node['type']);
            if (!in_array($type, array('bool', 'select', 'text', 'color', 'size'), true)) {
                $type = 'text';
            }

            $setting = array(
                'name'        => $name,
                'type'        => $type,
                'default'     => (string)$node['default'],
                'label'       => ((string)$node->label !== '') ? (string)$node->label : ucwords(str_replace('_', ' ', $name)),
                'description' => (string)$node->description,
                'options'     => array(),
            );

            if ($type === 'select' && isset($node->options)) {
                foreach ($node->options->children() as $option) {
                    $value = (string)$option['value'];
                    $setting['options'][] = array(
                        'value' => $value,
                        'label' => ((string)$option !== '') ? (string)$option : $value,
                    );
                }
            }
            // A select with no options would render an empty control that can
            // never satisfy its own default.
            if ($type === 'select' && empty($setting['options'])) {
                continue;
            }

            $schema[$name] = $setting;
        }

        return $schema;
    }

    /**
     * A skin's settings as VALUES: the XML defaults with the stored overrides
     * applied. Stored under config name "skin_<folder>", so two skins never
     * collide and neither can collide with a module of the same name.
     *
     * Keys absent from the schema are ignored rather than returned: a setting
     * removed from config.xml must stop reaching templates even while its row
     * is still in the config table.
     *
     * bool always comes back as a real boolean so {if $SKIN_SETTINGS.x} is safe;
     * "0" from the database is otherwise a truthy non-empty string in Smarty.
     *
     * @param string $skin  folder name; defaults to the active skin
     * @return array name => value
     */
    public function getSkinSettings($skin = '')
    {
        $skin = !empty($skin) ? $skin : $this->_skin;
        $schema = $this->getSkinSettingsSchema($skin);
        if (empty($schema)) {
            return array();
        }

        $settings = array();
        foreach ($schema as $name => $definition) {
            $settings[$name] = ($definition['type'] === 'bool')
                ? in_array(strtolower($definition['default']), array('1', 'true', 'yes', 'on'), true)
                : $definition['default'];
        }

        $stored = $GLOBALS['config']->get('skin_'.$skin);
        if (is_array($stored)) {
            foreach ($stored as $key => $value) {
                if (!isset($schema[$key])) {
                    continue;
                }
                $settings[$key] = ($schema[$key]['type'] === 'bool') ? (bool)(int)$value : (string)$value;
            }
        }

        foreach ($schema as $name => $definition) {
            if ($definition['type'] !== 'color') {
                continue;
            }
            /* Re-validate on the way OUT, not just on save. These values are
               interpolated into a <style> block, and a row edited straight in
               the database would otherwise be a CSS injection. Anything that is
               not #rrggbb becomes empty, which every caller already treats as
               "no override". */
            if (!preg_match('/^#[0-9a-f]{6}$/i', (string)$settings[$name])) {
                $settings[$name] = '';
            }
            /* Companion key for any colour: the text colour that stays legible
               on it. Buttons painted in a merchant's pale brand colour would
               otherwise keep white labels and become unreadable. */
            $settings[$name.'_fg'] = self::readableTextOn($settings[$name]);
        }

        // Sizes go into a style attribute, so re-validate these on the way out too.
        foreach ($schema as $name => $definition) {
            if ($definition['type'] === 'size') {
                $settings[$name] = self::cssSize($settings[$name]);
            }
        }

        return $settings;
    }

    /**
     * Normalise a skin setting length to "120px" or "50%"
     *
     * A bare number is taken as pixels and percentages are capped at 100.
     * Anything else returns empty, which callers treat as "not set".
     *
     * @param string $value
     * @return string
     */
    public static function cssSize($value)
    {
        $value = strtolower(str_replace(' ', '', trim((string)$value)));
        if (preg_match('/^\d{1,4}(\.\d{1,2})?$/', $value)) {
            $value .= 'px';
        }
        if (!preg_match('/^(\d{1,4}(?:\.\d{1,2})?)(px|%)$/', $value, $match) || (float)$match[1] <= 0) {
            return '';
        }
        if ($match[2] === '%' && (float)$match[1] > 100) {
            return '100%';
        }
        return ((float)$match[1] + 0).$match[2];
    }

    /**
     * Black or white, whichever reads better on the given #rrggbb.
     *
     * WCAG relative luminance, so the decision matches the contrast a checker
     * would measure rather than a naive average of the channels. Returns white
     * for an empty or unusable value, which is what the skin's own dark brand
     * colour wants.
     *
     * @param string $hex
     * @return string  a CSS colour
     */
    public static function readableTextOn($hex)
    {
        if (!preg_match('/^#([0-9a-f]{6})$/i', (string)$hex, $match)) {
            return '#ffffff';
        }
        $channels = array();
        foreach (str_split($match[1], 2) as $pair) {
            $value = hexdec($pair) / 255;
            $channels[] = ($value <= 0.03928) ? $value / 12.92 : pow(($value + 0.055) / 1.055, 2.4);
        }
        $luminance = 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];

        // Contrast against white vs against black, whichever is greater.
        return ((1.05 / ($luminance + 0.05)) >= (($luminance + 0.05) / 0.05)) ? '#ffffff' : '#111318';
    }

    /**
     * Get the currently available skins
     *
     * @return array of skin data
     */
    public function listSkins()
    {
        if ($skins = ($GLOBALS['cache']->read('info.skins.list'))?:array()) {
            return $skins;
        } else {
            $skins = array();
            foreach (glob(CC_ROOT_DIR.'/skins/*/config.xml') as $data_file) {
                $data = $this->getSkinConfig($data_file);
                                
                if ($data) {
                    $skins[(string)$data->info->{'name'}]['info'] = array(
                        'name'   	=> (string)$data->info->{'name'},
                        'display'  	=> (string)$data->info->{'display'},
                        'version'  	=> (string)$data->info->{'version'},
                        'compatible'=> array(
                            'min' => (string)$data->info->{'minVersion'},
                            'max' => (string)$data->info->{'maxVersion'},
                        ),
                        'creator'  	=> (string)$data->info->{'creator'},
                        'homepage'  => (string)$data->info->{'homepage'},
                        'mobile'  	=> ((string)$data->info->{'mobile'}=='true') ? true : false,
                        'responsive' => ((string)$data->info->{'responsive'}=='true') ? true : false,
                        'csrf' => ((string)$data->info->{'csrf'}=='true') ? true : false,
                        'newsletter_recaptcha' => ((string)$data->info->{'newsletter_recaptcha'}=='true') ? true : false,
                        'gravatar_ajax' => ((string)$data->info->{'gravatar_ajax'}=='true') ? true : false
                    );
            
                    if (is_object($data->layout)) {
                        foreach ($data->layout as $layout) {
                            foreach ($layout as $section => $v) {
                                if (is_object($v)) {
                                    foreach ($v->perpage as $attribs) {
                                        $skins[(string)$data->info->{'name'}]['layout'][(string)$section]['perpage'][(string)$attribs['amount']] = (bool)$attribs->attributes()->{'default'};
                                    }
                                }
                            }
                        }
                    }
                    // Substyles
                    if ($data->styles) {
                        $i = 0;
                        foreach ($data->styles->style as $style) {
                            $name = (string)$style->{'directory'};
                            $record = array(
                                'name'   => (string)$style->{'name'},
                                'description' => (string)$style->{'description'},
                                'directory'  => $name,
                                'images'  => (bool)($style->attributes()->{'images'} == 'true'),
                                'default'  => (bool)($style->attributes()->{'default'} == 'true'),
                            );
                            $skins[(string)$data->info->{'name'}]['styles'][$name] = $record;
                            $i++;
                        }
                    }
                    // Image sizes
                    if ($data->images) {
                        foreach ($data->images->image as $key => $image) {
                            $attrib = $image->attributes();
                            $skins[(string)$data->info->{'name'}]['images'][(string)$attrib->{'reference'}] = array(
                                'maximum' => (int)$attrib->{'maximum'},
                                'quality' => (int)$attrib->{'quality'},
                                'default' => (string)$attrib->default,
                            );
                        }
                    }
                }
                foreach ($GLOBALS['hooks']->load('class.gui.skin_data') as $hook) {
                    include $hook;
                }
            }
            
            if (isset($skins)) {
                $GLOBALS['cache']->write($skins, 'info.skins.list');
            }

            return $skins;
        }

        return false;
    }
    

    /**
     * Get page splits
     *
     * @param string $list_id
     * @param string $page_key
     * @return int
     */
    public function perPageSplits($list_id = 'products', $page_key = 'perpage')
    {
        if (!isset($this->_skin_data['layout'][$list_id]['perpage'])) {
            return false;
        }

        // Mark whatever the listing is actually using, rather than the skin's own
        // default: the store setting can override that (#4195), and the selector
        // saying 12 while the page shows 2 is worse than not offering the choice.
        $current = (isset($_GET[$page_key]) && (int)$_GET[$page_key] > 0)
            ? (int)$_GET[$page_key]
            : (int)$this->itemsPerPage($list_id, $page_key);

        $amounts = array();
        foreach (array_keys($this->_skin_data['layout'][$list_id]['perpage']) as $amount) {
            $amounts[] = (int)$amount;
        }
        // The store's own figure is a permanent entry, not just one while it happens
        // to be in use. Injecting only the current value dropped it from the list the
        // moment a shopper picked something else, stranding them with no way back.
        foreach (array($this->configuredItemsPerPage($list_id), $current) as $extra) {
            if ($extra > 0 && !in_array($extra, $amounts, true)) {
                $amounts[] = $extra;
            }
        }
        sort($amounts, SORT_NUMERIC);

        $page_splits = array();
        foreach ($amounts as $amount) {
            $page_splits[] = array(
                'selected' => ($amount === $current),
                'url'      => currentPage(null, array($page_key => $amount)),
                'amount'   => $amount,
            );
        }
        return $page_splits;
    }

    /**
     * Do we require Recaptcha check?
     */
    public function recaptchaRequired()
    {
        if ($GLOBALS['config']->get('config', 'recaptcha') && !$this->_recaptcha_confirmed) {
            $GLOBALS['smarty']->assign('RECAPTCHA', $GLOBALS['config']->get('config', 'recaptcha'));
            return true;
        }
        return false;
    }

    /**
     * Validate recaptcha response
     */
    public function recaptchaValidate()
    {
        if ($this->recaptchaRequired()) {
            $recaptcha['error'] = null;
            $recaptcha['confirmed'] = false;
            if($GLOBALS['config']->get('config', 'recaptcha')=='5') {
                if (empty($_POST['cf-turnstile-response'])) {
                    $recaptcha['error'] = $GLOBALS['language']->form['verify_human_fail'];
                } else {
                    $data = array(
                        'secret' => $GLOBALS['config']->get('config', 'recaptcha_secret_key'),
                        'response' => $_POST['cf-turnstile-response']
                    );
                    $request = new Request('challenges.cloudflare.com', '/turnstile/v0/siteverify');
                    $request->setMethod('post');
                    $request->cache(false);
                    $request->setSSL();
                    $request->setData($data);

                    $response = $request->send();
                    
                    $result = json_decode($response);
                    if ($result->success) {
                        $recaptcha['confirmed'] = true;
                    } else {
                        $recaptcha['error'] = $GLOBALS['language']->form['verify_human_fail'];
                    }
                }
            } elseif($GLOBALS['config']->get('config', 'recaptcha')=='4') {
                if (empty($_POST['h-captcha-response'])) {
                    $recaptcha['error'] = $GLOBALS['language']->form['verify_human_fail'];
                } else {
                    $data = array(
                        'secret' => $GLOBALS['config']->get('config', 'recaptcha_secret_key'),
                        'response' => $_POST['h-captcha-response']
                    );
                    $request = new Request('hcaptcha.com', '/siteverify');
                    $request->setMethod('get');
                    $request->cache(false);
                    $request->setSSL();
                    $request->setData($data);

                    $response = $request->send();
                    $result = json_decode($response);

                    if ($result->success) {
                        $recaptcha['confirmed'] = true;
                    } else {
                        $recaptcha['error'] = $GLOBALS['language']->form['verify_human_fail'];
                    }
                }
            } else {
                if (empty($_POST['g-recaptcha-response'])) {
                    $recaptcha['error'] = $GLOBALS['language']->form['verify_human_fail'];
                } else {
                    $data = array(
                        'secret' => $GLOBALS['config']->get('config', 'recaptcha_secret_key'),
                        'response' => $_POST['g-recaptcha-response'],
                        'remoteip' => get_ip_address()
                    );
                    $request = new Request('www.google.com', '/recaptcha/api/siteverify');
                    $request->setMethod('get');
                    $request->cache(false);
                    $request->setSSL();
                    $request->setData($data);

                    $response = $request->send();
                    $result = json_decode($response);
                    
                    if ($result->success) {
                        $recaptcha['confirmed'] = true;
                    } else {
                        $recaptcha['error'] = $GLOBALS['language']->form['verify_human_fail'];
                    }
                }
            }
            $GLOBALS['session']->set('', $recaptcha, 'recaptcha');
            $this->_recaptcha_confirmed = !empty($recaptcha['confirmed']);
        } elseif (!$GLOBALS['session']->get('confirmed', 'recaptcha')) {
            $GLOBALS['session']->delete('', 'recaptcha');
        }
    }

    /**
     * Rebuild logo
     */
    public function rebuildLogos()
    {
        $custom = array();
        if ($logos = $GLOBALS['db']->select('CubeCart_logo', false, array('status' => 1))) {
            foreach ($logos as $logo) {
                $skin = (!empty($logo['skin'])) ? $logo['skin'] : 'all';
                $style = (!empty($logo['style'])) ? $logo['style'] : 'all';
                $custom[$skin][$style] = $logo['filename'];
            }
        }

        $skins = glob(CC_ROOT_DIR.'/skins/*/config.xml');

        /* Add logos for extra templates */
        $extra_templates = array('emails', 'invoices');

        $default = array();
        if ($skins) {
            foreach ($skins as $skin) {
                $xml = $this->getSkinConfig($skin);
                if (isset($xml->styles)) {
                    ## List substyles
                    foreach ($xml->styles->style as $style) {
                        $default[(string)$xml->info->name][(string)$style->directory] = ((string)$style->attributes()->images == 'true') ? true : false;
                    }
                } else {
                    ## Only one style here
                    $default[(string)$xml->info->name] = true;
                }
            }
        }

        $logo_config = array();
        foreach ($default as $skin => $data) {
            if (is_array($data)) {
                ## Has substyles
                foreach ($data as $style => $value) {
                    ## Priority: exact match > skin-wide > all-skins+style > all-skins+all-styles > default
                    if (isset($custom[$skin][$style])) {
                        $target = 'images/logos/'.$custom[$skin][$style];
                    } elseif (isset($custom[$skin]['all'])) {
                        $target = 'images/logos/'.$custom[$skin]['all'];
                    } elseif (isset($custom['all'][$style])) {
                        $target = 'images/logos/'.$custom['all'][$style];
                    } elseif (isset($custom['all']['all'])) {
                        $target = 'images/logos/'.$custom['all']['all'];
                    } else {
                        $target = $this->_getLogoDefault($skin, $style);
                    }
                    $logo_config[$skin.$style] = $target;
                }
            } else {
                ## Basic skin with no substyles
                if (isset($custom[$skin]['all'])) {
                    $target = 'images/logos/'.$custom[$skin]['all'];
                } elseif (isset($custom['all']['all'])) {
                    $target = 'images/logos/'.$custom['all']['all'];
                } else {
                    $target = $this->_getLogoDefault($skin);
                }
                $logo_config[$skin] = $target;
            }
        }

        foreach ($extra_templates as $type) {
            if (isset($custom[$type]['all'])) {
                ## Custom logo assigned to this template type
                $target = 'images/logos/'.$custom[$type]['all'];
            } elseif (isset($custom['all']['all'])) {
                ## Use the 'All Skins' logo
                $target = 'images/logos/'.$custom['all']['all'];
            } elseif (!empty($logo_config)) {
                // The active skin, not whichever sorts first.
                $active = $GLOBALS['config']->get('config', 'skin_folder').$GLOBALS['config']->get('config', 'skin_style');
                $target = isset($logo_config[$active]) ? $logo_config[$active] : reset($logo_config);
            } else {
                ## Last resort: look for default logo
                $target = $this->_getLogoDefault();
            }
            $logo_config[$type] = $target;
        }
        $GLOBALS['config']->set('logos', false, $logo_config, true);
    }

    /**
     * Set an error message
     *
     * @param string $message
     * @param bool admin_only
     */
    public function setError($message = null, $admin_only = false)
    {
        if ($admin_only && !ADMIN_CP) {
            return false;
        }
        $this->_errorMessage('error', $message);
    }

    /**
     * Set a notification message
     *
     * @param string $message
     * @param bool admin_only
     */
    /**
     * Drop every queued message of one type.
     *
     * For the case where the page is about to redirect somewhere the queued
     * messages no longer make sense, and would read as a contradiction beside
     * whatever is set next. Messages merge on Session::set(), so the remaining
     * set has to be written back with overwrite on.
     *
     * Types match those passed to _errorMessage(): error, notice and info.
     * Use clearErrors() sparingly: a genuine failure still needs reporting, and
     * clearing one hides the very thing worth seeing. It is here for the case
     * where the request is abandoned and the error would describe a journey the
     * customer is no longer on.
     *
     * @param string $type
     * @return void
     */
    private function _clearMessages($type)
    {
        $gui_message = $GLOBALS['session']->get('GUI_MESSAGE');
        if (is_array($gui_message) && isset($gui_message[$type])) {
            unset($gui_message[$type]);
            $GLOBALS['session']->set('GUI_MESSAGE', $gui_message, 'system', true);
        }
    }

    /**
     * Drop any queued notices, leaving errors alone.
     *
     * @return void
     */
    public function clearNotices()
    {
        $this->_clearMessages('notice');
    }

    /**
     * Drop any queued info messages.
     *
     * @return void
     */
    public function clearInfo()
    {
        $this->_clearMessages('info');
    }

    /**
     * Drop any queued errors. See the note on _clearMessages() first.
     *
     * @return void
     */
    public function clearErrors()
    {
        $this->_clearMessages('error');
    }

    public function setNotify($message = null, $admin_only = false)
    {
        if ($admin_only && !ADMIN_CP) {
            return false;
        }
        $this->_errorMessage('notice', $message);
    }

    /**
     * Set a notification message
     *
     * @param string $message
     * @param bool admin_only
     */
    public function setInfo($message = null, $admin_only = false)
    {
        if ($admin_only && !ADMIN_CP) {
            return false;
        }
        $this->_errorMessage('info', $message);
    }

    //=====[ Private ]=======================================

    /**
     * Detect mobile phone browser. Open Source code thanks to http://detectmobilebrowsers.com
     *
     * @param string $useragent
     * @return bool
     */
    private function _detectMobile($useragent = '')
    {
        if (isset($_GET['display_mobile'])) {
            $GLOBALS['session']->set('display_mobile', (bool)$_GET['display_mobile']);
            httpredir('index.php');
        }

        if ($GLOBALS['config']->get('config', 'disable_mobile_skin')) {
            $mobile = false;
        } elseif ($GLOBALS['session']->has('display_mobile')) {
            $mobile = $GLOBALS['session']->get('display_mobile');
        } else {
            $useragent = empty($useragent) ? $_SERVER['HTTP_USER_AGENT'] : $useragent;
            if (preg_match('/(android|bb\d+|meego).+mobile|avantgo|bada\/|blackberry|blazer|compal|elaine|fennec|hiptop|iemobile|ip(hone|od)|iris|kindle|lge |maemo|midp|mmp|mobile.+firefox|netfront|opera m(ob|in)i|palm( os)?|phone|p(ixi|re)\/|plucker|pocket|psp|series(4|6)0|symbian|treo|up\.(browser|link)|vodafone|wap|windows ce|xda|xiino/i', $useragent)||preg_match('/1207|6310|6590|3gso|4thp|50[1-6]i|770s|802s|a wa|abac|ac(er|oo|s\-)|ai(ko|rn)|al(av|ca|co)|amoi|an(ex|ny|yw)|aptu|ar(ch|go)|as(te|us)|attw|au(di|\-m|r |s )|avan|be(ck|ll|nq)|bi(lb|rd)|bl(ac|az)|br(e|v)w|bumb|bw\-(n|u)|c55\/|capi|ccwa|cdm\-|cell|chtm|cldc|cmd\-|co(mp|nd)|craw|da(it|ll|ng)|dbte|dc\-s|devi|dica|dmob|do(c|p)o|ds(12|\-d)|el(49|ai)|em(l2|ul)|er(ic|k0)|esl8|ez([4-7]0|os|wa|ze)|fetc|fly(\-|_)|g1 u|g560|gene|gf\-5|g\-mo|go(\.w|od)|gr(ad|un)|haie|hcit|hd\-(m|p|t)|hei\-|hi(pt|ta)|hp( i|ip)|hs\-c|ht(c(\-| |_|a|g|p|s|t)|tp)|hu(aw|tc)|i\-(20|go|ma)|i230|iac( |\-|\/)|ibro|idea|ig01|ikom|im1k|inno|ipaq|iris|ja(t|v)a|jbro|jemu|jigs|kddi|keji|kgt( |\/)|klon|kpt |kwc\-|kyo(c|k)|le(no|xi)|lg( g|\/(k|l|u)|50|54|\-[a-w])|libw|lynx|m1\-w|m3ga|m50\/|ma(te|ui|xo)|mc(01|21|ca)|m\-cr|me(rc|ri)|mi(o8|oa|ts)|mmef|mo(01|02|bi|de|do|t(\-| |o|v)|zz)|mt(50|p1|v )|mwbp|mywa|n10[0-2]|n20[2-3]|n30(0|2)|n50(0|2|5)|n7(0(0|1)|10)|ne((c|m)\-|on|tf|wf|wg|wt)|nok(6|i)|nzph|o2im|op(ti|wv)|oran|owg1|p800|pan(a|d|t)|pdxg|pg(13|\-([1-8]|c))|phil|pire|pl(ay|uc)|pn\-2|po(ck|rt|se)|prox|psio|pt\-g|qa\-a|qc(07|12|21|32|60|\-[2-7]|i\-)|qtek|r380|r600|raks|rim9|ro(ve|zo)|s55\/|sa(ge|ma|mm|ms|ny|va)|sc(01|h\-|oo|p\-)|sdk\/|se(c(\-|0|1)|47|mc|nd|ri)|sgh\-|shar|sie(\-|m)|sk\-0|sl(45|id)|sm(al|ar|b3|it|t5)|so(ft|ny)|sp(01|h\-|v\-|v )|sy(01|mb)|t2(18|50)|t6(00|10|18)|ta(gt|lk)|tcl\-|tdg\-|tel(i|m)|tim\-|t\-mo|to(pl|sh)|ts(70|m\-|m3|m5)|tx\-9|up(\.b|g1|si)|utst|v400|v750|veri|vi(rg|te)|vk(40|5[0-3]|\-v)|vm40|voda|vulc|vx(52|53|60|61|70|80|81|83|85|98)|w3c(\-| )|webc|whit|wi(g |nc|nw)|wmlb|wonu|x700|yas\-|your|zeto|zte\-/i', substr($useragent, 0, 4))) {
                $mobile = true;
            } else {
                $mobile = false;
            }
        }

        if ($mobile) {
            $this->mobile = $mobile;
            $this->_skin_config_postfix = '_mobile';
        } else {
            $this->mobile = $mobile;
            $this->_skin_config_postfix = '';
        }

        return $this->mobile;
    }

    private function _displayAdminToolBar() {

        if(!Admin::getInstance()->is()) return false;

        // Handle ACP widget actions
        if (isset($_GET['acp_action']) && !Sanitize::crossSite()) {
            $action = $_GET['acp_action'];
            $redirect = CC_ROOT_REL;
            if (isset($_GET['acp_redirect']) && strpos($_GET['acp_redirect'], '/') === 0 && strpos($_GET['acp_redirect'], '//') !== 0) {
                $redirect = $_GET['acp_redirect'];
            }
            if ($action === 'clear_cache' && Admin::getInstance()->permissions('maintenance', CC_PERM_DELETE)) {
                $GLOBALS['cache']->clear();
                $GLOBALS['cache']->tidy();
            } elseif ($action === 'logout') {
                Admin::getInstance()->logout('front');
            }
            httpredir($redirect);
        }

        $acp_path = CC_ROOT_REL.$GLOBALS['config']->get('config', 'adminFile');
        $acp_data = array('acp_path' => $acp_path);
        if(isset($_GET['_a']) && !empty($_GET['_a'])) {
            switch($_GET['_a']) {
                case 'product':
                    $acp_data['edit_url'] = $acp_path.'?_g=products&node=index&action=edit&product_id='.$_GET['product_id'];
                    $acp_data['url_text'] = $GLOBALS['language']->catalogue['title_product_update'];
                break;
                case 'category':
                    $acp_data['edit_url'] = $acp_path.'?_g=categories&node=index&action=edit&cat_id='.($_GET['cat_id'] ?? '');
                    $acp_data['url_text'] = $GLOBALS['language']->category['edit_category'];
                break;
                case 'document':
                    $acp_data['edit_url'] = $acp_path.'?_g=documents&node=index&action=edit&cat_id='.$_GET['doc_id'];
                    $acp_data['url_text'] = $GLOBALS['language']->documents['document_edit'];
                break;
            }
        } else {
            if($home = $GLOBALS['db']->select('CubeCart_documents', array('doc_id'), array('doc_home' => '1'))) {
                $acp_data['edit_url'] = $acp_path.'?_g=documents&node=index&action=edit&doc_id='.$home[0]['doc_id'];
                $acp_data['url_text'] = $GLOBALS['language']->documents['edit_homepage'];
            }
        }

        $admin = Admin::getInstance();
        $acp_data['admin_name'] = ucwords($admin->name ?: $admin->username);
        $acp_data['current_url'] = urlencode($_SERVER['REQUEST_URI']);

        $html = file_get_contents(CC_ROOT_DIR.'/'.$GLOBALS['config']->get('config', 'adminFolder').'/skins/default/templates/frontend.acp_toolbar.php');
        $GLOBALS['smarty']->assign('ACP_DATA', $acp_data);
        $GLOBALS['smarty']->assign('ACP_WIDGET', $GLOBALS['smarty']->fetch('string:'.$html));
    }

    /**
     * Display currency switch box
     */
    private function _displayCurrencySwitch()
    {
        if (!$GLOBALS['smarty']->templateExists('templates/box.currency.php')) {
            return false;
        }

        if (($currencies = $GLOBALS['db']->select('CubeCart_currency', false, array('active' => '1'))) !== false) {
            if (count($currencies) > 0) {
                $vars = array();
                foreach ($currencies as $offset => $currency) {
                    $currency['selected']  = ($GLOBALS['session']->has('currency', 'client') && $GLOBALS['session']->get('currency', 'client') == $currency['code'] || !$GLOBALS['session']->has('currency', 'client') && $GLOBALS['config']->get('config', 'default_currency') == $currency['code']) ? 'selected="selected"' : '';
                    $currency['url']   = currentPage(null, array('set_currency' => $currency['code']));
                    $currency['css']   = ($currency['selected']) ? 'current' : '';
                    $vars[]      = $currency;
                    if ($currency['selected']) {
                        $GLOBALS['smarty']->assign('CURRENT_CURRENCY', $currency);
                    }
                }
                foreach ($GLOBALS['hooks']->load('class.gui.display_currency_switch') as $hook) {
                    include $hook;
                }
                $GLOBALS['smarty']->assign('CURRENCIES', $vars);
                $content = $GLOBALS['smarty']->fetch('templates/box.currency.php');
                $GLOBALS['smarty']->assign('CURRENCY', $content);
            }
        }
    }

    /**
     * Display document content
     */
    private function _displayDocuments()
    {
        if (!$GLOBALS['smarty']->templateExists('templates/box.documents.php')) {
            return false;
        }

        $vars = array();
        if (($docs = $GLOBALS['db']->select('CubeCart_documents', false, array('doc_parent_id' => '0', 'doc_status' => '1', 'navigation_link' => 1), '`doc_order` ASC')) !== false) {
            $GLOBALS['seo']->primeItems('doc', array_column($docs, 'doc_id'));
            foreach ($docs as $doc) {
                if ($doc['doc_home']) {
                    continue;
                }

                if ($GLOBALS['language']->translateDocument($doc)) {
                    if (empty($doc['doc_url'])) {
                        $doc['doc_url'] = $GLOBALS['seo']->buildURL('doc', $doc['doc_id']);
                    }

                    $vars[] = $doc;
                }
            }
        }

        // The contact page is a document now, so its nav entry arrives in $DOCUMENTS
        // with the rest. CONTACT_URL is still published for the structured data in
        // element.markup.json-ld.php, pointing at the current language's copy (#4243).
        $contact_document = Cubecart::getInstance()->getContactDocument();
        if (is_array($contact_document) && !empty($contact_document['doc_status'])) {
            $GLOBALS['smarty']->assign('CONTACT_URL', $GLOBALS['seo']->buildURL('doc', $contact_document['doc_id']));
        }
        foreach ($GLOBALS['hooks']->load('class.gui.display_documents') as $hook) {
            include $hook;
        }
        $GLOBALS['smarty']->assign('DOCUMENTS', $vars);
        $documents_list_hooks = array();
        foreach ($GLOBALS['hooks']->load('class.gui.documents.list') as $hook) {
            include $hook;
        }
        $GLOBALS['smarty']->assign('DOCUMENTS_LIST_HOOKS', $documents_list_hooks);
        $content = $GLOBALS['smarty']->fetch('templates/box.documents.php');
        $GLOBALS['smarty']->assign('SITE_DOCS', $content);
    }

    /**
     * Display errors
     */
    private function _displayErrors()
    {
        if ($GLOBALS['session']->has('GUI_MESSAGE')) {
            $GLOBALS['smarty']->assign('GUI_MESSAGE', $GLOBALS['session']->get('GUI_MESSAGE'));
            $GLOBALS['session']->delete('GUI_MESSAGE');
        }
    }

    /**
     * Display language switch box
     */
    private function _displayLanguageSwitch()
    {
        if (!$GLOBALS['smarty']->templateExists('templates/box.language.php')) {
            return false;
        }

        $lang_list = $GLOBALS['language']->listLanguages();
        $enabled = $GLOBALS['config']->get('languages');
        if (is_array($lang_list)) {
            foreach ($lang_list as $language) {
                if(!isset($language['code'])) continue;
                if (preg_match(Language::LANG_REGEX, $language['code'], $match) && isset($match[2])) {
                    if (isset($enabled[$language['code']]) && !$enabled[$language['code']]) {
                        unset($lang_list[$language['code']]);
                    } elseif (isset($language['override']) && isset($lang_list[$match[1]]) && $match[1] != $GLOBALS['config']->get('config', 'default_language')) {
                        unset($lang_list[$match[1]]);
                    }
                }
            }
            if (count($lang_list) > 1) {
                foreach ($lang_list as $language) {
                    if(!isset($language['code'])) continue;
                    $url = '';
                    if(!empty($language['domain'])) {
                        $url = currentPage();
                        $url = parse_url($url);
                        $language['url'] = $url['scheme'].'://'.$language['domain'].$url['path'];
                    } else {
                        $language['url'] = currentPage(null, array('set_language' => $language['code']));
                    }
                    if ($GLOBALS['language']->current() == $language['code']) {
                        $language['selected'] = 'selected="selected"';
                        $current_language = $language;
                    } else {
                        $language['selected'] = '';
                    }
                    $language['css'] = ($language['selected']) ? 'current' : '';
                    $languages[] = $language;
                }
                
                foreach ($GLOBALS['hooks']->load('class.gui.display_language_switch') as $hook) {
                    include $hook;
                }
                $GLOBALS['smarty']->assign('current_language', $current_language);
                $GLOBALS['smarty']->assign('LANGUAGES', $languages);
                $content = $GLOBALS['smarty']->fetch('templates/box.language.php');
                $GLOBALS['smarty']->assign('LANGUAGE', $content);
            }
        }
    }

    /**
     * Display mailing list box
     */
    private function _displayMailingList()
    {
        if (!$GLOBALS['smarty']->templateExists('templates/box.newsletter.php')) {
            return false;
        }

        if ($GLOBALS['user']->is()) {
            $where = array('email' => $GLOBALS['user']->get('email'));
            if ((bool)$GLOBALS['config']->get('config', 'dbl_opt')) {
                $where['dbl_opt'] = '1';
            }
            $GLOBALS['smarty']->assign('CTRL_SUBSCRIBED', (bool)$GLOBALS['db']->select('CubeCart_newsletter_subscriber', false, $where, false, 1, false, true));
        }

        if (isset($_POST['subscribe'])) {
            if ($GLOBALS['gui']->recaptchaRequired()) {
                if (($message = $GLOBALS['session']->get('error', 'recaptcha')) === false) {
                    //If the error message from recaptcha fails for some reason:
                    $GLOBALS['gui']->setError($GLOBALS['language']->form['verify_human_fail']);
                } else {
                    $GLOBALS['gui']->setError($GLOBALS['session']->get('error', 'recaptcha'));
                }
                httpredir(currentPage());
                exit;
            }
            $newsletter = Newsletter::getInstance();
            if (isset($_POST['force_unsubscribe']) && $_POST['force_unsubscribe']=='1') {
                $newsletter->unsubscribe($_POST['subscribe'], $GLOBALS['user']->getId());
            } elseif ($newsletter->subscribe($_POST['subscribe'], $GLOBALS['user']->getId())) {
                httpredir(currentPage());
            } else {
                httpredir(currentPage(null, array('_a' => 'newsletter')));
            }
        }

        foreach ($GLOBALS['hooks']->load('class.gui.display_mailing_list') as $hook) {
            include $hook;
        }
        $content = $GLOBALS['smarty']->fetch('templates/box.newsletter.php');
        $GLOBALS['smarty']->assign('MAIL_LIST', $content);
    }

    /**
     * Display navigation box
     */
    private function _displayNavigation()
    {
        if (!$GLOBALS['smarty']->templateExists('templates/box.navigation.php')) {
            return false;
        }

        // Include customer group in cache key so different groups see correct navigation
        $group_key = 'guest';
        if (isset($GLOBALS['user']) && $GLOBALS['user']->is()) {
            $memberships = $GLOBALS['user']->getMemberships();
            if ($memberships) {
                $gids = array();
                foreach ($memberships as $m) {
                    $gids[] = (int)$m['group_id'];
                }
                sort($gids);
                $group_key = implode(',', $gids);
            } else {
                $group_key = '0';
            }
        }
        $cache_id = 'html.'.$this->_skin.'.menu.'.$GLOBALS['language']->current().'.'.$group_key;
        $serialize = false;
        if (($content = $GLOBALS['cache']->read($cache_id, $serialize)) == false) {
            
            //Get the navigation tree data
            $tree_data = $GLOBALS['catalogue']->getCategoryTree();
            //Make the navigation tree
            $navigation_tree = $this->_makeTree($tree_data);
            $GLOBALS['smarty']->assign('NAVIGATION_TREE', $navigation_tree);

            //Check for sales
            $GLOBALS['smarty']->assign('CTRL_SALE', $this->_sale_items);

            //Check for gift certs
            if (in_array($GLOBALS['config']->get('gift_certs', 'status'), array('1', '2'))) {
                $GLOBALS['smarty']->assign('CTRL_CERTIFICATES', true);
            } else {
                $GLOBALS['smarty']->assign('CTRL_CERTIFICATES', false);
            }

            $url = array(
                'saleitems' => $GLOBALS['seo']->buildURL('saleitems', false, '&', false),
                'certificates' => $GLOBALS['seo']->buildURL('certificates', false, '&', false)
            );
            $GLOBALS['smarty']->assign('URL', $url);
            //Fetch the navigation so we can cache it
            foreach ($GLOBALS['hooks']->load('class.gui.display_navigation.pre_cache') as $hook) {
                include $hook;
            }
            $content = $GLOBALS['smarty']->fetch('templates/box.navigation.php');
            $content = str_replace('/index.php/', '/', $content);
            
            // Prevent cache if domain seems wrong
            $url_parts = parse_url($GLOBALS['config']->get('config', 'standard_url'));
            $cache = false;
            if($url_parts) {
                $defined_host = trim($url_parts['host'], 'www.');
                $url_parts = parse_url($GLOBALS['storeURL']);
                if($url_parts) {
                    $detected_host = trim($url_parts['host'], 'www.');
                    if($defined_host===$detected_host) {
                        $cache = true;
                    }
                }
            }
            if($cache) $GLOBALS['cache']->write($content, $cache_id, '', $serialize);
        }

        foreach ($GLOBALS['hooks']->load('class.gui.display_navigation') as $hook) {
            include $hook;
        }

        // Rel path must be absolute to meet W3C requirememts (URL must not be cached)
        $content = str_replace('rel="'.CC_ROOT_REL, 'rel="'.CC_STORE_URL.'/', $content);
        //Send it to the main template
        $GLOBALS['smarty']->assign('CATEGORIES', $content);
    }

    /**
     * Display popular products box
     */
    private function _displayPopularProducts()
    {
        if (!$GLOBALS['smarty']->templateExists('templates/box.popular.php')) {
            return false;
        }
        if ((int)$GLOBALS['config']->get('config', 'catalogue_popular_products_count') < 1) {
            return false;
        };
        $cache_id = 'popular_products.'.(string)$GLOBALS['config']->get('config', 'catalogue_hide_prices').$GLOBALS['language']->current();
        $vars = $GLOBALS['cache']->read($cache_id);
        if($vars && is_array($vars)) {
            $GLOBALS['smarty']->assign('POPULAR', $vars);
            $content = $GLOBALS['smarty']->fetch('templates/box.popular.php');    
            $GLOBALS['smarty']->assign('POPULAR_PRODUCTS', $content);
        } elseif($vars !=='none') {
            $limit = (is_numeric($GLOBALS['config']->get('config', 'catalogue_popular_products_count'))) ? $GLOBALS['config']->get('config', 'catalogue_popular_products_count') : 10;
            switch ((int)$GLOBALS['config']->get('config', 'catalogue_popular_products_source')) {
                case 1:  // sale-based
                    $whereStr   = $GLOBALS['catalogue']->outOfStockWhere(false, 'i', true);
                    $prefix     = $GLOBALS['config']->get('config', 'dbprefix');
                    // Restrict the sum to the last year of orders so the aggregation cost does not grow with the age of the store
                    $since      = time() - (365 * 86400);
                    $query  = "SELECT `oi`.`product_id`, `i`.`name`, `i`.`price`, `i`.`sale_price`, `i`.`tax_type`, `i`.`tax_inclusive`, SUM(`oi`.`quantity`) as `quantity` FROM `".$prefix."CubeCart_order_inventory` as `oi` JOIN `".$prefix."CubeCart_order_summary` as `os` ON `os`.`cart_order_id` = `oi`.`cart_order_id` AND `os`.`order_date` >= ".$since." JOIN `".$prefix."CubeCart_inventory` as `i` ON `i`.`product_id` = `oi`.`product_id` WHERE `i`.`status` = 1 $whereStr GROUP BY `oi`.`product_id` ORDER BY `quantity` DESC LIMIT ".$limit.";";
                    $products = $GLOBALS['db']->query($query);
                break;
                default: // view-based
                    $where      = $GLOBALS['catalogue']->outOfStockWhere(array('status' => '1'));
                    $products = $GLOBALS['db']->select('CubeCart_inventory', array('name', 'product_id', 'quantity', 'price', 'sale_price', 'tax_type', 'tax_inclusive','cat_id'), $where, 'popularity DESC', $limit);
            }
            $vars = array();
            if ($products) {
                $GLOBALS['seo']->primeItems('prod', array_column($products, 'product_id'));
                foreach ($products as $product) {
                    $category_data = $GLOBALS['catalogue']->getCategoryStatusByProductID($product['product_id']);
                    $category_status = false;
                    if (is_array($category_data)) {
                        foreach ($category_data as $trash => $data) {
                            if ($data['status'] == 1) {
                                $category_status = true;
                            }
                        }
                    }
                    if (!$category_status) {
                        continue;
                    }

                    $GLOBALS['language']->translateProduct($product);
                    $product['url'] = $GLOBALS['seo']->buildURL('prod', $product['product_id']);

                    $product['ctrl_sale'] = (!$GLOBALS['tax']->salePrice($product['price'], $product['sale_price']) || !$GLOBALS['config']->get('config', 'catalogue_sale_mode')) ? false : true;

                    $GLOBALS['catalogue']->getProductPrice($product);
                    $sale = $GLOBALS['tax']->salePrice($product['price'], $product['sale_price']);
                    $product['price_unformatted'] = $product['price'];
                    $product['sale_price_unformatted'] = ($sale) ? $product['sale_price'] : null;
                    $product['price'] = $GLOBALS['tax']->priceFormat($product['price']);
                    $product['sale_price'] = ($sale) ? $GLOBALS['tax']->priceFormat($product['sale_price']) : null;
                    $product['image'] = $this->getProductImage($product['product_id']);
                    $vars[] = $product;
                }
            }
            foreach ($GLOBALS['hooks']->load('class.gui.display_popular_products') as $hook) {
                include $hook;
            }
            $GLOBALS['cache']->write($vars, $cache_id);
            $GLOBALS['smarty']->assign('POPULAR', $vars);
            $content = $GLOBALS['smarty']->fetch('templates/box.popular.php');    
            $GLOBALS['smarty']->assign('POPULAR_PRODUCTS', $content);
        }
    }

    /**
     * Display featured products box
     */
    private function _displayRandomProduct()
    {
        if (!$GLOBALS['smarty']->templateExists('templates/box.featured.php')) {
            return false;
        }
        $random_product = false;
        foreach ($GLOBALS['hooks']->load('class.gui.display_random_product_pre') as $hook) {
            include $hook;
        }
        // Featured-product box: pick a random featured product. This previously used
        // ORDER BY RAND(), which forces a temporary table + filesort of every matching row on
        // each page load - and because `featured` defaults to 1 that is frequently the whole
        // catalogue. Instead take a window of featured products from a random primary-key pivot:
        // InnoDB's `featured` secondary index is ordered by product_id, so no filesort is needed
        // and the scan stops at the LIMIT. The candidate set is randomised in PHP below as before.
        $featured_where = $GLOBALS['catalogue']->outOfStockWhere(array('status' => '1', 'featured' => '1'));
        $prefix = $GLOBALS['config']->get('config', 'dbprefix');
        $max_row = $GLOBALS['db']->misc('SELECT MAX(`product_id`) AS `max_id` FROM `'.$prefix.'CubeCart_inventory`', false);
        $max_id = (is_array($max_row) && !empty($max_row[0]['max_id'])) ? (int)$max_row[0]['max_id'] : 0;
        $pivot = ($max_id > 0) ? mt_rand(0, $max_id) : 0;
        $featured_products = $GLOBALS['db']->select('CubeCart_inventory', array('product_id'), $featured_where.' AND '.$prefix.'CubeCart_inventory.product_id >= '.$pivot, array('product_id' => 'ASC'), 15, false, false);
        // If the pivot landed near the highest id and returned too few, top up from the start.
        if (!$featured_products || count($featured_products) < 15) {
            $featured_products = $GLOBALS['db']->select('CubeCart_inventory', array('product_id'), $featured_where, array('product_id' => 'ASC'), 15, false, false);
        }
        $n = ($featured_products ? count($featured_products) : 0);
        if ($n > 0) {
            $tries = 0;
            while (!$random_product && $tries < 15) {
                $random_id = $featured_products[mt_rand(0, $n - 1)]['product_id'];
                $category_data = $GLOBALS['catalogue']->getCategoryStatusByProductID($random_id);
                $category_status = false;
                if (is_array($category_data)) {
                    foreach ($category_data as $trash => $data) {
                        if ($data['status'] == 1 && $data['primary'] == 1) {
                            $category_status = true;
                            break;
                        }
                    }
                }
                if ($category_status) {
                    $random_product = $GLOBALS['db']->select('CubeCart_inventory', false, array('product_id' => $random_id), false, 1);
                }
                ++$tries;
            }
        }

        if ($random_product) {
            $image = $this->getProductImage($random_product[0]['product_id']);
            $product = $random_product[0];

            $GLOBALS['language']->translateProduct($product);

            $product['image'] = $image;
            if(isset($GLOBALS['catalogue']->image_tags[$image])) {
                $product['image_tags'] = $GLOBALS['catalogue']->image_tags[$image];
            }

            $product['ctrl_sale'] = (!$GLOBALS['tax']->salePrice($product['price'], $product['sale_price']) || !$GLOBALS['config']->get('config', 'catalogue_sale_mode')) ? false : true;

            $GLOBALS['catalogue']->getProductPrice($product);
            $sale = $GLOBALS['tax']->salePrice($product['price'], $product['sale_price']);
            $product['price_unformatted']  = $product['price'];
            $product['sale_price_unformatted'] = ($sale) ? $product['sale_price'] : null;
            $product['price']  = $GLOBALS['tax']->priceFormat($product['price']);
            $product['sale_price'] = ($sale) ? $GLOBALS['tax']->priceFormat($product['sale_price']) : null;

            $product['ctrl_purchase'] = true;
            if ($product['use_stock_level']) {
                // Get Stock Level
                $stock_level = $GLOBALS['catalogue']->getProductStock($product['product_id']);
                if ((int)$stock_level <= 0) {
                    // Out of Stock
                    if (!$GLOBALS['config']->get('config', 'basket_out_of_stock_purchase')) {
                        // Not Allowed
                        $product['ctrl_purchase'] = false;
                    }
                }
            }
            $product['url'] = $GLOBALS['seo']->buildURL('prod', $product['product_id']);
            foreach ($GLOBALS['hooks']->load('class.gui.display_random_product') as $hook) {
                include $hook;
            }
            $GLOBALS['smarty']->assign('featured', $product);
            $content = $GLOBALS['smarty']->fetch('templates/box.featured.php');
            $GLOBALS['smarty']->assign('RANDOM_PROD', $content);
        }
    }

    /**
     * Display sale items box
     */
    private function _displaySaleItems()
    {
        if (!$GLOBALS['smarty']->templateExists('templates/box.sale_items.php')) {
            return false;
        }

        if ($GLOBALS['config']->get('config', 'catalogue_sale_mode')=='1') {
            $sale_sql_group_select = '`G`.`price`-`G`.`sale_price`';
            $sale_sql_standard_select = '`price`-`sale_price`';
            $sale_sql_group_where = '`G`.`price` > `G`.`sale_price` AND `G`.`sale_price` > 0';
            $sale_sql_standard_where = '`price` > `sale_price` AND `sale_price` > 0';
        } elseif ($GLOBALS['config']->get('config', 'catalogue_sale_mode')=='2' && $GLOBALS['config']->get('config', 'catalogue_sale_percentage')>0) {
            $decimal_percent = ($GLOBALS['config']->get('config', 'catalogue_sale_percentage')/100);
            $sale_sql_group_select = '`G`.`price` * '.$decimal_percent;
            $sale_sql_standard_select = '`price` * '.$decimal_percent;
            $sale_sql_group_where = '`G`.`price` > 0';
            $sale_sql_standard_where = '`price` > 0';
        } else {
            return false;
        }
        // Hide out-of-stock
        $sale_sql_standard_where = $GLOBALS['catalogue']->outOfStockWhere($sale_sql_standard_where);
        $sale_sql_group_where    = $GLOBALS['catalogue']->outOfStockWhere($sale_sql_group_where, 'I');

        // Check for group pricing
        if ($GLOBALS['user']->is() && ($memberships = $GLOBALS['user']->getMemberships()) !== false) {
            $group_id = array();
            foreach ($memberships as $membership) {
                $group_id[] = $membership['group_id'];
            }
        }

        if (!$GLOBALS['config']->get('config', 'catalogue_sale_items')) {
            $catalogue_sale_items = 10;
        } else {
            $catalogue_sale_items = $GLOBALS['config']->get('config', 'catalogue_sale_items');
        }
        if (isset($group_id) && !empty($group_id)) {
            $query = 'SELECT `I`.`product_id`,`I`.`description`,`I`.`name`,`I`.`cat_id`, '.$sale_sql_group_select.' AS `saving` FROM `'.$GLOBALS['config']->get('config', 'dbprefix').'CubeCart_pricing_group` AS `G` INNER JOIN `'.$GLOBALS['config']->get('config', 'dbprefix').'CubeCart_inventory` AS `I` ON `G`.`product_id` = `I`.`product_id` WHERE  '.$sale_sql_group_where.' AND `G`.`group_id` IN('.implode(',', $group_id).') AND `I`.`status` = \'1\'';
            $group_pricing = $GLOBALS['db']->query($query, $catalogue_sale_items);
        }

        if (isset($group_pricing) && is_array($group_pricing) && !empty($group_pricing)) {
            $group_products = array();
            foreach ($group_pricing as $product) {
                $group_products[$product['product_id']] = $product;
            }
        }

        if (isset($group_id) && !empty($group_id)) {
            //Get list of group priced products that are NOT on sale so we can exclude them from standard prices query result
            $nosale_sql_group_where = ' G.sale_price = 0 ';
            $query_group_not_on_sale = 'SELECT `I`.`product_id`	FROM `'.$GLOBALS['config']->get('config', 'dbprefix').'CubeCart_pricing_group` AS `G` INNER JOIN `'.$GLOBALS['config']->get('config', 'dbprefix').'CubeCart_inventory` AS `I` ON `G`.`product_id` = `I`.`product_id` WHERE  '.$nosale_sql_group_where.' AND `group_id` IN('.implode(',', $group_id).') AND `I`.`status` = \'1\' ';
            $group_pricing_no_sale = $GLOBALS['db']->query($query_group_not_on_sale);
            if ($group_pricing_no_sale) {
                foreach ($group_pricing_no_sale as $product_no_sale) {
                    $not_on_sale[] = $product_no_sale['product_id'];
                }
            }
        }
        $not_on_sale = isset($not_on_sale) ? 'AND `product_id` NOT IN ('.implode(',', $not_on_sale).') ' : '';


        // Get Retail Prices second
        $no_sale_items = (is_numeric($GLOBALS['config']->get('config', 'catalogue_sale_items'))) ? (int)$GLOBALS['config']->get('config', 'catalogue_sale_items') : 10;

        if ($no_sale_items && isset($sale_sql_standard_select) && ($standard_pricing = $GLOBALS['db']->query('SELECT `price`, `sale_price`, `product_id`,`description`,`name`, `cat_id`, '.$sale_sql_standard_select.' AS `saving` FROM `'.$GLOBALS['config']->get('config', 'dbprefix').'CubeCart_inventory` WHERE '.$sale_sql_standard_where.' AND `status` = \'1\' '.$not_on_sale.' LIMIT '.$no_sale_items)) !== false && is_array($standard_pricing)) {
            $unsorted_products = array();
            foreach ($standard_pricing as $product) {
                if (isset($group_products) && is_array($group_products) && isset($group_products[$product['product_id']])) {
                    $unsorted_products[$product['product_id']] = $group_products[$product['product_id']];
                } else {
                    $unsorted_products[$product['product_id']] = $product;
                }
            }
        }

        // Loop and merge group price into Retail Prices
        $sorted_products = array();
        if (is_array($unsorted_products) && !empty($unsorted_products)) {
            foreach ($unsorted_products as $product) {
                $sorted_products[$product['saving'].$product['product_id']] = $product;
            }
            krsort($sorted_products);
        }
        unset($group_pricing, $standard_pricing, $group_products, $unsorted_products, $product, $not_on_sale);

        $vars = array();
        if (!empty($sorted_products)) {
            $GLOBALS['seo']->primeItems('prod', array_column($sorted_products, 'product_id'));
            foreach ($sorted_products as $product) {
                $GLOBALS['language']->translateProduct($product);
                $product['name'] = validHTML($product['name']);
                $product['url']  = $GLOBALS['seo']->buildURL('prod', $product['product_id']);
                $product['saving_unformatted']  = $product['saving'];
                $product['saving']  = $GLOBALS['tax']->priceFormat($product['saving']);

                $GLOBALS['catalogue']->getProductPrice($product);
                $sale = $GLOBALS['tax']->salePrice($product['price'], $product['sale_price']);
                $product['price_unformatted'] = $product['price'];
                $product['sale_price_unformatted'] = ($sale) ? $product['sale_price'] : null;
                $product['price'] = $GLOBALS['tax']->priceFormat($product['price']);
                $product['sale_price'] = ($sale) ? $GLOBALS['tax']->priceFormat($product['sale_price']) : null;

                $vars[] = $product;
            }
        }

        foreach ($GLOBALS['hooks']->load('class.gui.display_sale_items') as $hook) {
            include $hook;
        }
        if(count($vars)>0) {
            $GLOBALS['smarty']->assign('SALE_PRODUCTS', $vars);
            $GLOBALS['smarty']->assign('SALE_ITEMS_URL', $GLOBALS['seo']->buildURL('saleitems'));
            $content = $GLOBALS['smarty']->fetch('templates/box.sale_items.php');
            $GLOBALS['smarty']->assign('SALE_ITEMS', $content);
            $this->_sale_items = true;
            return true;
        }
        return false;
        
    }

    /**
     * Display search box
     */
    private function _displaySearchBox()
    {
        if (!$GLOBALS['smarty']->templateExists('templates/box.search.php')) {
            return false;
        }

        foreach ($GLOBALS['hooks']->load('class.gui.display_search_box') as $hook) {
            include $hook;
        }
        $GLOBALS['smarty']->assign('SEARCH_URL', $GLOBALS['seo']->buildURL('search'));
        $GLOBALS['smarty']->assign('SEARCH_FORM', $GLOBALS['smarty']->fetch('templates/box.search.php'));
    }

    /**
     * Display session box
     */
    private function _displaySessionBox()
    {
        if (!$GLOBALS['smarty']->templateExists('templates/box.session.php')) {
            return false;
        }

        if ($GLOBALS['user']->is()) {
            $customer = $GLOBALS['user']->get();
            
            $GLOBALS['smarty']->assign('CUSTOMER', $customer);
            
            // Account may be made but name may not be known yet e.g. Yahoo login
            if (empty($customer['first_name'])) {
                $GLOBALS['smarty']->assign('LANG_WELCOME_BACK', $GLOBALS['language']->account['welcome_back_guest']);
            } else {
                $GLOBALS['smarty']->assign('LANG_WELCOME_BACK', sprintf($GLOBALS['language']->account['welcome_back'], $customer['first_name'], ''));
            }
        }
        $session_list_hooks = array();
        foreach ($GLOBALS['hooks']->load('class.gui.session.list') as $hook) {
            include $hook;
        }
        $GLOBALS['smarty']->assign('SESSION_LIST_HOOKS', $session_list_hooks);
        foreach ($GLOBALS['hooks']->load('class.gui.display_session_box') as $hook) {
            include $hook;
        }
        $GLOBALS['smarty']->assign('URL', array('login' => $GLOBALS['seo']->buildURL('login'), 'register' => $GLOBALS['seo']->buildURL('register')));
        $content = $GLOBALS['smarty']->fetch('templates/box.session.php');
        $GLOBALS['smarty']->assign('SESSION', $content);
    }

    /**
     * Display select skin box
     */
    private function _displaySkinSelect()
    {
        $skin_setting = $GLOBALS['config']->get('config', 'skin_change');
        if ($skin_setting == '1' || ($skin_setting == '2' && Admin::getInstance()->is())) {
            foreach ($this->_skins as $skin => $data) {
                ## Do not show mobile skins
                if (!$data['info']['mobile']) {
                    $data['info']['selected'] = ($this->_skin == $data['info']['name']) ? 'selected="selected"' : '';
                    $vars[$skin] = $data['info'];
                    if (isset($data['styles']) && is_array($data['styles'])) {
                        foreach ($data['styles'] as $style) {
                            $style['selected'] = ($this->_skin == $data['info']['name'] && $this->_style == $style['directory']) ? 'selected="selected"' : '';
                            $vars[$skin]['styles'][] = $style;
                        }
                    }
                }
            }
            foreach ($GLOBALS['hooks']->load('class.gui.display_skin_select') as $hook) {
                include $hook;
            }
            $GLOBALS['smarty']->assign('SKINS', $vars);
            $template_file = CC_ROOT_DIR.'/'.$GLOBALS['config']->get('config', 'adminFolder').'/skins/default/templates/frontend.skin_select.php';
            if (file_exists($template_file)) {
                $html = file_get_contents($template_file);
                $content = $GLOBALS['smarty']->fetch('string:'.$html);
            } elseif ($GLOBALS['smarty']->templateExists('templates/box.skins.php')) {
                $content = $GLOBALS['smarty']->fetch('templates/box.skins.php');
            } else {
                return false;
            }
            $GLOBALS['smarty']->assign('SKIN_SELECT', $content);
        }
    }

    /**
     * Display social links
     */
    private function _displaySocial()
    {
        if (!$GLOBALS['smarty']->templateExists('templates/element.social.php')) {
            return false;
        }

        $vars = array();
        
        $config = $GLOBALS['config']->get('config');
        
        if (!empty($config['facebook'])) {
            $vars[] = array(
                'url' => (filter_var($config['facebook'], FILTER_VALIDATE_URL)) ? $config['facebook'] : 'https://www.facebook.com/'.$config['facebook'],
                'name' => 'Facebook',
                'icon'	=> 'facebook-square'
            );
        }
        if (!empty($config['bsky'])) {
            $vars[] = array(
                'url' => (filter_var($config['bsky'], FILTER_VALIDATE_URL)) ? $config['bsky'] : 'https://bsky.app/profile/'.$config['bsky'],
                'name' => 'Bluesky',
                'icon'	=> 'bsky'
            );
        }
        if (!empty($config['instagram'])) {
            $vars[] = array(
                'url' => (filter_var($config['instagram'], FILTER_VALIDATE_URL)) ? $config['instagram'] : 'https://www.instagram.com/'.$config['instagram'],
                'name' => 'Instagram',
                'icon'	=> 'instagram'
            );
        }
        if (!empty($config['linkedin'])) {
            $vars[] = array(
                'url' => (filter_var($config['linkedin'], FILTER_VALIDATE_URL)) ? $config['linkedin'] : 'https://www.linkedin.com/company/'.$config['linkedin'],
                'name' => 'Linkedin',
                'icon'	=> 'linkedin-square'
            );
        }
        if (!empty($config['pinterest'])) {
            $vars[] = array(
                'url' => (filter_var($config['pinterest'], FILTER_VALIDATE_URL)) ? $config['pinterest'] : 'https://www.pinterest.com/'.$config['pinterest'],
                'name' => 'Pinterest',
                'icon'	=> 'pinterest-square'
            );
        }
        if (!empty($config['twitter'])) {
            $vars[] = array(
                'url' => (filter_var($config['twitter'], FILTER_VALIDATE_URL)) ? $config['twitter'] : 'https://x.com/'.$config['twitter'],
                'name' => 'Twitter',
                'icon'	=> 'twitter-square'
            );
        }
        if (!empty($config['youtube'])) {
            $vars[] = array(
                'url' => (filter_var($config['youtube'], FILTER_VALIDATE_URL)) ? $config['youtube'] : 'https://www.youtube.com/user/'.$config['youtube'],
                'name' => 'YouTube',
                'icon'	=> 'youtube-square'
            );
        }
        if (!empty($config['reddit'])) {
            $vars[] = array(
                'url' => (filter_var($config['reddit'], FILTER_VALIDATE_URL)) ? $config['reddit'] : 'https://www.reddit.com/r/'.$config['reddit'],
                'name' => 'Reddit',
                'icon'	=> 'reddit-square'
            );
        }
        foreach ($GLOBALS['hooks']->load('class.gui.display_social') as $hook) {
            include $hook;
        }

        $GLOBALS['smarty']->assign('SOCIAL_LINKS', $vars);
        $content = $GLOBALS['smarty']->fetch('templates/element.social.php');
        $GLOBALS['smarty']->assign('SOCIAL_LIST', $content);
    }

    /**
     * Setup error messages
     * @param string $type
     * @param string $message
     */
    private function _errorMessage($type, $message)
    {
        if (!empty($message)) {
            if (is_array($message)) {
                foreach ($message as $text) {
                    $gui_message[$type][md5($text)] = $this->_sanitizeAnchors(strip_tags($text, '<a>'));
                }
            } else {
                $gui_message[$type][md5($message)] = $this->_sanitizeAnchors(strip_tags($message, '<a>'));
            }
            $GLOBALS['session']->set('GUI_MESSAGE', $gui_message);
        }
    }

    /**
     * Rebuild anchor tags keeping only a scheme-validated href, dropping every
     * other attribute (event handlers etc.) so allowing <a> in messages cannot
     * be abused for XSS (GHSA-v55x-fh73-29vq).
     * @param string $html
     * @return string
     */
    private function _sanitizeAnchors($html)
    {
        return preg_replace_callback('/<a\b[^>]*>/i', function ($m) {
            if (preg_match('/\bhref\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $m[0], $h)) {
                $href = trim(html_entity_decode((isset($h[1]) && $h[1] !== '') ? $h[1] : ($h[2] ?? ''), ENT_QUOTES));
                $test = preg_replace('/[\x00-\x20]+/', '', $href);
                // If the href declares a scheme, only permit safe ones; relative links pass through.
                if (!preg_match('#^[a-z][a-z0-9+.\-]*:#i', $test, $sm) || in_array(strtolower(rtrim($sm[0], ':')), array('http', 'https', 'mailto'), true)) {
                    if ($href !== '') {
                        return '<a href="'.htmlspecialchars($href, ENT_QUOTES).'">';
                    }
                }
            }
            return '<a>';
        }, $html);
    }

    /**
     * Get default skin logo
     * @param string $skin
     * @param string $style
     */
    private function _getLogoDefault($skin = '', $style = '')
    {
        if (empty($skin)) {
            $skin = $GLOBALS['config']->get('config', 'skin_folder');
            $style = $GLOBALS['config']->get('config', 'skin_style');
        }

        // Try styled path first (e.g. images/blue/logo/default.png)
        if (!empty($style)) {
            $source = cc_glob('skins/'.$skin.'/images/'.$style.'/logo/default.{gif,jpg,png,svg}');
            if (!empty($source)) return $source[0];
        }

        // Try unstyled path (e.g. images/logo/default.png)
        $source = cc_glob('skins/'.$skin.'/images/logo/default.{gif,jpg,png,svg}');
        if (!empty($source)) return $source[0];

        // Try any style subfolder (e.g. images/*/logo/default.png)
        $source = cc_glob('skins/'.$skin.'/images/*/logo/default.{gif,jpg,png,svg}');
        if (!empty($source)) return $source[0];

        // Last resort: the core skin's default
        $source = cc_glob('skins/atrium/images/*/logo/default.{gif,jpg,png,svg}');
        return (!empty($source)) ? $source[0] : null;
    }

    /**
     * Make navigation tree
     *
     * @param array $tree_data
     * @return string
     */
    private function _makeTree($tree_data)
    {
        if (!$GLOBALS['smarty']->templateExists('templates/element.navigation_tree.php')) {
            return false;
        }
        
        $out = '';
        if (is_array($tree_data)) {
            foreach ($tree_data as $branch) {
                if (isset($branch['children'])) {
                    $branch['children'] = $this->_makeTree($branch['children']);
                }
                $branch['url'] = $GLOBALS['seo']->buildURL('cat', $branch['cat_id'], '&', false);
                $GLOBALS['smarty']->assign('BRANCH', $branch);
                foreach ($GLOBALS['hooks']->load('class.gui.display_navigation.make_tree') as $hook) {
                    include $hook;
                }
                $out .= $GLOBALS['smarty']->fetch('templates/element.navigation_tree.php');
            }
        }
        return $out;
    }

    /**
     * Set canonical
     */
    private function _setCanonical()
    {
        $canonical = $GLOBALS['smarty']->getTemplateVars('CANONICAL');
        if (empty($canonical) && !is_numeric($canonical)) {
            $excluded = array('review','sort','perpage','set_currency','set_language');
            if (is_array($GLOBALS['db']->page_one)) {
                $excluded = array_merge($excluded, $GLOBALS['db']->page_one);
            }
            $GLOBALS['smarty']->assign('CANONICAL', currentPage($excluded, null, false));
            return true;
        }
        return false;
    }

    /**
     * Set logo
     *
     * @param string $type
     */
    private function _setLogo($type = '')
    {
        if (!empty($type)) {
            $this->_logo = $GLOBALS['config']->get('logos', $type);
        } else {
            if (empty($this->_skin)) {
                $this->_setSkin();
            }
            if (empty($this->_style)) {
                $this->_setStyle();
            }
            $this->_logo = $GLOBALS['config']->get('logos', $this->_skin.$this->_style);
        }
    }


    /**
     * Set the correct skin
     */
    private function _setSkin()
    {
        //Try the session (only when skin switching is enabled)
        if ($GLOBALS['config']->get('config', 'skin_change') && $GLOBALS['session']->has('skin', 'client') && isset($this->_skins[$GLOBALS['session']->get('skin', 'client')])) {
            $this->_skin = $GLOBALS['session']->get('skin', 'client');
        //Try the config
        } elseif ($GLOBALS['config']->has('config', 'skin_folder'.$this->_skin_config_postfix) && isset($this->_skins[$GLOBALS['config']->get('config', 'skin_folder'.$this->_skin_config_postfix)])) {
            $this->_skin = $GLOBALS['config']->get('config', 'skin_folder'.$this->_skin_config_postfix);
        } else {
            //This is a last ditch effort to get a skin loaded
            if (is_array($this->_skins) && !empty($this->_skins)) {
                foreach ($this->_skins as $name => $skin) {
                    if ($name != 'vanilla') {
                        $this->_skin = $name;
                        break;
                    }
                }
                if (empty($this->_skin)) {
                    $this->_skin = 'atrium';
                }
            }
        }

        if (empty($this->_skin)) {
            $this->_skin = 'atrium';
        }

        if (($custom = $GLOBALS['cache']->read('skin.'.$this->_skin.'.custom')) === false && file_exists(CC_ROOT_DIR.'/skins/'.$this->_skin.'/'.'config.xml')) {
            $xml = $this->getSkinConfig('', $this->_skin);
            $custom = array();
            if (isset($xml->custom)) {
                foreach ($xml->custom->children() as $element) {
                    $custom[$element->getName()] = (string)$element;
                }
            }
            $GLOBALS['cache']->write($custom, 'skin.'.$this->_skin.'.custom');
        }

        $GLOBALS['smarty']->assign('SKIN_CUSTOM', $custom);

        /* Merchant-editable counterpart to <custom>: <settings> is edited from
           Manage Extensions and stored in the config table, where <custom> is
           developer-only and lives solely in config.xml. Cached because
           _setSkin() runs on every request; the admin page clears this key. */
        if (($settings = $GLOBALS['cache']->read('skin.'.$this->_skin.'.settings')) === false) {
            $settings = $this->getSkinSettings($this->_skin);
            $GLOBALS['cache']->write($settings, 'skin.'.$this->_skin.'.settings');
        }
        $GLOBALS['smarty']->assign('SKIN_SETTINGS', $settings);

        $GLOBALS['smarty']->assign('SKIN_FOLDER', $this->_skin);
        // The store's own stylesheet for this skin, if it has one. A skin ships no custom.css, only
        // custom.css-dist, so an update has nothing to write over the store's (#4789). The store's
        // copy is made here, the first time the skin is used: that covers a new install, an upgrade
        // and a skin installed from the marketplace alike. Its modification time is the cache-busting
        // value, so that an edit reaches a browser that already holds the old file.
        $custom_css = CC_ROOT_DIR.CC_DS.'skins'.CC_DS.$this->_skin.CC_DS.'css'.CC_DS.'custom.css';
        if (!is_file($custom_css) && is_file($custom_css.'-dist') && is_writable(dirname($custom_css))) {
            @copy($custom_css.'-dist', $custom_css);
            clearstatcache(true, $custom_css);
        }
        $GLOBALS['smarty']->assign('SKIN_CUSTOM_CSS', is_file($custom_css) ? (string)filemtime($custom_css) : '');
        $common = file_exists(CC_ROOT_DIR.CC_DS.'skins'.CC_DS.$this->_skin.CC_DS.'images'.CC_DS.'common') ? 'common' : '';
        $GLOBALS['smarty']->assign('SKIN_COMMON', $common);
    }

    /**
     * Set the correct style
     */
    private function _setStyle()
    {
        if ($GLOBALS['config']->get('config', 'skin_change') && $GLOBALS['session']->has('style', 'client') && isset($this->_skins[$this->_skin]['styles'][$GLOBALS['session']->get('style', 'client')])) {
            $this->_style = $GLOBALS['session']->get('style', 'client');
        } elseif ($GLOBALS['config']->has('config', 'skin_style'.$this->_skin_config_postfix) && isset($this->_skins[$this->_skin]['styles'][$GLOBALS['config']->get('config', 'skin_style'.$this->_skin_config_postfix)])) {
            $this->_style = $GLOBALS['config']->get('config', 'skin_style'.$this->_skin_config_postfix);
        } else {
            //Check for styles at all
            $directories = glob('skins/'.$this->_skin.'/'.'styles/*.*', GLOB_ONLYDIR | GLOB_NOSORT);
            //If there are styles
            if (!empty($directories)) {
                //This is a last ditch effort to get a skin style loaded
                if (isset($this->_skins[$this->_skin]['styles']) && is_array($this->_skins[$this->_skin]['styles'])) {
                    $styles = array_keys($this->_skins[$this->_skin]['styles']);
                    $this->_style = $styles[0];
                    if (!empty($this->_style) && is_string($this->_style)) {
                        $GLOBALS['config']->set('config', 'skin_style'.$this->_skin_config_postfix, $this->_style);
                    }
                } else {
                    $this->_style = '';
                }
            } else {
                //There are no styles
                $this->_style = '';
            }
        }
        $GLOBALS['smarty']->assign('SKIN_SUBSET', $this->_style);
    }
}
