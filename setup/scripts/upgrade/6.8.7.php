<?php
// #4744 - Upgrades overlay files, so remove what 6.8.7 no longer ships.

if (!function_exists('cc_687_remove_tree')) {
    function cc_687_remove_tree($path)
    {
        if (is_link($path) || is_file($path)) {
            return @unlink($path);
        }
        if (!is_dir($path)) {
            return true;
        }
        foreach (array_diff((array)scandir($path), array('.', '..')) as $item) {
            cc_687_remove_tree($path.'/'.$item);
        }
        return @rmdir($path);
    }
}

// Elasticsearch client: development packages and files dropped by the vendor rebuild
$es_vendor = CC_ROOT_DIR.'/classes/elasticsearch/vendor/';
foreach (array(
    'clue/stream-filter',
    'doctrine/instantiator',
    'hamcrest/hamcrest-php',
    'mockery/mockery',
    'myclabs/deep-copy',
    'nikic/php-parser',
    'nyholm/psr7',
    'phar-io/manifest',
    'phar-io/version',
    'php-http/client-common',
    'php-http/message',
    'php-http/message-factory',
    'php-http/mock-client',
    'phpstan/phpstan',
    'phpunit/php-code-coverage',
    'phpunit/php-file-iterator',
    'phpunit/php-invoker',
    'phpunit/php-text-template',
    'phpunit/php-timer',
    'phpunit/phpunit',
    'psr/container',
    'sebastian/cli-parser',
    'sebastian/code-unit',
    'sebastian/code-unit-reverse-lookup',
    'sebastian/comparator',
    'sebastian/complexity',
    'sebastian/diff',
    'sebastian/environment',
    'sebastian/exporter',
    'sebastian/global-state',
    'sebastian/lines-of-code',
    'sebastian/object-enumerator',
    'sebastian/object-reflector',
    'sebastian/recursion-context',
    'sebastian/resource-operations',
    'sebastian/type',
    'sebastian/version',
    'symfony/finder',
    'symfony/http-client',
    'symfony/http-client-contracts',
    'symfony/options-resolver',
    'symfony/polyfill-php73',
    'symfony/service-contracts',
    'theseer/tokenizer'
) as $package) {
    cc_687_remove_tree($es_vendor.$package);
}
foreach (array(
    'bin/php-parse',
    'bin/phpstan',
    'bin/phpstan.phar',
    'bin/phpunit',
    'guzzlehttp/promises/src/functions.php',
    'guzzlehttp/promises/src/functions_include.php',
    'psr/http-factory/.gitignore',
    'psr/http-factory/.pullapprove.yml',
    'symfony/deprecation-contracts/.gitignore'
) as $file) {
    @unlink($es_vendor.$file);
}
foreach (array('bin', 'clue', 'doctrine', 'hamcrest', 'mockery', 'myclabs', 'nikic', 'nyholm', 'phar-io', 'phpstan', 'phpunit', 'sebastian', 'theseer', 'php-http') as $dir) {
    @rmdir($es_vendor.$dir); // only if now empty
}

@unlink(CC_ROOT_DIR.'/classes/PHPMailer/phpunit.xml.dist');

// classes/phpMailer was a second copy; only remove it where it is a separate folder from classes/PHPMailer
$mailer_old = CC_ROOT_DIR.'/classes/phpMailer';
$mailer_new = CC_ROOT_DIR.'/classes/PHPMailer';
if (is_dir($mailer_old) && is_dir($mailer_new) && in_array('phpMailer', (array)scandir(CC_ROOT_DIR.'/classes'), true) && @fileinode($mailer_old) !== @fileinode($mailer_new)) {
    foreach (array(
        'LICENSE',
        'VERSION',
        'get_oauth_token.php',
        'language/phpmailer.lang-ar.php',
        'language/phpmailer.lang-az.php',
        'language/phpmailer.lang-ba.php',
        'language/phpmailer.lang-be.php',
        'language/phpmailer.lang-bg.php',
        'language/phpmailer.lang-ca.php',
        'language/phpmailer.lang-ch.php',
        'language/phpmailer.lang-cs.php',
        'language/phpmailer.lang-da.php',
        'language/phpmailer.lang-de.php',
        'language/phpmailer.lang-el.php',
        'language/phpmailer.lang-eo.php',
        'language/phpmailer.lang-es.php',
        'language/phpmailer.lang-et.php',
        'language/phpmailer.lang-fa.php',
        'language/phpmailer.lang-fi.php',
        'language/phpmailer.lang-fo.php',
        'language/phpmailer.lang-fr.php',
        'language/phpmailer.lang-gl.php',
        'language/phpmailer.lang-he.php',
        'language/phpmailer.lang-hr.php',
        'language/phpmailer.lang-hu.php',
        'language/phpmailer.lang-id.php',
        'language/phpmailer.lang-it.php',
        'language/phpmailer.lang-ja.php',
        'language/phpmailer.lang-ka.php',
        'language/phpmailer.lang-ko.php',
        'language/phpmailer.lang-lt.php',
        'language/phpmailer.lang-lv.php',
        'language/phpmailer.lang-ms.php',
        'language/phpmailer.lang-nb.php',
        'language/phpmailer.lang-nl.php',
        'language/phpmailer.lang-pl.php',
        'language/phpmailer.lang-pt.php',
        'language/phpmailer.lang-pt_br.php',
        'language/phpmailer.lang-ro.php',
        'language/phpmailer.lang-ru.php',
        'language/phpmailer.lang-sk.php',
        'language/phpmailer.lang-sl.php',
        'language/phpmailer.lang-sv.php',
        'language/phpmailer.lang-tr.php',
        'language/phpmailer.lang-uk.php',
        'language/phpmailer.lang-vi.php',
        'language/phpmailer.lang-zh.php',
        'language/phpmailer.lang-zh_cn.php'
    ) as $file) {
        @unlink($mailer_old.'/'.$file);
    }
    @rmdir($mailer_old.'/language');
    @rmdir($mailer_old);
}
