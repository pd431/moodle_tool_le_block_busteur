<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace tool_le_block_sorteur\local;

/**
 * Reads the block list from the index: one row per distinct block (DECISIONS.md D4, D16).
 *
 * @package    tool_le_block_sorteur
 * @copyright  2026 Pierre Camaly de Brosses - University of Exeter
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class repository {
    /** Sort keys the list accepts, and the SQL they sort by. */
    public const SORTS = [
        'copies' => 'copies',
        'viacategory' => 'viacategory',
        'courses' => 'courses',
    ];

    /**
     * The WHERE clause for a filter.
     *
     * @param string $blockname block type, or '' for all
     * @return array [sql, params]
     */
    public static function filter_sql(string $blockname): array {
        if ($blockname === '') {
            return ['1 = 1', []];
        }
        return ['i.blockname = :blockname', ['blockname' => $blockname]];
    }

    /**
     * One page of distinct blocks.
     *
     * Courses = distinct courses with a visible copy + courses reached via category blocks. A course
     * that has both is counted twice; that overlap is rare and not worth a per-course join on a large
     * site (DECISIONS.md D16).
     *
     * @param string $blockname filter, '' for all
     * @param string $sort one of SORTS
     * @param bool $asc
     * @param int $page from 0
     * @param int $perpage
     * @return \stdClass[] fingerprint, blockname, copies, viacategory, courses, sampleid, title
     */
    public function page(string $blockname, string $sort, bool $asc, int $page, int $perpage): array {
        global $DB;
        [$where, $params] = self::filter_sql($blockname);
        $sortsql = self::SORTS[$sort] ?? 'copies';
        $dir = $asc ? 'ASC' : 'DESC';
        $sql = "SELECT g.*, g.direct + g.viacategory AS courses
                  FROM (SELECT i.fingerprint, MIN(i.blockname) AS blockname, COUNT(1) AS copies,
                               SUM(CASE WHEN i.visible = 1 THEN i.reach ELSE 0 END) AS viacategory,
                               COUNT(DISTINCT CASE WHEN i.visible = 1 AND i.courseid > 0 THEN i.courseid ELSE NULL END)
                                   AS direct,
                               MIN(i.blockinstanceid) AS sampleid, MAX(i.title) AS title
                          FROM {tool_le_block_sorteur_idx} i
                         WHERE $where
                      GROUP BY i.fingerprint) g
              ORDER BY $sortsql $dir, g.copies $dir, g.fingerprint ASC";
        return array_values($DB->get_records_sql($sql, $params, $page * $perpage, $perpage));
    }

    /**
     * Number of distinct blocks for a filter.
     *
     * @param string $blockname
     * @return int
     */
    public function count(string $blockname): int {
        global $DB;
        [$where, $params] = self::filter_sql($blockname);
        return (int) $DB->count_records_sql(
            "SELECT COUNT(DISTINCT i.fingerprint) FROM {tool_le_block_sorteur_idx} i WHERE $where",
            $params
        );
    }

    /**
     * Block types in the index, for the filter menu.
     *
     * @return string[] blockname => readable name
     */
    public function block_types(): array {
        global $DB;
        $names = $DB->get_fieldset_sql('SELECT DISTINCT blockname FROM {tool_le_block_sorteur_idx}');
        $menu = [];
        foreach ($names as $name) {
            $menu[$name] = self::type_name($name);
        }
        \core_collator::asort($menu);
        return $menu;
    }

    /**
     * Readable name of a block type.
     *
     * @param string $blockname
     * @return string
     */
    public static function type_name(string $blockname): string {
        $sm = get_string_manager();
        return $sm->string_exists('pluginname', 'block_' . $blockname)
            ? get_string('pluginname', 'block_' . $blockname) : $blockname;
    }

    /**
     * Totals for a selection, for the confirm page.
     *
     * @param array $selection ['fingerprints' => string[]] or ['blockname' => string] for "all matching"
     * @return \stdClass blocks (distinct), copies, courses (direct + via category), courselist (up to 50 names)
     */
    public function totals(array $selection): \stdClass {
        global $DB;
        [$where, $params] = self::selection_sql($selection);
        $totals = $DB->get_record_sql("SELECT COUNT(DISTINCT i.fingerprint) AS blocks, COUNT(1) AS copies,
                    COUNT(DISTINCT CASE WHEN i.courseid > 0 THEN i.courseid ELSE NULL END) AS direct,
                    SUM(i.reach) AS viacategory
               FROM {tool_le_block_sorteur_idx} i WHERE $where", $params);
        $totals->courses = (int) $totals->direct + (int) $totals->viacategory;
        $totals->courselist = $DB->get_records_sql_menu("SELECT DISTINCT c.id, c.fullname
               FROM {tool_le_block_sorteur_idx} i JOIN {course} c ON c.id = i.courseid
              WHERE $where ORDER BY c.fullname", $params, 0, 50);
        return $totals;
    }

    /**
     * WHERE clause on the index for a selection.
     *
     * @param array $selection ['fingerprints' => string[]] or ['blockname' => string]
     * @return array [sql, params]
     */
    public static function selection_sql(array $selection): array {
        global $DB;
        if (array_key_exists('fingerprints', $selection)) {
            $fingerprints = array_values(array_filter(
                $selection['fingerprints'],
                fn($f) => is_string($f) && preg_match('/^[0-9a-f]{40}$/', $f)
            ));
            if (!$fingerprints) {
                return ['1 = 0', []];
            }
            [$insql, $params] = $DB->get_in_or_equal($fingerprints, SQL_PARAMS_NAMED, 'fp');
            return ["i.fingerprint $insql", $params];
        }
        return self::filter_sql((string) ($selection['blockname'] ?? ''));
    }
}
