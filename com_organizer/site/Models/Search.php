<?php
/**
 * @package     Organizer
 * @extension   com_organizer
 * @author      James Antrim, <james.antrim@nm.thm.de>
 * @copyright   2020 TH Mittelhessen
 * @license     GNU GPL v.3
 * @link        www.thm.de
 */

namespace THM\Organizer\Models;

use Joomla\Database\DatabaseQuery;
use THM\Organizer\Adapters\{Application, Database as DB, Input, Route, Text, User};
use THM\Organizer\Helpers\{Events, Groups, Organizations, Persons, Pools, Roles, Subjects};
use THM\Organizer\Helpers\{Categories as CHelper, Programs as PHelper};
use THM\Organizer\Tables\{Categories as CTable, Degrees, Nomina, Programs as PTable};

/** @inheritDoc */
class Search extends ListModel
{
    private array $authorized;

    private string $baseURL = '?option=com_organizer&view';

    private array $filteredTerms = [];

    private array $categoryIDs = [];

    private array $degrees = [];

    private array $items = [];

    private array $organizationIDs = [];

    private array $programDENames = [];

    private array $programENNames = [];

    private array $programIDs = [];

    private array $semesters = [];

    private array $terms = [];

    private array $whiteNoise = [
        'ab',
        'aber',
        'aboard',
        'about',
        'above',
        'across',
        'after',
        'against',
        'ago',
        'all',
        'alle',
        'allerdings',
        'along',
        'als',
        'also',
        'although',
        'amid',
        'among',
        'an',
        'and',
        'andererseits',
        'anschließend',
        'apart',
        'around',
        'as',
        'at',
        'auf',
        'aus',
        'außer',
        'außerdem',
        'außerhalb',
        'bald',
        'before',
        'behind',
        'bei',
        'beide',
        'below',
        'beneath',
        'beside',
        'besides',
        'between',
        'bevor',
        'beyond',
        'bis',
        'both',
        'but',
        'by',
        'concerning',
        'considering',
        'da',
        'dabei',
        'dadurch',
        'dafür',
        'dagegen',
        'damit',
        'danach',
        'dann',
        'darauf',
        'darum',
        'davor',
        'dazu',
        'denn',
        'deshalb',
        'despite',
        'deswegen',
        'doch',
        'down',
        'durch',
        'during',
        'einerseits',
        'ehe',
        'einige',
        'either',
        'except',
        'far',
        'ferner',
        'falls',
        'folglich',
        'following',
        'for',
        'from',
        'front',
        'gegenüber',
        'genauso',
        'hinter',
        'however',
        'immerhin',
        'in',
        'indem',
        'inside',
        'into',
        'inzwischen',
        'jedoch',
        'just',
        'lang',
        'like',
        'long',
        'meanwhile',
        'minus',
        'mit',
        'nach',
        'nachdem',
        'near',
        'neben',
        'neither',
        'next',
        'noch',
        'nor',
        'obwohl',
        'oder',
        'of',
        'off',
        'on',
        'only',
        'onto',
        'opposite',
        'or',
        'out',
        'outside',
        'over',
        'past',
        'per',
        'plus',
        'regarding',
        'round',
        'save',
        'schließlich',
        'seit',
        'seitdem',
        'since',
        'so',
        'sodass',
        'solange',
        'soon',
        'später',
        'some',
        'sondern',
        'sooft',
        'through',
        'than',
        'then',
        'til',
        'till',
        'to',
        'too',
        'toward',
        'towards',
        'trotzdem',
        'über',
        'um',
        'und',
        'under',
        'underneath',
        'unless',
        'unlike',
        'unter',
        'until',
        'up',
        'upon',
        'versus',
        'via',
        'von',
        'vor',
        'vorher',
        'während',
        'wann',
        'weder',
        'weil',
        'weit',
        'wenn',
        'when',
        'where',
        'whereas',
        'whether',
        'while',
        'with',
        'within',
        'without',
        'wohingegen',
        'yet',
        'zu',
        'zuvor',
        'zwar',
        'zwischen'
    ];

    /** @inheritDoc */
    public function __construct($config = [])
    {
        parent::__construct($config);

        $this->authorized = Organizations::manageableIDs();
    }

    /**
     * Adds clauses to the room query for a max capacity or room types. Max capacity is used here for consistency with
     * room type values.
     *
     * @param DatabaseQuery $query    the query to be modified
     * @param int           $capacity the capacity from the terms
     * @param int[]         $typeIDs  the resolved room type ids
     *
     * @return void
     */
    private function addRoomClauses(DatabaseQuery $query, int $capacity, array $typeIDs): void
    {
        if ($capacity and $typeIDs) {
            $condition1 = DB::qc('r.maxCapacity', $capacity, '>=');
            $condition2 = DB::qc('r.maxCapacity', 0);
            $query->where("($condition1 OR $condition2)");
            $query->whereIn(DB::qn('r.type'), $typeIDs);
        }
        elseif ($capacity) {
            $query->where(DB::qc('r.maxCapacity', $capacity, '>='));
        }
        elseif ($typeIDs) {
            $query->whereIn(DB::qn('rt.id'), $typeIDs);
        }
    }

    /**
     * Fills the category and program containers with identifying values.
     *
     * @param CTable|PTable $table      the table object
     * @param int           $resourceID the id of the resource
     * @param string        $key        the key value in the results
     * @param string        $term       the search term
     * @param int[]         $container1 the container corresponding to the current resource
     * @param int[]         $container2 the container corresponding to the related resource
     * @param int[]         $map        the container containing relation ids
     *
     * @return void
     */
    private function fillCnP(
        CTable|PTable $table,
        int           $resourceID,
        string        $key,
        string        $term,
        array         &$container1,
        array         &$container2,
        array         $map
    ): void
    {
        if (!$table->load($resourceID)) {
            return;
        }

        $name = Application::uqClass($table) === 'Programs' ? PHelper::name($resourceID, 'de') : $table->name_de;

        /* @var CTable|PTable $table */
        $name = $this->prepareString($name);

        // The name is a true subset of the initial term => probably a search for a group/pool
        if (levenshtein($name, $term, 0, 5, 5) === 0) {
            $container1[$resourceID] = $resourceID;

            if (!empty($map[$key])) {
                $container2[$map[$key]] = $map[$key];
            }

            return;
        }


        $name = Application::uqClass($table) === 'Programs' ? PHelper::name($resourceID, 'en') : $table->name_en;
        $name = $this->prepareString($name);

        if (levenshtein($name, $term, 0, 5, 5) === 0) {
            $container1[$resourceID] = $resourceID;

            if (!empty($map[$key])) {
                $container2[$map[$key]] = $map[$key];
            }
        }
    }

    /**
     * Gets dependent 'strong' group results and adds filters to the pool query.
     *
     * @param array         $categoryIDs the ids of categories to whom found groups will be dependent
     * @param array         $groupIDs    the ids of the previously discovered groups
     * @param DatabaseQuery $groupQuery  the query for retrieving groups from the database
     * @param array         $items       the previously discovered search results
     * @param array         $poolIDs     the ids of the previously discovered pools
     * @param DatabaseQuery $poolQuery   the query for retrieving pools from the database
     * @param array         $pools       the previously filtered terms related to pools
     * @param array         $semesters   the previously filtered terms related to semesters
     *
     * @return void
     */
    private function getSGResults(
        array         $categoryIDs,
        array         &$groupIDs,
        DatabaseQuery $groupQuery,
        array         &$items,
        array         &$poolIDs,
        DatabaseQuery $poolQuery,
        array         $pools,
        array         $semesters
    ): void
    {
        $groupQuery->clear('where')->clear('bounded')->whereIn('g.categoryID', $categoryIDs);

        if ($groupIDs) {
            $groupQuery->whereNotIn(DB::qn('g.id'), $groupIDs);
        }

        $wherray = $this->getSubWherray($poolQuery, 'group', $semesters, $pools, .6);

        if ($wherray) {
            $groupQuery->where('(' . implode(' OR ', $wherray) . ')');

            DB::set($groupQuery);

            $this->setGroupResults($items, 'good', $groupIDs, $poolIDs);
        }
    }

    /** @inheritDoc */
    public function getItems(): array
    {
        $this->setTerms();

        $items = ['exact' => [], 'strong' => [], 'good' => [], 'mentioned' => [], 'related' => [],];

        if ($this->terms) {
            switch ($this->state->get('list.resource')) {
                case 'organizations':
                    $this->searchOrganizations($items);
                    break;
                case 'cnp':
                    $this->searchOrganizations($items, false);
                    $this->searchCnP($items);
                    break;
                case 'gnp':
                    $this->searchOrganizations($items, false);
                    $this->searchCnP($items, false);
                    $this->searchGnP($items);
                    break;
                case 'ens':
                    $this->searchEnS($items);
                    break;
                case 'persons':
                    $this->searchPersons($items);
                    break;
                case 'rooms':
                    $this->searchRooms($items);
                    break;
                default:
                    $this->searchOrganizations($items);
                    $this->searchCnP($items);
                    $this->searchGnP($items);
                    $this->searchEnS($items);
                    $this->searchPersons($items);
                    $this->searchRooms($items);
                    break;
            }
        }

        // flatten the hierarchy
        $this->items   = [];
        $resourceOrder = ['gnp', 'cnp', 'ens', 'persons', 'organizations', 'rooms'];

        foreach ($items as $resources) {
            foreach ($resourceOrder as $resource) {
                if (!empty($resources[$resource])) {
                    foreach ($resources[$resource] as $result) {
                        $this->items[] = (object) $result;
                    }
                }
            }
        }

        // New search term while paginated
        if ((int) $this->state->get('list.start') >= count($this->items)) {
            $this->state->set('list.start', 0);
        }

        return $this->items;
    }

    /**
     * Filters pool terms to non-compound terms not occurring in the program title.
     * @return string[]
     */
    private function getPoolTerms(): array
    {
        $poolTerms = $this->terms;

        $deNames = [];
        foreach ($this->programDENames as $groupedNames) {
            $deNames = array_merge($deNames, $groupedNames);
        }

        $enNames = [];
        foreach ($this->programENNames as $groupedNames) {
            $enNames = array_merge($enNames, $groupedNames);
        }

        foreach ($poolTerms as $key => $term) {
            if (str_contains($term, ' ')) {
                unset($poolTerms[$key]);
                continue;
            }

            foreach ($deNames as $deName) {
                if (str_contains($deName, $term)) {
                    unset($poolTerms[$key]);
                    continue 2;
                }
            }

            foreach ($enNames as $enName) {
                if (str_contains($enName, $term)) {
                    unset($poolTerms[$key]);
                    continue 2;
                }
            }
        }

        return $poolTerms;
    }

    /**
     * Fills an array with filter clauses for subordinate groups & pools. Both of these resources share a large portion
     * of their name with their parent resources.
     *
     * @param DatabaseQuery $query     the query providing the character length function for the clauses
     * @param string        $subType   the type of subordinate resource being sought (group|pool)
     * @param array         $semesters the semester terms previously parsed from the search terms
     * @param array         $poolTerms the pool terms used in coverage checks
     * @param float         $coverage  the percentage of the query which must be covered by pool terms for a positive
     *
     * @return array clauses for subordinate resource filtration
     */
    private function getSubWherray(
        DatabaseQuery $query,
        string        $subType,
        array         $semesters,
        array         $poolTerms,
        float         $coverage
    ): array
    {
        if ($subType === 'group') {
            $deColumn = DB::qn('g.name_de');
            $enColumn = DB::qn('g.name_en');
        }
        else {
            $deColumn = DB::qn('po.fullName_de');
            $enColumn = DB::qn('po.fullName_en');
        }

        $wherray = [];

        foreach ($semesters as $semester) {
            $semester  = DB::quote("%$semester%");
            $wherray[] = "$deColumn LIKE $semester";
            $wherray[] = "$enColumn LIKE $semester";
        }

        if ($poolTerms) {
            $term      = implode('%', $poolTerms);
            $length    = strlen($term);
            $term      = DB::quote("%$term%");
            $wherray[] = "($deColumn LIKE $term AND $length / " . $query->charLength($deColumn) . " > $coverage)";
            $wherray[] = "($enColumn LIKE $term AND $length / " . $query->charLength($enColumn) . " > $coverage)";
        }

        return $wherray;
    }


