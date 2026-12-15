<?php

/**
 * @author     mediahof, Kiel-Germany
 * @link       http://www.mediahof.de
 * @copyright  Copyright (c) 2013 - 2015 mediahof. All rights reserved.
 * @license    GNU/GPLv3 http://www.gnu.org/licenses/gpl-3.0.html
 *
 * Joomla 6 compatible port:
 * - Replaced JPlugin          → CMSPlugin
 * - Replaced JFactory         → Factory
 * - Replaced JText            → Text
 * - Replaced JUri             → Uri
 * - Replaced JToolbarHelper   → ToolbarHelper
 * - implements SubscriberInterface (since 2.10.1 — see onGetIcons() below
 *   for the full story of the two earlier failed attempts and the final
 *   fix, verified against the real, merged Joomla core PR #39172, which
 *   migrates exactly this same event in the same way).
 */

defined('_JEXEC') or die;

use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\Event\SubscriberInterface;
use Joomla\Module\Quickicon\Administrator\Event\QuickIconsEvent;

class PlgSystemFgadminer extends CMSPlugin implements SubscriberInterface
{
    /**
     * @return array<string, string>
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onBeforeRender' => 'onBeforeRender',
            'onAfterRender'  => 'onAfterRender',
            'onGetIcons'     => 'onGetIcons',
        ];
    }

    /**
     * Detects whether the current request is the Adminer page.
     */
    private function isFgadminerPage(): bool
    {
        $app   = Factory::getApplication();
        $input = $app->getInput();

        return !$app->isClient('site')
            && $input->get('fgadminer')
            && $input->get('option') === 'com_admin'
            && $input->get('view') === 'sysinfo';
    }

