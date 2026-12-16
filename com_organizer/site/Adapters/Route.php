<?php
/**
 * @package     Organizer
 * @extension   com_organizer
 * @author      James Antrim, <james.antrim@nm.thm.de>
 * @copyright   2020 TH Mittelhessen
 * @license     GNU GPL v.3
 * @link        www.thm.de
 */

namespace THM\Organizer\Adapters;

use Joomla\CMS\{Factory, Router\Route as Core, Router\Router, Uri\Uri};

/** @inheritDoc */
class Route extends Core
{
    /**
     * The route object so we don't have to keep fetching it.
     *
     * @var    Router[]
     */
    private static array $_router = [];

    /** @inheritDoc */
    public static function link($client, $url, $xhtml = true, $tls = self::TLS_IGNORE, $absolute = false): string
    {
        // If we cannot process this $url exit early.
        if (!is_array($url) && (!str_starts_with($url, '?'))) {
            return $url;
        }

        // Get the router instance, only attempt when a client name is given.
        if ($client && !isset(self::$_router[$client])) {
            self::$_router[$client] = Factory::getContainer()->get(ucfirst($client) . 'Router');
        }

        // Build route.
        $uri  = self::$_router[$client]->build($url)->toString();
        $host = Uri::base(true) . '/';

        return str_replace($host, '', $uri);
    }
}