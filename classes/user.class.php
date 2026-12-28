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
 * User controller
 */
class User
{
    /* Minimum for a password being SET. NIST 800-63B floor, length only.
       ⚠ Login does NOT enforce it: an existing short password still signs in
       and is nudged instead, so raising this locks nobody out. */
    const PASSWORD_MIN_LENGTH = 8;


    /**
     * Is bot?
     *
     * @var bool
     */
    private $_bot   = null;
    /**
     * Bot signatures
     *
     * @var array of strings
     */
    protected $_bot_sigs = array(
        'ahrefsbot',
        'anthropic',
        'applebot',
        'archiver',
        'baiduspider',
        'bingbot',
        'bot',
        'bytespider',
        'chatgpt',
        'claude-web',
        'claudebot',
        'cohere-ai',
        'crawl',
        'curl',
        'discordbot',
        'dotbot',
        'duckduckbot',
        'facebookexternal',
        'googlebot',
        'gptbot',
        'headlesschrome',
        'java',
        'lighthouse',
        'linkedinbot',
        'mechanize',
        'mj12bot',
        'msnbot',
        'pear',
        'perl',
        'perplexity-user',
        'petalbot',
        'phantomjs',
        'pingdom',
        'python',
        'rogerbot',
        'screaming frog',
        'semrushbot',
        'slackbot',
        'slurp',
        'sogou',
        'spider',
        'telegrambot',
        'twitterbot',
        'uptimerobot',
        'whatsapp',
        'wordpress',
        'yandex',
    );
    /**
     * Has the user data changed
     *
     * @var bool
     */
    private $_changed  = false;
    /**
     * Logged in
     *
     * @var bool
     */
    private $_logged_in  = false;
    /**
     * Users data
     *
     * @var array
     */
    private $_user_data  = array();

    /**
     * Class instance
     *
     * @var instance
     */
    protected static $_instance;

    ##############################################

    final protected function __construct()
    {

        //If there is a login attempt
        if (isset($_POST['username']) && isset($_POST['password']) && !empty($_POST['username']) && !empty($_POST['password'])) {

            //Did they check the remember me box
            $remember = (isset($_POST['remember']) && !empty($_POST['remember'])) ? true : false;
            $this->authenticate($_POST['username'], $_POST['password'], $remember);
        } else {
            //If there is a cookie for the username and they are not logged in
            if (isset($_COOKIE['cc_username']) && !empty($_COOKIE['cc_username']) && !$this->is()) {
                //If we haven't pushed the user to the login
                if (!$GLOBALS['session']->get('login_push')) {
                    $GLOBALS['session']->set('login_push', true);
                    //Try to have them login
                    if (!isset($_GET['_a']) || $_GET['_a'] != 'login') {
                        httpredir('index.php?_a=login');
                    }
                }
            }

            $this->_load();
            //IS_USER defines if a the user is a valid user on the template
            $GLOBALS['smarty']->assign('IS_USER', $this->is());

            if ($this->is() && isset($_POST['mailing_list'])) {
                Newsletter::getInstance()->subscribe($this->get('email'), $this->getId());
            }

            $GLOBALS['smarty']->assign('IS_BOT', $this->isBot());
        }
    }

    public function __destruct()
    {
    }

    /**
     * Setup the instance (singleton)
     *
     * @return User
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
     * Increment customer order count by 1
     *
     * @param integer $customer_id
     * @return bool
     */
    public function addOrder($customer_id)
    {
        return (bool)$GLOBALS['db']->misc('UPDATE `'.$GLOBALS['config']->get('config', 'dbprefix').'CubeCart_customer` SET `order_count` = `order_count` + 1 WHERE `customer_id` = '.(int)$customer_id, false);
    }

