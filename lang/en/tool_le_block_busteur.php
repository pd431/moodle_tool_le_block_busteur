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
 * English strings.
 *
 * @package    tool_le_block_busteur
 * @copyright  2026 Pierre Camaly de Brosses - University of Exeter
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['alltypes'] = 'All block types';
$string['andmore'] = 'and {$a} more courses';
$string['backgroundnote'] = 'This runs in the background. Recent changes shows how far it has got.';
$string['blocklist'] = 'Block list';
$string['blockstable'] = 'Blocks';
$string['blocktype'] = 'Block type';
$string['cannotedit'] = 'Only Text blocks can be edited from the block list.';
$string['cannotundo'] = 'This change can no longer be undone.';
$string['change'] = 'Change';
$string['changebusy'] = 'This change is already being processed. Try again in a moment.';
$string['col_actions'] = 'Actions';
$string['col_copies'] = 'Copies';
$string['col_courses'] = 'Courses';
$string['col_preview'] = 'Preview';
$string['col_type'] = 'Block type';
$string['col_viacategory'] = 'Via category';
$string['confirmdelete'] = 'Delete {$a->copies} copies in {$a->courses} courses?';
$string['deleteheading'] = 'Delete blocks';
$string['deleteselected'] = 'Delete selected';
$string['description_delete'] = 'Delete {$a->copies} copies in {$a->courses} courses';
$string['description_edit'] = 'Edit "{$a}"';
$string['editheading'] = 'Edit every copy';
$string['editscope'] = 'This will change {$a->copies} copies in {$a->courses} courses.';
$string['event_block_deleted'] = 'Block deleted from the block list';
$string['event_block_edited'] = 'Block edited from the block list';
$string['event_block_restored'] = 'Block restored from the block list';
$string['filter'] = 'Filter';
$string['lastbuilt'] = 'List built at {$a}.';
$string['le_block_busteur:manage'] = 'See the block list, and edit or delete blocks across the site';
$string['neverbuilt'] = 'The list has not been built yet. Press Rebuild now, then wait for cron.';
$string['nochanges'] = 'No changes yet.';
$string['norows'] = 'No blocks found.';
$string['nosettings'] = 'No settings';
$string['nothingselected'] = 'Nothing selected.';
$string['notincourse'] = 'Not in a course';
$string['pluginname'] = 'Block busteur';
$string['privacy:metadata:chg'] = 'Edits and deletes made from the block list, so they can be followed and undone for 30 days.';
$string['privacy:metadata:chg:timecreated'] = 'When the change was made.';
$string['privacy:metadata:chg:userid'] = 'The user who made the change.';
$string['problem'] = '{$a->where}: {$a->reason}';
$string['progress'] = '{$a->processed} of {$a->total} done.';
$string['queued'] = 'Working on {$a} copies in the background.';
$string['reason_changed'] = 'changed since the list was built';
$string['reason_changedsinceedit'] = 'changed since the edit';
$string['reason_gone'] = 'no longer exists';
$string['reason_pagegone'] = 'the page it was on no longer exists';
$string['rebuildnow'] = 'Rebuild now';
$string['rebuildqueued'] = 'The list will be rebuilt in the background.';
$string['recentchanges'] = 'Recent block changes';
$string['result'] = 'Result';
$string['result_delete'] = 'Deleted {$a->done} copies. Skipped {$a->skipped}. Failed {$a->failed}.';
$string['result_edit'] = 'Updated {$a->done} copies. Skipped {$a->skipped}. Failed {$a->failed}.';
$string['result_undo'] = 'Restored {$a->undone} copies.';
$string['selectallmatching'] = 'Select all {$a} rows matching this filter';
$string['selectedallmatching'] = 'All {$a} rows matching this filter selected';
$string['selectednone'] = '0 selected';
$string['selectedsome'] = '{$a->rows} selected ({$a->copies} copies in {$a->courses} courses)';
$string['selectpage'] = 'Select every row on this page';
$string['selectrow'] = 'Select {$a}';
$string['showless'] = 'Show less';
$string['showmore'] = 'Show more';
$string['state_done'] = 'Done';
$string['state_queued'] = 'Queued';
$string['state_running'] = 'Running';
$string['state_undoing'] = 'Undoing';
$string['state_undone'] = 'Undone';
$string['task_build_index'] = 'Build the block list';
$string['task_cleanup'] = 'Remove block changes older than 30 days';
$string['undo'] = 'Undo';
$string['undonote'] = 'A copy of each block is kept for 30 days and can be put back from Recent block changes.';
$string['undoqueued'] = 'Undoing in the background.';
$string['wholesite'] = 'This removes every block on the site that is not on a personal Dashboard.';
$string['wholetype'] = 'This removes every {$a} block on the site.';