    /**
     * @param array         $groupIDs   the ids of the previously discovered groups
     * @param array         $items      the previously discovered search results
     * @param array         $poolIDs    the ids of the previously discovered pools
     * @param DatabaseQuery $poolQuery  the query for retrieving pools from the database
     * @param array         $pools      the previously filtered terms related to pools
     * @param array         $programIDs the ids of programs to whom found pools will be dependent
     * @param string        $relevance  the relative strength of any results found
     * @param array         $semesters  the previously filtered terms related to semesters
     *
     * @return void
     */
    private function getPoolResults(
        array         &$groupIDs,
        array         &$items,
        array         &$poolIDs,
        DatabaseQuery $poolQuery,
        array         $pools,
        array         $programIDs,
        string        $relevance,
        array         $semesters
    ): void
    {
        $poolQuery->clear('where')->clear('bounded')->whereIn('pr.id', $programIDs);

        if ($poolIDs) {
            $poolQuery->whereNotIn(DB::qn('po.id'), $poolIDs);
        }

        $wherray = $this->getSubWherray($poolQuery, 'pool', $semesters, $pools, .6);

        if ($wherray) {
            $poolQuery->where('(' . implode(' OR ', $wherray) . ')');

            DB::set($poolQuery);
            $this->setPoolResults($items, $relevance, $groupIDs, $poolIDs);
        }
    }

    /** @inheritDoc */
    public function getTotal($idColumn = null): int
    {
        return count($this->items);
    }

    /**
     * Creates a set of like clauses for the given column and terms.
     *
     * @param string $column
     * @param array  $terms
     * @param string $glue
     *
     * @return string
     */
    private function implodeLikeSet(string $column, array $terms, string $glue): string
    {
        $column = DB::qn($column);

        foreach ($terms as &$term) {
            $term = DB::quote("%$term%");
        }

        return "$column LIKE " . implode(" $glue $column LIKE ", $terms);
    }

    /**
     * Creates two localized sets of like clauses for the given column and terms.
     *
     * @param string $column the unquoted column name
     * @param array  $terms  the unquoted terms
     *
     * @return string the aggregated like clause
     */
    private function localizedLikeSet(string $column, array $terms, string $iGlue, string $oGlue = ''): string
    {
        $deClause = $this->implodeLikeSet("{$column}_de", $terms, $iGlue);
        $enClause = $this->implodeLikeSet("{$column}_en", $terms, $iGlue);

        if (!$oGlue) {
            $oGlue = $iGlue;
        }
        elseif ($oGlue != $iGlue) {
            $deClause = "($deClause)";
            $enClause = "($enClause)";
        }

        return "($deClause $oGlue $enClause)";
    }

    /** @inheritDoc */
    protected function populateState($ordering = null, $direction = null): void
    {
        parent::populateState();

        $get     = Input::string('search');
        $session = Application::session();
        $pSearch = (string) $session->get('organizer.search.search');

        // No previous and there now is one or previous and the current one is different
        if ((!$pSearch and $get) or ($pSearch and $pSearch !== $get)) {
            $session->set('organizer.search.search', $get);
            $this->state->set('filter.search', $get);
        }
    }

    /**
     * Removes special characters and converts the string to lower case.
     *
     * @param string $string
     *
     * @return string the prepared string
     */
    private function prepareString(string $string): string
    {
        return strtolower(str_replace(['\\', '\'', '"', '%', '_', '(', ')', '*'], '', $string));
    }

    /**
     * Processes category / program results into a standardized array for output. Programs are prioritized in the output
     * for ease of comprehension.
     *
     * @param array $resources the category and program search results
     *
     * @return array[] the structured results
     */
    private function processCnP(array $resources): array
    {
        $results = [];

        foreach ($resources as $resource) {
            $categoryID = $resource['categoryID'];
            $links      = [];
            $programID  = $resource['programID'];

            if ($programID) {
                $key   = "program-$programID";
                $left  = $resource['lft'];
                $label = Text::_('ORGANIZER_PROGRAM') . ': ';
                $name  = PHelper::name($programID);
                $right = $resource['rgt'];

                if ($left and $right and $right - $left >= 2) {
                    $links['subjects']   = Route::_("$this->baseURL=subjects&programID=$programID");
                    $links['curriculum'] = Route::_("$this->baseURL=curriculum&programID=$programID");
                }

                $organizationIDs = PHelper::organizationIDs($programID);
            }
            else {
                $key   = "category-$categoryID";
                $label = Text::_('ORGANIZER_CATEGORY') . ': ';
                $name  = CHelper::name($categoryID);

                $organizationIDs = CHelper::organizationIDs($categoryID);
            }

            $description   = '';
            $organizations = [];

            foreach ($organizationIDs as $organizationID) {
                $organizations[] = Organizations::name($organizationID);
            }

            if ($organizations) {
                $count = count($organizations);
                asort($organizations);
                if ($count === 1) {
                    $description = array_shift($organizations);
                }
                elseif ($count === 2) {
                    $description = implode(' & ', $organizations);
                }
                else {
                    $last        = array_pop($organizations);
                    $description = implode(', ', $organizations) . ", & $last";
                }
            }

            if ($categoryID) {
                $links['grid'] = Route::_("$this->baseURL=instances&categoryID=$categoryID&layout=grid");
                $links['list'] = Route::_("$this->baseURL=instances&categoryID=$categoryID&layout=list");
            }

            // Nothing to link => entry is pointless
            if (!$links) {
                continue;
            }

            $results[$key]                = [];
            $results[$key]['description'] = $description;
            $results[$key]['text']        = $label . $name;
            $results[$key]['links']       = $links;
        }

        return $results;
    }

    /**
     * Processes event/subject results into a standardized array for output
     *
     * @param array $resources the event/subject results
     *
     * @return array[] the structured results
     */
    private function processEnS(array $resources): array
    {
        $results = [];

        foreach ($resources as $resource) {
            $eventID   = $resource['eventID'];
            $links     = [];
            $subjectID = $resource['subjectID'];

            if ($subjectID) {
                $description = Subjects::programName($subjectID);
                $key         = "subject-$subjectID";
                $label       = Text::_('ORGANIZER_SUBJECT') . ': ';
                $name        = Subjects::name($subjectID, true);

                $links['subject'] = Route::_("$this->baseURL=subject&id=$subjectID");
            }
            else {
                $description = Events::categoryNames($eventID);
                $key         = "event-$eventID";
                $label       = Text::_('ORGANIZER_EVENT') . ': ';
                $name        = Events::name($resource['eventID']);
            }

            if ($eventID) {
                $links['grid'] = Route::_("$this->baseURL=instances&eventID=$eventID&layout=grid");
                $links['list'] = Route::_("$this->baseURL=instances&eventID=$eventID&layout=list");
            }

            $results[$key] = [];

            $results[$key]['description'] = $description;
            $results[$key]['text']        = $label . $name;
            $results[$key]['links']       = $links;
        }

        return $results;
    }

    /**
     * Processes group / pool results into a standardized array for output. Pools are prioritized in the output
     * for ease of comprehension.
     *
     * @param array $resources the category and program search results
     *
     * @return array[] the structured results
     */
    private function processGnP(array $resources): array
    {
        $results = [];

        foreach ($resources as $resource) {
            $groupID = $resource['groupID'];
            $links   = [];
            $poolID  = $resource['poolID'];

            if ($poolID) {
                $key   = "pool-$poolID";
                $label = Text::_('ORGANIZER_POOL') . ': ';
                $left  = $resource['lft'];
                $name  = Pools::getFullName($poolID);
                $right = $resource['rgt'];

                if ($left and $right and $right - $left >= 2) {
                    $links['subjects'] = Route::_("$this->baseURL=subjects&poolID=$poolID");
                }

                $description = Pools::programName($poolID);
            }
            else {
                $key   = "group-$groupID";
                $label = Text::_('ORGANIZER_GROUP') . ': ';
                $name  = Groups::getFullName($groupID);

                $description = Groups::categoryName($groupID);
            }

            if ($groupID) {
                $links['grid'] = Route::_("$this->baseURL=instances&groupID=$groupID&layout=grid");
                $links['list'] = Route::_("$this->baseURL=instances&groupID=$groupID&layout=list");
            }

            // Nothing to link => entry is pointless
            if (!$links) {
                continue;
            }

            $results[$key]                = [];
            $results[$key]['description'] = $description;
            $results[$key]['text']        = $label . $name;
            $results[$key]['links']       = $links;
        }

        return $results;
    }

    /**
     * Processes organization results into a standardized array for output
     *
     * @param array $organizationIDs the organization ids
     *
     * @return array[] the structured results
     */
    private function processOrganizations(array $organizationIDs): array
    {
        $label         = Text::_('ORGANIZER_ORGANIZATION') . ': ';
        $organizations = [];

        foreach ($organizationIDs as $organizationID) {
            $links['grid'] = Route::_("$this->baseURL=instances&organizationID=$organizationID&layout=grid");
            $links['list'] = Route::_("$this->baseURL=instances&organizationID=$organizationID&layout=list");

            $organizations[$organizationID]          = ['description' => ''];
            $organizations[$organizationID]['text']  = $label . Organizations::name($organizationID);
            $organizations[$organizationID]['links'] = $links;
        }

        return $organizations;
    }

    /**
     * Processes person results into a standardized array for output.
     *
     * @param array $personIDs the category and program search results
     *
     * @return array[] the structured results
     */
    private function processPersons(array $personIDs): array
    {
        $label   = Text::_('ORGANIZER_PERSON') . ': ';
        $persons = [];
        $userID  = User::id();

        foreach ($personIDs as $personID) {
            $links = [];

            $coordinates     = Subjects::coordinates(0, $personID);
            $identity        = ($userID and Persons::resolveUser($userID) === $personID);
            $organizationIDs = Persons::organizationIDs($personID);
            $names           = Persons::getOrganizationNames($personID);
            $released        = Persons::public($personID);
            $teaches         = Subjects::teaches(0, $personID);
            $wedge           = ($organizationIDs and array_intersect($this->authorized, $organizationIDs));

            if ($coordinates or $teaches) {
                $links['subjects'] = Route::_("$this->baseURL=subjects&personID=$personID");
            }

            if ($identity or $released or $wedge) {
                $links['grid'] = Route::_("$this->baseURL=instances&personID=$personID&layout=grid");
                $links['list'] = Route::_("$this->baseURL=instances&personID=$personID&layout=list");
            }

            if ($links) {
                $persons[$personID] = [];

                $persons[$personID]['description'] = $names ?: '';
                $persons[$personID]['text']        = $label . Persons::defaultName($personID);
                $persons[$personID]['links']       = $links;
            }
        }

        return $persons;
    }

    /**
     * Processes room results into a standardized array for output
     *
     * @param array &$results the room results
     *
     * @return array[] the structured results
     */
    private function processRooms(array $results): array
    {
        $rooms = [];

        foreach ($results as $room) {
            $roomID         = $room['id'];
            $rooms[$roomID] = [];

            $rooms[$roomID]['text'] = Text::_('ORGANIZER_ROOM') . ": {$room['name']}";

            $description = empty($room['description']) ? $room['type'] : $room['description'];

            if (empty($room['effCapacity'])) {
                $capacity = '';
            }
            else {
                $capacity = ' (~' . $room['effCapacity'] . ' ' . Text::_('ORGANIZER_SEATS') . ')';
            }

            $rooms[$roomID]['description'] = "$description$capacity";

            $rooms[$roomID]['links'] = [
                'grid' => Route::_("$this->baseURL=instances&roomID={$room['id']}&layout=grid"),
                'list' => Route::_("$this->baseURL=instances&roomID={$room['id']}&layout=list"),
            ];
        }

        return $rooms;
    }

