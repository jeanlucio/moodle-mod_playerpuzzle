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
 * Question fetcher engine for PlayerPuzzle.
 *
 * @package    mod_playerpuzzle
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpuzzle\local\engine;

/**
 * Class to safely fetch questions from PlayerPuzzle's own question bank (Blind JSON) and to
 * validate answers against it. Questions are only ever read from playerpuzzle_questions —
 * reusing a Moodle question bank category is an import into that table
 * (classes/local/questions_repository.php), not a second read-time source.
 */
class question_fetcher {
    /** @var int How many questions a Demo can ever ask: enough to practise, too few to expose the bank. */
    public const DEMO_QUESTIONS = 3;

    /**
     * Draws one random approved question id for the instance, or null if none exist. The
     * caller (draw_question.php) is the only thing that ever decides which question is "in
     * play" — the client never chooses, so it cannot name an arbitrary questionid to
     * validate_answer's forwhom=boss path.
     *
     * With a phase (a Campaign phase), the draw is from the approved questions whose phase is that one or any
     * phase and, with a level too, whose level is that one or any level; when none of them exists, from every
     * approved question, so a phase nobody prepared a question for still has one rather than going without.
     *
     * Questions already answered in this phase are left out while any other is left to draw, so a match does not ask
     * the same question twice while its pool still has another. Once every one has been asked they come around again:
     * a small pool is not a reason to leave the match without a question.
     *
     * @param int $playerpuzzleid The instance id.
     * @param int|null $phase Phase of the level being played (1 to 10), or null to draw from every approved question.
     * @param int[] $answered Ids of the questions already answered in this phase of the attempt.
     * @param int|null $level Level being played, or null to leave the questions' level out of the draw.
     * @return int|null
     */
    public static function draw_random_question_id(
        int $playerpuzzleid,
        ?int $phase = null,
        array $answered = [],
        ?int $level = null
    ): ?int {
        global $DB;

        $ids = [];
        if ($phase !== null) {
            $select = 'playerpuzzleid = :ppid AND approved = 1 AND (phase = :phase OR phase = 0)';
            $params = ['ppid' => $playerpuzzleid, 'phase' => $phase];
            if ($level !== null) {
                $select .= ' AND (questionlevel = :questionlevel OR questionlevel = 0)';
                $params['questionlevel'] = $level;
            }
            $ids = $DB->get_fieldset_select('playerpuzzle_questions', 'id', $select, $params);
        }
        if (empty($ids)) {
            $ids = $DB->get_fieldset_select(
                'playerpuzzle_questions',
                'id',
                'playerpuzzleid = :ppid AND approved = 1',
                ['ppid' => $playerpuzzleid]
            );
        }
        return self::pick_from(array_map('intval', $ids), $answered);
    }

    /**
     * Returns the only questions a Demo ever asks: the first DEMO_QUESTIONS approved ones, by the order they were
     * added. In a Campaign they are taken from the questions meant for level 1, phase 1 (or for any level and phase),
     * and from every approved question only when none is meant for it.
     *
     * The set is fixed rather than drawn afresh for each Demo. A Demo is open to every viewer, course visitors
     * included, and it shows the right answer after a wrong one; drawing from a wider pool would let anyone collect
     * the whole bank with its answer key by starting Demo after Demo.
     *
     * @param int $playerpuzzleid The instance id.
     * @param bool $campaign Whether the instance is a Campaign.
     * @return int[] Question ids, in the order they were added.
     */
    public static function demo_question_ids(int $playerpuzzleid, bool $campaign): array {
        global $DB;

        $select = 'playerpuzzleid = :ppid AND approved = 1';
        $params = ['ppid' => $playerpuzzleid];
        $records = [];
        if ($campaign) {
            $records = $DB->get_records_select(
                'playerpuzzle_questions',
                $select . ' AND phase IN (0, 1) AND questionlevel IN (0, 1)',
                $params,
                'id ASC',
                'id',
                0,
                self::DEMO_QUESTIONS
            );
        }
        if (empty($records)) {
            $records = $DB->get_records_select('playerpuzzle_questions', $select, $params, 'id ASC', 'id', 0, self::DEMO_QUESTIONS);
        }

        return array_map('intval', array_keys($records));
    }

    /**
     * Draws one question for a Demo from its fixed set (see demo_question_ids()), or null if the instance has no
     * approved question. Like a real draw, it leaves out the questions already answered while any other is left, and
     * then lets them come around again.
     *
     * @param int $playerpuzzleid The instance id.
     * @param bool $campaign Whether the instance is a Campaign.
     * @param int[] $answered Ids of the questions already answered in the Demo.
     * @return int|null
     */
    public static function draw_demo_question_id(int $playerpuzzleid, bool $campaign, array $answered = []): ?int {
        return self::pick_from(self::demo_question_ids($playerpuzzleid, $campaign), $answered);
    }