    /**
     * Authenticate a user (ie login)
     *
     * @param string $username
     * @param string $password
     * @param bool $remember
     * @param bool $from_cookie
     * @param bool $redirect
     * @return bool
     */
    public function authenticate($username, $password, $remember = false, $from_cookie = false, $is_openid = false, $redirect = true)
    {
        $username = (string)$username;
        $password = (string)$password;

        // A guest record (type 2) used to be upgraded here: whatever password was
        // submitted got hashed onto it, type was set to 1, and the login went
        // through. A guest row has no password to check, so that handed the
        // record, and every order and address on it, to anyone who knew the
        // address. Guest records are now claimed only through registration,
        // which proves ownership by email first. Falling through leaves this as
        // an ordinary failed login, which also avoids confirming the address is
        // known to the store.

        $hash_password = '';
        //Get customer_id, password, and salt for the user
        if (($user = $GLOBALS['db']->select('CubeCart_customer', array('customer_id', 'password', 'salt'), array('type' => 1, 'email' => $username, 'status' => true), false, 1, false, false)) !== false) {
            $pwd = Password::getInstance();
            if ($pwd->isBcrypt($user[0]['password'])) {
                // Modern hash (bcrypt or Argon2id) verification
                if ($pwd->verifyPassword($password, $user[0]['password'])) {
                    $hash_password = $user[0]['password'];
                    // Upgrade hash if algorithm/cost has been strengthened
                    if ($pwd->needsRehash($hash_password)) {
                        $upgraded = $pwd->hashPassword($password);
                        $GLOBALS['db']->update('CubeCart_customer', array('password' => $upgraded, 'salt' => ''), array('customer_id' => (int)$user[0]['customer_id']));
                        $hash_password = $upgraded;
                    }
                }
            } elseif (empty($user[0]['salt'])) {
                // Legacy: no salt, the oldest format, where the stored value is a
                // bare md5 of the password.
                //
                // The submitted password MUST be checked against it before
                // migrating. updateOld() derives the new hash from the stored
                // value alone, so without this the row was rewritten to that hash
                // and then matched against it, meaning any password was accepted.
                // The rehash further down then wrote the submitted password in as
                // the account's password, turning it into a takeover rather than
                // a one-off bypass. Reachable on any account that had not yet had
                // a successful login, which includes every account registered
                // during checkout.
                if (hash_equals((string)$user[0]['password'], md5($password))) {
                    $salt = $pwd->createSalt();
                    $pass = $pwd->updateOld($user[0]['password'], $salt);
                    $record = array(
                        'salt'   => $salt,
                        'password'  => $pass,
                    );
                    if ($GLOBALS['db']->update('CubeCart_customer', $record, array('customer_id' => (int)$user[0]['customer_id']))) {
                        $hash_password = $pass;
                    }
                }
            } else {
                // Which salted legacy format this is can be read off the hash
                // itself: getSalted() is whirlpool at 128 hex characters, the
                // older getSaltedOld() is md5 at 32. That is what the
                // new_password flag used to record.
                if (strlen((string)$user[0]['password']) === 128) {
                    $hash_password = $pwd->getSalted($password, $user[0]['salt']);
                } else {
                    $hash_password = $pwd->getSaltedOld($password, $user[0]['salt']);
                }
            }
            // Migrate to bcrypt on successful legacy login
            if (!empty($hash_password) && $hash_password === $user[0]['password'] && !$pwd->isBcrypt($hash_password)) {
                $bcrypt_hash = $pwd->hashPassword($password);
                $GLOBALS['db']->update('CubeCart_customer', array('password' => $bcrypt_hash, 'salt' => ''), array('customer_id' => (int)$user[0]['customer_id']));
                $hash_password = $bcrypt_hash;
            }
        }

        //Try to get the user data with the username and salted password
        $where = array(
            'email'  => $username,
            'password' => $hash_password,
        );
        $user = $GLOBALS['db']->select('CubeCart_customer', array('language', 'customer_id', 'email', 'password', 'salt', 'currency'), $where, false, 1, false, false);

        $GLOBALS['session']->blocker($username, (is_array($user)) ? $user[0]['customer_id'] : 0, (bool)$user, Session::BLOCKER_FRONTEND, $GLOBALS['config']->get('config', 'bfattempts'), $GLOBALS['config']->get('config', 'bftime'));
        if (!$user) {
            $GLOBALS['gui']->setError($GLOBALS['language']->account['error_login']);
        } else {
            $GLOBALS['session']->set('currency', $user[0]['currency'], 'client');
            $user[0]['language'] = $this->_validLanguage($user[0]['language']);
            if (!Password::getInstance()->isBcrypt($user[0]['password'])) {
                $pass = Password::getInstance()->hashPassword($password);
                $record = array(
                    'salt'   => '',
                    'password'  => $pass,
                );

                //Update the DB with the new salt and salted password
                if (($GLOBALS['db']->update('CubeCart_customer', $record, array('customer_id' => (int)$user[0]['customer_id']))) === false) {
                    trigger_error('Could not update password', E_USER_ERROR);
                }
            }
            //If we are a user
            if (!empty($user[0]['customer_id']) && is_numeric($user[0]['customer_id'])) {
                /**
                 * Set the cookie for the username
                 * The password cookie is not stored to make stores more secure
                 */
                if ($remember || $from_cookie) {
                    $GLOBALS['session']->set_cookie('cc_username', $user[0]['email'], time() + (3600*24*30));
                }
                if (!$GLOBALS['session']->blocked()) {
                    // possibly replaceable with session_set_save_handler?
                    $GLOBALS['session']->regenerateSessionId();
                    $GLOBALS['db']->update('CubeCart_sessions', array('customer_id' => $user[0]['customer_id']), array('session_id' => $GLOBALS['session']->getId()));
                    $GLOBALS['session']->set('language', $user[0]['language'], 'client');
                    // Load user data
                    $this->_load();

                    $pass_len = strlen($password);

                    if ($pass_len > 0 && $pass_len < self::PASSWORD_MIN_LENGTH) {
                        $GLOBALS['gui']->setInfo($GLOBALS['language']->account['error_pass_length']);
                    }

                    $GLOBALS['session']->set('check_autoload', true);

                    if ($redirect) {
                        //Check for a redirect
                        $redir = '';
                        if (isset($_GET['redir']) && !empty($_GET['redir'])) {
                            $redir = $_GET['redir'];
                        } elseif (isset($_POST['redir']) && !empty($_POST['redir'])) {
                            $redir = $_POST['redir'];
                        } elseif ($GLOBALS['session']->has('redir')) {
                            $redir = $GLOBALS['session']->get('redir');
                        } elseif ($GLOBALS['session']->has('back')) {
                            $redir = $GLOBALS['session']->get('back');
                        }

                        foreach ($GLOBALS['hooks']->load('class.user.preredirect') as $hook) {
                            include $hook;
                        }

                        //If there is a redirect
                        if (!empty($redir)) {
                            // Prevent phishing attacks, or anything untoward, unless it's redirecting back to this store
                            if(!$GLOBALS['ssl']->validRedirect($redir)) {
                               trigger_error("Possible Phishing attack - Redirection to '".$redir."' is not allowed. Please check the value of 'Store URL' in the SSL section of your store settings.", E_USER_ERROR);
                            }
                        } else {
                            $remove = array('redir');
                        }

                        if (!empty($redir)) {
                            //Clean up
                            if ($GLOBALS['session']->has('back')) {
                                $GLOBALS['session']->delete('back');
                            }
                            if ($GLOBALS['session']->has('redir')) {
                                $GLOBALS['session']->delete('redir');
                            }
                            //Send to redirect
                            httpredir($redir);
                        } else {
                            httpredir(currentPage($remove));
                        }
                    }
                    return true;
                } else {
                    $GLOBALS['gui']->setError($GLOBALS['language']->account['error_login_block']);
                }
            }
        }
        return false;
    }

