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
 * Behat data generator: "the following "tool_le_block_sorteur > html blocks" exist".
 *
 * @package    tool_le_block_sorteur
 * @copyright  2026 Pierre Camaly de Brosses - University of Exeter
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_tool_le_block_sorteur_generator extends behat_generator_base {

    /**
     * Entities.
     *
     * @return array
     */
    protected function get_creatable_entities(): array {
        return [
            'html blocks' => [
                'singular' => 'html block',
                'datagenerator' => 'html_block',
                'required' => ['contextlevel', 'reference'],
            ],
        ];
    }

    /**
     * Create a Text block. Columns: title, text, contextlevel, reference, pagetypepattern, showinsubcontexts,
     * hidden, timemodified, files ("name:content, name:content").
     *
     * @param array $data
     */
    protected function process_html_block(array $data): void {
        $data['parentcontextid'] = $this->get_context($data['contextlevel'], $data['reference'])->id;
        if (isset($data['files'])) {
            $files = [];
            foreach (array_filter(array_map('trim', explode(',', $data['files']))) as $pair) {
                [$name, $content] = array_map('trim', explode(':', $pair, 2));
                $files[$name] = $content;
            }
            $data['files'] = $files;
        }
        $this->componentdatagenerator->create_html_block($data);
    }
}
