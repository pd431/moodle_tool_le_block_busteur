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

namespace tool_le_block_busteur\local;

/**
 * What makes two blocks "the same": one owner for the rule (DECISIONS.md D2, D3).
 *
 * Two instances are the same block when they have the same block type, the same saved settings
 * (compared after decoding, so @@PLUGINFILE@@ links in different contexts match) and the same files
 * by name and content. Any difference, even one space, is a different block. A block with no
 * settings, or an empty settings object, only has its type.
 *
 * @package    tool_le_block_busteur
 * @copyright  2026 Pierre Camaly de Brosses - University of Exeter
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fingerprint {
    /**
     * Decode a block_instances.configdata value.
     *
     * @param string|null $configdata base64 of a serialised stdClass, as core stores it
     * @return \stdClass|null the settings, or null when there are none
     */
    public static function decode_config(?string $configdata): ?\stdClass {
        if ($configdata === null || $configdata === '') {
            return null;
        }
        $raw = base64_decode($configdata, true);
        if ($raw === false || $raw === '') {
            return null;
        }
        $config = unserialize_object($raw);
        return empty((array) $config) ? null : $config;
    }

    /**
     * Encode settings the way core stores them.
     *
     * @param \stdClass $config
     * @return string
     */
    public static function encode_config(\stdClass $config): string {
        return base64_encode(serialize($config));
    }

    /**
     * The fingerprint of one block.
     *
     * @param string $blockname block type without the block_ prefix
     * @param string|null $configdata raw configdata
     * @param string[] $files one "filearea/itemid/filepath/filename:contenthash" per file, directories excluded
     * @return string 40 hex characters
     */
    public static function compute(string $blockname, ?string $configdata, array $files): string {
        $config = self::decode_config($configdata);
        $settings = $config === null ? '' : json_encode(self::canonical($config));
        sort($files, SORT_STRING);
        return sha1($blockname . "\n" . $settings . "\n" . implode("\n", $files));
    }

    /**
     * The file list entry for a stored file, as compute() expects it.
     *
     * @param \stdClass $file a files table row (filearea, itemid, filepath, filename, contenthash)
     * @return string
     */
    public static function file_key(\stdClass $file): string {
        return $file->filearea . '/' . $file->itemid . $file->filepath . $file->filename . ':' . $file->contenthash;
    }

    /**
     * The file list entries of every block context in a set, read in one query.
     *
     * Directory entries are left out: every file area has one, and they'd make all blocks with
     * files look alike (DECISIONS.md D18).
     *
     * @param int[] $contextids block context ids
     * @return array contextid => string[]
     */
    public static function files_for_contexts(array $contextids): array {
        global $DB;
        $result = [];
        foreach (array_chunk($contextids, 1000) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
            $params['dot'] = '.';
            $rs = $DB->get_recordset_select(
                'files',
                "contextid $insql AND filename <> :dot",
                $params,
                '',
                'id, contextid, component, filearea, itemid, filepath, filename, contenthash'
            );
            foreach ($rs as $file) {
                if (strpos($file->component, 'block_') !== 0) {
                    continue;
                }
                $result[$file->contextid][] = self::file_key($file);
            }
            $rs->close();
        }
        return $result;
    }

    /**
     * The fingerprint of one live block instance, read now.
     *
     * @param \stdClass $instance block_instances row
     * @return string
     */
    public static function for_instance(\stdClass $instance): string {
        $context = \context_block::instance($instance->id, IGNORE_MISSING);
        $files = [];
        if ($context) {
            $files = self::files_for_contexts([$context->id])[$context->id] ?? [];
        }
        return self::compute($instance->blockname, $instance->configdata, $files);
    }

    /**
     * A copy of the settings with keys sorted at every level, so key order doesn't matter.
     *
     * @param mixed $value
     * @return mixed
     */
    private static function canonical($value) {
        if (is_object($value)) {
            $value = (array) $value;
        }
        if (is_array($value)) {
            ksort($value, SORT_STRING);
            foreach ($value as $key => $item) {
                $value[$key] = self::canonical($item);
            }
        }
        return $value;
    }
}