    public function addressCompare($address1, $address2) {
        $allowed_keys = array('line1','line2','town','postcode','state_id','state','state_abbrev','country','country_id','country_iso','country_name');
        $address1_filtered = array();
        foreach($address1 as $key => $value) {
            if(in_array($key, $allowed_keys)) $address1_filtered[$key] = strtolower($value);
        }
        $address2_filtered = array();
        foreach($address2 as $key => $value) {
            if(in_array($key, $allowed_keys)) $address2_filtered[$key] = strtolower($value);
        }
        return md5(serialize($address1_filtered).serialize($address2_filtered));
    }

    /**
     * Change a user password
     *
     * @return bool
     */
    public function changePassword()
    {
        //If everything lines up
        $pwd = Password::getInstance();
        $old_ok = $pwd->isBcrypt($this->_user_data['password'])
            ? $pwd->verifyPassword($_POST['passold'], $this->_user_data['password'])
            : ($pwd->getSalted($_POST['passold'], $this->_user_data['salt']) == $this->_user_data['password']);
        if ($old_ok) {

            if ($_POST['passnew'] !== $_POST['passconf']) {
                $GLOBALS['gui']->setError($GLOBALS['language']->account['error_password_mismatch']);
                return false;
            }
            if (strlen($_POST['passnew']) < self::PASSWORD_MIN_LENGTH) {
                $GLOBALS['gui']->setError($GLOBALS['language']->account['error_password_length']);
                return false;
            }
            if (strlen($_POST['passnew']) > 64) {
                $GLOBALS['gui']->setError($GLOBALS['language']->account['error_password_length_max']);
                return false;
            }

            //Change it
            $record = array('password' => $pwd->hashPassword($_POST['passnew']), 'salt' => '');
            if ($GLOBALS['db']->update('CubeCart_customer', $record, array('customer_id' => (int)$this->_user_data['customer_id']), true)) {
                $this->_user_data['password'] = $record['password'];
                return true;
            } else {
                $GLOBALS['gui']->setError($GLOBALS['language']->account['error_password_update']);
                return false;
            }
        } else {
            $GLOBALS['gui']->setError($GLOBALS['language']->account['error_password_update_mismatch']);
            return false;
        }
        return false;
    }

    /**
     * Manually create a user
     *
     * @param array $data
     * @param bool $login
     * @param int $type
     * @return customer_id/false
     */
    public function createUser($data, $login = false, $type = 1)
    {
        if (!empty($data)) {
            // Only persist columns a customer may set; blocks credit/status/type injection
            $data = $this->_customerWritable($data);
            // Insert record(s)
            $data['ip_address']  = get_ip_address();

            $data = array_map('trim', $data);

            foreach ($data as $key => $value) {
                $data[$key] = htmlspecialchars(html_entity_decode($value));
            }

            if ($existing = $GLOBALS['db']->select('CubeCart_customer', array('customer_id', 'type'), array('email' => $data['email']), false, 1, false, false)) {
                // Upgrade a guest record (type=2) to registered (type=1) when they
                // now choose to register. Never downgrade an existing registered
                // account (the line 1157 caller-side guard already blocks that).
                // Never promote a guest record to registered without proving
                // the address belongs to whoever is asking. Leave it at type 2
                // and send a confirmation link instead.
                if ((int)$type === 1 && (int)$existing[0]['type'] === 2) {
                    if ($this->requestActivation($existing[0]['customer_id'], $data)) {
                        // As above: the checkout notices no longer apply.
                        $GLOBALS['gui']->clearNotices();
                        $GLOBALS['gui']->setNotify($GLOBALS['language']->account['notify_activation_sent']);
                    } else {
                        $GLOBALS['gui']->setError($GLOBALS['language']->account['error_activation_failed']);
                    }
                    return $existing[0]['customer_id'];
                }
                $GLOBALS['db']->update('CubeCart_customer', $data, array('email' => $data['email']));
                $customer_id = $existing[0]['customer_id'];
                // Track ghost across the in-flight checkout for repeat guests too,
                // not just first-time guests (matches INSERT-branch behaviour).
                if ((int)$type === 2) {
                    $this->setGhostId($customer_id);
                }
            } else {
                $data['registered']  = time();
                $data['type']    = $type;
                $data['language']    = $GLOBALS['language']->current();

                $customer_id = $this->_validCustomerId();
                if ($customer_id) {
                    $data['customer_id']  = $customer_id;
                }
                $customer_id = $GLOBALS['db']->insert('CubeCart_customer', $data);
                if (!$customer_id && (int)$type === 2) {
                    // An email address is held once, so when two submissions of one guest
                    // checkout arrive together only the first can make the record. A guest
                    // checkout uses the guest record that exists for its address (as above),
                    // so the second uses the one the first just made. A registered account
                    // is never picked up this way.
                    $made = $GLOBALS['db']->select('CubeCart_customer', array('customer_id'), array('email' => $data['email'], 'type' => 2), false, 1, false, false);
                    $customer_id = $made ? (int)$made[0]['customer_id'] : false;
                }
                if($type==2) $this->setGhostId($customer_id);
            }
            if ($login) {
                // Automatically log 'em in
                $this->authenticate($data['email'], $data['password']);
            }
            return $customer_id;
        }
        return false;
    }

    /**
     * Restrict a customer-row write to the columns a customer may set (never credit/status/type/etc.)
     *
     * @param array $data
     * @return array
     */
    private function _customerWritable(array $data)
    {
        // Token/activation columns are set by the server (requestActivation sets activate itself
        // after this filter); a customer registration/checkout must never supply them.
        $allowed = array('email', 'password', 'salt', 'first_name', 'last_name',
            'country', 'phone', 'mobile', 'registered', 'ip_address', 'language', 'currency', 'abandon_optout');
        return array_intersect_key($data, array_flip($allowed));
    }