    /**
     * Picks one id at random, preferring those not answered yet.
     *
     * @param int[] $ids Candidate question ids.
     * @param int[] $answered Ids already answered.
     * @return int|null Null when there is no candidate.
     */
    private static function pick_from(array $ids, array $answered): ?int {
        if (empty($ids)) {
            return null;
        }

        $fresh = array_values(array_diff($ids, $answered));
        $pool = !empty($fresh) ? $fresh : $ids;

        return (int) $pool[array_rand($pool)];
    }

    /**
     * Returns one question in the frontend (Blind JSON) shape, validated to belong to the
     * given instance and be approved before any of its content is read — never by isolated
     * PK. Returns null both when the question does not belong to the instance and when it no
     * longer exists/is approved, the same "caller cannot tell why" shape get_hint_text() uses.
     *
     * @param int $questionid The question id, already drawn server-side.
     * @param int $playerpuzzleid The instance the question must belong to.
     * @param \context $context The context for formatting the HTML text.
     * @return array|null Formatted question ready to send to the frontend, or null.
     */
    public static function get_single_question(int $questionid, int $playerpuzzleid, \context $context): ?array {
        global $DB;

        $valid = $DB->record_exists('playerpuzzle_questions', [
            'id'             => $questionid,
            'playerpuzzleid' => $playerpuzzleid,
            'approved'       => 1,
        ]);
        if (!$valid) {
            return null;
        }

        return self::format_batch([$questionid], $context)[$questionid] ?? null;
    }

    /**
     * Validates if the given answer is correct for the question on the server side.
     *
     * @param int $questionid The question ID.
     * @param int $answerid The answer ID provided by the student via AJAX.
     * @return bool True if the answer is completely correct.
     */
    public static function is_answer_correct(int $questionid, int $answerid): bool {
        global $DB;

        $iscorrect = $DB->get_field('playerpuzzle_question_answers', 'iscorrect', [
            'id' => $answerid,
            'questionid' => $questionid,
        ]);

        return $iscorrect !== false && (int) $iscorrect === 1;
    }

    /**
     * Returns the formatted question text, or an empty string if the question is gone.
     *
     * @param int $questionid The question ID.
     * @param \context $context Context for formatting.
     * @return string
     */
    public static function get_question_text(int $questionid, \context $context): string {
        global $DB;

        $q = $DB->get_record('playerpuzzle_questions', ['id' => $questionid], 'questiontext, questiontextformat');
        if (!$q) {
            return '';
        }
        return self::format_with_files($q->questiontext, $q->questiontextformat, $context, 'questiontext', $questionid);
    }

    /**
     * Returns the formatted text of one answer, validated to belong to the given question
     * first — never by isolated PK. Returns an empty string both when the answer is gone
     * and when it belongs to a different question, the same "caller cannot tell why" shape
     * get_hint_text() uses. Without this, an answerid from any question on the site could be
     * logged/echoed back as the student's own "chosen answer" text: is_answer_correct()
     * already scoped its correctness check by questionid, but this lookup did not, so the
     * correctness result stayed honest while the logged/returned text did not.
     *
     * @param int $answerid The answer ID.
     * @param int $questionid The question the answer must belong to.
     * @param \context $context Context for formatting.
     * @return string
     */
    public static function get_answer_text(int $answerid, int $questionid, \context $context): string {
        global $DB;

        $answer = $DB->get_record('playerpuzzle_question_answers', [
            'id'         => $answerid,
            'questionid' => $questionid,
        ], 'answertext, answerformat');
        if (!$answer) {
            return '';
        }
        return self::format_with_files($answer->answertext, $answer->answerformat, $context, 'answertext', $answerid);
    }

    /**
     * Returns the formatted hint text for a question, validating it belongs to the given
     * instance before reading it — never by isolated PK. Returns null both when the question
     * does not belong to the instance and when it has no hint, so the caller cannot tell the
     * two apart from the return value alone (use_stock.php raises its own error either
     * way, without leaking which case it was).
     *
     * @param int $questionid The question ID.
     * @param int $playerpuzzleid The instance the question must belong to.
     * @param \context $context Context for formatting.
     * @return string|null The formatted hint text, or null if unavailable.
     */
    public static function get_hint_text(int $questionid, int $playerpuzzleid, \context $context): ?string {
        global $DB;

        $hint = $DB->get_field('playerpuzzle_questions', 'hint', [
            'id' => $questionid,
            'playerpuzzleid' => $playerpuzzleid,
            'approved' => 1,
        ]);
        if ($hint === false || $hint === null || trim($hint) === '') {
            return null;
        }

        return format_text($hint, FORMAT_PLAIN, ['context' => $context]);
    }