    /**
     * Attempts to resolve a pool result to the corresponding group.
     *
     * @param array $pool the pool result
     *
     * @return int the id of the group on success, otherwise 0
     */
    private function resolveGroup(array $pool): int
    {
        $parts = explode(' ', $pool['name_de']);

        foreach ($parts as $key => $value) {
            if (in_array($value, $this->whiteNoise)) {
                unset($parts[$key]);
            }
        }

        $deClause = $this->implodeLikeSet('g.name_de', $parts, 'AND');

        $parts = explode(' ', $pool['name_en']);

        foreach ($parts as $key => $value) {
            if (in_array($value, $this->whiteNoise)) {
                unset($parts[$key]);
            }
        }


        $enClause = $this->implodeLikeSet('g.name_en', $parts, 'AND');

        $query = DB::query();
        $query->select('DISTINCT ' . DB::qn('g.id', 'groupID'))
            ->from(DB::qn('#__organizer_groups', 'g'))
            ->where("g.categoryID = {$pool['categoryID']}")
            ->where("(($deClause) OR ($enClause))");

        DB::set($query);

        return DB::integer();
    }

    /**
     * Attempts to resolve a group result to the corresponding pools.
     *
     * @param array $group the group result
     *
     * @return array[] the pool entries associated with the pool
     */
    private function resolvePools(array $group): array
    {
        if (empty($group['categoryID'])) {
            return [];
        }

        $parts = explode(' ', $group['name_de']);

        foreach ($parts as $key => $value) {
            if (in_array($value, $this->whiteNoise)) {
                unset($parts[$key]);
            }
        }

        $deClause = $this->implodeLikeSet('po.fullName_de', $parts, 'AND');

        $parts = explode(' ', $group['name_en']);

        foreach ($parts as $key => $value) {
            if (in_array($value, $this->whiteNoise)) {
                unset($parts[$key]);
            }
        }

        $enClause = $this->implodeLikeSet('po.fullName_en', $parts, 'AND');

        $query = DB::query();
        $query->select('DISTINCT po.id AS poolID, po.fullName_de AS name_de, po.fullName_en AS name_en')
            ->select('pr.id AS programID, pr.categoryID')
            ->select('c1.lft, c1.rgt')
            ->from(DB::qn('#__organizer_pools', 'po'))
            ->innerJoin(DB::qn('#__organizer_curricula', 'c1'), DB::qc('c1.poolID', 'po.id'))
            ->innerJoin(DB::qn('#__organizer_curricula', 'c2'), DB::qcs([['c2.lft', 'c1.lft', '<'], ['c2.rgt', 'c1.rgt', '>']]))
            ->innerJoin(DB::qn('#__organizer_programs', 'pr'), DB::qc('pr.id', 'c2.programID'))
            ->where("pr.categoryID = {$group['categoryID']}")
            ->where("(($deClause) OR ($enClause))");

        DB::set($query);

        return DB::arrays('poolID');
    }

    /**
     * Checks for room types which match the capacity and unresolvable terms. If resolved removes the type from the
     * list of potential non-conventional/conforming room names.
     *
     * @param array $ncRooms  an array of terms which could not be resolved
     * @param int   $capacity the requested capacity
     *
     * @return int[] the room type ids which matched the criteria
     */
    private function resolveRoomTypes(array &$ncRooms, int $capacity): array
    {
        if (!$ncRooms and !$capacity) {
            return [];
        }

        $query = DB::query();
        $query->select('DISTINCT ' . DB::qn('id'))->from(DB::qn('#__organizer_roomtypes'));

        $nameDE  = DB::qn('name_de');
        $nameEN  = DB::qn('name_en');
        $typeIDs = [];

        foreach ($ncRooms as $key => $term) {
            $term = DB::quote("%$term%");
            $query->clear('where')->clear('bounded')->where("($nameDE LIKE $term OR $nameEN LIKE $term)");

            if ($capacity) {
                // Opens conjunctive clause and cap from type
                $query->where("capacity >= $capacity");
            }

            DB::set($query);

            if ($resultIDs = DB::integers()) {
                // The term is a type or type-like => remove as potential room
                unset($ncRooms[$key]);
                $typeIDs = array_merge($typeIDs, $resultIDs);
            }
        }

        if ($typeIDs = array_unique($typeIDs)) {
            return $typeIDs;
        }

        if ($capacity) {
            $query->where("capacity >= $capacity");

            DB::set($query);

            return DB::integers();
        }

        return [];
    }