    /**
     * Delete an address from the address book
     *
     * @param array/address_id $delete
     * @return bool
     */
    public function deleteAddress($delete)
    {
        if ($this->is()) {
            $where['customer_id'] = $this->_user_data['customer_id'];
            if (is_array($delete)) {
                foreach ($delete as $address) {
                    $where['address_id'] = $address;
                    $GLOBALS['db']->delete('CubeCart_addressbook', $where);
                    $this->_deleteBasketAddress($address);
                }
            } else {
                $where['address_id'] = $delete;
                $GLOBALS['db']->delete('CubeCart_addressbook', $where);
                $this->_deleteBasketAddress($delete);
            }

            return true;
        }

        return false;
    }

    /**
     * Format address array
     *
     * @param array
     * @return array
     */
    public function formatAddress($address = array(), $user_defined = true, $estimate = false)
    {
        if (!$user_defined && !is_array($address)) {
            if ($GLOBALS['config']->get('config', 'disable_estimates')=='1') {
                $address = array(
                    'postcode' => '',
                    'country' => '',
                    'state' => ''
                );
            } else {
                $address = array(
                    'postcode' => $GLOBALS['config']->get('config', 'store_postcode'),
                    'country' => $GLOBALS['config']->get('config', 'store_country'),
                    'state' => $GLOBALS['config']->get('config', 'store_zone')
                );
            }
        }

        $state_field = is_numeric($address['state']) ? 'id' : 'name';

        // Check state
        $country_id = getCountryFormat($address['country'], 'numcode', 'id');
        // Is state required for this country?!
        if ($GLOBALS['db']->select('CubeCart_geo_country', false, array('id' => $country_id, 'status' => 1))) {
            if ($user_defined && !CC_IN_ADMIN && $_GET['_a']!=='addressbook' && ((empty($address['state']) && !empty($address['country'])) || ($GLOBALS['db']->select('CubeCart_geo_zone', false, array($state_field => $address['state'], 'status' => 1))==false) && $GLOBALS['db']->select('CubeCart_geo_zone', false, array('country_id' => $country_id, 'status' => 1)))) {
                $address_description = empty($address['description']) ? '' : ' (&quot;'.$address['description'].'&quot;)';
                $GLOBALS['gui']->setError(sprintf($GLOBALS['language']->address['check_state'], $address_description));
                httpredir("?_a=addressbook&action=edit&address_id=".$address['address_id']);
                return false;
            }
        }

        $address['state_id']  = getStateFormat($address['state'], $state_field, 'id');
        $address['country_id']  = $address['country'];
        $address['country']   = getCountryFormat($address['country_id']);
        $address['state_abbrev'] = getStateFormat($address['state'], $state_field, 'abbrev');
        $address['country_iso']  = getCountryFormat($address['country_id'], 'numcode', 'iso');
        $address['country_iso3'] = getCountryFormat($address['country_id'], 'numcode', 'iso3');
        $address['state']   = getStateFormat($address['state_id']);
        $address['user_defined'] = $user_defined;
        $address['estimate'] = $estimate;
        return $address;
    }


    /**
     * Get an element or all the user data
     *
     * @param string $field
     * @return string/false
     */
    public function get($field = '')
    {
        if (!$this->is()) {
            return false;
        }

        //If there is a field
        if (!empty($field)) {
            //Send just that field
            return (isset($this->_user_data[$field])) ? $this->_user_data[$field] : false;
        } else {
            //Send all the user data
            return $this->_user_data;
        }
    }

    /**
     * Convert John Smith <john.smith@example.org> to array of parts
     *
     * @param string $input
     * @return false/array
     */
    public static function getEmailAddressParts($input)
    {
        if (filter_var($input, FILTER_VALIDATE_EMAIL)) {
            $email = $input;
            $name = $input;
        } else {
            if (!preg_match('#\<(.*?)\>#', $input, $match) || !filter_var($match[1], FILTER_VALIDATE_EMAIL)) {
                return false;
            }
            $email = $match[1];
            $name = trim(strip_tags($input));
        }
        return array('name' => $name, 'email' => $email);
    }

    /**
     * Get address information
     *
     * @param int $address_id
     * @return array/false
     */
    public function getAddress($address_id, $format = false)
    {
        if ($this->is()) {
            if (($raw_address = $GLOBALS['db']->select('CubeCart_addressbook', false, array('customer_id' => $this->_user_data['customer_id'], 'address_id' => $address_id), false, false, false, false)) !== false) {
                if ($format) {
                    return $this->formatAddress($raw_address[0]);
                } else {
                    return $raw_address[0];
                }
            }
        }
        return false;
    }

    /**
     * Get all addresses
     *
     * @param bool $show_all
     * @return array/false
     */
    public function getAddresses($show_all = true)
    {
        if ($this->is()) {
            $where['customer_id'] = $this->_user_data['customer_id'];
            if (!$show_all) {
                $where['billing'] = '1';
            }
            if (($addresses = $GLOBALS['db']->select('CubeCart_addressbook', false, $where, 'billing DESC', false, false, false)) !== false) {
                foreach ($addresses as $address) {
                    $addressArray[] = $this->formatAddress($address);
                }
                return $addressArray;
            }
        }

        return false;
    }

    /**
     * Get the default shipping address
     * @return array/false
     */
    public function getDefaultAddress()
    {
        if ($this->is()) {
            $where['customer_id'] = $this->_user_data['customer_id'];
            
            if ($GLOBALS['config']->get('config', 'basket_allow_non_invoice_address')) {
                $where['default'] = '1';
            } else {
                $where['billing'] = '1';
            }
            
            if (($addresses = $GLOBALS['db']->select('CubeCart_addressbook', false, $where, 'billing DESC', false, false, false)) !== false) {
                foreach ($addresses as $address) {
                    $addressArray[] = $this->formatAddress($address);
                }
                return $addressArray;
            }
        }
        return false;
    }

    /**
     * Get customer id for unregistered customers
     *
     * @return integer/bool
     */
    public function getGhostId()
    {
        return $GLOBALS['session']->get('ghost_customer_id');
    }