    public function onBeforeRender(): void
    {
        if (!$this->isFgadminerPage()) {
            return;
        }

        $app = Factory::getApplication();
        $doc = $app->getDocument();

        ToolbarHelper::title(Text::_('FG Adminer'), 'database');

        $doc->setBuffer('', 'modules', 'submenu');

        // Hide the Joomla toolbar and system messages.
        $doc->addStyleDeclaration('
            /* Found from real DOM measurements (not by guessing):
               html.scrollHeight was exactly 50px larger than
               html.clientHeight — that was the outer scrollbar. However,
               #wrapper/.container-main/#content/#adminer-wrap all had
               scrollHeight === clientHeight (none of them overflowed on
               its own) — the cause was elsewhere: #wrapper is
               display:flex (a row, sidebar next to the content). The
               sidebar has many menu items and is naturally taller than
               the viewport — a flexbox row stretches its children to the
               height of the tallest one by default (align-items:stretch),
               so the tall sidebar also stretched .container-main, even
               though its own content (our #adminer-wrap, correctly
               computed by JS) needed less. Without a height limit on
               body/html this difference overflowed the page as a whole.

               Fix: limit html/body to the viewport height (no risk of
               losing content this time — #adminer-wrap already has its
               own JS-computed height, independent of this) and give the
               sidebar its OWN scroll instead of letting it stretch the
               whole page.
             */
            html, body { height: 100%; overflow: hidden; }
            #sidebar-wrapper { overflow-y: auto; max-height: 100vh; }

            #toolbar-box, #subhead-container { display: none !important; }
            #system-message-container { display: none !important; }
            #adminer-wrap { width: 100%; }
            #adminer-wrap iframe {
                width: 100%; height: 100%;
                border: none; display: block;
            }
        ');

        // The height of #adminer-wrap is computed in JS, not guessed in CSS.
        //
        // History (versions 2.10.4/2.10.5): we first tried a fixed
        // `calc(100vh - 56px)` — it failed, because the real header height
        // is site-specific (custom logo, extra header items, possibly even
        // a third-party module above the Joomla header such as
        // mod_phocatopmenu). Then a flexbox chain through #wrapper →
        // .container-main → #content → main — that did not fit exactly
        // either (the height was not distributed along the way as it
        // should have been, again giving two scrollbars).
        //
        // Instead of more guessing in CSS: window.innerHeight minus the
        // current position of #adminer-wrap (getBoundingClientRect().top)
        // gives EXACTLY the available space, regardless of what is above
        // it and how tall that is — it works the same on any Atum
        // configuration/template without targeting specific classes/IDs.
        // It is also recomputed when the window is resized.
        $doc->addScriptDeclaration('
            (function () {
                function fgadminerResize() {
                    var wrap = document.getElementById("adminer-wrap");
                    if (!wrap) {
                        return;
                    }
                    var top = wrap.getBoundingClientRect().top;
                    var available = window.innerHeight - top;
                    if (available < 300) {
                        available = 300;
                    }
                    wrap.style.height = available + "px";
                }
                window.addEventListener("resize", fgadminerResize);
                document.addEventListener("DOMContentLoaded", fgadminerResize);
                window.addEventListener("load", fgadminerResize);
                fgadminerResize();

                // Something above #adminer-wrap may finish rendering or
                // change its height only AFTER the "load" event — e.g.
                // icon web fonts, or the custom JS init of a third-party
                // main bar (such as mod_phocatopmenu, placed in a position
                // outside the Atum template, above the whole Joomla
                // header). A short, repeated recomputation after load also
                // catches such delayed layout shifts, whatever causes
                // them — without having to target a specific module or
                // element.
                var fgadminerRechecks = 0;
                var fgadminerTimer = window.setInterval(function () {
                    fgadminerResize();
                    fgadminerRechecks++;
                    if (fgadminerRechecks >= 10) {
                        window.clearInterval(fgadminerTimer);
                    }
                }, 300);
            })();
        ');

        $iframeUrl = Uri::root(true) . '/media/fgadminer/loader.php';
        $escaped   = htmlspecialchars($iframeUrl, ENT_QUOTES, 'UTF-8');

        $html = '<div id="adminer-wrap">'
            . '<iframe src="' . $escaped . '" name="adminer" allowfullscreen></iframe>'
            . '</div>';

        $doc->setBuffer($html, 'component');
    }

    /**
     * Extends (does not replace) the existing Content-Security-Policy with
     * frame-ancestors, so that Adminer can be displayed in an iframe. Called
     * just before the response is sent — after onBeforeRender.
     *
     * Why a SEPARATE additional header instead of parsing and merging the
     * existing CSP: several Content-Security-Policy headers at once are a
     * valid way of combining policies that the standard explicitly
     * anticipates — the browser evaluates them as an INTERSECTION (AND),
     * every additional header can only TIGHTEN an already existing policy,
     * never weaken or replace it. So it is enough to send exactly the one
     * directive we need (`header(..., false)` = append, do not overwrite)
     * and leave everything else — including any number of foreign CSP
     * headers from other plugins — completely untouched.
     *
     * We deliberately do NOT remove or overwrite X-Frame-Options here,
     * even if another security plugin (Admin Tools, RSFirewall...) sent
     * DENY on this page. All modern browsers (Chrome, Firefox, Safari,
     * Edge) prefer the CSP frame-ancestors directive over X-Frame-Options
     * when both are present — so adding the CSP is enough and
     * X-Frame-Options can stay as whoever else set it. The only
     * (negligible) trade-off is that in very old browsers without
     * frame-ancestors support a foreign DENY would block the iframe — a
     * safe, not a dangerous, way to fail.
     */
    public function onAfterRender(): void
    {
        if (!$this->isFgadminerPage()) {
            return;
        }

        header("Content-Security-Policy: frame-ancestors 'self'", false);
    }

    /**
     * Adds an icon for the Joomla Quick Icons module on the Home Dashboard.
     *
     * CAUSE AND FIX — after two earlier failed attempts (2.9.0/2.9.1, both
     * failed live with "array_merge(): Argument #2 must be of type array,
     * string given") the definitive cause was found and verified as
     * follows:
     *
     * `mod_quickicon` (QuickIconHelper.php) reads `result` as a LIST OF
     * RESPONSES, where EACH response is ITSELF a list of icons:
     *
     *   result = [ response_1, response_2, ... ]
     *              response = [ icon_1, icon_2, ... ]
     *
     * The legacy CMSPlugin dispatch (without SubscriberInterface) added
     * this outer nesting AUTOMATICALLY (`$allResults[] = $result`, where
     * $result was the whole return value of the method — so our earlier
     * `return [[icon]];` correctly became one "response"). With
     * SubscriberInterface this legacy layer does NOT run at all
     * (CMSPlugin::registerListeners() returns right after
     * addSubscriber()), so the handler has to do this nesting ITSELF.
     *
     * Both earlier attempts added the icon directly (`$result[] = $icon;`),
     * not a list of icons (`$result[] = [$icon];`) — one level was
     * missing. mod_quickicon then iterated over the STRING VALUES of a
     * single icon (`'index.php?...'`, `'icon-database'`, ...) and passed
     * them to `array_merge($default, $icon)`, which fails with exactly the
     * reported error when given a string instead of an array.
     *
     * Verified: reproduced locally (the correct pattern renders the icon
     * cleanly, the wrong pattern reproduces exactly the reported error)
     * AND directly against Joomla core — the merged PR
     * joomla/joomla-cms#39172 migrates the core plugin
     * `quickicon/privacycheck` from legacy CMSPlugin to exactly this same
     * event (`onGetIcons` / `QuickIconsEvent`) using the identical
     * pattern:
     * `$result[] = [$icon]; $event->setArgument('result', $result);`
     * — no `addResult()`/`ResultAwareInterface` (QuickIconsEvent does not
     * implement it), and no exception from `setArgument()` (that applies
     * only to descendants of AbstractImmutableEvent, which
     * QuickIconsEvent is not).
     */
    public function onGetIcons(QuickIconsEvent $event): void
    {
        if (Factory::getApplication()->isClient('site')) {
            return;
        }

        $context = $event->getContext();

        // The Home dashboard has several separate instances of the Quick
        // Icons module (e.g. "3rd Party", "System", "Notifications") and
        // EACH of them calls onGetIcons separately, with its own $context
        // (shown in the module UI as "Group"). Without this check the icon
        // would be returned to each of them, so it would appear in all
        // panels at once.
        //
        // By default it only reacts to 'mod_quickicon' (the default/"3rd
        // Party" panel). It can be changed in the plugin settings — find
        // the target panel in Administrator → Extensions → Modules → the
        // given Quick Icons module → the "Group" field.
        $targetContext = (string) $this->params->get('quickicon_context', 'mod_quickicon');

        if ($context !== $targetContext) {
            return;
        }

        $icon = [
            'link'   => 'index.php?option=com_admin&view=sysinfo&fgadminer=true',
            'image'  => 'icon-database',
            'icon'   => 'icon-database',
            'text'   => Text::_('FG Adminer'),
            'id'     => 'plg_system_fgadminer',
            'access' => [
                'core.manage',
                'com_config',
                'core.admin',
                'com_config',
            ],
            'group'  => 'MOD_QUICKICON_MAINTENANCE',
        ];

        // Critical: $result[] = [$icon]; — NOT $result[] = $icon;
        // (the missing outer level = exactly the bug from 2.9.0/2.9.1).
        $result   = $event->getArgument('result', []);
        $result[] = [$icon];

        $event->setArgument('result', $result);
    }
}