    /**
     * Retrieves prioritized category/program search results. Programs are prioritized in the output for ease of
     * comprehension.
     *
     * @param array $items     the container with the results
     * @param bool  $requested true: results added to output; false: results used for subordinate context
     *
     * @return void
     */
    private function searchCnP(array &$items, bool $requested = true): void
    {
        if ((!$this->terms or empty($this->terms[0])) and !$this->degrees) {
            return;
        }

        $categoryIDs = [];
        $programIDs  = [];

        $noInitial = false;
        $terms     = $this->terms;

        foreach ($terms as $index => $exact) {
            // Too many false positives for short strings.
            $short = strlen($exact) < 4;

            // No categories or programs with roman numerals.
            $isRoman = preg_match("/^([ivx]+)$/", $exact);

            // Most relevant case would be year of accreditation, but most people will not enter this.
            $isNumeric = is_numeric($exact);

            if ($short or $isRoman or $isNumeric) {
                if ($index === 0) {
                    $noInitial = true;
                }

                unset($terms[$index]);
            }
        }

        // If the initial term never existed or was unset in the filtering process don't set.
        $initialTerm = (empty($terms) or $noInitial) ? '' : array_shift($terms);

        $cNameDE    = DB::qn('c.name_de');
        $cNameEN    = DB::qn('c.name_en');
        $cQuery     = DB::query();
        $aliased    = DB::qn(['c.id', 'p.id', 'o.id'], ['categoryID', 'programID', 'organizationID']);
        $aliased[0] = 'DISTINCT ' . $aliased[0];
        $selected   = DB::qn(['lft', 'rgt']);
        $cQuery->select(array_merge($aliased, $selected))
            ->from(DB::qn('#__organizer_categories', 'c'))
            ->innerJoin(DB::qn('#__organizer_associations', 'a'), DB::qc('a.categoryID', 'c.id'))
            ->innerJoin(DB::qn('#__organizer_organizations', 'o'), DB::qc('o.id', 'a.organizationID'))
            ->leftJoin(DB::qn('#__organizer_programs', 'p'), DB::qc('p.categoryID', 'c.id'))
            ->leftJoin(DB::qn('#__organizer_curricula', 'm'), DB::qc('m.programID', 'p.id'))
            ->leftJoin(DB::qn('#__organizer_nomina', 'n'), DB::qc('n.id', 'p.nomenID'));

        $pNameDE    = DB::qn('n.name_de');
        $pNameEN    = DB::qn('n.name_en');
        $pQuery     = DB::query();
        $aliased    = DB::qn(['p.id', 'c.id', 'o.id'], ['programID', 'categoryID', 'organizationID']);
        $aliased[0] = 'DISTINCT ' . $aliased[0];
        $pQuery->select(array_merge($aliased, $selected))
            ->from(DB::qn('#__organizer_programs', 'p'))
            ->innerJoin(DB::qn('#__organizer_nomina', 'n'), DB::qc('n.id', 'p.nomenID'))
            ->innerJoin(DB::qn('#__organizer_curricula', 'm'), DB::qc('m.programID', 'p.id'))
            ->leftJoin(DB::qn('#__organizer_categories', 'c'), DB::qc('c.id', 'p.categoryID'))
            ->innerJoin(DB::qn('#__organizer_associations', 'a'), DB::qc('a.programID', 'p.id'))
            ->innerJoin(DB::qn('#__organizer_organizations', 'o'), DB::qc('o.id', 'a.organizationID'));

        /**
         * -- Exact --
         * @ Exact Degree IDs!
         * Category: First term begins the name and a resolved exact degree abbreviation is present.
         * Program: First term is the name and is associated with a resolved degree id.
         * @ No Exact Degree IDs
         * Category: First term is the name.
         * Program: None.
         */

        $getCategories = false;
        $getPrograms   = false;
        $this->onlyActive($cQuery, $pQuery);

        if ($initialTerm) {
            $exact         = DB::quote($initialTerm);
            $getCategories = true;

            if ($this->degrees and !empty($this->degrees['exact'])) {
                $getPrograms  = true;
                $startingWith = DB::quote("$initialTerm%");

                $cQuery->where($this->localizedLikeSet('c.name', $this->degrees['exact'], 'OR'))
                    ->where("($cNameDE LIKE $startingWith OR $cNameEN LIKE $startingWith)");
                $pQuery->where("($pNameDE LIKE $exact OR $pNameEN LIKE $exact)")
                    ->whereIn('p.degreeID', array_keys($this->degrees['exact']));
            }
            else {
                $cQuery->where("($cNameDE LIKE $exact OR $cNameEN LIKE $exact)");
            }
        }

        if ($getPrograms) {
            DB::set($pQuery);

            if ($programs = DB::arrays('programID')) {
                $this->categoryIDs['exact'] = array_filter(DB::integers(1));
                $this->programIDs['exact']  = array_filter(array_keys($programs));

                $programIDs = $this->programIDs['exact'];

                if ($requested) {
                    $items['exact']['cnp'] = $this->processCnP($programs);
                }
            }
        }

        if ($getCategories) {
            if ($programIDs) {
                $cQuery->whereNotIn(DB::qn('p.id'), $programIDs);
            }

            DB::set($cQuery);

            if ($categories = DB::arrays('categoryID')) {
                $categoryIDs = array_filter(array_keys($categories));
                $programIDs  = array_unique(array_merge($programIDs, array_filter(DB::integers(1))));

                $this->categoryIDs['exact'] = empty($this->categoryIDs['exact']) ?
                    $categoryIDs : array_unique(array_merge($categoryIDs, $this->categoryIDs['exact']));
                $this->programIDs['exact']  = $programIDs;

                if ($requested) {
                    $pCategories           = $this->processCnP($categories);
                    $items['exact']['cnp'] = empty($items['exact']['cnp']) ?
                        $pCategories : array_merge($items['exact']['cnp'], $pCategories);
                }
            }
        }

        /**
         * -- Strong --
         * @ Exact Degree IDs
         * Category: All terms are present in the name and exact degree abbreviation is present.
         * Program: All terms are present in the name and associated with an exact degree id match.
         * @ Good Degree IDs
         * Category: First term begins the name and a good degree abbreviation is present.
         * Program: First term is the name associated with a good degree id match.
         * @ No Degree IDs!
         * Category: All terms are present in the name.
         * Program: None.
         */

        $cQuery->clear('where')->clear('bounded');
        $getCategories = false;
        $getPrograms   = false;
        $pQuery->clear('where')->clear('bounded');
        $this->onlyActive($cQuery, $pQuery);

        if ($initialTerm or $terms) {
            if ($this->degrees) {
                $cClauses = [];
                $pClauses = [];

                if ($terms and !empty($this->degrees['exact'])) {
                    $cdClause   = $this->localizedLikeSet('c.name', $this->degrees['exact'], 'OR');
                    $ctClause   = $this->localizedLikeSet('c.name', $terms, 'AND', 'OR');
                    $cClauses[] = "($cdClause AND $ctClause)";
                    $pdClause   = 'p.degreeID' . DB::makeSet(array_keys($this->degrees['exact']));
                    $ptClause   = $this->localizedLikeSet('n.name', $terms, 'AND', 'OR');
                    $pClauses[] = "($pdClause AND $ptClause)";
                }

                if ($initialTerm and !empty($this->degrees['good'])) {
                    $startingWith = DB::quote("$initialTerm%");
                    $theseDegrees = $this->degrees['good'];

                    foreach ($theseDegrees as &$thisDegree) {
                        $thisDegree = DB::quote("%$thisDegree%");
                    }

                    $cdClause   = $this->localizedLikeSet('c.name', $this->degrees['good'], 'OR');
                    $ctClause   = "($cNameDE LIKE $startingWith OR $cNameEN LIKE $startingWith)";
                    $cClauses[] = "($cdClause AND $ctClause)";
                    $pdClause   = 'p.degreeID' . DB::makeSet(array_keys($this->degrees['good']));
                    $ptClause   = "($pNameDE LIKE $startingWith OR $pNameEN LIKE $startingWith)";
                    $pClauses[] = "($pdClause AND $ptClause)";
                }

                // Both resources have clauses set under the same circumstances
                if ($cClauses) {
                    $getCategories = true;
                    $cQuery->where('(' . implode(' OR ', $cClauses) . ')');
                    $getPrograms = true;
                    $pQuery->where('(' . implode(' OR ', $pClauses) . ')');

                }

            }
            elseif ($terms) {
                $getCategories = true;
                $cQuery->where($this->localizedLikeSet('c.name', $terms, 'AND', 'OR'));
            }
        }

        if ($getPrograms) {
            if ($programIDs) {
                $pQuery->whereNotIn(DB::qn('p.id'), $programIDs);
            }

            DB::set($pQuery);

            if ($programs = DB::arrays('programID')) {
                $this->categoryIDs['strong'] = array_filter(DB::integers(1));
                $this->programIDs['strong']  = array_filter(array_keys($programs));

                $programIDs = array_unique(array_merge($programIDs, $this->programIDs['strong']));

                if ($requested) {
                    $items['strong']['cnp'] = $this->processCnP($programs);
                }
            }
        }

        if ($getCategories) {
            if ($categoryIDs) {
                $cQuery->whereNotIn(DB::qn('c.id'), $categoryIDs);
            }

            if ($programIDs) {
                $cQuery->whereNotIn(DB::qn('p.id'), $programIDs);
            }

            DB::set($cQuery);

            if ($categories = DB::arrays('categoryID')) {
                $sCategoryIDs = array_filter(array_keys($categories));
                $sProgramIDs  = array_filter(DB::integers(1));

                $this->categoryIDs['strong'] = empty($this->categoryIDs['strong']) ?
                    $sCategoryIDs : array_unique(array_merge($sCategoryIDs, $this->categoryIDs['strong']));
                $this->programIDs['strong']  = empty($this->programIDs['strong']) ?
                    $sProgramIDs : array_unique(array_merge($sProgramIDs, $this->programIDs['strong']));

                $categoryIDs = array_unique(array_merge($categoryIDs, $sCategoryIDs));
                $programIDs  = array_unique(array_merge($programIDs, $sProgramIDs));


                if ($requested) {
                    $pCategories            = $this->processCnP($categories);
                    $items['strong']['cnp'] = empty($items['strong']['cnp']) ?
                        $pCategories : array_merge($items['strong']['cnp'], $pCategories);
                }
            }
        }

        /**
         * -- Good --
         * @ Exact Degree IDs
         * Category: A term is present in the name and exact degree abbreviation is present.
         * Program: A term is present in the name and associated with an exact degree id match.
         * @ Good Degree IDs
         * Category: All terms are present in the name and a good degree abbreviation is present.
         * Program: All terms are present in the name and associated with a good degree id match.
         * @ No Degree IDs!
         * Category: All terms are present in the name.
         * Program: First term is the name.
         * Categories and Programs with a configured Levenshtein distance of 0 are added to $this->categoryIDs['exact']
         * and $this->programIDs['exact'] here after the fact. Additional terms for subordinate resources prevent them
         * from being detected in the exact or strong areas, which is actually fine for the resources themselves, since
         * the user is not looking specifically for those resources.
         */

        $cQuery->clear('where')->clear('bounded');
        $eCategoryIDs  = [];
        $eProgramIDs   = [];
        $getCategories = false;
        $getPrograms   = false;
        $pQuery->clear('where')->clear('bounded');
        $this->onlyActive($cQuery, $pQuery);

        if ($initialTerm or $terms) {
            if ($this->degrees) {
                $cClauses = [];
                $pClauses = [];

                if ($this->filteredTerms and !empty($this->degrees['exact'])) {
                    $cdClause   = $this->localizedLikeSet('c.name', $this->degrees['exact'], 'OR');
                    $ctClause   = $this->localizedLikeSet('c.name', $this->filteredTerms, 'OR');
                    $cClauses[] = "($cdClause AND $ctClause)";
                    $pdClause   = 'p.degreeID' . DB::makeSet(array_keys($this->degrees['exact']));
                    $ptClause   = $this->localizedLikeSet('n.name', $this->filteredTerms, 'OR');
                    $pClauses[] = "($pdClause AND $ptClause)";
                }

                if ($initialTerm and !empty($this->degrees['good'])) {
                    $theseDegrees = $this->degrees['good'];

                    foreach ($theseDegrees as &$thisDegree) {
                        $thisDegree = DB::quote("%$thisDegree%");
                    }

                    $cdClause   = $this->localizedLikeSet('c.name', $this->degrees['good'], 'OR');
                    $ctClause   = $this->localizedLikeSet('c.name', $terms, 'AND', 'OR');
                    $cClauses[] = "($cdClause AND $ctClause)";
                    $pdClause   = 'p.degreeID' . DB::makeSet($theseDegrees);
                    $ptClause   = $this->localizedLikeSet('c.name', $terms, 'AND', 'OR');
                    $pClauses[] = "($pdClause AND $ptClause)";
                }

                // Both resources have clauses set under the same circumstances
                if ($cClauses) {
                    $getCategories = true;
                    $cQuery->where('(' . implode(' OR ', $cClauses) . ')');
                    $getPrograms = true;
                    $pQuery->where('(' . implode(' OR ', $pClauses) . ')');
                }
            }
            else {
                if ($initialTerm) {
                    $getPrograms = true;
                    $term        = DB::quote($initialTerm);
                    $pQuery->where("(n.name_de LIKE $term OR n.name_en LIKE $term)");
                }

                if ($terms) {
                    $getCategories = true;
                    $theseTerms    = $this->filteredTerms;

                    foreach ($theseTerms as &$thisTerm) {
                        $thisTerm = DB::quote("%$thisTerm%");
                    }

                    $ctDEClause = "c.name_de LIKE " . implode(" OR c.name_de LIKE ", $theseTerms);
                    $ctENClause = "c.name_en LIKE " . implode(" OR c.name_en LIKE ", $theseTerms);
                    $cQuery->where("($ctDEClause OR $ctENClause)");
                }
            }
        }

        if ($getPrograms) {
            if ($programIDs) {
                $pQuery->whereNotIn(DB::qn('p.id'), $programIDs);
            }

            DB::set($pQuery);

            if ($programs = DB::arrays('programID')) {
                $theseProgramIDs  = array_filter(array_keys($programs));
                $programIDs       = array_unique(array_merge($programIDs, $theseProgramIDs));
                $theseCategoryIDs = array_filter(DB::integers(1));

                foreach ($theseProgramIDs as $key => $programID) {
                    $program = new PTable();
                    $this->fillCnP($program, $programID, $key, $initialTerm, $eProgramIDs, $eCategoryIDs, $theseCategoryIDs);
                }

                if ($requested) {
                    $items['good']['cnp'] = $this->processCnP($programs);
                }
            }
        }

        if ($getCategories) {
            if ($categoryIDs) {
                $cQuery->whereNotIn(DB::qn('c.id'), $categoryIDs);
            }

            if ($programIDs) {
                $cQuery->whereNotIn(DB::qn('p.id'), $programIDs);
            }

            DB::set($cQuery);

            if ($categories = DB::arrays('categoryID')) {
                $theseCategoryIDs = array_filter(array_keys($categories));
                $categoryIDs      = array_unique(array_merge($categoryIDs, $theseCategoryIDs));
                $theseProgramIDs  = array_filter(DB::integers(1));
                $programIDs       = array_unique(array_merge($programIDs, $theseProgramIDs));

                foreach ($theseCategoryIDs as $key => $categoryID) {
                    $startingWith = new CTable();
                    $this->fillCnP($startingWith, $categoryID, $key, $initialTerm, $eCategoryIDs, $eProgramIDs,
                        $theseCategoryIDs);
                }

                if ($requested) {
                    $pCategories          = $this->processCnP($categories);
                    $items['good']['cnp'] = empty($items['good']['cnp']) ?
                        $pCategories : array_merge($items['good']['cnp'], $pCategories);
                }
            }
        }

        if ($eCategoryIDs) {
            $this->categoryIDs['exact'] = empty($this->categoryIDs['exact']) ?
                $eCategoryIDs : array_unique(array_merge($eCategoryIDs, $this->categoryIDs['exact']));
        }

        if ($eProgramIDs) {
            $this->programIDs['exact'] = empty($this->programIDs['exact']) ?
                $eProgramIDs : array_unique(array_merge($eProgramIDs, $this->programIDs['exact']));
        }

        /**
         * -- Mentioned --
         * Anything here just seems to muddy the result set.
         */

        /**
         * -- Related --
         * @ Organization IDs
         * Category: The category is associated with a resolved organization.
         * Program: The program is associated with a resolved organization.
         */

        if ($this->organizationIDs) {

            $cQuery->clear('where')->clear('bounded')->whereIn('o.id', $this->organizationIDs);
            $pQuery->clear('where')->clear('bounded')->whereIn('o.id', $this->organizationIDs);
            $this->onlyActive($cQuery, $pQuery);

            if ($programIDs) {
                $pQuery->whereNotIn(DB::qn('p.id'), $programIDs);
            }

            DB::set($pQuery);

            if ($programs = DB::arrays('programID')) {
                $programIDs = array_unique(array_merge($programIDs, array_filter(array_keys($programs))));

                if ($requested) {
                    $items['mentioned']['cnp'] = $this->processCnP($programs);
                }
            }

            if ($categoryIDs) {
                $cQuery->whereNotIn(DB::qn('c.id'), $categoryIDs);
            }

            if ($programIDs) {
                $cQuery->whereNotIn(DB::qn('p.id'), $programIDs);
            }

            DB::set($cQuery);

            if ($categories = DB::arrays('categoryID')) {
                if ($requested) {
                    $pCategories               = $this->processCnP($categories);
                    $items['mentioned']['cnp'] = empty($items['mentioned']['cnp']) ?
                        $pCategories : array_merge($items['mentioned']['cnp'], $pCategories);
                }
            }
        }

        if ($this->programIDs) {
            $degrees = [];
            foreach ($this->degrees as $groupedDegrees) {
                $degrees = $groupedDegrees + $degrees;
            }

            foreach ($this->programIDs as $strength => $programIDs) {
                $this->programDENames[$strength] = [];
                $this->programENNames[$strength] = [];

                foreach ($programIDs as $programID) {
                    $program = new PTable();
                    $nomen   = new Nomina();

                    if (!$program->load($programID) or !$nomen->load($program->nomenID)) {
                        continue;
                    }

                    $suffix = empty($degrees[$program->degreeID]) ? '' : ' ' . $degrees[$program->degreeID];

                    $this->programDENames[$strength][] = $this->prepareString($nomen->name_de . $suffix);
                    $this->programENNames[$strength][] = $this->prepareString($nomen->name_en . $suffix);
                }
            }
        }
    }

    /**
     * Ensures that only currently active categories and/or programs are found.
     *
     * @param DatabaseQuery $categoryQuery the query to find category resources
     * @param DatabaseQuery $programQuery  the query to find program resources
     *
     * @return void
     */
    private function onlyActive(DatabaseQuery $categoryQuery, DatabaseQuery $programQuery): void
    {
        $categoryQuery->where(DB::qc('c.active', 1))->where(DB::qc('p.active', 1));
        $programQuery->where(DB::qc('c.active', 1))->where(DB::qc('p.active', 1));
    }

