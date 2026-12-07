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
 * Keeps a copy of a block before it is edited or deleted, and puts it back (DECISIONS.md D8).
 *
 * Core has no undo for blocks: no recycle bin and no event. The copy is the block_instances row and
 * its block_positions rows (on the change item) and its files (in this plugin's snapshot file area,
 * item id = change item id, path /<filearea>/<itemid><filepath>).
 *
 * @package    tool_le_block_sorteur
 * @copyright  2026 Pierre Camaly de Brosses - University of Exeter
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class snapshot {
    /** Component of the plugin's own file areas. */
    public const COMPONENT = 'tool_le_block_sorteur';

    /**
     * Copy a block onto its change item, before changing it.
     *
     * @param \stdClass $item change item, updated in place and in the database
     * @param \stdClass $instance block_instances row
     */
    public static function take(\stdClass $item, \stdClass $instance): void {
        global $DB;
        $item->blockname = $instance->blockname;
        $item->parentcontextid = $instance->parentcontextid;
        $item->showinsubcontexts = (int) $instance->showinsubcontexts;
        $item->requiredbytheme = (int) ($instance->requiredbytheme ?? 0);
        $item->pagetypepattern = $instance->pagetypepattern;
        $item->subpagepattern = $instance->subpagepattern;
        $item->defaultregion = $instance->defaultregion;
        $item->defaultweight = (int) $instance->defaultweight;
        $item->configdata = $instance->configdata;
        $item->blockcreated = (int) $instance->timecreated;
        $item->blockmodified = (int) $instance->timemodified;
        $positions = [];
        foreach ($DB->get_records('block_positions', ['blockinstanceid' => $instance->id], 'id') as $position) {
            unset($position->id, $position->blockinstanceid);
            $positions[] = $position;
        }
        $item->positions = json_encode($positions);
        $DB->update_record('tool_le_block_sorteur_item', $item);

        $context = \context_block::instance($instance->id, IGNORE_MISSING);
        if (!$context) {
            return;
        }
        $fs = get_file_storage();
        $system = \context_system::instance();
        $records = $DB->get_records_select(
            'files',
            'contextid = :contextid AND component = :component AND filename <> :dot',
            ['contextid' => $context->id, 'component' => 'block_' . $instance->blockname, 'dot' => '.'],
            'id'
        );
        foreach ($records as $record) {
            $file = $fs->get_file_instance($record);
            $fs->create_file_from_storedfile([
                'contextid' => $system->id,
                'component' => self::COMPONENT,
                'filearea' => 'snapshot',
                'itemid' => $item->id,
                'filepath' => '/' . $file->get_filearea() . '/' . $file->get_itemid() . $file->get_filepath(),
            ], $file);
        }
    }

    /**
     * Put a deleted block back on its page, as a new instance.
     *
     * @param \stdClass $item a done delete item
     * @return int the new block instance id
     * @throws \moodle_exception when the page it was on no longer exists
     */
    public static function restore_deleted(\stdClass $item): int {
        global $DB;
        if (!$DB->record_exists('context', ['id' => $item->parentcontextid])) {
            throw new \moodle_exception('reason_pagegone', 'tool_le_block_sorteur');
        }
        $record = (object) [
            'blockname' => $item->blockname,
            'parentcontextid' => $item->parentcontextid,
            'showinsubcontexts' => $item->showinsubcontexts,
            'requiredbytheme' => $item->requiredbytheme,
            'pagetypepattern' => $item->pagetypepattern,
            'subpagepattern' => $item->subpagepattern,
            'defaultregion' => $item->defaultregion,
            'defaultweight' => $item->defaultweight,
            'configdata' => $item->configdata,
            'timecreated' => $item->blockcreated,
            'timemodified' => time(),
        ];
        $newid = $DB->insert_record('block_instances', $record);
        $context = \context_block::instance($newid);
        self::copy_back($item, $context);
        foreach (json_decode($item->positions ?? '[]') ?: [] as $position) {
            if ($DB->record_exists('context', ['id' => $position->contextid])) {
                $position->blockinstanceid = $newid;
                $DB->insert_record('block_positions', $position);
            }
        }
        return $newid;
    }

    /**
     * Put an edited block's old settings and files back.
     *
     * @param \stdClass $item a done edit item
     * @param \stdClass $instance the block_instances row as it is now
     */
    public static function restore_edited(\stdClass $item, \stdClass $instance): void {
        global $DB;
        $DB->update_record('block_instances', (object) [
            'id' => $instance->id,
            'configdata' => $item->configdata,
            'timemodified' => time(),
        ]);
        $context = \context_block::instance($instance->id);
        get_file_storage()->delete_area_files($context->id, 'block_' . $instance->blockname);
        self::copy_back($item, $context);
    }

    /**
     * Remove the copies kept for some items.
     *
     * @param int[] $itemids
     */
    public static function discard(array $itemids): void {
        $fs = get_file_storage();
        $system = \context_system::instance();
        foreach ($itemids as $itemid) {
            $fs->delete_area_files($system->id, self::COMPONENT, 'snapshot', $itemid);
        }
    }

    /**
     * Copy an item's saved files into a block context.
     *
     * @param \stdClass $item
     * @param \context_block $context
     */
    private static function copy_back(\stdClass $item, \context_block $context): void {
        $fs = get_file_storage();
        $system = \context_system::instance();
        foreach ($fs->get_area_files($system->id, self::COMPONENT, 'snapshot', $item->id, 'id', false) as $file) {
            // The saved path is /<filearea>/<itemid>/<original path>.
            if (!preg_match('~^/([^/]+)/(\d+)(/.*)$~', $file->get_filepath(), $m)) {
                continue;
            }
            $fs->create_file_from_storedfile([
                'contextid' => $context->id,
                'component' => 'block_' . $item->blockname,
                'filearea' => $m[1],
                'itemid' => (int) $m[2],
                'filepath' => $m[3],
            ], $file);
        }
    }
}
