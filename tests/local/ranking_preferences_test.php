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
 * Unit tests for ranking_preferences.
 *
 * @package    mod_playerpuzzle
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpuzzle\local;

/**
 * Tests for the student's choice about their name in the ranking.
 *
 * @covers \mod_playerpuzzle\local\ranking_preferences
 */
final class ranking_preferences_test extends \advanced_testcase {
    /**
     * A student who was never told about the ranking has no choice yet and is anonymous.
     *
     * @return void
     */
    public function test_student_not_told_yet_is_anonymous(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();

        $this->assertFalse(ranking_preferences::has_choice((int)$user->id));
        $this->assertTrue(ranking_preferences::is_anonymous((int)$user->id));
    }

    /**
     * Keeping the name and hiding it are both recorded as a choice, and is_anonymous() follows it.
     *
     * @return void
     */
    public function test_choice_is_recorded_both_ways(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();

        ranking_preferences::set_anonymous((int)$user->id, false);
        $this->assertTrue(ranking_preferences::has_choice((int)$user->id));
        $this->assertFalse(ranking_preferences::is_anonymous((int)$user->id));

        ranking_preferences::set_anonymous((int)$user->id, true);
        $this->assertTrue(ranking_preferences::has_choice((int)$user->id));
        $this->assertTrue(ranking_preferences::is_anonymous((int)$user->id));
    }

    /**
     * Only the students who kept their name are named, whether the others chose to hide it or were never told.
     *
     * @return void
     */
    public function test_named_among_returns_only_students_who_kept_their_name(): void {
        $this->resetAfterTest();
        $named = $this->getDataGenerator()->create_user();
        $hidden = $this->getDataGenerator()->create_user();
        $nottold = $this->getDataGenerator()->create_user();
        $outside = $this->getDataGenerator()->create_user();
        ranking_preferences::set_anonymous((int)$named->id, false);
        ranking_preferences::set_anonymous((int)$hidden->id, true);
        ranking_preferences::set_anonymous((int)$outside->id, false);

        $result = ranking_preferences::named_among([(int)$named->id, (int)$hidden->id, (int)$nottold->id]);

        $this->assertSame([(int)$named->id => true], $result);
    }

    /**
     * An empty list needs no query and names nobody.
     *
     * @return void
     */
    public function test_named_among_empty_list(): void {
        $this->assertSame([], ranking_preferences::named_among([]));
    }
}