    /**
     * Retrieves prioritized event/subject search results.
     *
     * @param array &$items the container with the results
     *
     * @return void
     */
    private function searchEnS(array &$items): void
    {
        // Numeric flavoring: Mathematics '2'
        $salt  = [];
        $terms = $this->terms;

        foreach ($terms as $index => $term) {
            // Probable organization abbreviations.
            $short = strlen($term) < 4;

            // Probable sequence 'numbers'
            $isRoman   = preg_match("/^([ivx]+)$/", $term);
            $isNumeric = is_numeric($term);

            if ($short or $isRoman or $isNumeric) {
                unset($terms[$index]);

                if ($isRoman or $isNumeric) {
                    $salt[] = $term;
                }
            }
        }

        // Nothing relevant survived the filter.
        if (!$termCount = count($terms)) {
            return;
        }

        $iDelta = DB::qn('i.delta');
        $uDelta = DB::qn('u.delta');
        $today  = date('Y-m-d');

        $eQuery = DB::query();
        $eQuery->select(['DISTINCT e.id AS eventID', 's.id AS subjectID'])
            ->from(DB::qn('#__organizer_events', 'e'))
            ->innerJoin(DB::qn('#__organizer_instances', 'i'), DB::qc('i.eventID', 'e.id'))
            ->innerJoin(DB::qn('#__organizer_units', 'u'), DB::qc('u.id', 'i.unitID'))
            ->innerJoin(DB::qn('#__organizer_blocks', 'b'), DB::qc('b.id', 'i.blockID'))
            ->leftJoin(DB::qn('#__organizer_subject_events', 'se'), DB::qc('se.eventID', 'e.id'))
            ->leftJoin(DB::qn('#__organizer_subjects', 's'), DB::qc('s.id', 'se.subjectID'))
            ->where("$iDelta != 'removed'")
            ->where("$uDelta != 'removed'")
            ->where("b.date >= '$today'");

        $sQuery = DB::query();
        $sQuery->select(['DISTINCT s.id as subjectID', 'e.id AS eventID'])
            ->from(DB::qn('#__organizer_subjects', 's'))
            ->leftJoin(DB::qn('#__organizer_subject_events', 'se'), DB::qc('se.subjectID', 's.id'))
            ->leftJoin(DB::qn('#__organizer_events', 'e'), DB::qc('e.id', 'se.eventID'))
            ->leftJoin(DB::qn('#__organizer_instances', 'i'), DB::qc('i.eventID', 'e.id'))
            ->leftJoin(DB::qn('#__organizer_units', 'u'), DB::qc('u.id', 'i.unitID'))
            ->whereNotIn(DB::qn('i.delta'), ['removed'])
            ->whereNotIn(DB::qn('u.delta'), ['removed']);

        $eNameDE      = DB::qn('e.name_de');
        $eNameEN      = DB::qn('e.name_en');
        $eNameColumns = [$eNameDE, $eNameEN];

        $sCode        = DB::qn('s.code');
        $sFNameDE     = DB::qn('s.fullName_de');
        $sFNameEN     = DB::qn('s.fullName_en');
        $sNameColumns = [
            DB::qn('s.abbreviation_de'),
            DB::qn('s.abbreviation_en'),
            $sCode,
            $sFNameDE,
            $sFNameEN
        ];

        // Only one salting: resolve against number/roman?
        $salt       = count($salt) === 1 ? array_unshift($salt) : '';
        $eventIDs   = [];
        $eWherray   = [];
        $subjectIDs = [];
        $sWherray   = [];

        // Exact: the original search term matches the text of a naming field or one of the terms matches the code /////
        $initialTerm = current($terms);
        $qIT         = DB::quote($initialTerm);

        foreach ($eNameColumns as $column) {
            $eWherray[] = "$column LIKE $qIT";
        }

        foreach ($sNameColumns as $column) {
            $sWherray[] = "$column LIKE $qIT";
        }

        foreach ($terms as $term) {
            $term       = DB::quote($term);
            $eWherray[] = "e.subjectNo LIKE $term";
            $sWherray[] = "$sCode LIKE $term";
        }

        $eQuery->where('(' . implode(' OR ', $eWherray) . ')');
        $sQuery->where('(' . implode(' OR ', $sWherray) . ')');

        DB::set($sQuery);

        if ($subjects = DB::arrays()) {
            $subjectIDs = array_unique(array_merge($subjectIDs, array_filter(DB::integers())));

            $items['exact']['ens'] = $this->processEnS($subjects);
        }

        if ($subjectIDs) {
            $eQuery->whereNotIn(DB::qn('s.id'), $subjectIDs);
        }

        DB::set($eQuery);

        if ($events = DB::arrays()) {
            $eventIDs   = array_unique(array_merge($eventIDs, array_filter(DB::integers())));
            $subjectIDs = array_unique(array_merge($subjectIDs, array_filter(DB::integers(1))));

            $pEvents = $this->processEnS($events);

            $items['exact']['ens'] = empty($items['exact']['ens']) ?
                $pEvents : array_merge($items['exact']['ens'], $pEvents);
        }

        // Strong: all terms are present and salt is present if relevant ///////////////////////////////////////////////
        $eQuery->clear('where')->clear('bounded')
            ->where("i.delta != 'removed'")
            ->where("u.delta != 'removed'")
            ->where("b.date >= '$today'");
        $sQuery->clear('where')->clear('bounded')
            ->whereNotIn(DB::qn('i.delta'), ['removed'])
            ->whereNotIn(DB::qn('u.delta'), ['removed']);

        if ($subjectIDs) {
            $sQuery->whereNotIn(DB::qn('s.id'), $subjectIDs);
        }

        // If there is only one term to compare it should make up 80% of the name to get a strong rating.
        if (count($terms) === 1) {
            $term      = reset($terms);
            $length    = strlen($term);
            $eDEClause = "$eNameDE LIKE '%$term%' AND $length / " . $eQuery->charLength($eNameDE) . " > .8";
            $eENClause = "$eNameEN LIKE '%$term%' AND $length / " . $eQuery->charLength($eNameEN) . " > .8";
            $sDEClause = "$sFNameDE LIKE '%$term%' AND $length / " . $eQuery->charLength($sFNameDE) . " > .8";
            $sENClause = "$sFNameEN LIKE '%$term%' AND $length / " . $eQuery->charLength($sFNameEN) . " > .8";
        }
        else {
            $eDEClause = "$eNameDE LIKE '%" . implode("%' AND $eNameDE LIKE '%", $terms) . "%'";
            $eENClause = "$eNameEN LIKE '%" . implode("%' AND $eNameEN LIKE '%", $terms) . "%'";
            $sDEClause = "$sFNameDE LIKE '%" . implode("%' AND $sFNameDE LIKE '%", $terms) . "%'";
            $sENClause = "$sFNameEN LIKE '%" . implode("%' AND $sFNameEN LIKE '%", $terms) . "%'";
        }

        if ($salt) {

            $eDEClause .= " AND $eNameDE LIKE '% $salt'";
            $eENClause .= " AND $eNameEN LIKE '% $salt'";
            $sDEClause .= " AND $sFNameDE LIKE '% $salt'";
            $sENClause .= " AND $sFNameEN LIKE '% $salt'";
        }

        $eQuery->where("(($eDEClause) OR ($eENClause))");
        $sQuery->where("(($sDEClause) OR ($sENClause))");

        DB::set($sQuery);

        if ($subjects = DB::arrays()) {
            $subjectIDs = array_unique(array_merge($subjectIDs, array_filter(DB::integers())));

            $items['strong']['ens'] = $this->processEnS($subjects);
        }

        if ($eventIDs) {
            $eQuery->whereNotIn(DB::qn('e.id'), $eventIDs);
        }

        if ($subjectIDs) {
            $eQuery->whereNotIn(DB::qn('s.id'), $subjectIDs);
        }

        DB::set($eQuery);

        if ($events = DB::arrays()) {
            $eventIDs   = array_unique(array_merge($eventIDs, array_filter(DB::integers())));
            $subjectIDs = array_unique(array_merge($subjectIDs, array_filter(DB::integers(1))));

            $pEvents = $this->processEnS($events);

            $items['strong']['ens'] = empty($items['strong']['ens']) ?
                $pEvents : array_merge($items['strong']['ens'], $pEvents);
        }

        // Good: a term is present and salt is present if relevant /////////////////////////////////////////////////////
        $eQuery->clear('where')->clear('bounded')
            ->where("i.delta != 'removed'")
            ->where("u.delta != 'removed'")
            ->where("b.date >= '$today'");
        $sQuery->clear('where')->clear('bounded')
            ->whereNotIn(DB::qn('i.delta'), ['removed'])
            ->whereNotIn(DB::qn('u.delta'), ['removed']);

        if ($subjectIDs) {
            $sQuery->whereNotIn(DB::qn('s.id'), $subjectIDs);
        }

        $eWherray = [];
        $sWherray = [];
        foreach ($this->filteredTerms as $term) {
            foreach ($eNameColumns as $column) {
                $eWherray[] = "$column LIKE '%$term%'";
            }

            foreach ($sNameColumns as $column) {
                $sWherray[] = "$column LIKE '%$term%'";
            }
        }

        $eTermsClause = '(' . implode(' OR ', $eWherray) . ')';
        $sTermsClause = '(' . implode(' OR ', $sWherray) . ')';

        $eWherray = [];
        $sWherray = [];
        if ($salt) {
            foreach ($eNameColumns as $column) {
                $eWherray[] = "$column LIKE '% $salt%'";
            }

            foreach ($sNameColumns as $column) {
                $sWherray[] = "$column LIKE '% $salt'";
            }
        }

        $eSaltClause = $eWherray ? '(' . implode(' OR ', $eWherray) . ')' : '';
        $sSaltClause = $sWherray ? '(' . implode(' OR ', $sWherray) . ')' : '';

        $eWhere = $eSaltClause ? "(($eTermsClause) AND ($eSaltClause))" : "($eTermsClause)";
        $sWhere = $sSaltClause ? "(($sTermsClause) AND ($sSaltClause))" : "($sTermsClause)";

        $eQuery->where($eWhere);
        $sQuery->where($sWhere);

        DB::set($sQuery);

        if ($subjects = DB::arrays()) {
            $subjectIDs = array_unique(array_merge($subjectIDs, array_filter(DB::integers())));

            $items['good']['ens'] = $this->processEnS($subjects);
        }

        if ($eventIDs) {
            $eQuery->whereNotIn(DB::qn('e.id'), $eventIDs);
        }

        if ($subjectIDs) {
            $eQuery->whereNotIn(DB::qn('s.id'), $subjectIDs);
        }

        DB::set($eQuery);

        if ($events = DB::arrays()) {
            $eventIDs   = array_unique(array_merge($eventIDs, array_filter(DB::integers())));
            $subjectIDs = array_unique(array_merge($subjectIDs, array_filter(DB::integers(1))));

            $pEvents = $this->processEnS($events);

            $items['good']['ens'] = empty($items['good']['ens']) ?
                $pEvents : array_merge($items['good']['ens'], $pEvents);
        }

        // Mentioned: term appears in a describing field ///////////////////////////////////////////////////////////////
        // No searching event text fields at this time.
        $sQuery->clear('where')->clear('bounded')
            ->whereNotIn(DB::qn('i.delta'), ['removed'])
            ->whereNotIn(DB::qn('u.delta'), ['removed']);

        if ($subjectIDs) {
            $sQuery->whereNotIn(DB::qn('s.id'), $subjectIDs);
        }

        $textColumns = [
            's.competences_de',
            's.competences_en',
            's.content_de',
            's.content_en',
            's.description_de',
            's.description_en'
        ];

        $wherray = [];
        foreach ($this->filteredTerms as $term) {
            foreach ($textColumns as $column) {
                $wherray[] = "$column LIKE '%$term%'";
            }
        }

        $sQuery->where('(' . implode(' OR ', $wherray) . ')');
        DB::set($sQuery);

        if ($subjects = DB::arrays()) {
            $subjectIDs = array_unique(array_merge($subjectIDs, array_filter(DB::integers())));

            $items['mentioned']['ens'] = $this->processEnS($subjects);
        }

        $relevantRoles = [Roles::TEACHER, Roles::SPEAKER];

        // Related: terms match subjects: coordinator or teacher; events: coordinator, speaker or teacher //////////////
        $eQuery->clear('where')->clear('bounded')
            ->leftJoin(DB::qn('#__organizer_instance_persons', 'ip'), DB::qc('ip.instanceID', 'i.id'))
            ->leftJoin(DB::qn('#__organizer_persons', 'p1'), DB::qc('p1.id', 'ip.personID'))
            ->leftJoin(DB::qn('#__organizer_event_coordinators', 'ec'), DB::qc('ec.eventID', 'e.id'))
            ->leftJoin(DB::qn('#__organizer_persons', 'p2'), DB::qc('p2.id', 'ec.personID'))
            ->whereNotIn(DB::qn('roleID'), $relevantRoles)
            ->where(DB::qcs([
                ['i.delta', 'removed', '!=', true],
                ['u.delta', 'removed', '!=', true],
                ['b.date', $today, '>=', true],
                ['ip.delta', 'removed', '!=', true]
            ]))
            ->where("((p1.id IS NOT NULL AND p1.public = 1) OR p2.id IS NOT NULL)");
        $sQuery->clear('where')->clear('bounded')
            ->innerJoin(DB::qn('#__organizer_subject_persons', 'sp'), DB::qc('sp.subjectID', 's.id'))
            ->innerJoin(DB::qn('#__organizer_persons', 'p'), DB::qc('p.id', 'sp.personID'))
            ->whereNotIn(DB::qn('i.delta'), ['removed'])
            ->whereNotIn(DB::qn('u.delta'), ['removed']);

        if ($subjectIDs) {
            $sQuery->whereNotIn(DB::qn('s.id'), $subjectIDs);
        }

        // The query is set 'manually'. This flag takes the place of what is often otherwise wherray checks.
        $runQuery = false;
        if ($termCount == 1) {
            $qIT = DB::quote("%$initialTerm%");
            $eQuery->where("(p1.surname LIKE $qIT OR p2.surname LIKE $qIT)");
            $runQuery = true;
            $sQuery->where("p.surname LIKE $qIT");
        }
        else {
            $eWherray = [];
            $sWherray = [];

            foreach ($terms as $oKey => $outerTerm) {
                // Initial term is all terms
                if ($oKey === 0) {
                    continue;
                }

                foreach ($terms as $iKey => $innerTerm) {
                    if ($iKey === 0 or $iKey == $oKey) {
                        continue;
                    }

                    $eWherray[] = "(p1.surname LIKE '%$outerTerm%' AND p1.forename LIKE '%$innerTerm%')";
                    $eWherray[] = "(p2.surname LIKE '%$outerTerm%' AND p2.forename LIKE '%$innerTerm%')";
                    $sWherray[] = "(p.surname LIKE '%$outerTerm%' AND p.forename LIKE '%$innerTerm%')";
                }
            }

            // Both are set under the same conditions.
            if ($eWherray) {
                $eQuery->where('(' . implode(' OR ', $eWherray) . ')');
                $runQuery = true;
                $sQuery->where('(' . implode(' OR ', $sWherray) . ')');
            }
        }

        if (!$runQuery) {
            return;
        }

        DB::set($sQuery);

        if ($subjects = DB::arrays()) {
            $subjectIDs = array_unique(array_merge($subjectIDs, array_filter(DB::integers())));

            $items['related']['ens'] = $this->processEnS($subjects);
        }

        if ($eventIDs) {
            $eQuery->whereNotIn(DB::qn('e.id'), $eventIDs);
        }

        if ($subjectIDs) {
            $eQuery->whereNotIn(DB::qn('s.id'), $subjectIDs);
        }

        DB::set($eQuery);

        if ($events = DB::arrays()) {
            $pEvents = $this->processEnS($events);

            $items['related']['ens'] = empty($items['related']['ens']) ?
                $pEvents : array_merge($items['related']['ens'], $pEvents);
        }
    }