    /**
     * Get customer_id
     * @return customer_id/0
     */
    public function getId()
    {
        if (!$this->is()) {
            return 0;
        } else {
            return $this->_user_data['customer_id'];
        }
    }

    /**
     * Get customer group memberships
     * @param int $customer_id
     * @return false/array
     */
    public function getMemberships($customer_id = null)
    {
        if($customer_id === 0) return false;

        if (is_null($customer_id)) {
            $customer_id = $this->getId();
        }
        
        if (ctype_digit((string)$customer_id)) {
            return $GLOBALS['db']->select('CubeCart_customer_membership', false, array('customer_id' => $customer_id));
        }
        return false;
    }

    /**
     * Get required fields for state
     * @param int $country_id
     * @return array
     */
    public function getRequiredAddressFields($country_id)
    {
        $fields = array('first_name','last_name','line1','town','country','postcode');
        if (ctype_digit($country_id)) {
            $result = $GLOBALS['db']->select('CubeCart_geo_country', 'status', array('numcode' => $country_id));
            if ($result && $result[0]['status']=='1') {
                array_push($fields, 'state');
            }
        }
        return $fields;
    }

    /**
     * Is a customer
     *
     * @param bool $force_login
     * @return bool
     */
    public function is($force_login = false)
    {
        if (!$force_login) {
            return $this->_logged_in;
        } else {
            if (!$this->_logged_in) {
                httpredir('?_a=login');
            }
            return true;
        }
    }

    /**
     * Is the user a bot?
     *
     * @return bool
     */
    public function isBot()
    {
        if (is_null($this->_bot)) {
            $this->_bot = false;
            $agent = strtolower($_SERVER['HTTP_USER_AGENT'] ?? 'curl');
            foreach ($this->_bot_sigs as $signature) {
                if (strpos($agent, $signature) !== false) {
                    $this->_bot = true;
                    break;
                }
            }
        }
        return $this->_bot;
    }

    /**
     * Logout
     */
    public function logout($password_change = false)
    {
        foreach ($GLOBALS['hooks']->load('class.user.logout') as $hook) {
            include $hook;
        }

        if (isset($_COOKIE['cc_username'])) {
            // Unset the 'Remember Me' cookies
            $GLOBALS['session']->set_cookie('cc_username', '', time()-3600);
        }
        // Destroy the session
        $GLOBALS['session']->destroy();
        // Redirect to login
        $get = array('_a' => 'login');
        if($password_change) {
            $get['pu'] = 1;
        };
        httpredir(currentPage(null, $get));
    }

    /**
     * Request password
     *
     * @param string $email
     * @return bool
     */
    /**
     * Set when a claim on a guest record was held pending email confirmation,
     * so callers do not then try to log the customer in and report a failure.
     *
     * @var bool
     */
    private $_activation_pending = false;

    /**
     * Was the last account claim held pending email confirmation?
     *
     * @return bool
     */
    public function activationPending()
    {
        return $this->_activation_pending;
    }

    /**
     * Hold a guest record pending email confirmation.
     *
     * A guest checkout leaves a customer row at type 2 carrying that person's
     * orders and addresses. Claiming it must prove control of the address, so
     * the submitted details and password are written to the row but the type is
     * left alone: authenticate() only accepts type 1, so nothing is reachable
     * until the emailed link is opened.
     *
     * @param int   $customer_id
     * @param array $data  submitted registration fields, already sanitised
     * @return bool
     */
    public function requestActivation($customer_id, array $data)
    {
        $customer_id = (int)$customer_id;
        if ($customer_id <= 0 || empty($data['email'])) {
            return false;
        }

        $token = bin2hex(random_bytes(32));
        $record = $this->_customerWritable($data);
        unset($record['type'], $record['customer_id'], $record['passconf']);
        $record['activate'] = $token;
        $record['activate_expires'] = date('Y-m-d H:i:s', time() + 3600);
        // The password arrives already prepared, and differently per caller:
        // registerUser() bcrypts it, the checkout path in createUser() stores an
        // md5 for authenticate() to migrate on first login. Hashing again here
        // would store bcrypt(bcrypt(...)) or
        // bcrypt(md5(...)), which can never match what the user types, so the
        // account would activate and then refuse every login. Pass it through
        // exactly as the caller built it, along with its salt.

        if ($GLOBALS['db']->update('CubeCart_customer', $record, array('customer_id' => $customer_id)) === false) {
            return false;
        }
        $this->_activation_pending = true;

        if (($user = $GLOBALS['db']->select('CubeCart_customer', false, array('customer_id' => $customer_id), false, 1, false, false)) !== false) {
            $mailer = new Mailer();
            $vars = array_merge($user[0], array(
                'activate_link' => CC_STORE_URL.'/index.php?_a=activate&validate='.$token
            ));
            $content = $mailer->loadContent('account.activate', $GLOBALS['language']->current(), $vars, true);
            if (empty($content)) {
                // Only English ships with this template, so fall back to any
                // language rather than silently sending nothing.
                $content = $mailer->loadContent('account.activate', $GLOBALS['language']->current(), $vars, false, true);
            }
            if (!empty($content)) {
                $mailer->sendEmailAsync($user[0]['email'], $content);
                return true;
            }
        }
        return false;
    }

