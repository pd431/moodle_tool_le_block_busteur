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

namespace tool_le_block_busteur\output;

use tool_le_block_busteur\local\fingerprint;

/**
 * What a block looks like in the list (DECISIONS.md D5).
 *
 * Text blocks are rendered with Moodle's normal cleaning, so scripts (Twitter timelines, for
 * instance) are removed and show as their fallback link. Other blocks show their title, or nothing.
 *
 * @package    tool_le_block_busteur
 * @copyright  2026 Pierre Camaly de Brosses - University of Exeter
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class preview {
    /** Text longer than this (characters, tags removed) gets a Show more button. */
    public const LONG = 300;

    /**
     * Preview of one block instance.
     *
     * @param \stdClass|null $instance block_instances row
     * @return array title (plain), html (cleaned), long (bool), hassettings (bool)
     */
    public static function of(?\stdClass $instance): array {
        $result = ['title' => '', 'html' => '', 'long' => false, 'hassettings' => false];
        if (!$instance) {
            return $result;
        }
        $config = fingerprint::decode_config($instance->configdata);
        if ($config === null) {
            return $result;
        }
        $result['hassettings'] = true;
        $context = \context_block::instance($instance->id, IGNORE_MISSING);
        if (isset($config->title) && is_string($config->title)) {
            $result['title'] = format_string($config->title, true, ['context' => $context ?: \context_system::instance()]);
        }
        if ($instance->blockname === 'html' && isset($config->text) && $context) {
            $text = file_rewrite_pluginfile_urls($config->text, 'pluginfile.php', $context->id, 'block_html', 'content', null);
            $result['html'] = format_text(
                $text,
                $config->format ?? FORMAT_HTML,
                ['context' => $context, 'noclean' => false, 'overflowdiv' => false, 'filter' => false]
            );
            $plain = trim(html_to_text($result['html'], 0, false));
            $result['long'] = \core_text::strlen($plain) > self::LONG || substr_count($result['html'], '<img') > 0;
        }
        return $result;
    }
}
