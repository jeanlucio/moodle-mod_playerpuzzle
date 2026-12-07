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
 * AI question generation for mod_playerpuzzle's own question bank.
 *
 * @package    mod_playerpuzzle
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpuzzle\local;

use context;
use moodle_exception;

/**
 * Routes generation to the AI Hub (local_aihub) for BYOK keys, falling back to the Moodle
 * core_ai subsystem when the hub has no key or is not installed — same ladder as
 * mod_playerwords\local\ai_word_generator, which this class otherwise mirrors closely.
 *
 * The AI response is untrusted input: every generated question is validated and shaped
 * before it ever reaches the caller, whether that is the initial generation (parse_and_
 * validate()) or a teacher-edited preview resubmitted for saving (validate_shaped_question())
 * — a malformed or half-broken entry is silently dropped and counted, never persisted.
 */
class ai_question_generator {
    /** @var int Ceiling on how many questions a single generation request may ask for. */
    private const MAX_COUNT = 10;

    /**
     * Ceiling on multichoice answers per AI-generated question. Unlike
     * questions_repository's manual editor (a growable repeat_elements() form with no fixed
     * ceiling), this one exists purely to keep the model from hallucinating an implausibly
     * long option list, not because of any UI/storage constraint.
     */
    public const MAX_ANSWERS = 5;

    /** @var string The teacher's choice of both question types, the default. */
    public const QTYPE_BOTH = 'both';

    /**
     * The question types a teacher's choice asks the AI for: both, or the one chosen. Anything else counts as both.
     *
     * @param string $choice self::QTYPE_BOTH or one of questions_repository::QTYPES.
     * @return string[] Some of questions_repository::QTYPES.
     */
    public static function chosen_types(string $choice): array {
        return in_array($choice, questions_repository::QTYPES, true) ? [$choice] : questions_repository::QTYPES;
    }

    /**
     * Returns true when an AI source (hub key or core_ai) is available to this activity.
     *
     * An activity whose course (or the activity itself) has the AI tools turned off has none,
     * whatever source the site offers.
     *
     * @param context $context Context of the activity checking availability.
     * @return bool
     */
    public static function has_key(context $context): bool {
        if (!self::enabled_in_context($context)) {
            return false;
        }
        if (class_exists(\local_aihub\ai::class) && \local_aihub\ai::is_available()) {
            return true;
        }
        return self::has_core_ai();
    }

    /**
     * Tells whether the course (or the activity) of a context has the AI tools turned on.
     *
     * The switch says whether the course accepts AI tools at all, whoever provides them, so it
     * holds for the AI Hub as well as for core_ai: the hub never learns which course a request
     * comes from and cannot check it itself. Core answers from Moodle 5.1; before it there is no
     * such switch and the answer is yes.
     *
     * @param context $context Context of the activity.
     * @return bool
     */
    public static function enabled_in_context(context $context): bool {
        if (!class_exists(\core_ai\manager::class) || !class_exists(\core_ai\aiactions\generate_text::class)) {
            return true;
        }
        try {
            $manager = \core\di::get(\core_ai\manager::class);
        } catch (\Throwable $e) {
            return true;
        }
        if (!method_exists($manager, 'is_action_enabled_in_context')) {
            return true;
        }
        return (bool) $manager->is_action_enabled_in_context($context, \core_ai\aiactions\generate_text::class);
    }