    /**
     * Retrieves prioritized group/pool search results. Pools are prioritized in the output for ease of
     * comprehension.
     *
     * @param array &$items the container with the results
     *
     * @return void
     */
    private function searchGnP(array &$items): void
    {
        $categoryIDs = $this->categoryIDs;
        $programIDs  = $this->programIDs;
        $semesters   = $this->semesters;
        $terms       = array_values($this->terms);

        // No context and no clues
        if (!$categoryIDs and !$programIDs and !$this->terms) {
            return;
        }

        $poolTerms = $this->getPoolTerms();

        $groupIDs = [];
        $poolIDs  = [];

        $gQuery   = DB::query();
        $distinct = ['DISTINCT ' . DB::qn('g.id', 'groupID')];
        $select   = DB::qn(['g.categoryID', 'g.name_de', 'g.name_en']);
        $gQuery->select(array_merge($distinct, $select))
            ->from(DB::qn('#__organizer_groups', 'g'));

        $aliased  = DB::qn(['po.fullName_de', 'po.fullName_en', 'pr.id'], ['name_de', 'name_en', 'programID']);
        $distinct = ['DISTINCT ' . DB::qn('po.id', 'poolID')];
        $select   = DB::qn(['pr.categoryID', 'c1.lft', 'c1.rgt']);

        $poQuery = DB::query();
        $poQuery->select(array_merge($distinct, $aliased, $select))
            ->from(DB::qn('#__organizer_pools', 'po'))
            ->innerJoin(DB::qn('#__organizer_curricula', 'c1'), DB::qc('c1.poolID', 'po.id'))
            ->innerJoin(DB::qn('#__organizer_curricula', 'c2'), DB::qcs([['c2.lft', 'c1.lft', '<'], ['c2.rgt', 'c1.rgt', '>']]))
            ->innerJoin(DB::qn('#__organizer_programs', 'pr'), DB::qc('pr.id', 'c2.programID'));

        /**
         * -- Exact --
         * @Groups1: Exact categoryID and associated with an exact semester or the non-program terms have an 80% coverage.
         * @Groups2: Exact programID and program name covers the group name (Finals Groups).
         * @Groups3: Filtered initial term (to include degree abbreviations as salt) has an 80% coverage.
         * @Pools  : Exact programID and associated with an exact semester or the non-program terms have an 80% coverage.
         */

        $exactCategoryIDs = ($categoryIDs and !empty($categoryIDs['exact'])) ? $categoryIDs['exact'] : [];
        $exactProgramIDs  = ($programIDs and !empty($programIDs['exact'])) ? $programIDs['exact'] : [];
        $exactSemesters   = ($semesters and $semesters['exact']) ? $semesters['exact'] : [];

        // Groups1
        if ($exactCategoryIDs) {
            $gQuery->whereIn('g.categoryID', $exactCategoryIDs);
            $wherray = $this->getSubWherray($gQuery, 'group', $exactSemesters, $poolTerms, .8);

            if ($wherray) {
                $gQuery->where('(' . implode(' OR ', $wherray) . ')');

                DB::set($gQuery);

                $this->setGroupResults($items, 'exact', $groupIDs, $poolIDs);
            }
        }

        if ($exactProgramIDs) {
            // Groups2
            if (!empty($this->programDENames['exact']) and !empty($this->programENNames['exact'])) {
                $gQuery->clear('where')->clear('bounded');

                if ($groupIDs) {
                    $gQuery->whereNotIn(DB::qn('g.id'), $groupIDs);
                }

                $wherray = [];

                // Leading placeholders: no; trailing placeholders: yes
                foreach ($this->programDENames['exact'] as $name) {
                    $name      = DB::quote(str_replace(' ', '%', $name) . '%');
                    $wherray[] = "g.name_de LIKE $name";
                }

                foreach ($this->programENNames['exact'] as $name) {
                    $name      = DB::quote(str_replace(' ', '%', $name) . '%');
                    $wherray[] = "g.name_en LIKE $name";
                }

                $gQuery->where('(' . implode(' OR ', $wherray) . ')');

                DB::set($gQuery);

                $this->setGroupResults($items, 'exact', $groupIDs, $poolIDs);
            }

            // Pools
            $poQuery->whereIn('pr.id', $exactProgramIDs);

            if ($poolIDs) {
                $poQuery->whereNotIn(DB::qn('po.id'), $poolIDs);
            }

            $wherray = $this->getSubWherray($poQuery, 'pool', $exactSemesters, $poolTerms, .8);

            if ($wherray) {
                $poQuery->where('(' . implode(' OR ', $wherray) . ')');

                DB::set($poQuery);
                $this->setPoolResults($items, 'exact', $groupIDs, $poolIDs);
            }
        }

        // Groups3
        if ($terms) {
            $gQuery->clear('where')->clear('bounded');

            if ($groupIDs) {
                $gQuery->whereNotIn(DB::qn('g.id'), $groupIDs);
            }

            // Degrees are still relevant here for abbreviated search terms.
            $degrees = [];
            foreach ($this->degrees as $groupedDegrees) {
                $degrees = $groupedDegrees + $degrees;
            }

            $initial = reset($terms);
            $term    = !str_contains($initial, ' ') ? implode('%', $terms) : str_replace(' ', '%', $initial);

            if ($degrees) {
                $deClauses = [];
                $enClauses = [];

                foreach ($degrees as $degree) {
                    $thisTerm    = "$term%$degree";
                    $length      = strlen($thisTerm);
                    $deClauses[] = "(g.name_de LIKE '%$thisTerm%' AND $length / " . $gQuery->charLength('g.name_de') . " > .8)";
                    $enClauses[] = "(g.name_en LIKE '%$thisTerm%' AND $length / " . $gQuery->charLength('g.name_en') . " > .8)";
                }

                $deClause = implode(' OR ', $deClauses);
                $enClause = implode(' OR ', $enClauses);
            }
            else {
                $length   = strlen($term);
                $deClause = "(g.name_de LIKE '%$term%' AND $length / " . $gQuery->charLength('g.name_de') . " > .8)";
                $enClause = "(g.name_en LIKE '%$term%' AND $length / " . $gQuery->charLength('g.name_en') . " > .8)";
            }

            $gQuery->where("($deClause OR $enClause)");

            DB::set($gQuery);

            $this->setGroupResults($items, 'exact', $groupIDs, $poolIDs);
        }

        /**
         * -- Strong --
         * @Groups:
         * -Exact categoryID & strong semester & non-program terms have a 60% coverage.
         * -Strong categoryID & exact semester & non-program terms have a 60% coverage.
         * @Pools :
         * -Exact programID & strong semester & non-program terms have a 60% coverage.
         * -Strong programID & exact semester & non-program terms have a 60% coverage.
         */

        $strongCategoryIDs = ($categoryIDs and !empty($categoryIDs['strong'])) ? $categoryIDs['strong'] : [];
        $strongProgramIDs  = ($programIDs and !empty($programIDs['strong'])) ? $programIDs['strong'] : [];
        $strongSemesters   = ($semesters and $semesters['strong']) ? $semesters['strong'] : [];

        if ($exactCategoryIDs) {
            $this->getSGResults(
                $exactCategoryIDs,
                $groupIDs,
                $gQuery,
                $items,
                $poolIDs,
                $poQuery,
                $poolTerms,
                $strongSemesters
            );
        }

        if ($strongCategoryIDs) {
            $this->getSGResults(
                $strongCategoryIDs,
                $groupIDs,
                $gQuery,
                $items,
                $poolIDs,
                $poQuery,
                $poolTerms,
                $exactSemesters
            );
        }

        if ($exactProgramIDs) {
            $this->getPoolResults($groupIDs, $items, $poolIDs, $poQuery, $poolTerms, $exactProgramIDs, 'strong',
                $strongSemesters);
        }

        if ($strongProgramIDs) {
            $this->getPoolResults($groupIDs, $items, $poolIDs, $poQuery, $poolTerms, $strongProgramIDs, 'strong',
                $exactSemesters);
        }

        /**
         * -- Good --
         * @Groups:
         * -Exact categoryID & good semester & non-program terms have a 60% coverage.
         * -Strong categoryID & strong semester & non-program terms have a 60% coverage.
         * @Pools :
         * -Exact programID & good semester & non-program terms have a 60% coverage.
         * -Strong programID & strong semester & non-program terms have a 60% coverage.
         */

        $goodSemesters = ($semesters and $semesters['good']) ? $semesters['good'] : [];

        if ($exactCategoryIDs and $goodSemesters) {
            $this->getSGResults(
                $exactCategoryIDs,
                $groupIDs,
                $gQuery,
                $items,
                $poolIDs,
                $poQuery,
                $poolTerms,
                $goodSemesters
            );
        }

        if ($strongCategoryIDs and $strongSemesters) {
            $this->getSGResults(
                $strongCategoryIDs,
                $groupIDs,
                $gQuery,
                $items,
                $poolIDs,
                $poQuery,
                $poolTerms,
                $strongSemesters
            );
        }

        if ($exactProgramIDs and $goodSemesters) {
            $this->getPoolResults($groupIDs, $items, $poolIDs, $poQuery, $poolTerms, $exactProgramIDs, 'good', $goodSemesters);
        }

        if ($strongProgramIDs and $strongSemesters) {
            $this->getPoolResults($groupIDs, $items, $poolIDs, $poQuery, $poolTerms, $strongProgramIDs, 'good', $strongSemesters);
        }

        /**
         * -- Mentioned --
         */

        /**
         * -- Related --
         * Groups and pools associated with exact category and program results.
         */
        $gQuery->clear('where')->clear('bounded');
        $poQuery->clear('where')->clear('bounded');

        if ($exactCategoryIDs) {
            $gQuery->whereIn('g.categoryID', $exactCategoryIDs);

            if ($groupIDs) {
                $gQuery->whereNotIn(DB::qn('g.id'), $groupIDs);
            }

            DB::set($gQuery);

            $this->setGroupResults($items, 'related', $groupIDs, $poolIDs);
        }

        if ($exactProgramIDs) {
            $poQuery->whereIn('pr.id', $exactProgramIDs);

            if ($poolIDs) {
                $poQuery->whereNotIn(DB::qn('po.id'), $poolIDs);
            }

            DB::set($poQuery);
            $this->setPoolResults($items, 'related', $groupIDs, $poolIDs);
        }
    }

