<?php
/**
 * @package     Organizer
 * @extension   pkg_organizer
 * @author      James Antrim, <james.antrim@nm.thm.de>
 * @copyright   2023 TH Mittelhessen
 * @license     GNU GPL v.3
 * @link        www.thm.de
 */


namespace THM\Organizer\Views\HTML;

use Joomla\CMS\Uri\Uri;
use Joomla\CMS\HTML\Helpers\Sidebar;
use THM\Organizer\Adapters\{Application, Document, HTML, Text};
use THM\Organizer\Helpers\{Can, Organizations};

/**
 * Adds a function for an administrative menu / table of contents
 */
trait ToCed
{
    public function addToC(): void
    {
        if (!Application::backend()) {
            return;
        }

        Document::style('sidebar');

        $viewName = strtolower(Application::uqClass($this));

        Sidebar::addEntry(
            HTML::icon('fa fa-home') . ' Organizer',
            $this->menURL('organizer'),
            $viewName === 'organizer'
        );


        if (Organizations::schedulableIDs()) {
            $spanText = Text::_('SCHEDULING');
            Text::unpack($spanText);
            $spanText = '<span class="menu-spacer">' . $spanText . '</span>';
            Sidebar::addEntry($spanText);

            $items = [];

            $items[Text::_('CATEGORIES')]      = [
                'url'    => $this->menURL('categories'),
                'active' => $viewName === 'categories'
            ];
            $items[Text::_('COURSES')]         = [
                'url'    => $this->menURL('courses'),
                'active' => $viewName === 'courses'
            ];
            $items[Text::_('EVENT_TEMPLATES')] = [
                'url'    => $this->menURL('events'),
                'active' => $viewName === 'events'
            ];
            $items[Text::_('GROUPS')]          = [
                'url'    => $this->menURL('groups'),
                'active' => $viewName === 'groups'
            ];
            $items[Text::_('SCHEDULES')]       = [
                'url'    => $this->menURL('schedules'),
                'active' => $viewName === 'schedules'
            ];
            $items[Text::_('UNITS')]           = [
                'url'    => $this->menURL('units'),
                'active' => $viewName === 'units'
            ];

            ksort($items);

            // Uploading a schedule should always be the first menu item and will never be the active submenu item.
            $prepend = [
                '<span class="fa fa-plus"></span> ' . Text::_('IMPORT_SCHEDULE') => [
                    'url'    => $this->menURL('importschedule'),
                    'active' => false
                ]
            ];

            $items = $prepend + $items;

            foreach ($items as $key => $value) {
                Text::unpack($key);
                Sidebar::addEntry($key, $value['url'], $value['active']);
            }
        }

        if (Organizations::documentableIDs()) {
            $spanText = Text::_('DOCUMENTATION');
            Text::unpack($spanText);
            $spanText = '<span class="menu-spacer">' . $spanText . '</span>';
            Sidebar::addEntry($spanText);

            $items = [];

            $items[Text::_('FIELD_COLORS')] = [
                'url'    => $this->menURL('fieldcolors'),
                'active' => $viewName === 'fieldcolors'
            ];
            $items[Text::_('POOLS')]        = [
                'url'    => $this->menURL('pools'),
                'active' => $viewName === 'pools'
            ];
            $items[Text::_('PROGRAMS')]     = [
                'url'    => $this->menURL('programs'),
                'active' => $viewName === 'programs'
            ];
            $items[Text::_('SUBJECTS')]     = [
                'url'    => $this->menURL('subjects'),
                'active' => $viewName === 'subjects'
            ];
            ksort($items);
            foreach ($items as $key => $value) {
                Text::unpack($key);
                Sidebar::addEntry($key, $value['url'], $value['active']);
            }
        }

        if (Can::manage('persons')) {
            $spanText = Text::_('HUMAN_RESOURCES');
            Text::unpack($spanText);
            $spanText = '<span class="menu-spacer">' . $spanText . '</span>';
            Sidebar::addEntry($spanText);
            Sidebar::addEntry(
                Text::_('PERSONS'),
                $this->menURL('persons'),
                $viewName === 'persons'
            );
        }

        if (Can::fm()) {
            $spanText = Text::_('FACILITY_MANAGEMENT');
            Text::unpack($spanText);
            $spanText = '<span class="menu-spacer">' . $spanText . '</span>';
            Sidebar::addEntry($spanText);

            $items = [];

            $items[Text::_('BUILDINGS')]      = [
                'url'    => $this->menURL('buildings'),
                'active' => $viewName === 'buildings'
            ];
            $items[Text::_('CAMPUSES')]       = [
                'url'    => $this->menURL('campuses'),
                'active' => $viewName === 'campuses'
            ];
            $items[Text::_('CLEANINGGROUPS')] = [
                'url'    => $this->menURL('cleaninggroups'),
                'active' => $viewName === 'cleaninggroups'
            ];
            $items[Text::_('MONITORS')]       = [
                'url'    => $this->menURL('monitors'),
                'active' => $viewName === 'monitors'
            ];
            $items[Text::_('ROOMS')]          = [
                'url'    => $this->menURL('rooms'),
                'active' => $viewName === 'rooms'
            ];
            $items[Text::_('ROOM_KEYS')]      = [
                'url'    => $this->menURL('roomkeys'),
                'active' => $viewName === 'roomkeys'
            ];
            $items[Text::_('ROOM_TYPES')]     = [
                'url'    => $this->menURL('roomtypes'),
                'active' => $viewName === 'roomtypes'
            ];
            ksort($items);
            foreach ($items as $key => $value) {
                Text::unpack($key);
                Sidebar::addEntry($key, $value['url'], $value['active']);
            }
        }

        if (Can::administrate()) {
            $spanText = Text::_('ADMINISTRATION');
            Text::unpack($spanText);
            $spanText = '<span class="menu-spacer">' . $spanText . '</span>';
            Sidebar::addEntry($spanText);

            $items = [];

            $items[Text::_('ATTENDANCE_TYPES')] = [
                'url'    => $this->menURL('attendancetypes'),
                'active' => $viewName === 'attendancetypes'
            ];
            $items[Text::_('BOOKINGS')]         = [
                'url'    => $this->menURL('bookings'),
                'active' => $viewName === 'bookings'
            ];
            $items[Text::_('COLORS')]           = [
                'url'    => $this->menURL('colors'),
                'active' => $viewName === 'colors'
            ];
            $items[Text::_('DEGREES')]          = [
                'url'    => $this->menURL('degrees'),
                'active' => $viewName === 'degrees'
            ];
            $items[Text::_('FIELDS')]           = [
                'url'    => $this->menURL('fields'),
                'active' => $viewName === 'fields'
            ];
            $items[Text::_('FOCI')]             = [
                'url'    => $this->menURL('foci'),
                'active' => $viewName === 'foci'
            ];
            $items[Text::_('GRIDS')]            = [
                'url'    => $this->menURL('grids'),
                'active' => $viewName === 'grids'
            ];
            $items[Text::_('HOLIDAYS')]         = [
                'url'    => $this->menURL('holidays'),
                'active' => $viewName === 'holidays'
            ];
            $items[Text::_('METHODS')]          = [
                'url'    => $this->menURL('methods'),
                'active' => $viewName === 'methods'
            ];
            $items[Text::_('MINORS')]           = [
                'url'    => $this->menURL('minors'),
                'active' => $viewName === 'minors'
            ];
            $items[Text::_('NOMINA')]           = [
                'url'    => $this->menURL('nomina'),
                'active' => $viewName === 'nomina'
            ];
            $items[Text::_('ORGANIZATIONS')]    = [
                'url'    => $this->menURL('organizations'),
                'active' => $viewName === 'organizations'
            ];
            $items[Text::_('PARTICIPANTS')]     = [
                'url'    => $this->menURL('participants'),
                'active' => $viewName === 'participants'
            ];
            $items[Text::_('PROGRAM_FORMS')]    = [
                'url'    => $this->menURL('programforms'),
                'active' => $viewName === 'programforms'
            ];
            $items[Text::_('PROGRAM_TYPES')]    = [
                'url'    => $this->menURL('programtypes'),
                'active' => $viewName === 'programtypes'
            ];
            $items[Text::_('RUNS')]             = [
                'url'    => $this->menURL('runs'),
                'active' => $viewName === 'runs'
            ];
            $items[Text::_('TERMS')]            = [
                'url'    => $this->menURL('terms'),
                'active' => $viewName === 'terms'
            ];
            ksort($items);
            foreach ($items as $key => $value) {
                Text::unpack($key);
                Sidebar::addEntry($key, $value['url'], $value['active']);
            }
        }

        $this->sidebar = Sidebar::render();
    }

    /**
     * Creates the menu url.
     * @param string $view
     * @return string
     */
    private function menURL(string $view): string
    {
        return Uri::base() . '?option=com_organizer&view=' . strtolower($view);
    }
}