    /**
     * Returns the qtype of a question ('multichoice' or 'truefalse'), or null if unknown.
     *
     * @param int $questionid The question ID.
     * @return string|null
     */
    public static function get_question_type(int $questionid): ?string {
        global $DB;

        $qtype = $DB->get_field('playerpuzzle_questions', 'qtype', ['id' => $questionid]);

        return $qtype !== false ? (string) $qtype : null;
    }

    /**
     * Returns every answer ID for a question, in id order. Used server-side to draw the
     * boss's guess without the client ever choosing it (Blind JSON).
     *
     * @param int $questionid The question ID.
     * @return int[]
     */
    public static function get_answer_ids(int $questionid): array {
        global $DB;

        return array_map('intval', $DB->get_fieldset_select(
            'playerpuzzle_question_answers',
            'id',
            'questionid = :qid ORDER BY id ASC',
            ['qid' => $questionid]
        ));
    }

    /**
     * Returns the ID of the correct answer for the question (for post-submission feedback only).
     *
     * @param int $questionid The question ID.
     * @return int|null The answer ID with iscorrect = 1, or null if none found.
     */
    public static function get_correct_answer_id(int $questionid): ?int {
        global $DB;

        $records = $DB->get_records_sql(
            "SELECT id FROM {playerpuzzle_question_answers} WHERE questionid = :qid AND iscorrect = 1 ORDER BY id ASC",
            ['qid' => $questionid],
            0,
            1
        );

        return empty($records) ? null : (int) reset($records)->id;
    }

    /**
     * Batch-fetches and formats a set of question ids into the frontend shape.
     *
     * @param int[] $ids Question ids.
     * @param \context $context The context for formatting the HTML text.
     * @return array<int, array> Question id => formatted question.
     */
    private static function format_batch(array $ids, \context $context): array {
        global $DB;

        [$insql, $inparams] = $DB->get_in_or_equal($ids);
        $rawquestions = $DB->get_records_sql(
            "SELECT id, qtype, questiontext, questiontextformat, hint FROM {playerpuzzle_questions} WHERE id $insql",
            $inparams
        );

        $allanswers = $DB->get_records_sql(
            "SELECT id, questionid, answertext, answerformat FROM {playerpuzzle_question_answers} WHERE questionid $insql",
            $inparams
        );
        $groupedanswers = [];
        foreach ($allanswers as $ans) {
            $groupedanswers[$ans->questionid][] = $ans;
        }

        $formatted = [];
        foreach ($rawquestions as $q) {
            $qanswers = $groupedanswers[$q->id] ?? [];
            shuffle($qanswers);

            $options = [];
            foreach ($qanswers as $ans) {
                $options[] = [
                    'id' => (int) $ans->id,
                    'text' => self::format_with_files(
                        $ans->answertext,
                        $ans->answerformat,
                        $context,
                        'answertext',
                        (int) $ans->id
                    ),
                ];
            }

            $formatted[(int) $q->id] = [
                'id' => (int) $q->id,
                'type' => $q->qtype,
                'text' => self::format_with_files(
                    $q->questiontext,
                    $q->questiontextformat,
                    $context,
                    'questiontext',
                    (int) $q->id
                ),
                'options' => $options,
                // Whether a hint exists, not its text — the text itself is only ever sent
                // after use_stock(type=hint) authorizes the use (Blind JSON: the client
                // learns nothing it has not spent stock on).
                'hashint' => $q->hint !== null && trim($q->hint) !== '',
            ];
        }

        return $formatted;
    }

    /**
     * Resolves @@PLUGINFILE@@ markers to real URLs before formatting — format_text() itself
     * has no notion of a component/filearea/itemid; that resolution is
     * file_rewrite_pluginfile_urls()'s own job, always a separate call before formatting.
     *
     * @param string $text Stored text, with @@PLUGINFILE@@ markers if it embeds any files.
     * @param int $format FORMAT_* constant for $text.
     * @param \context $context Context for filtering.
     * @param string $filearea 'questiontext' or 'answertext'.
     * @param int $itemid The question or answer id the files are attached to.
     * @return string
     */
    private static function format_with_files(
        string $text,
        int $format,
        \context $context,
        string $filearea,
        int $itemid
    ): string {
        global $CFG;
        // Not loaded by lib/setup.php; play.php gets it as a side effect of rendering Mustache,
        // but the AJAX web service path (draw_question, validate_answer) does not.
        require_once($CFG->libdir . '/filelib.php');

        $text = file_rewrite_pluginfile_urls($text, 'pluginfile.php', $context->id, 'mod_playerpuzzle', $filearea, $itemid);

        return format_text($text, $format, ['context' => $context]);
    }
}