    /**
     * Retrieves prioritized organization search results.
     *
     * @param array &$items     the container with the results
     * @param bool   $requested true: results added to output; false: results used for subordinate context
     *
     * @return void
     */
    private function searchOrganizations(array &$items, bool $requested = true): void
    {
        if (!$this->terms or empty($this->terms[0])) {
            return;
        }

        $nameColumns     = [
            'abbreviation_de',
            'abbreviation_en',
            'fullName_de',
            'fullName_en',
            'name_de',
            'name_en',
            'shortName_de',
            'shortName_en'
        ];
        $shortColumns    = ['abbreviation_de', 'abbreviation_en', 'shortName_de', 'shortName_en'];
        $organizationIDs = [];
        $wherray         = [];

        $query = DB::query();
        $query->select('DISTINCT ' . DB::qn('id'))->from(DB::qn('#__organizer_organizations'));
        $allTerms = DB::quote($this->terms[0]);

        // Exact: the original term exists (CI) as a name attribute.
        foreach ($nameColumns as $column) {
            $wherray[] = "$column LIKE $allTerms";
        }

        if ($wherray) {
            $query->where('(' . implode(' OR ', $wherray) . ')');
            DB::set($query);

            if ($organizations = DB::integers()) {
                $this->organizationIDs = $organizations;
                $organizationIDs       = array_unique(array_merge($organizationIDs, $organizations));

                if ($requested) {
                    $items['exact']['organizations'] = $this->processOrganizations($organizations);
                }
            }
        }

        // Strong: one name column has all search terms (CI).
        $query->clear('where')->clear('bounded');
        $skipInitial = count($this->terms) > 1;
        $wherray     = [];

        if ($organizationIDs) {
            $query->whereNotIn(DB::qn('id'), $organizationIDs);
        }

        foreach ($nameColumns as $column) {
            $thisWherray = [];

            foreach ($this->terms as $key => $term) {
                if ($key === 0 and $skipInitial) {
                    continue;
                }

                if (strlen($term) < 4 and !in_array($column, $shortColumns)) {
                    continue;
                }

                $thisWherray[] = "$column LIKE '%$term%'";
            }

            if ($thisWherray) {
                $wherray[] = '(' . implode(' AND ', $thisWherray) . ')';
            }
        }

        if ($wherray) {
            $query->where('(' . implode(' OR ', $wherray) . ')');
            DB::set($query);

            if ($organizations = DB::integers()) {
                $organizationIDs = array_unique(array_merge($organizationIDs, $organizations));

                if ($requested) {
                    $items['strong']['organizations'] = $this->processOrganizations($organizations);
                }
            }
        }

        // Good: one name column has a filtered search term (CI).
        $query->clear('where')->clear('bounded');
        $wherray = [];

        if ($organizationIDs) {
            $query->whereNotIn(DB::qn('id'), $organizationIDs);
        }

        foreach ($nameColumns as $column) {
            foreach ($this->terms as $key => $term) {
                if ($key === 0 and $skipInitial or strlen($term) < 4 or is_numeric($term)) {
                    continue;
                }

                $wherray[] = "$column LIKE '%$term%'";
            }
        }

        if ($wherray) {
            $query->where('(' . implode(' OR ', $wherray) . ')');
            DB::set($query);

            if ($organizations = DB::integers()) {
                if ($requested) {
                    $items['good']['organizations'] = $this->processOrganizations($organizations);
                }
            }
        }
    }

    /**
     * Retrieves prioritized person search results.
     *
     * @param array &$items the container with the results
     *
     * @return void
     */
    private function searchPersons(array &$items): void
    {
        $terms       = $this->terms;
        $quotedTerms = DB::quote($terms);

        // No names shorter than two characters
        foreach ($terms as $index => $term) {
            if (strlen($term) < 2) {
                unset($terms[$index]);
            }
        }

        if (!$terms = array_values($terms)) {
            return;
        }

        $allIDs = [];
        $count  = count($terms);

        $query = DB::query();
        $query->select('id')->from(DB::qn('#__organizer_persons'))->order('surname, forename');

        /**
         * --EXACT--
         * Near matches against both forename and surname
         */
        if ($count >= 2) {
            $wherray    = [];
            $innerTerms = $terms;

            foreach ($terms as $outerTerm) {
                foreach ($innerTerms as $iKey => $innerTerm) {
                    if ($outerTerm == $innerTerm) {
                        unset($innerTerms[$iKey]);
                        continue;
                    }

                    // lnf/fnf
                    $wherray[] = "(surname LIKE '%$outerTerm%' AND forename LIKE '%$innerTerm%')";
                    $wherray[] = "(surname LIKE '%$innerTerm%' AND forename LIKE '%$outerTerm%')";
                }
            }

            $query->where('(' . implode(' OR ', $wherray) . ')');
            DB::set($query);

            if ($personIDs = DB::integers()) {
                $allIDs = $personIDs;

                $items['exact']['persons'] = $this->processPersons($personIDs);
            }
        }

        /**
         * --STRONG--
         * ~Exact match on surname
         */
        $query->clear('where')->clear('bounded');
        $wherray = [];

        if ($allIDs) {
            $query->whereNotIn(DB::qn('id'), $allIDs);
        }

        foreach ($quotedTerms as $term) {
            $wherray[] = "surname LIKE $term";
        }

        $query->where('(' . implode(' OR ', $wherray) . ')');
        DB::set($query);

        if ($personIDs = DB::integers()) {
            $allIDs = array_merge($personIDs, $allIDs);

            $items['strong']['persons'] = $this->processPersons($personIDs);
        }

        /**
         * --GOOD--
         * ~Near match on surname
         */
        $query->clear('where')->clear('bounded');
        $wherray = [];

        if ($allIDs) {
            $query->whereNotIn(DB::qn('id'), $allIDs);
        }

        foreach ($terms as $term) {
            $wherray[] = "surname LIKE '%$term%'";
        }

        $query->where('(' . implode(' OR ', $wherray) . ')');
        DB::set($query);

        if ($personIDs = DB::integers()) {
            $items['good']['persons'] = $this->processPersons($personIDs);
        }
    }

    /**
     * Sets prioritized room search results.
     *
     * @param array &$items the container with the results
     *
     * @return void
     */
    private function searchRooms(array &$items): void
    {
        $tag         = Application::tag();
        $terms       = $this->terms;
        $quotedTerms = DB::quote($terms);

        foreach ($terms as $key => $value) {
            if (strlen($value) < 5) {
                unset($terms[$key]);
            }
        }

        // Everything was too short
        if (empty($terms)) {
            return;
        }

        // Re-key
        $terms = array_values($terms);

        $query = DB::query();
        $query->select('r.id , r.name, r.effCapacity')
            ->select("rt.name_$tag as type, rt.description_$tag as description")
            ->from(DB::qn('#__organizer_rooms', 'r'))
            ->leftJoin(DB::qn('#__organizer_roomtypes', 'rt'), DB::qc('rt.id', 'r.roomtypeID'))
            ->order('r.name ASC');

        // EXACT => most room searches should be of this variety

        $wherray = [];

        foreach ($quotedTerms as $term) {
            $wherray[] = "r.name LIKE $term";
        }

        $query->where('(' . implode(' OR ', $wherray) . ')');
        DB::set($query);

        if ($results = $this->processRooms(DB::arrays())) {
            $items['exact']['rooms'] = $results;
        }

        // STRONG => NC
        $capacity = 0;
        $ncRooms  = [];
        $wherray  = [];
        $query->clear('where')->clear('bounded');

        // Strong matches
        foreach ($terms as $index => $term) {
            // The reserved index for the complete search is irrelevant as such here
            if (count($this->terms) > 1 and $index === 0) {
                continue;
            }

            // Resolve context terms.
            $isBuilding = preg_match("/^[\p{L}}]\d{1,2}$/", $term, $matches) !== false;
            $isCapacity = preg_match("/^\d+$/", $term, $matches) !== false;
            $isFloor    = preg_match("/^[\p{L}}]\d{1,2}\.\d{1,2}\.*$/", $term, $matches) !== false;

            if ($isBuilding or $isFloor) {
                $quotedTerm = DB::quote("$term%");
                $wherray[]  = "r.name LIKE $quotedTerm";

                continue;
            }

            if ($isCapacity) {
                $number = (int) $term;

                // The number most likely denotes a module which is a part of a series: 'math 2'
                if ($number < 5) {
                    continue;
                }

                // Bigger numbers will trump smaller ones in regard to capacity, so they are superfluous.
                $capacity = $number > $capacity ? (int) $term : $capacity;
                continue;
            }

            // Potential non-conforming name or room type
            $ncRooms[] = $term;
        }

        $typeIDs = $this->resolveRoomTypes($ncRooms, $capacity);
        $typeIDs = $typeIDs ?: [];

        // Filtered against types in resolveRoomTypes.
        foreach ($ncRooms as $ncRoom) {
            $wherray[] = "r.name LIKE '%$ncRoom%'";
        }

        if ($wherray) {
            $query->where('(' . implode(' OR ', $wherray) . ')');
            $this->addRoomClauses($query, $capacity, $typeIDs);

            DB::set($query);

            if ($results = $this->processRooms(DB::arrays())) {
                $items['strong']['rooms'] = $results;
            }
        }

        if (!$capacity and !$typeIDs) {
            return;
        }

        // Related => has type or capacity relevance

        $query->clear('where')->clear('bounded');
        $this->addRoomClauses($query, $capacity, $typeIDs);

        DB::set($query);

        if ($results = $this->processRooms(DB::arrays())) {
            $items['related']['rooms'] = $results;
        }
    }

    /**
     * Creates a filtered list of terms suitable for use in chained 'OR' clauses or in searches of long texts.
     * @return void
     */
    private function setFilteredTerms(): void
    {
        foreach ($this->terms as $term) {
            if (!str_contains($term, ' ') and !in_array($term, $this->whiteNoise)) {
                $this->filteredTerms[] = $term;
            }
        }
    }

