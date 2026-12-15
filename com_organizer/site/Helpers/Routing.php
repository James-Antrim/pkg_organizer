<?php
/**
 * @package     Organizer
 * @extension   com_organizer
 * @author      James Antrim, <james.antrim@nm.thm.de>
 * @copyright   2020 TH Mittelhessen
 * @license     GNU GPL v.3
 * @link        www.thm.de
 */

namespace THM\Organizer\Helpers;

use Joomla\CMS\Uri\Uri;
use THM\Organizer\Adapters\{Application, Input};

/**
 * Class provides routing functions from a centrally available access point.
 */
class Routing implements Routable
{

    /** @inheritDoc */
    public static function preprocess(array $query): array
    {
        return $query;
    }


    /** @inheritDoc */
    public static function build(array &$query): array
    {
        $segments = $query;
        return $segments;
    }


    /** @inheritDoc */
    public static function parse(array &$segments): array
    {
        $query = $segments;
        return $query;
    }

    /**
     * Builds the base url for redirection
     * @return string the root url to redirect to
     */
    public static function getRedirectBase(): string
    {
        $base = Uri::base();

        if (Application::backend()) {
            return "$base?option=com_organizer";
        }

        // If the menu is plausible redirect
        if ($menuID = Input::itemID() and !Application::menuItem($menuID)->home) {
            return $base . Application::menuItem($menuID)->route . '?';
        }

        return "$base?option=com_organizer";
    }

    /**
     * Generates a link to a controller function.
     *
     * @param string $task the controller and function to be accessed
     * @param int    $id   the optional id of the resource to be displayed in the view
     *
     * @return string the task url
     */
    public static function getTaskURL(string $task, int $id = 0): string
    {
        $url = Uri::base() . "?option=com_organizer&task=$task";

        if ($id) {
            $url .= "&id=$id";
        }

        return $url;
    }

    /**
     * Generates a link to a view.
     *
     * @param string $view the view to be accessed
     * @param int    $id   the optional id of the resource to be displayed in the view
     *
     * @return string the view url
     */
    public static function getViewURL(string $view, int $id = 0): string
    {
        $url = Uri::base() . '?option=com_organizer&view=' . strtolower($view);

        if ($id) {
            $url .= "&id=$id";
        }

        return $url;
    }
}
/*
AttendanceType/s
Building/s
Campus/es
Category/ies
Checkin
CleaningGroup/s
Color/s
*/
