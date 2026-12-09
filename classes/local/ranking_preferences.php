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
 * Whether a student shows their name in the class ranking.
 *
 * @package    mod_playerpuzzle
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpuzzle\local;

/**
 * A student's name reaches their classmates in the ranking only after they have been told so: until then they
 * appear as an anonymous student. The Lobby tells them once, the first time they open it after entering the ranking,
 * and they can stay anonymous there or change it later in the Lobby settings. They keep their place and their own
 * row either way; only the name the others read changes.
 *
 * One user preference across every activity, like last_hero (db/uninstall.php already clears every
 * mod_playerpuzzle_ preference). It has three states: no row (not told yet, so anonymous), 0 (name shown) and 1
 * (anonymous by choice).
 */
class ranking_preferences {
    /** @var string The user preference: 0 shows the name, 1 hides it, no row means the student was not told yet. */
    public const PREFERENCE = 'mod_playerpuzzle_rankinganonymous';

    /**
     * Whether the student has already been told about the ranking, and so made a choice, even by leaving it as is.
     *
     * @param int $userid User id.
     * @return bool
     */
    public static function has_choice(int $userid): bool {
        return get_user_preferences(self::PREFERENCE, null, $userid) !== null;
    }

    /**
     * Whether the student's name is hidden from their classmates.
     *
     * @param int $userid User id.
     * @return bool
     */
    public static function is_anonymous(int $userid): bool {
        return get_user_preferences(self::PREFERENCE, null, $userid) !== '0';
    }

    /**
     * Which of some students show their name, in one query. Everyone else is anonymous to their classmates.
     *
     * @param int[] $userids User ids.
     * @return array The ids of the students who show their name, as keys.
     */
    public static function named_among(array $userids): array {
        global $DB;

        if ($userids === []) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'usr');
        $params['name'] = self::PREFERENCE;
        $params['value'] = '0';
        $rows = $DB->get_records_select(
            'user_preferences',
            "name = :name AND value = :value AND userid $insql",
            $params,
            '',
            'userid'
        );

        return array_fill_keys(array_map('intval', array_keys($rows)), true);
    }

    /**
     * Records the student's choice.
     *
     * @param int $userid User id.
     * @param bool $anonymous Whether to hide the name.
     * @return void
     */
    public static function set_anonymous(int $userid, bool $anonymous): void {
        set_user_preference(self::PREFERENCE, $anonymous ? 1 : 0, $userid);
    }
}
