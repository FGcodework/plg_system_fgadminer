<?php
/**
 * PHPStan bootstrap — declares Joomla core classes/constants that
 * PHPStan does not otherwise know (Joomla itself is not part of this
 * package, only its runtime dependency). Without composer/packagist
 * access in the environment where this package was assembled, it could
 * not be verified live that this list is complete — PHPStan may report
 * further missing symbols that need to be added here.
 */

if (!defined('_JEXEC')) {
    define('_JEXEC', 1);
}
if (!defined('JPATH_BASE')) {
    define('JPATH_BASE', __DIR__);
}
if (!defined('JPATH_ROOT')) {
    define('JPATH_ROOT', __DIR__);
}
if (!defined('JPATH_LIBRARIES')) {
    define('JPATH_LIBRARIES', __DIR__);
}

if (!class_exists('JConfig')) {
    class JConfig
    {
        public $host = '';
        public $user = '';
        public $password = '';
        public $db = '';
        public $dbprefix = '';
        public $dbtype = '';
        public $secret = '';
        public $lifetime = '15';
    }
}
