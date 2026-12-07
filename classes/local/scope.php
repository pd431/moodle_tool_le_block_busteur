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
 * Which blocks the list covers, and which courses each one shows on (DECISIONS.md D4, D16).
 *
 * - Blocks on personal pages (user context) are left out.
 * - A block on a course page, or on an activity page in a course, is on that course.
 * - A block on a category or the site, shown in sub-contexts on course or activity pages, reaches
 *   every course below it: that is its "Via category" count.
 * - A block hidden on its own page counts as a copy but not toward courses.
 *
 * @package    tool_le_block_sorteur
 * @copyright  2026 Pierre Camaly de Brosses - University of Exeter
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scope {

    /** @var array path => course count, per request */
    private array $coursesunder = [];

    /**
     * SQL that reads block instances in the list's scope, with what's needed to place them.
     *
     * Columns: the block_instances row, plus ctxlevel, ctxpath and ctxinstance of the parent
     * context, cmcourse (the course of an activity parent) and hidden (1 when hidden on its own page).
     *
     * @param string $where extra condition on bi, may be empty
     * @return string
     */
    public static function instances_sql(string $where = ''): string {
        $extra = $where === '' ? '' : " AND ($where)";
        return "SELECT bi.*, ctx.contextlevel AS ctxlevel, ctx.path AS ctxpath, ctx.instanceid AS ctxinstance,
                       cm.course AS cmcourse,
                       CASE WHEN EXISTS (
                           SELECT 1 FROM {block_positions} bp
                            WHERE bp.blockinstanceid = bi.id AND bp.contextid = bi.parentcontextid AND bp.visible = 0
                       ) THEN 1 ELSE 0 END AS hidden
                  FROM {block_instances} bi
                  JOIN {context} ctx ON ctx.id = bi.parentcontextid
             LEFT JOIN {course_modules} cm ON ctx.contextlevel = " . CONTEXT_MODULE . " AND cm.id = ctx.instanceid
                 WHERE ctx.contextlevel <> " . CONTEXT_USER . $extra;
    }

    /**
     * The course a block is on, 0 when it isn't on a course or activity page.
     *
     * @param \stdClass $row a row from instances_sql()
     * @return int
     */
    public static function course_of(\stdClass $row): int {
        if ((int) $row->ctxlevel === CONTEXT_COURSE) {
            return (int) $row->ctxinstance;
        }
        if ((int) $row->ctxlevel === CONTEXT_MODULE) {
            return (int) $row->cmcourse;
        }
        if ((int) $row->ctxlevel === CONTEXT_BLOCK) {
            $context = \context::instance_by_id($row->parentcontextid, IGNORE_MISSING);
            $coursecontext = $context ? $context->get_course_context(false) : false;
            return $coursecontext ? (int) $coursecontext->instanceid : 0;
        }
        return 0;
    }

    /**
     * How many courses a category or site block reaches through sub-contexts.
     *
     * @param \stdClass $row a row from instances_sql()
     * @return int
     */
    public function reach_of(\stdClass $row): int {
        if (empty($row->showinsubcontexts)) {
            return 0;
        }
        $level = (int) $row->ctxlevel;
        if ($level !== CONTEXT_COURSECAT && $level !== CONTEXT_SYSTEM) {
            return 0;
        }
        if (!self::pattern_reaches_courses((string) $row->pagetypepattern)) {
            return 0;
        }
        return $this->courses_under($level === CONTEXT_SYSTEM ? null : (string) $row->ctxpath);
    }

    /**
     * Whether a page type pattern matches course or activity pages.
     *
     * @param string $pattern
     * @return bool
     */
    public static function pattern_reaches_courses(string $pattern): bool {
        return $pattern === '*' || $pattern === '' || strpos($pattern, 'course-view') === 0
            || $pattern === 'course-*' || strpos($pattern, 'mod-') === 0;
    }

    /**
     * Courses below a category path, or on the whole site (site home excluded).
     *
     * @param string|null $path category context path, null for the site
     * @return int
     */
    private function courses_under(?string $path): int {
        global $DB;
        $key = $path ?? '';
        if (!isset($this->coursesunder[$key])) {
            $params = ['level' => CONTEXT_COURSE, 'siteid' => SITEID];
            $sql = "SELECT COUNT(1) FROM {context} ctx
                     WHERE ctx.contextlevel = :level AND ctx.instanceid <> :siteid";
            if ($path !== null) {
                $sql .= ' AND ' . $DB->sql_like('ctx.path', ':path');
                $params['path'] = $path . '/%';
            }
            $this->coursesunder[$key] = (int) $DB->count_records_sql($sql, $params);
        }
        return $this->coursesunder[$key];
    }
}
