<?php

/**
 * PHPStan stubs - scanned for symbols only, never executed.
 *
 * Joomla and Adminer are runtime dependencies of the host site and are not
 * installed in CI. PHPStan refuses to ignore "extends/implements unknown
 * class" errors, so the few base types this plugin builds on are declared
 * here (minimal shapes, just enough for analysis).
 */

namespace Joomla\Event {
    interface SubscriberInterface
    {
        /**
         * @return array<string, string>
         */
        public static function getSubscribedEvents(): array;
    }
}

namespace Joomla\CMS\Plugin {
    class CMSPlugin
    {
        /** @var \Joomla\Registry\Registry */
        protected $params;

        /** @var \Joomla\CMS\Application\CMSApplicationInterface */
        protected $app;
    }
}

namespace Adminer {
    const ME = '';

    class Adminer
    {
        public function name()
        {
            return '';
        }

        public function credentials()
        {
            return [];
        }

        public function database()
        {
            return '';
        }

        public function permanentLogin($create = false)
        {
            return '';
        }

        public function login($login, $password)
        {
            return true;
        }

        public function queryTimeout()
        {
            return 2;
        }

        public function csp(array $csp)
        {
            return $csp;
        }

        public function head($dark = null)
        {
            return true;
        }

        public function headers()
        {
            return true;
        }
    }
}

namespace {
    class JLoader
    {
        public static function registerNamespace($prefix, $path, $reset = false, $prepend = false, $type = 'psr4')
        {
        }
    }
}