    /**
     * Complete an activation from the emailed link.
     *
     * @param string $token
     * @return bool
     */
    public function completeActivation($token)
    {
        $token = trim((string)$token);
        if ($token === '' || !ctype_xdigit($token)) {
            return false;
        }

        $check = $GLOBALS['db']->select('CubeCart_customer', array('customer_id', 'email', 'activate_expires'), array('activate' => $token, 'type' => 2), false, 1, false, false);
        if ($check === false) {
            return false;
        }
        if (empty($check[0]['activate_expires']) || strtotime($check[0]['activate_expires']) < time()) {
            $GLOBALS['db']->update('CubeCart_customer', array('activate' => 'NULL', 'activate_expires' => 'NULL'), array('customer_id' => (int)$check[0]['customer_id']));
            return false;
        }

        $updated = $GLOBALS['db']->update('CubeCart_customer', array(
            'type' => 1,
            'activate' => 'NULL',
            'activate_expires' => 'NULL'
        ), array('customer_id' => (int)$check[0]['customer_id']));

        // Deliberately not logging them in here. Establishing a session means
        // regenerating the id, currency, language and cookies exactly as
        // authenticate() does, and an emailed link is a weak thing to grant a
        // session on. They set a password during registration, so send them to
        // sign in with it.
        return ($updated !== false);
    }

    public function passwordRequest($email)
    {
        if (!empty($email) && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            if (($check = $GLOBALS['db']->select('CubeCart_customer', false, array('email' => $email, 'type' => 1), false, 1, false, false)) !== false) {
                // Generate validation key
                $validation = bin2hex(random_bytes(32));
                $verify_expires = date('Y-m-d H:i:s', time() + 3600);
                if (($GLOBALS['db']->update('CubeCart_customer', array('verify' => $validation, 'verify_expires' => $verify_expires), array('customer_id' => (int)$check[0]['customer_id']))) !== false) {
                    // Send email
                    if (($user = $GLOBALS['db']->select('CubeCart_customer', false, array('customer_id' => (int)$check[0]['customer_id']), false, 1, false, false)) !== false) {
                        $mailer = new Mailer();
                        $link['reset_link'] = CC_STORE_URL.'/index.php?_a=recovery&validate='.$validation.'&email='.urlencode($user[0]['email']);
                        $data = array_merge($user[0], $link);
                        $content = $mailer->loadContent('account.password_recovery', $GLOBALS['language']->current(), $data);
                        $mailer->sendEmailAsync($user[0]['email'], $content);
                        return true;
                    }
                }
            }
        }
        return false;
    }

    /**
     * Reset password
     *
     * @param email $email
     * @param string $verification
     * @param string $password
     */
    public function passwordReset($email, $verification, $password)
    {
        // The token is 64 hex characters. Anything else is refused before it reaches the query.
        if (!is_string($verification) || !preg_match('/^[a-f0-9]{64}$/D', $verification)) {
            $GLOBALS['gui']->setError($GLOBALS['language']->account['error_password_recover']);
            return false;
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) && !empty($verification) && !empty($password['password']) && !empty($password['passconf']) && ($password['password'] === $password['passconf'])) {
            
            if (strlen($password['password']) < self::PASSWORD_MIN_LENGTH) {
                $GLOBALS['gui']->setError($GLOBALS['language']->account['error_password_length']);
                return false;
            }
            if (strlen($password['password']) > 64) {
                $GLOBALS['gui']->setError($GLOBALS['language']->account['error_password_length_max']);
                return false;
            }
            if (($check = $GLOBALS['db']->select('CubeCart_customer', array('customer_id', 'email', 'verify_expires'), array('email' => $email, 'verify' => $verification), false, 1, false, false)) !== false) {
                // Check token expiry
                if (!empty($check[0]['verify_expires']) && strtotime($check[0]['verify_expires']) < time()) {
                    $GLOBALS['db']->update('CubeCart_customer', array('verify' => null, 'verify_expires' => null), array('customer_id' => $check[0]['customer_id']));
                    $GLOBALS['gui']->setError($GLOBALS['language']->account['error_password_recover']);
                    return false;
                }
                // Remove any blocks
                $GLOBALS['db']->delete('CubeCart_blocker', array('username' => $email));

                $record = array(
                    'salt'   => '',
                    'password'  => Password::getInstance()->hashPassword((string)$password['password']),
                    'verify'  => null,
                    'verify_expires' => null,
                );
                $where = array(
                    'customer_id' => $check[0]['customer_id'],
                    'email'   => $email,
                    'verify'  => $verification,
                );
                if ($GLOBALS['db']->update('CubeCart_customer', $record, $where)) {
                    if ($this->authenticate($check[0]['email'], (string)$password['password'], false, false, false, false)) {
                        $GLOBALS['gui']->setNotify(($GLOBALS['language']->account['notify_password_recovery_success']));
                        httpredir('?_a=profile');
                    }
                }
            }
        }

