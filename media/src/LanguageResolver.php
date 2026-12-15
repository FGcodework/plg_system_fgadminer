<?php

/**
 * @license GNU/GPLv3
 *
 * Determines which language Adminer should speak, based on the Joomla
 * backend language of the logged-in user (not on the browser's
 * Accept-Language header, which Adminer would otherwise fall back to).
 */

namespace FG\AdminerJ6;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;

class LanguageResolver
{
    private const SPECIAL_MAP = [
        'pt-br' => 'pt-br',
    ];

    private const ADMINER_SUPPORTED_LANGS = [
        'en', 'ar', 'bg', 'bn', 'bs', 'ca', 'cs', 'da', 'de', 'el', 'es',
        'et', 'fa', 'fi', 'fr', 'gl', 'he', 'hi', 'hr', 'hu', 'id', 'it',
        'ja', 'ka', 'ko', 'lt', 'lv', 'ms', 'nl', 'no', 'pl', 'pt',
        'pt-br', 'ro', 'ru', 'sk', 'sl', 'sr', 'sv', 'ta', 'th', 'tr',
        'uk', 'uz',
    ];

    private DatabaseInterface $db;

    public function __construct(DatabaseInterface $db)
    {
        $this->db = $db;
    }

    /**
     * @param int         $userId    ID of the logged-in Super User
     * @param string|null $knownTag  Language tag, if authentication has
     *                               already determined it directly from the
     *                               Joomla User object (framework branch) —
     *                               in that case no further SQL queries run.
     * @return string Language code supported by Adminer (e.g. "sk", "en")
     */
    public function resolve(int $userId, ?string $knownTag = null): string
    {
        try {
            $tag = $knownTag ?: $this->userLanguageFromDb($userId);
            $tag = $tag ?: $this->adminDefaultLanguageFromDb();

            return $tag ? $this->mapToAdminerCode($tag) : 'en';
        } catch (\Throwable $e) {
            // A language detection failure is not critical — Adminer falls back to 'en'.
            return 'en';
        }
    }

    private function userLanguageFromDb(int $userId): ?string
    {
        $db = $this->db;

        $query = $db->getQuery(true)
            ->select($db->quoteName('params'))
            ->from($db->quoteName('#__users'))
            ->where($db->quoteName('id') . ' = ' . $userId);
        $paramsJson = $db->setQuery($query, 0, 1)->loadResult();

        if (empty($paramsJson)) {
            return null;
        }

        $params = json_decode($paramsJson, true);

        return (is_array($params) && !empty($params['language'])) ? $params['language'] : null;
    }

    /**
     * If the user left "Site Default", fall back to the global admin
     * default language from the com_languages parameters.
     */
    private function adminDefaultLanguageFromDb(): ?string
    {
        $db = $this->db;

        $query = $db->getQuery(true)
            ->select($db->quoteName('params'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('com_languages'))
            ->where($db->quoteName('client_id') . ' = 1');
        $paramsJson = $db->setQuery($query, 0, 1)->loadResult();

        if (empty($paramsJson)) {
            return null;
        }

        $params = json_decode($paramsJson, true);

        return (is_array($params) && !empty($params['administrator'])) ? $params['administrator'] : null;
    }

    /**
     * Joomla tag (xx-YY) → Adminer code. Adminer mostly uses 2-letter
     * codes, with the exception of pt-br.
     */
    private function mapToAdminerCode(string $joomlaTag): string
    {
        $lower    = strtolower($joomlaTag);
        $langCode = self::SPECIAL_MAP[$lower] ?? strtolower(substr($joomlaTag, 0, 2));

        return in_array($langCode, self::ADMINER_SUPPORTED_LANGS, true) ? $langCode : 'en';
    }
}
