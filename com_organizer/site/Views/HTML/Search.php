<?php
/**
 * @package     Organizer
 * @extension   com_organizer
 * @author      James Antrim, <james.antrim@nm.thm.de>
 * @copyright   2020 TH Mittelhessen
 * @license     GNU GPL v.3
 * @link        www.thm.de
 */

namespace THM\Organizer\Views\HTML;

use Joomla\CMS\Uri\Uri;
use stdClass;
use THM\Organizer\Adapters\{HTML, Text};

/** @inheritDoc */
class Search extends ListView
{
    /** @inheritDoc */
    protected function completeItem(int $index, stdClass $item, array $options = []): void
    {
        $attribs = ['target' => '_blank'];
        $result  = '<span class="resource-item">' . $item->text . '</span>';

        if ($item->description) {
            $result .= '<br><span class="comment">';
            $result .= is_array($item->description) ? implode(', ', $item->description) : $item->description;
            $result .= '</span>';
        }

        $links        = [];
        $item->result = $result;

        foreach ($item->links as $type => $link) {
            $icon = '';
            $text = '';

            switch ($type) {
                case 'curriculum':
                    $icon = '<span class="icon-grid-2"></span>';
                    $text = Text::_('CURRICULUM');
                    break;
                case 'grid':
                    $icon = '<span class="icon-calendar"></span>';
                    $text = Text::_('SCHEDULE');
                    break;
                case 'list':
                    $icon = '<span class="icon-list"></span>';
                    $text = Text::_('INSTANCES');
                    break;
                case 'subjects':
                    $icon = '<span class="icon-list"></span>';
                    $text = Text::_('SUBJECTS');
                    break;
                case 'subject_item':
                    $icon = '<span class="icon-book"></span>';
                    $text = Text::_('SUBJECT');
                    break;
            }

            $links[] = HTML::link(Uri::base() . $link, $icon . $text, $attribs);
        }

        $item->links = implode(' ', $links);
    }

    /**
     * Processes the items in a manner specific to the view, so that a generalized  output in the layout can occur.
     * @return void processes the class items property
     */
    protected function completeItems(array $options = []): void
    {
        $index = 0;
        $start = (int) $this->state->get('list.start');
        $end   = $start + (int) $this->state->get('list.limit');

        foreach ($this->items as $key => $item) {
            // Emulate pagination.
            if ($end and $key >= $end) {
                unset($this->items[$key]);
                continue;
            }

            if ($start and $key < $start) {
                unset($this->items[$key]);
                continue;
            }

            $this->completeItem($index, $item);
            $index++;
        }
    }

    /** @inheritDoc */
    public function display($tpl = null): void
    {
        $this->state = $this->getModel()->getState();

        $this->empty = $this->state->get('filter.search') ? '' : Text::_('NO_SEARCH_QUERY');

        parent::display($tpl);
    }

    /** @inheritDoc */
    protected function initializeColumns(): void
    {
        $this->headers = [
            'result' => [
                'properties' => ['class' => 'w-10 d-md-table-cell', 'scope' => 'col'],
                'title'      => Text::_('RESOURCE'),
                'type'       => 'text'
            ],
            'links'  => [
                'properties' => ['class' => 'w-10 d-md-table-cell', 'scope' => 'col'],
                'title'      => Text::_('LINKS'),
                'type'       => 'text'
            ],
        ];
    }
}