    /**
     * Sets plausible degree ids for later use in searches.
     *
     * @param string  &$search the string containing the search terms
     *
     * @return void
     */
    private function setDegrees(string &$search): void
    {
        // Exact: abbreviation or level and type could be resolved; Good: level could be resolved
        $degrees = ['exact' => [], 'good' => []];
        preg_match_all('/((^| )([bm]\.?(a|b\.?a|ed|eng|sc)\.?)(?![A-ZÀ-ÖØ-ÿa-z\d]))/', $search, $abbreviations);

        if ($abbreviations and !empty($abbreviations[3])) {
            foreach ($abbreviations[3] as $abbreviation) {
                $search = str_replace($abbreviation, '', $search);
                $alias  = str_replace('.', '', trim($abbreviation));
                $degree = new Degrees();

                if ($degree->load(['alias' => $alias])) {
                    $degrees['exact'][$degree->id] = $degree->abbreviation;
                }
            }
        }

        $degrees['exact'] = array_unique($degrees['exact']);
        $previousIDs      = array_keys($degrees['exact']);
        preg_match_all('/((^| )bachelor|master($| ))/', $search, $levels);

        if ($levels and $levels = $levels[0]) {
            // If levels are existent check for and remove types.
            if ($arts = str_contains($search, 'arts')) {
                $search = str_replace('arts', '', $search);
            }

            $administration = str_contains($search, 'administration');
            $business       = str_contains($search, 'business');
            $ba             = ($administration and $business);

            if ($ba) {
                $search = str_replace('business', '', str_replace('administration', '', $search));
                $search = preg_replace('/(^| )engineering($| )/', ' ', $search, 1);
            }

            if ($education = str_contains($search, 'education')) {
                $search = str_replace('education', '', $search);
            }

            if ($engineering = str_contains($search, 'engineering')) {
                $search = str_replace('engineering', '', $search);
            }

            if ($science = str_contains($search, 'science')) {
                $search = str_replace('science', '', $search);
            }

            $someType = ($arts or $ba or $education or $engineering or $science);

            foreach ($levels as $level) {
                $level  = trim($level);
                $search = str_replace($level, '', $search);
                $alias  = $level[0];

                if ($someType) {
                    if ($arts) {
                        $thisAlias = $alias . 'a';
                        $degree    = new Degrees();

                        if ($degree->load(['alias' => $thisAlias])) {
                            $degrees['exact'][$degree->id] = $degree->abbreviation;
                        }
                    }

                    if ($ba) {
                        $thisAlias = $alias . 'ba';
                        $degree    = new Degrees();

                        if ($degree->load(['alias' => $thisAlias])) {
                            $degrees['exact'][$degree->id] = $degree->id;
                        }
                    }

                    if ($education) {
                        $thisAlias = $alias . 'ed';
                        $degree    = new Degrees();

                        if ($degree->load(['alias' => $thisAlias])) {
                            $degrees['exact'][$degree->id] = $degree->id;
                        }
                    }

                    if ($engineering) {
                        $thisAlias = $alias . 'eng';
                        $degree    = new Degrees();

                        if ($degree->load(['alias' => $thisAlias])) {
                            $degrees['exact'][$degree->id] = $degree->id;
                        }
                    }

                    if ($education) {
                        $thisAlias = $alias . 'ed';
                        $degree    = new Degrees();

                        if ($degree->load(['alias' => $thisAlias])) {
                            $degrees['exact'][$degree->id] = $degree->id;
                        }
                    }
                }
                else {
                    $query = DB::query();
                    $query->select(['DISTINCT ' . DB::qn('id'), DB::qn('abbreviation')])
                        ->from(DB::qn('#__organizer_degrees'))
                        ->where(DB::qc('alias', "$alias%", 'LIKE', true));

                    if ($previousIDs) {
                        $query->whereNotIn(DB::qn('id'), $previousIDs);
                    }

                    DB::set($query);

                    if ($results = DB::arrays()) {
                        $resultIDs   = DB::integers();
                        $previousIDs = array_unique(array_merge($previousIDs, $resultIDs));

                        foreach ($results as $result) {
                            $degrees['good'][$result['id']] = $result['abbreviation'];
                        }
                    }
                }
            }
        }

        $this->degrees = ($degrees['exact'] or $degrees['good']) ? $degrees : [];
    }

    /**
     * Sets group results within items.
     *
     * @param array   &$items     the previously discovered results
     * @param string   $relevance the search relevance key
     * @param int[]   &$groupIDs  the ids of the previously found group results
     * @param int[]   &$poolIDs   the ids of the previously found pool results
     *
     * @return void
     */
    private function setGroupResults(array &$items, string $relevance, array &$groupIDs, array &$poolIDs): void
    {
        if ($groups = DB::arrays('groupID')) {
            $results = $this->structureGroups($groups, $groupIDs, $poolIDs);
            $results = $this->processGnP($results);

            $items[$relevance]['gnp'] = empty($items[$relevance]['gnp']) ?
                $results : array_merge($items[$relevance]['gnp'], $results);
        }
    }

    /**
     * Sets pool results within items.
     *
     * @param array   &$items     the previously discovered results
     * @param string   $relevance the search relevance key
     * @param int[]   &$groupIDs  the ids of the previously found group results
     * @param int[]   &$poolIDs   the ids of the previously found pool results
     *
     * @return void
     */
    private function setPoolResults(array &$items, string $relevance, array &$groupIDs, array &$poolIDs): void
    {
        if ($pools = DB::arrays('poolID')) {
            $poolIDs       = array_merge($poolIDs, array_filter(array_keys($pools)));
            $theseGroupIDs = [];

            foreach ($pools as $poolID => $pool) {
                if (empty($pool['categoryID'])) {
                    $pools[$poolID]['groupID'] = 0;
                    continue;
                }

                if ($groupID = $this->resolveGroup($pool)) {
                    $theseGroupIDs[$groupID] = $groupID;
                }

                $pools[$poolID]['groupID'] = $groupID;
            }

            $groupIDs = array_merge($groupIDs, array_filter($theseGroupIDs));

            $results                  = $this->processGnP($pools);
            $items[$relevance]['gnp'] = empty($items[$relevance]['gnp']) ?
                $results : array_merge($items[$relevance]['gnp'], $results);
        }
    }

    /**
     * Sets plausible semester strings for later use in searches.
     *
     * @param string  &$search the string containing the search terms
     *
     * @return void
     */
    private function setSemesters(string &$search): void
    {
        // Remove English and German ordinals
        $search = preg_replace('/([1-9])(?:\.|st|nd|rd|th|te)/', "$1", $search);

        $salt      = '';
        $semesters = ['exact' => [], 'strong' => [], 'good' => []];

        // Filter out expected longer form semester names
        $pattern = '/(^| )([1-9]( ?[\/&] ?[1-9])*|abschluss-?|elective|final) ?(semesters?|sem.)/';
        preg_match_all($pattern, $search, $lSemesters);

        if ($lSemesters and !empty($lSemesters[0])) {
            $lSemesters = $lSemesters[0];
            $search     = str_replace($lSemesters, ' ', $search);

            // Filter out flavour particles unique to semesters
            $pattern = '/(^| )(((begin|start) (ss|ws))|((mit|no|ohne|with) (schwerpunkt|focus))|(optional))($| )/';
            preg_match_all($pattern, $search, $salts);

            // If there are multiple salt there would need to be an ordering which is beyond this scope
            if ($salts and $salts[0] and count($salts[0]) === 1) {
                $salt   = trim($salts[0][0]);
                $search = str_replace($salt, ' ', $search);
            }

            foreach ($lSemesters as $semester) {
                // REGEX had leading and trailing spaces and replacing braces may have added them
                $semester = trim($semester);

                // Ensure that positive match by going with the least common denominator in context 'sem'
                $semester = str_replace('ester', '', $semester);

                // Standardize spacing for the differing 'Abschluss' pools
                $semester = str_replace(['sss', 'ss-s'], 'ss s', $semester);

                // If there is salt exact is the semester and salt
                if ($salt) {
                    $semesters['exact'][]  = str_replace(' ', '%', "$semester $salt");
                    $semesters['strong'][] = str_replace(' ', '%', $semester);
                }
                else {
                    $semesters['exact'][] = str_replace(' ', '%', $semester);
                }

                // Check for aggregated numerical semesters
                preg_match_all('!\d+!', $semester, $numbers);

                if ($numbers and $numbers[0] and count($numbers[0]) > 1) {
                    foreach ($numbers[0] as $number) {
                        $strength = empty($semesters['strong']) ? 'strong' : 'good';

                        $semesters[$strength][] = "$number%sem";
                    }
                }
            }
        }

        // Filter out any remaining instances of the semester keyword. Only relevant in groups/pool context.
        preg_match_all('/(^| )(semesters?|sem.?)($| )/', $search, $sSemesters);

        if ($sSemesters and !empty($sSemesters[0])) {
            $sSemesters = $sSemesters[0];
            $search     = str_replace($sSemesters, ' ', $search);

            if (!$salt) {
                // Filter out flavour particles unique to semesters
                $pattern = '/(^| )(((begin|start) (ss|ws))|((mit|no|ohne|with) (schwerpunkt|focus))|(optional))($| )/';
                preg_match_all($pattern, $search, $salts);

                // If there are multiple salt there would need to be an ordering which is beyond this scope
                if ($salts and $salts[0] and count($salts[0]) === 1) {
                    $salt   = trim($salts[0][0]);
                    $search = str_replace($salt, ' ', $search);
                }
            }

            if ($salt) {
                foreach ($sSemesters as $semester) {
                    // REGEX had leading and trailing spaces and replacing braces may have added them
                    $semester = trim($semester);

                    // Ensure that positive match by going with the least common denominator in context 'sem'
                    $semester = str_replace('ester', '', $semester);

                    $semesters['good'][] = str_replace(' ', '%', "$semester $salt");
                }
            }
        }

        $this->semesters = $semesters;
    }

    /**
     * Set the search terms.
     * @return void
     */
    private function setTerms(): void
    {
        if (!$search = $this->state->get('filter.search')) {
            $this->terms = [];

            return;
        }

        $search = $this->prepareString($search);

        $this->setDegrees($search);
        $this->setSemesters($search);

        $this->terms = [];
        $search      = trim(preg_replace('/ +/', ' ', $search));

        // Add the 'original' search to first index of the array
        array_unshift($this->terms, $search);

        $articles = [
            'a',
            'das',
            'dem',
            'den',
            'der',
            'des',
            'die',
            'ein',
            'eine',
            'einem',
            'einen',
            'einer',
            'eines',
            'the',
        ];

        foreach ($articles as $article) {
            $search = preg_replace("/(^| )$article($| )/", ' ', $search);
        }

        $remainingTerms = array_filter(explode(' ', $search));

        foreach ($remainingTerms as $term) {
            // Anything under 3 characters will produce a mountain of irrelevant positives.
            if (is_numeric($term) or strlen($term) < 3) {
                continue;
            }

            $this->terms[] = $term;
        }

        // Remove non-unique terms to prevent bloated queries
        $this->terms = array_unique($this->terms);

        $this->setFilteredTerms();
    }

    /**
     * Structures group results for further processing.
     *
     * @param array $groups   the group results
     * @param int[] $groupIDs the ids of the previously found group results
     * @param int[] $poolIDs  the ids of the previously found pool results
     *
     * @return array the structured group results
     */
    private function structureGroups(array $groups, array &$groupIDs, array &$poolIDs): array
    {
        $results = [];

        foreach ($groups as $groupID => $group) {
            $pools = $this->resolvePools($group);

            if ($pools) {
                foreach ($pools as $poolID => $pool) {
                    if (in_array($poolID, $poolIDs)) {
                        continue;
                    }

                    $pool['groupID'] = $groupID;
                    $results[]       = $pool;
                }

                $poolIDs = array_merge($poolIDs, array_filter(array_keys($pools)));
            }
            else {
                $group['categoryID'] = 0;
                $group['poolID']     = 0;
                $results[]           = $group;
            }
        }

        $groupIDs = array_merge($groupIDs, array_filter(array_keys($groups)));

        return $results;
    }
}