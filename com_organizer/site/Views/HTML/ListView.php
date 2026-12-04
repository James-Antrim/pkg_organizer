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

use Joomla\CMS\MVC\View\ListView as Core;
use Joomla\CMS\Uri\Uri;
use stdClass;
use THM\Organizer\Adapters\{Application, Document, Input, Text, Toolbar};
use THM\Organizer\Controllers\Controller;
use THM\Organizer\Helpers\Can;
use THM\Organizer\Layouts\HTML\Row;

/** @inheritDoc */
abstract class ListView extends Core
{
    use Configured;
    use Tasked;
    use Titled;
    use ToCed;

    /** @var bool the value of the relevant authorizations in context. */
    public bool $allowBatch = false;
    protected string $baseURL = '';
    /** @var string The default text for an empty result set. */
    public string $empty = '';
    /** @var array The header information to display indexed by the referenced attribute. */
    public array $headers = [];
    protected string $layout = 'list';
    /** @var array the open items. */
    public array $toDo = [];

    /**
     * Constructor
     *
     * @param array $config An optional associative array of configuration settings.
     */
    public function __construct(array $config)
    {
        $this->toDo[] = 'Language toggle from dynamic content.';
        $this->option = 'com_organizer';

        // If this is not explicitly set going in Joomla will default to default without looking at the object property value.
        if (Application::dynamic()) {
            $this->layout = Input::string('layout') ?: $this->layout;
        }
        else {
            $this->layout = Input::parameters()->get('layout') ?: $this->layout;
        }
        $config['layout'] = $this->layout;

        parent::__construct($config);

        $this->baseURL = $this->baseURL ?: Uri::base() . 'index.php?option=com_organizer';
        $this->configure();
    }

    /**
     * Adds the add and delete buttons to the toolbar.
     * @return void
     */
    protected function addBasicButtons(): void
    {
        $this->addAdd();
        $this->addDelete();
    }

    /**
     * Adds a button to delete resources.
     */
    protected function addAdd(): void
    {
        $controller = $this->getName();
        $toolbar    = Toolbar::instance();
        $toolbar->addNew("$controller.add", Text::_('ADD'));
    }

    /**
     * Adds a button to delete resources.
     */
    protected function addDelete(): void
    {
        $controller = $this->getName();
        $toolbar    = Toolbar::instance();
        $toolbar->delete("$controller.delete", Text::_('DELETE'))->message(Text::_('DELETE_CONFIRM'))->listCheck(true);
    }

    /** @inheritDoc */
    protected function addToolBar(): void
    {
        // MVC name identity is now the internal standard
        $controller = $this->getName();
        $this->title(strtoupper($controller));

        if (Application::backend() and Can::administrate()) {
            $toolbar = Toolbar::instance();
            $toolbar->preferences('com_organizer');
        }
    }

    /**
     * Checks user authorization and initiates redirects accordingly. General access is now regulated through the
     * below-mentioned functions. Views with public access can be further restricted here as necessary.
     * @return void
     * @see Controller::display(), Can::view()
     */
    protected function authorize(): void
    {
        // See comment.
    }

    /**
     * Readies an item for output.
     *
     * @param int      $index the current iteration number
     * @param stdClass $item  the current item being iterated
     * @param array    $options
     *
     * @return void
     */
    protected function completeItem(int $index, stdClass $item, array $options = []): void
    {
        // Overridable as needed.
    }

    /**
     * Processes items for output.
     *
     * @param array $options
     *
     * @return void
     */
    protected function completeItems(array $options = []): void
    {
        $index = 0;

        foreach ($this->items as $item) {
            $this->completeItem($index, $item, $options);
            $index++;
        }
    }

    /** @inheritDoc */
    public function display($tpl = null): void
    {
        $this->authorize();

        parent::display($tpl);
    }

    /**
     * Initializes the headers after the form and state properties have been initialized.
     * @return void
     */
    abstract protected function initializeColumns(): void;

    /** @inheritDoc */
    protected function initializeView(): void
    {
        parent::initializeView();

        $this->empty = $this->empty ?: Text::_('EMPTY_RESULT_SET');

        $this->subTitle();
        $this->supplement();
        $this->addToC();
        $this->initializeColumns();
        $this->completeItems();
        $this->modifyDocument();
    }

    /**
     * Adds scripts and stylesheets to the document.
     */
    protected function modifyDocument(): void
    {
        Document::script('cacheMiss');
        Document::style('list');
    }

    /**
     * Standardized execution of column initialization for tossed resources.
     * @param bool $statisticCode whether the resource has the statisticCode column
     * @return void
     */
    protected function tossed(bool $statisticCode = false): void
    {
        $this->headers = [
            'check' => ['type' => 'check'],
            'name'  => [
                'link'       => Row::DIRECT,
                'properties' => ['class' => 'w-10 d-md-table-cell', 'scope' => 'col'],
                'title'      => Text::_('NAME'),
                'type'       => 'text'
            ],
            'alias' => [
                'properties' => ['class' => 'w-10 d-md-table-cell', 'scope' => 'col'],
                'title'      => Text::_('ALIAS'),
                'type'       => 'text'
            ],
            'code'  => [
                'properties' => ['class' => 'w-10 d-md-table-cell', 'scope' => 'col'],
                'title'      => Text::_('CODE'),
                'type'       => 'text'
            ],
        ];

        if ($statisticCode) {
            $this->headers['statisticCode'] = [
                'properties' => ['class' => 'w-5 d-md-table-cell', 'scope' => 'col'],
                'title'      => Text::_('STATISTIC_CODE'),
                'type'       => 'text'
            ];
        }
    }
}