    /**
     * Generates a preview batch of questions. Never writes to the database — the caller
     * (the web service) is responsible for letting the teacher review the result before
     * any of it is saved via questions_repository::add_question().
     *
     * @param string $topic Subject area or theme for the AI prompt.
     * @param int $count How many questions to request (clamped to self::MAX_COUNT).
     * @param context $context Context of the activity requesting generation.
     * @param string $qtype The type of questions to ask for: self::QTYPE_BOTH or one of questions_repository::QTYPES.
     * @return array List of ['qtype' => string, 'questiontext' => string, 'hint' => string,
     *  'answers' => [['text' => string, 'iscorrect' => bool], ...]]. May be shorter than
     *  $count when the AI returned fewer valid questions than asked for.
     * @throws moodle_exception If the AI tools are turned off in the activity's course, no AI source
     *         is available or the call itself fails.
     */
    public static function generate(string $topic, int $count, context $context, string $qtype = self::QTYPE_BOTH): array {
        global $USER;

        ai_policy::require_agreed((int) $USER->id);
        $count = max(1, min(self::MAX_COUNT, $count));
        $language = get_string('thislanguage', 'langconfig');
        $description = get_string('aiusage', 'mod_playerpuzzle', $topic);

        $types = self::chosen_types($qtype);
        $prompt = self::build_prompt($topic, $language, $count, $types);
        $result = self::call_ai($prompt, $description, $context);

        if (empty($result['success'])) {
            throw new moodle_exception('error_aigenerate', 'mod_playerpuzzle');
        }

        return self::parse_and_validate((string) ($result['data'] ?? ''), $count, $types);
    }

    /**
     * Re-validates one question the teacher's browser resubmits for saving, in the same
     * ['qtype' => ..., 'questiontext' => ..., 'hint' => ..., 'answers' => [...]] shape
     * generate() returns to the client — the client-side preview may have let the teacher
     * edit text, so this is a full re-check, never a trust-on-resubmit shortcut (the same
     * discipline local_playergames' own AI quiz save step applies to its resubmitted data).
     *
     * @param array $question Submitted question data.
     * @return array|null The validated/shaped question, or null if it must be rejected.
     */
    public static function validate_shaped_question(array $question): ?array {
        $qtype = self::scalar_text($question['qtype'] ?? null);
        if (!in_array($qtype, questions_repository::QTYPES, true)) {
            return null;
        }

        $questiontext = trim(strip_tags(self::scalar_text($question['questiontext'] ?? null)));
        if ($questiontext === '') {
            return null;
        }

        $answers = is_array($question['answers'] ?? null) ? $question['answers'] : [];
        $shapedanswers = [];
        $correctcount = 0;
        foreach ($answers as $answer) {
            if (!is_array($answer)) {
                continue;
            }
            $text = trim(strip_tags(self::scalar_text($answer['text'] ?? null)));
            if ($text === '') {
                continue;
            }
            $iscorrect = self::flag($answer['iscorrect'] ?? null) === true;
            if ($iscorrect) {
                $correctcount++;
            }
            $shapedanswers[] = ['text' => $text, 'iscorrect' => $iscorrect];
        }

        // The game only ever grades a single correct choice — see question_fetcher.php —
        // so a question with zero or more than one correct answer can never be played
        // correctly and must be rejected here rather than saved half-broken. The upper bound
        // is self::MAX_ANSWERS: the AI is asked for at most that many options, but nothing
        // stops it from ignoring the prompt and returning more.
        if (
            $correctcount !== 1
            || count($shapedanswers) < 2
            || count($shapedanswers) > self::MAX_ANSWERS
        ) {
            return null;
        }

        return [
            'qtype' => $qtype,
            'questiontext' => $questiontext,
            'hint' => trim(strip_tags(self::scalar_text($question['hint'] ?? null))),
            'answers' => $shapedanswers,
        ];
    }

