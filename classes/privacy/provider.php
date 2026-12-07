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

namespace tool_le_block_sorteur\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy: the plugin keeps who made each change, for 30 days (DECISIONS.md D13).
 *
 * Block content is not user data. The index holds no user data.
 *
 * @package    tool_le_block_sorteur
 * @copyright  2026 Pierre Camaly de Brosses - University of Exeter
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Metadata.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('tool_le_block_sorteur_chg', [
            'userid' => 'privacy:metadata:chg:userid',
            'timecreated' => 'privacy:metadata:chg:timecreated',
        ], 'privacy:metadata:chg');
        return $collection;
    }

    /**
     * Contexts with data for a user: the system context, if they made a change.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $contextlist->add_from_sql(
            "SELECT ctx.id FROM {context} ctx
                                     WHERE ctx.contextlevel = :level
                                       AND EXISTS (SELECT 1 FROM {tool_le_block_sorteur_chg} c WHERE c.userid = :userid)",
            ['level' => CONTEXT_SYSTEM, 'userid' => $userid]
        );
        return $contextlist;
    }

    /**
     * Users with data in a context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist) {
        if ($userlist->get_context()->contextlevel !== CONTEXT_SYSTEM) {
            return;
        }
        $userlist->add_from_sql('userid', 'SELECT userid FROM {tool_le_block_sorteur_chg}', []);
    }

    /**
     * Export a user's changes.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel !== CONTEXT_SYSTEM) {
                continue;
            }
            $changes = $DB->get_records(
                'tool_le_block_sorteur_chg',
                ['userid' => $contextlist->get_user()->id],
                'id',
                'id, action, description, total, timecreated'
            );
            if ($changes) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'tool_le_block_sorteur')],
                    (object) ['changes' => array_values($changes)]
                );
            }
        }
    }

    /**
     * Forget who made every change.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        if ($context->contextlevel === CONTEXT_SYSTEM) {
            $DB->set_field('tool_le_block_sorteur_chg', 'userid', 0);
        }
    }

    /**
     * Forget who made a user's changes. The changes stay, so they can still be undone.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        global $DB;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel === CONTEXT_SYSTEM) {
                $DB->set_field('tool_le_block_sorteur_chg', 'userid', 0, ['userid' => $contextlist->get_user()->id]);
            }
        }
    }

    /**
     * Forget who made some users' changes.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        global $DB;
        if ($userlist->get_context()->contextlevel !== CONTEXT_SYSTEM || !$userlist->get_userids()) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userlist->get_userids(), SQL_PARAMS_NAMED);
        $DB->set_field_select('tool_le_block_sorteur_chg', 'userid', 0, "userid $insql", $params);
    }
}
