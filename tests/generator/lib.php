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
 * Data generator.
 *
 * @package    tool_le_block_sorteur
 * @copyright  2026 Pierre Camaly de Brosses - University of Exeter
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tool_le_block_sorteur_generator extends component_generator_base {

    /**
     * Create a Text block on a page, with its settings and files, as the Text block's form would.
     *
     * @param array $data parentcontextid (required), title, text, format, pagetypepattern, subpagepattern,
     *     showinsubcontexts, defaultregion, defaultweight, timecreated, timemodified, hidden (on its own page),
     *     files: filename => content
     * @return stdClass block_instances row
     */
    public function create_html_block(array $data): stdClass {
        global $DB;
        $config = (object) [
            'title' => (string) ($data['title'] ?? ''),
            'format' => (int) ($data['format'] ?? FORMAT_HTML),
            'text' => (string) ($data['text'] ?? ''),
        ];
        $context = context::instance_by_id($data['parentcontextid']);
        $now = time();
        $record = (object) [
            'blockname' => 'html',
            'parentcontextid' => $context->id,
            'showinsubcontexts' => (int) ($data['showinsubcontexts'] ?? 0),
            'requiredbytheme' => 0,
            'pagetypepattern' => $data['pagetypepattern'] ?? $this->default_pagetype($context),
            'subpagepattern' => $data['subpagepattern'] ?? null,
            'defaultregion' => $data['defaultregion'] ?? 'side-pre',
            'defaultweight' => (int) ($data['defaultweight'] ?? 0),
            'configdata' => base64_encode(serialize($config)),
            'timecreated' => (int) ($data['timecreated'] ?? $now),
            'timemodified' => (int) ($data['timemodified'] ?? $now),
        ];
        $record->id = $DB->insert_record('block_instances', $record);
        $blockcontext = context_block::instance($record->id);
        $fs = get_file_storage();
        foreach ($data['files'] ?? [] as $filename => $content) {
            $fs->create_file_from_string([
                'contextid' => $blockcontext->id, 'component' => 'block_html', 'filearea' => 'content',
                'itemid' => 0, 'filepath' => '/', 'filename' => $filename,
            ], $content);
        }
        if (!empty($data['hidden'])) {
            $DB->insert_record('block_positions', (object) [
                'blockinstanceid' => $record->id, 'contextid' => $context->id,
                'pagetype' => $context->contextlevel == CONTEXT_COURSE ? 'course-view-topics' : $record->pagetypepattern,
                'subpage' => '', 'visible' => 0, 'region' => $record->defaultregion, 'weight' => 0,
            ]);
        }
        return $DB->get_record('block_instances', ['id' => $record->id]);
    }

    /**
     * Page type a block on this context's main page uses.
     *
     * @param context $context
     * @return string
     */
    private function default_pagetype(context $context): string {
        switch ($context->contextlevel) {
            case CONTEXT_COURSE:
                return 'course-view-*';
            case CONTEXT_MODULE:
                return 'mod-*';
            case CONTEXT_USER:
                return 'my-index';
            default:
                return '*';
        }
    }
}