        $GLOBALS['gui']->setError($GLOBALS['language']->account['error_password_recover']);
        return false;
    }

    /**
     * Register a new user
     *
     * @return bool
     */
    public function registerUser()
    {
        // Validation
        $error = array();
        foreach ($GLOBALS['hooks']->load('class.user.register_user') as $hook) {
            include $hook;
        }

        //Validate email
        if (!filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL)) {
            $GLOBALS['gui']->setError($GLOBALS['language']->common['error_email_invalid']);
            $error['email'] = true;
        } else {
            // check for duplicates
            if ($existing = $GLOBALS['db']->select('CubeCart_customer', array('email', 'type', 'customer_id'), array('email' => strtolower($_POST['email'])), false, false, false, false)) {
                if ($existing[0]['type']==1) {
                    $GLOBALS['gui']->setError($GLOBALS['language']->account['error_email_in_use']);
                    $error['dupe'] = true;
                }
            }
        }

        if (!empty($_POST['password'])) {
            if ($_POST['password'] !== $_POST['passconf']) {
                $GLOBALS['gui']->setError($GLOBALS['language']->account['error_password_mismatch']);
                $error['pass'] = true;
            }
            if (strlen($_POST['password']) < self::PASSWORD_MIN_LENGTH) {
                $GLOBALS['gui']->setError($GLOBALS['language']->account['error_password_length']);
                $error['pass'] = true;
            }
            if (strlen($_POST['password']) > 64) {
                $GLOBALS['gui']->setError($GLOBALS['language']->account['error_password_length_max']);
                $error['pass'] = true;
            }
        } else {
            $GLOBALS['gui']->setError($GLOBALS['language']->account['error_password_empty']);
            $error['nopass'] = true;
        }

        if (empty($_POST['first_name']) || empty($_POST['last_name'])) {
            $GLOBALS['gui']->setError($GLOBALS['language']->account['error_name_required']);
            $error['name'] = true;
        }

        if(isset($_POST['first_name']) && isset($_POST['last_name']) && !empty($_POST['first_name']) && !empty($_POST['last_name']) && $_POST['first_name']==$_POST['last_name']) {
            $GLOBALS['gui']->setError($GLOBALS['language']->account['error_name_same']);
            $error['same_name'] = true;
        }

        if ($GLOBALS['gui']->recaptchaRequired()) {
            if (($message = $GLOBALS['session']->get('error', 'recaptcha')) === false) {
                //If the error message from recaptcha fails for some reason:
                $GLOBALS['gui']->setError($GLOBALS['language']->form['verify_human_fail']);
            } else {
                $GLOBALS['gui']->setError($GLOBALS['session']->get('error', 'recaptcha'));
            }
            $error['recaptcha'] = true;
        }
        
        if ($terms = $GLOBALS['db']->select('CubeCart_documents', false, array('doc_terms' => '1'))) {
            if (isset($_POST['terms_agree']) !== true && !$GLOBALS['config']->get('config', 'disable_checkout_terms')) {
                $GLOBALS['gui']->setError($GLOBALS['language']->account['error_terms_agree']);
                $error['terms'] = true;
            }
        }

        if (empty($error)) {
            // Format data nicely from barney brimstock to Barney Brimstock
            $_POST['first_name']  = ucwords($_POST['first_name']);
            $_POST['last_name']  = ucwords($_POST['last_name']);

            // Register the user
            $_POST['salt']  = '';
            $_POST['password'] = Password::getInstance()->hashPassword($_POST['password']);
            $_POST['registered']= time();
            if (($_POST['ip_address'] = get_ip_address()) === false) {
                $_POST['ip_address'] = 'Unknown';
            } // Get IP Address

            foreach ($GLOBALS['hooks']->load('class.user.register_user.insert') as $hook) {
                include $hook;
            }
            
            foreach ($_POST as $key => $value) {
                $_POST[$key] = htmlspecialchars(html_entity_decode($value));
            }

            $_POST['language'] = $GLOBALS['language']->current();
            
            if (is_array($existing) && $existing[0]['type']==2) {
                // This address already has a guest record holding somebody's
                // orders and addresses. Upgrading it here would hand all of that
                // to whoever filled the form in, so confirm the address first.
                if ($this->requestActivation($existing[0]['customer_id'], $_POST)) {
                    // Whatever was queued relates to a journey that has just been
                    // interrupted, so it would sit oddly beside this.
                    $GLOBALS['gui']->clearNotices();
                    $GLOBALS['gui']->setNotify($GLOBALS['language']->account['notify_activation_sent']);
                } else {
                    $GLOBALS['gui']->setError($GLOBALS['language']->account['error_activation_failed']);
                }
                return true;
            } else {
                $insert = $GLOBALS['db']->insert('CubeCart_customer', $this->_customerWritable($_POST));
                if (!$insert) {
                    // e.g. refused by the unique email key
                    $GLOBALS['gui']->setError($GLOBALS['language']->account['error_email_in_use']);
                    return false;
                }
            }

            foreach ($GLOBALS['hooks']->load('class.user.register_user.inserted') as $hook) {
                include $hook;
            }

            if (isset($_POST['mailing_list'])) {
                $newsletter = Newsletter::getInstance();
                $newsletter->subscribe($_POST['email'], $insert);
            }

            $this->authenticate($_POST['email'], $_POST['passconf']);

            return true;
        }

        return false;
    }

    /**
     * Save address to the addressbook
     *
     * @param array $array
     * @param bool $new_user
     * @return bool
     */
    public function saveAddress($array, $new_user = false)
    {
        $array = array_map('trim', $array);

        if ($this->is() || $new_user) {
            if ($array['billing']) {
                $reset['billing'] = '0';
            } else {
                $array['billing'] = '0';
            }
            if ($array['default']) {
                $reset['default'] = '0';
            } else {
                $array['default'] = '0';
            }
            $user_id = ($new_user) ? $new_user : $this->_user_data['customer_id'];

            foreach ($GLOBALS['hooks']->load('class.user.saveaddress') as $hook) {
                include $hook;
            }

            if (isset($reset)) {
                // "There can only be one"
                $GLOBALS['db']->update('CubeCart_addressbook', $reset, array('customer_id' => $user_id), true);
            }

            // Format data nicely from mr barney brimstock to Mr Barney Brimstock & Post/Zip code to uppercase
            $array['first_name'] = ucwords($array['first_name']);
            $array['last_name'] = ucwords($array['last_name']);
            $array['postcode'] = strtoupper($array['postcode']); // e.g. ab12 34cd to  AB12 34CD
            if (!isset($array['state'])) {
                $array['state'] = '';
            }

            $hash_values = '';
            $checked_keys = array('billing', 'first_name', 'last_name', 'company_name', 'line1', 'line2', 'town', 'state', 'postcode', 'country');
            foreach ($array as $key => $value) {
                if (in_array($key, $checked_keys)) {
                    $hash_values .= $value;
                }
            }

            $array['hash'] = md5($hash_values);

            if ($result = $GLOBALS['db']->select('CubeCart_addressbook', array('address_id'), array('hash' => $array['hash'], 'customer_id' => $user_id), false, 1, false, false)) {
                $array['address_id'] = $result[0]['address_id'];
            }

            if (isset($array['address_id']) && is_numeric($array['address_id'])) {
                // Update
                $result = $GLOBALS['db']->update('CubeCart_addressbook', $array, array('address_id' => $array['address_id'], 'customer_id' => $user_id), true);
                $this->_updateBasketAddress($array['address_id']);
                return $result;
            } else {
                // Insert
                $array['customer_id'] = $user_id;
                return $GLOBALS['db']->insert('CubeCart_addressbook', $array);
            }
        }
        return false;
    }

    /**
     * Set customer id for unregistered customers
     *
     * @param int $customer_id
     * @return bool
     */
    public function setGhostId($customer_id = '')
    {
        return $GLOBALS['session']->set('ghost_customer_id', $customer_id);
    }

    /**
     * Update customer data
     *
     * @param array $update
     * @return bool
     */
    public function update($update = null)
    {
        if (!empty($update) && is_array($update)) {
            unset($update['customer_id']);
            foreach ($update as $k => $v) {
                if (isset($this->_user_data[$k]) && $this->_user_data[$k] != $v) {
                    $this->_user_data[$k] = $v;
                    $this->_changed = true;
                }
            }
            if ($this->_changed) {
                return $this->_update();
            }
        } elseif (isset($_POST['update'])) {
            // Strict allowlist of customer-editable columns (never credit/status/type/etc.)
            $editable = array('first_name', 'last_name', 'email', 'phone', 'mobile', 'country', 'language', 'currency', 'abandon_optout');
            $update = array();
            foreach ($editable as $field) {
                if (array_key_exists($field, $_POST)) {
                    $update[$field] = $_POST[$field];
                }
            }

            //Check of any acutal changes
            $diff = arrayRecursiveDiff($update, $this->_user_data);
            if (!empty($diff)) {
                $this->_user_data = array_merge($this->_user_data, $update);
                $this->_changed = true;
                return $this->_update();
            }
        }
        return false;
    }

    public function load()
    {
        $this->_load();
    }

    //=====[ Private ]=======================================

    /**
     * Delete address from basket
     *
     * @param int $id
     * @return bool
     */
    private function _deleteBasketAddress($id)
    {
        $match = false;
        if (isset($GLOBALS['cart']->basket['delivery_address']['address_id']) && $GLOBALS['cart']->basket['delivery_address']['address_id']==$id) {
            unset($GLOBALS['cart']->basket['delivery_address']);
            $GLOBALS['cart']->save();
            $match = true;
        }
        if (isset($GLOBALS['cart']->basket['billing_address']['address_id']) && $GLOBALS['cart']->basket['billing_address']['address_id']==$id) {
            unset($GLOBALS['cart']->basket['billing_address']);
            $GLOBALS['cart']->save();
            $match = true;
        }
        return $match;
    }

    /**
     * Load customer data
     */
    private function _load()
    {
        foreach ($GLOBALS['hooks']->load('class.user.load') as $hook) {
            include $hook;
        }

        if (!isset($GLOBALS['session']->session_data['customer_id']) || $GLOBALS['session']->session_data['customer_id'] == '0') {
            return;
        }
        if ($GLOBALS['session']->session_data['customer_id'] && $result = $GLOBALS['db']->select('CubeCart_customer', false, array('customer_id' => (int)$GLOBALS['session']->session_data['customer_id']), false, 1, false, false)) {
            $result[0]['language'] = $this->_validLanguage($result[0]['language']);
            $this->_user_data = $result[0];
            foreach ($GLOBALS['hooks']->load('class.user.load.user') as $hook) {
                include $hook;
            }
            $this->_logged_in = true;
            if (!$GLOBALS['session']->has('user_language', 'client')) {
                $GLOBALS['session']->set('user_language', $result[0]['language'], 'client');
            }
            if ((empty($this->_user_data['email']) || !filter_var($this->_user_data['email'], FILTER_VALIDATE_EMAIL) || empty($this->_user_data['first_name']) || empty($this->_user_data['last_name'])) && !in_array(strtolower($_GET['_a']), array('profile', 'logout'))) {
                // Force account details page
                $GLOBALS['session']->set('temp_profile_required', true);
                httpredir(currentPage(null, array('_a' => 'profile')));
            }
        }
    }

    /**
     * Update db
     */
    private function _update()
    {
        return Database::getInstance()->update('CubeCart_customer', $this->_user_data, array('customer_id' => $this->_user_data['customer_id']), true);
    }

    /**
     * Update address from basket
     *
     * @param int $id
     * @return bool
     */
    private function _updateBasketAddress($id)
    {
        $match = false;

        $updated_address = $this->getAddress($id, true);

        if (isset($GLOBALS['cart']->basket['delivery_address']['address_id']) && $GLOBALS['cart']->basket['delivery_address']['address_id']==$id) {
            $GLOBALS['cart']->basket['delivery_address'] = array_merge($GLOBALS['cart']->basket['delivery_address'], $updated_address);
            $GLOBALS['cart']->save();
            $match = true;
        }
        if (isset($GLOBALS['cart']->basket['billing_address']['address_id']) && $GLOBALS['cart']->basket['billing_address']['address_id']==$id) {
            $GLOBALS['cart']->basket['billing_address'] = array_merge($GLOBALS['cart']->basket['billing_address'], $updated_address);
            $GLOBALS['cart']->save();
            $match = true;
        }
        return $match;
    }
    /**
     * New Customer ID must not be less than max order summary customer ID
     *
     * @return false/int
     */
    private function _validCustomerId()
    {
        return false;
    }

    /**
     * Validate users language string
     *
     * @return string
     */
    private function _validLanguage($language)
    {
        $default_language = $GLOBALS['config']->get('config', 'default_language');
        if (!preg_match(Language::LANG_REGEX, $language)) {
            return $default_language;
        } elseif ($language!==$default_language) {
            if ($enabled_languages = $GLOBALS['config']->get('languages')) {
                if (!isset($enabled_languages[$language])) {
                    return $default_language;
                } elseif ($enabled_languages[$language]=='0') {
                    return $default_language;
                }
            } else {
                return $default_language;
            }
        }
        return $language;
    }
}
