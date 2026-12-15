<?php
/**
 * PHPUnit bootstrap for plg_system_fgadminer.
 *
 * Only the "pure" logic is tested (no DB/Joomla framework/Adminer
 * dependency) — the classes in media/src/ that contain no I/O:
 * AclEvaluator, IpMatcher, ClientIpResolver, AdminerDriverResolver. The other classes
 * (Authenticator, PluginSettings, AuditLogger, LanguageResolver,
 * SessionToken) have direct DB/Joomla Framework/cookie dependencies and
 * are not unit-tested here — they would require a mocked
 * DatabaseInterface or a live Joomla run, which is out of scope for this
 * test suite (deliberately, so that the tests stay fast and need no
 * DB/Joomla installation).
 *
 * The defined('_JEXEC') guard in all src/ classes requires this constant
 * to be set before they are loaded — the tests run outside Joomla, so we
 * simulate it here.
 */

define('_JEXEC', 1);

require_once __DIR__ . '/../media/src/AclEvaluator.php';
require_once __DIR__ . '/../media/src/IpMatcher.php';
require_once __DIR__ . '/../media/src/ClientIpResolver.php';
require_once __DIR__ . '/../media/src/AdminerDriverResolver.php';
