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
    public const LAYOUTS = ['edit' => ['bearbeiten', 'edit']];

    /** @inheritDoc */
    public static function build(array &$query): array
    {
        if (isset($query['format']) or isset($query['task']) or empty($query['view'])) {
            return [];
        }

        return match ($query['view']) {
            'curriculum' => Curricula::build($query),
            'instance', 'instances' => Instances::build($query),
            'subject', 'subjects' => Subjects::build($query),
            default => [],
        };
    }

    /**
     * Removes all query items except option after segment translation has completed.
     * @param array $query
     * @return void
     */
    public static function cleanQuery(array &$query): void
    {
        foreach (array_keys($query) as $key) {
            if ($key === 'option') {
                continue;
            }
            unset($query[$key]);
        }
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

    /** @inheritDoc */
    public static function parse(array &$segments): array
    {
        if (!$segments) {
            return [];
        }

        if (in_array('curriculum', $segments)) {
            return Curricula::parse($segments);
        }

        foreach (['modul', 'module', 'subject', 'subjects'] as $view) {
            if (in_array($view, $segments)) {
                return Subjects::parse($segments);
            }
        }

        foreach (['appointment', 'appointments', 'termin', 'termine'] as $view) {
            if (in_array($view, $segments)) {
                return Instances::parse($segments);
            }
        }

        return [];
    }

    /** @inheritDoc */
    public static function preprocess(array $query): array
    {
        return $query;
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
