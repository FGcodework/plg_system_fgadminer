<?php
/**
 * patch-adminer.php
 *
 * Inserts defined('_JEXEC') or die; right after the "namespace Adminer;"
 * declaration in a freshly downloaded Adminer file from adminer.org — exactly
 * the step that has to be done after EVERY update of
 * media/adminer.php (see README.md -> "Updating the bundled Adminer").
 *
 * Without this guard the file is directly executable over HTTP, completely
 * outside Joomla authorization — see CHANGELOG.md, version 2.8.7.
 *
 * USAGE:
 *   php tools/patch-adminer.php path/to/adminer.php
 *
 *   Without an argument it tries "adminer.php" in the current directory.
 *
 * The script is idempotent — if the guard is already present, it changes
 * nothing and exits successfully (safe to run repeatedly, e.g. by mistake
 * a second time).
 *
 * After patching it automatically runs `php -l` on the resulting file to
 * verify that nothing got broken (requires php-cli in PATH; if it is not
 * available, this step is only skipped with a warning — the patch itself
 * is not affected).
 */

$path = $argv[1] ?? 'adminer.php';

function fail(string $message): void
{
    fwrite(STDERR, "ERROR: $message\n");
    exit(1);
}

if (!file_exists($path)) {
    fail("File '$path' does not exist.");
}

if (!is_writable($path)) {
    fail("File '$path' is not writable.");
}

$original = file_get_contents($path);
if ($original === false) {
    fail("Could not read '$path'.");
}

$guard = "defined('_JEXEC') or die;";

// Already patched? (idempotence)
if (strpos($original, $guard) !== false) {
    echo "OK: '$path' already contains the guard, nothing changed.\n";
    exit(0);
}

// Find "namespace Adminer;" — tolerant to whitespace/line breaks, since the
// adminer.org file is minified and the format can differ slightly between
// versions (e.g. "namespace\nAdminer;" vs "namespace Adminer;").
$pattern = '/namespace\s+Adminer\s*;/';

if (!preg_match($pattern, $original, $matches, PREG_OFFSET_CAPTURE)) {
    fail(
        "Could not find the 'namespace Adminer;' declaration in '$path'.\n" .
        "  Either this is not an Adminer file, or its format has changed so\n" .
        "  much that it has to be handled manually (see README.md)."
    );
}

$matchText   = $matches[0][0];
$matchOffset = $matches[0][1];
$insertAt    = $matchOffset + strlen($matchText);

$patched = substr($original, 0, $insertAt)
    . "\n" . $guard . "\n"
    . substr($original, $insertAt);

// Safety check: the guard MUST NOT end up before the namespace declaration
// (PHP requires the namespace to be the very first statement in the file) —
// verify that we inserted the guard AFTER "namespace Adminer;", not before it.
$guardPos     = strpos($patched, $guard);
$namespacePos = strpos($patched, $matchText);
if ($guardPos === false || $namespacePos === false || $guardPos < $namespacePos) {
    fail('Internal error: the guard would end up before the namespace declaration. Nothing was saved.');
}

if (file_put_contents($path, $patched) === false) {
    fail("Could not write '$path'.");
}

echo "OK: guard inserted into '$path' (after '" . trim($matchText) . "').\n";

// Optional syntax check via php -l, if available.
$phpBinary = PHP_BINARY ?: 'php';
exec(escapeshellarg($phpBinary) . ' -l ' . escapeshellarg($path) . ' 2>&1', $lintOutput, $lintExitCode);

if ($lintExitCode === 0) {
    echo "OK: php -l confirmed that the file syntax is fine.\n";
} else {
    fwrite(STDERR, "WARNING: php -l reported a problem after patching:\n");
    fwrite(STDERR, implode("\n", $lintOutput) . "\n");
    fwrite(STDERR, "Check the file manually before uploading it to a server.\n");
    exit(2);
}