    /**
     * Returns true when the Moodle core_ai subsystem has a text-generation provider enabled.
     *
     * @return bool
     */
    protected static function has_core_ai(): bool {
        if (
            !class_exists(\core_ai\manager::class)
            || !class_exists(\core_ai\aiactions\generate_text::class)
        ) {
            return false;
        }

        try {
            $actionclass = \core_ai\aiactions\generate_text::class;
            $manager = \core\di::get(\core_ai\manager::class);
            $providers = $manager->get_providers_for_actions([$actionclass], true);
            return !empty($providers[$actionclass]);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Generates text via the Moodle core_ai subsystem (institutional fallback).
     *
     * The course's switch for the AI tools was checked by call_ai() before any source.
     *
     * @param string $prompt The prompt text.
     * @param context $context Context of the activity requesting generation.
     * @return array Result with keys: success (bool), data (string), message (string).
     */
    protected static function call_core_ai(string $prompt, context $context): array {
        global $USER;

        try {
            $actionclass = \core_ai\aiactions\generate_text::class;
            $manager = \core\di::get(\core_ai\manager::class);
            $providers = $manager->get_providers_for_actions([$actionclass], true);

            if (empty($providers[$actionclass])) {
                return ['success' => false, 'message' => '', 'data' => ''];
            }

            $action = new \core_ai\aiactions\generate_text(
                contextid: $context->id,
                userid: (int) $USER->id,
                prompttext: $prompt,
            );

            $response = $manager->process_action($action);

            if (!$response->get_success()) {
                return ['success' => false, 'message' => 'core_ai: provider returned failure', 'data' => ''];
            }

            $data = $response->get_response_data();
            return ['success' => true, 'message' => '', 'data' => (string) ($data['generatedcontent'] ?? '')];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage(), 'data' => ''];
        }
    }

    /**
     * Resolves an AI source and generates content.
     *
     * Routes to the AI Hub (local_aihub) first, which resolves personal then site BYOK
     * keys. Falls back to the Moodle core_ai subsystem when the hub returns no result or
     * is not installed.
     *
     * @param string $prompt The full prompt text.
     * @param string $description Short label of what is being generated, for the hub usage log.
     * @param context $context Context of the activity requesting generation.
     * @return array Result with keys: success (bool), data (string), message (string).
     * @throws moodle_exception When the AI tools are turned off in the activity's course.
     */
    protected static function call_ai(string $prompt, string $description, context $context): array {
        // The one way to every source, so the course's switch is checked here, before any of them.
        if (!self::enabled_in_context($context)) {
            throw new moodle_exception('error_aidisabledincourse', 'mod_playerpuzzle');
        }
        $lasterror = ['success' => false, 'message' => '', 'data' => ''];

        if (class_exists(\local_aihub\ai::class)) {
            $result = \local_aihub\ai::generate_text('', $prompt, true, 'mod_playerpuzzle', $description);
            if (!empty($result['success'])) {
                return $result;
            }
            // Preserve a real failure (e.g. an invalid key) so it is not masked as "no source".
            if (!empty($result['message'])) {
                $lasterror = $result;
            }
        }

        if (self::has_core_ai()) {
            $result = self::call_core_ai($prompt, $context);
            if ($result['success'] || !empty($result['message'])) {
                return $result;
            }
        }

        return $lasterror;
    }

    /**
     * Builds the prompt asking the AI for a batch of questions of the given types.
     *
     * @param string $topic Subject area or theme.
     * @param string $language Target language name.
     * @param int $count Number of questions to request.
     * @param string[] $types The question types to ask for, some of questions_repository::QTYPES.
     * @return string The constructed prompt.
     */
    protected static function build_prompt(
        string $topic,
        string $language,
        int $count,
        array $types = questions_repository::QTYPES
    ): string {
        $langname = $language !== '' ? $language : 'English';
        $multichoice = in_array('multichoice', $types, true);
        $truefalse = in_array('truefalse', $types, true);
        $examples = [];
        if ($multichoice) {
            $examples[] = '{"type":"multichoice","question":"...","hint":"...",'
                . '"options":[{"text":"...","correct":true},{"text":"...","correct":false}]}';
        }
        if ($truefalse) {
            $examples[] = '{"type":"truefalse","question":"...","hint":"...","answer":true}';
        }

        $parts = [
            "You are generating quiz questions for an educational game about the topic: \"{$topic}\".",
            "Generate {$count} questions. Write all text in language: {$langname}.",
            $multichoice && $truefalse
                ? 'Use only these two types: "multichoice" and "truefalse".'
                : 'Use only this type: "' . reset($types) . '". Every question must be of this type.',
        ];
        if ($multichoice) {
            $parts[] = 'For "multichoice": 2 to ' . self::MAX_ANSWERS
                . ' short options, with exactly one marked "correct": true.';
        }
        if ($truefalse) {
            $parts[] = 'For "truefalse": "answer" is a JSON boolean, true or false.';
        }
        $parts[] = 'For every question, "hint" is one short clue sentence that helps without giving away'
            . ' the answer; use an empty string if no good hint applies.';
        $parts[] = 'IMPORTANT: Reply ONLY with a valid JSON object in this exact format, no code fences:';
        $parts[] = '{"questions":[' . implode(',', $examples) . ']}';

        return implode("\n", $parts);
    }

    /**
     * Parses and validates the AI's raw response text into shaped, storable questions.
     *
     * @param string $responsetext Raw text returned by the AI provider.
     * @param int $limit Never return more than this many questions.
     * @param string[] $types The question types asked for; a question of another type is dropped.
     * @return array See generate()'s return shape.
     */
    protected static function parse_and_validate(
        string $responsetext,
        int $limit,
        array $types = questions_repository::QTYPES
    ): array {
        $cleaned = preg_replace('/^\x60\x60\x60(?:json)?\s*/im', '', $responsetext);
        $cleaned = preg_replace('/\x60\x60\x60\s*$/m', '', $cleaned);
        $cleaned = trim((string) $cleaned);

        $decoded = json_decode($cleaned, true);
        if (!is_array($decoded) || empty($decoded['questions']) || !is_array($decoded['questions'])) {
            return [];
        }

        $shaped = [];
        foreach ($decoded['questions'] as $entry) {
            if (count($shaped) >= $limit) {
                break;
            }
            $question = self::shape_ai_question($entry);
            if ($question !== null && in_array($question['qtype'], $types, true)) {
                $shaped[] = $question;
            }
        }

        return $shaped;
    }

    /**
     * Shapes and validates one entry from the AI's raw JSON into the common question
     * array shape, or returns null when the entry is malformed.
     *
     * @param mixed $entry One decoded "questions" array entry.
     * @return array|null
     */
    private static function shape_ai_question(mixed $entry): ?array {
        if (!is_array($entry)) {
            return null;
        }

        $qtype = self::scalar_text($entry['type'] ?? null);
        $questiontext = trim(strip_tags(self::scalar_text($entry['question'] ?? null)));
        if ($questiontext === '') {
            return null;
        }
        $hint = trim(strip_tags(self::scalar_text($entry['hint'] ?? null)));

        if ($qtype === 'truefalse') {
            // The answer must be a boolean the model really gave: a cast would make the string "false" true.
            $answer = self::flag($entry['answer'] ?? null);
            if ($answer === null) {
                return null;
            }
            return [
                'qtype' => 'truefalse',
                'questiontext' => $questiontext,
                'hint' => $hint,
                'answers' => [
                    ['text' => get_string('true', 'qtype_truefalse'), 'iscorrect' => $answer],
                    ['text' => get_string('false', 'qtype_truefalse'), 'iscorrect' => !$answer],
                ],
            ];
        }

        if ($qtype !== 'multichoice') {
            return null;
        }

        $options = $entry['options'] ?? null;
        if (!is_array($options)) {
            return null;
        }

        return self::validate_shaped_question([
            'qtype' => 'multichoice',
            'questiontext' => $questiontext,
            'hint' => $hint,
            'answers' => array_map(
                static fn($option): array => [
                    'text' => self::scalar_text($option['text'] ?? null),
                    'iscorrect' => self::flag($option['correct'] ?? null) === true,
                ],
                array_filter($options, 'is_array')
            ),
        ]);
    }

    /**
     * Returns a field of the model's JSON as text, or '' when it is not a string, number or boolean.
     *
     * A (string) cast would turn a list into the word "Array".
     *
     * @param mixed $value Field of the decoded response.
     * @return string
     */
    private static function scalar_text(mixed $value): string {
        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * Reads a boolean written as a boolean, a number or text, or returns null when it is none of those.
     *
     * A cast or a truthiness test would make the string "false" true, and a question with its answer
     * inverted is graded wrongly for every student.
     *
     * @param mixed $value Field of the decoded response.
     * @return bool|null
     */
    private static function flag(mixed $value): ?bool {
        return is_scalar($value) ? filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) : null;
    }
}
