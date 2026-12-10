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
 * Tests for the AI notice in the generation forms.
 *
 * @package    mod_playerpuzzle
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpuzzle;

/**
 * Checks that every form whose text goes to the AI tells the teacher so, next to the fields.
 *
 * @coversNothing
 */
final class ai_notice_test extends \advanced_testcase {
    /**
     * Each AI form shows the notice and ties the fields sent to the AI to it.
     *
     * @return void
     */
    public function test_every_ai_form_shows_the_notice(): void {
        global $OUTPUT;

        // Template, context, notice id and the ids of the fields sent to the AI.
        $forms = [
            ['ai_generate_form', [], 'pp-ai-notice', ['pp-ai-topic']],
        ];
        $notice = s(get_string('ai_privacy_notice', 'mod_playerpuzzle'));

        foreach ($forms as [$template, $context, $noticeid, $fields]) {
            $html = $OUTPUT->render_from_template('mod_playerpuzzle/' . $template, $context);

            $this->assertMatchesRegularExpression(
                '/id="' . $noticeid . '"[^>]*>\s*' . preg_quote($notice, '/') . '\s*</',
                $html,
                $template
            );
            foreach ($fields as $field) {
                $this->assertMatchesRegularExpression(
                    '/id="' . $field . '"[^>]*aria-describedby="' . $noticeid . '"/',
                    $html,
                    $template . ' ' . $field
                );
            }
        }
    }
}
