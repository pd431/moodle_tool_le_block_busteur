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

/**
 * Recent changes made from the block list, their outcome, and Undo (DECISIONS.md D8).
 *
 * @package    tool_le_block_busteur
 * @copyright  2026 Pierre Camaly de Brosses - University of Exeter
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use tool_le_block_busteur\local\actions;

$id = optional_param('id', 0, PARAM_INT);
$undo = optional_param('undo', 0, PARAM_INT);

admin_externalpage_setup('tool_le_block_busteur_changes');
$PAGE->set_url(new moodle_url('/admin/tool/le_block_busteur/changes.php', $id ? ['id' => $id] : []));

if ($undo && confirm_sesskey()) {
    $change = $DB->get_record('tool_le_block_busteur_chg', ['id' => $undo], '*', MUST_EXIST);
    $url = new moodle_url('/admin/tool/le_block_busteur/changes.php', ['id' => $undo]);
    if ($change->state !== 'done') {
        redirect($url, get_string('cannotundo', 'tool_le_block_busteur'), null, \core\output\notification::NOTIFY_WARNING);
    }
    $ran = actions::run_or_queue($undo, true);
    redirect($url, $ran ? '' : get_string('undoqueued', 'tool_le_block_busteur'));
}

/**
 * Template data for one change.
 *
 * @param stdClass $change
 * @return array
 */
function tool_le_block_busteur_change_row(stdClass $change): array {
    global $DB;
    $counts = actions::counts((int) $change->id);
    $a = (object) [
        'done' => $counts[actions::DONE] + $counts[actions::UNDONE] + $counts[actions::UNDOFAILED],
        'skipped' => $counts[actions::SKIPPED],
        'failed' => $counts[actions::FAILED],
        'undone' => $counts[actions::UNDONE],
        'undofailed' => $counts[actions::UNDOFAILED],
        'total' => (int) $change->total,
        'processed' => (int) $change->total - $counts[actions::PENDING],
    ];
    $result = get_string('result_' . $change->action, 'tool_le_block_busteur', $a);
    if (in_array($change->state, ['queued', 'running'])) {
        $result = get_string('progress', 'tool_le_block_busteur', $a);
    } else if (in_array($change->state, ['undoing', 'undone'])) {
        $result .= ' ' . get_string('result_undo', 'tool_le_block_busteur', $a);
    }
    $user = $DB->get_record('user', ['id' => $change->userid]);
    return [
        'id' => $change->id,
        'time' => userdate($change->timecreated),
        'user' => $user ? fullname($user) : '',
        'description' => format_string($change->description),
        'state' => get_string('state_' . $change->state, 'tool_le_block_busteur'),
        'result' => $result,
        'url' => (new moodle_url('/admin/tool/le_block_busteur/changes.php', ['id' => $change->id]))->out(false),
        'canundo' => $change->state === 'done' && $a->done > 0,
    ];
}

$context = ['sesskey' => sesskey(), 'action' => (new moodle_url('/admin/tool/le_block_busteur/changes.php'))->out(false)];
if ($id) {
    $change = $DB->get_record('tool_le_block_busteur_chg', ['id' => $id], '*', MUST_EXIST);
    $context['change'] = tool_le_block_busteur_change_row($change);
    $problems = [];
    $sql = "SELECT it.id, it.state, it.reason, c.fullname
              FROM {tool_le_block_busteur_item} it
         LEFT JOIN {course} c ON c.id = it.courseid
             WHERE it.changeid = :id AND it.state IN (:skipped, :failed, :undofailed)
          ORDER BY c.fullname, it.id";
    $rs = $DB->get_recordset_sql($sql, ['id' => $id, 'skipped' => actions::SKIPPED, 'failed' => actions::FAILED,
        'undofailed' => actions::UNDOFAILED], 0, 200);
    $sm = get_string_manager();
    foreach ($rs as $item) {
        $reason = (string) $item->reason;
        if ($sm->string_exists($reason, 'tool_le_block_busteur')) {
            $reason = get_string($reason, 'tool_le_block_busteur');
        }
        $where = $item->fullname !== null ? format_string($item->fullname) : get_string('notincourse', 'tool_le_block_busteur');
        $problems[] = ['text' => get_string('problem', 'tool_le_block_busteur', (object) ['where' => $where, 'reason' => $reason])];
    }
    $rs->close();
    $context['problems'] = $problems;
    $context['hasproblems'] = !empty($problems);
} else {
    $changes = $DB->get_records('tool_le_block_busteur_chg', null, 'timecreated DESC, id DESC', '*', 0, 100);
    $context['changes'] = array_values(array_map('tool_le_block_busteur_change_row', $changes));
    $context['haschanges'] = !empty($changes);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('recentchanges', 'tool_le_block_busteur'));
echo $OUTPUT->render_from_template('tool_le_block_busteur/changes', $context);
echo $OUTPUT->footer();
