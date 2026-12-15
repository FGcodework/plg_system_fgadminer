<?php
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Installer script for plg_system_fgadminer.
 *
 * Handles the cleanup on uninstall. An orphaned
 * media/fgadminer/adminer.php without active Joomla authorization would
 * be exactly the critical scenario of an unauthenticated, directly
 * reachable Adminer, should it be left behind after uninstallation for
 * any reason. Merely DISABLING the plugin is not enough on its own (the
 * loader checks the enabled state itself), and UNINSTALLING should
 * likewise really clean up after itself rather than rely solely on
 * Joomla's own installer, which would normally remove media/fgadminer/
 * by itself according to the <media> manifest — this is a safety net for
 * the case that something is left behind for any reason (permissions,
 * an interrupted uninstall, files added outside the manifest).
 *
 * The pattern was verified directly against official sources (not
 * guessed): the Joomla Manual repository (github.com/joomla/Manual), and
 * two Joomla core PRs (#37091 "Extension installer script enhancements"
 * from J4.2, #42896 a fix of the exact method signatures) — all three
 * independently confirm the same ServiceProviderInterface pattern and
 * the exact method signatures used below.
 */
return new class () implements ServiceProviderInterface {
    public function register(Container $container)
    {
        $container->set(
            InstallerScriptInterface::class,
            new class () implements InstallerScriptInterface {
                public function install(InstallerAdapter $adapter): bool
                {
                    return true;
                }

                public function update(InstallerAdapter $adapter): bool
                {
                    return true;
                }

                public function uninstall(InstallerAdapter $adapter): bool
                {
                    $this->deleteAuditLog();
                    $this->cleanupMediaFolder();

                    return true;
                }

                public function preflight(string $type, InstallerAdapter $adapter): bool
                {
                    return true;
                }

                public function postflight(string $type, InstallerAdapter $adapter): bool
                {
                    return true;
                }

                /**
                 * Deletes the plugin's own technical audit log
                 * (logs/fgadminer_access.php) — there is no point in leaving
                 * it behind after uninstalling a plugin that will never read
                 * or append to it again.
                 */
                private function deleteAuditLog(): void
                {
                    $path = JPATH_ROOT . '/logs/fgadminer_access.php';

                    if (is_file($path)) {
                        @unlink($path);
                    }
                }

                /**
                 * An extra safety net: verify/clean the media/fgadminer/
                 * folder. Under normal circumstances the Joomla installer
                 * removes it itself (according to the <media> manifest) —
                 * this runs only AFTER that, so in the usual case it finds
                 * an empty/non-existent folder and does nothing. It only
                 * matters for the edge case where something is left there
                 * for any reason.
                 */
                private function cleanupMediaFolder(): void
                {
                    $path = JPATH_ROOT . '/media/fgadminer';

                    // The folder itself may be a symlink (is_dir() follows
                    // it). Never descend into it — that would empty
                    // whatever it points to. Only remove the link itself.
                    if (is_link($path)) {
                        $this->removeLink($path);

                        return;
                    }

                    if (!is_dir($path)) {
                        return;
                    }

                    // Belt and braces: the resolved path must be exactly
                    // <real media folder>/fgadminer. (A symlinked parent
                    // such as /media itself is fine as long as this holds.)
                    $real      = realpath($path);
                    $mediaReal = realpath(JPATH_ROOT . '/media');

                    if (
                        $real === false
                        || $mediaReal === false
                        || $real !== $mediaReal . DIRECTORY_SEPARATOR . 'fgadminer'
                    ) {
                        // Resolves somewhere else (e.g. a Windows junction
                        // that is_link() did not recognise): remove only the
                        // link itself, never the target's contents.
                        $this->removeLink($path);

                        return;
                    }

                    $this->recursiveDelete($path);
                }

                /**
                 * Removes a symlink without following it. unlink() is
                 * enough on Unix; Windows directory symlinks/junctions need
                 * rmdir() instead.
                 */
                private function removeLink(string $path): void
                {
                    if (!@unlink($path)) {
                        @rmdir($path);
                    }
                }

                /**
                 * Deletes the contents of $dir (and $dir itself) without ever
                 * leaving it.
                 *
                 * is_link() is not reliable everywhere: on Windows an NTFS
                 * junction may not be reported as a link, while is_dir()
                 * follows it. So every sub-directory is additionally checked
                 * by its resolved path - it must be exactly
                 * <real path of $dir>/<entry name>. Anything that resolves
                 * elsewhere (symlink, junction, mount point) is treated as a
                 * link: only the link itself is removed, never its target's
                 * contents.
                 */
                private function recursiveDelete(string $dir): void
                {
                    $realDir = realpath($dir);
                    $items   = @scandir($dir);

                    if ($realDir === false || $items === false) {
                        return;
                    }

                    foreach ($items as $item) {
                        if ($item === '.' || $item === '..') {
                            continue;
                        }

                        $itemPath = $dir . '/' . $item;

                        if (is_link($itemPath)) {
                            $this->removeLink($itemPath);
                        } elseif (is_dir($itemPath)) {
                            if ($this->resolvesInside($itemPath, $realDir, $item)) {
                                $this->recursiveDelete($itemPath);
                            } else {
                                // Junction / mount point / anything that
                                // is not a plain child directory: remove the
                                // link only (rmdir() fails harmlessly on a
                                // real non-empty directory).
                                $this->removeLink($itemPath);
                            }
                        } else {
                            @unlink($itemPath);
                        }
                    }

                    @rmdir($dir);
                }

                /**
                 * True when $path resolves to exactly <$realParent>/<$name>.
                 * Windows paths are case-insensitive, so the comparison is
                 * too there.
                 */
                private function resolvesInside(string $path, string $realParent, string $name): bool
                {
                    $real = realpath($path);

                    if ($real === false) {
                        return false;
                    }

                    $expected = rtrim($realParent, '/\\') . DIRECTORY_SEPARATOR . $name;

                    return DIRECTORY_SEPARATOR === '\\'
                        ? strcasecmp($real, $expected) === 0
                        : $real === $expected;
                }
            }
        );
    }
};
