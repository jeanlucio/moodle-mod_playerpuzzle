# Changelog — mod_playerpuzzle

All notable changes to this plugin are documented here.

---

## [v1.2.0] — 2026-12-14

### Added
- The AI question generator tells teachers that what they type is sent to an AI provider, and asks
  them not to include personal data of students. The field points to the notice, so screen readers
  read it with it.

## [v1.1.0] — 2026-12-09

### Changed
- A student appears to classmates in the ranking as "Anonymous student" until they are told they
  are in it. The first time the Lobby opens after the student enters the ranking, a notice says that
  classmates see their name and points, with "Stay anonymous" and "Got it"; the choice can be
  changed later in the Lobby settings. Students who had already chosen to stay anonymous stay so.
  The help of "Show ranking" explains when a student enters the ranking and what classmates see.

## [v1.0.2] — 2026-12-08

### Fixed
- The Demo now draws only from a fixed set of three approved questions (in a Campaign, those
  meant for level 1, phase 1, or for any level and phase). Before, repeating Demo draws could
  reveal every approved question with its right answer, to course visitors included. Manage
  questions marks the Demo questions and explains the rule.
- Where a course or activity turns off "Allow AI tools for this course" (Moodle 5.1+), the AI
  tools are no longer offered and the server refuses AI requests, whatever AI source the site
  uses, the AI Hub included.
- A delete confirmation that cannot open now shows the error instead of doing nothing.

### Changed
- The teacher report loads faster: students and attempts are read once per page.

## [v1.0.1] — 2026-12-01

### Changed
- Generating questions with AI now shows the site's AI usage policy before the first request, as Moodle's own AI
  features do, and the server refuses a request from a teacher who has not accepted it.
- A new image for the ruins stage, where the slime is fought.
- The documentation describes the opponent as computer-controlled: it plays by fixed rules and uses no AI service.

## [v1.0.0] — 2026-11-20

First public release.

### Added
- A turn-based Match-3 RPG activity: the student swaps pieces on an 8×8 board to attack a
  computer-controlled opponent, and filling the Mana Orb opens a question whose right answer is a critical hit.
  Every phase starts with a question that decides who moves first.
- Two game modes: a Campaign of up to 10 levels of 10 phases, with six heroes to choose from, eleven
  opponents with powers of their own and a final boss, and a Single Match that can be replayed.
- Three difficulties chosen by the student, which never change the grade.
- A Lobby with progress, the Campaign history, the ranking, a guided Demo match, the "How to play" help and
  a shop. PuzzleCoin earned by winning buys hero upgrades and consumables for the next match.
- Questions imported from the course's Question Bank, written by hand or generated with AI and approved by
  the teacher, per level and per phase of a Campaign, with optional hints. AI generation goes through the
  AI Hub plugin when it is installed, otherwise through Moodle's own AI subsystem.
- A grade item with a pass grade and an option to count errors, custom completion by attempts or wins,
  limits on attempts and Campaigns, cooldowns, a class ranking that respects groups and a teacher report.
- The server replays each match from the moves the student made and works out the result itself; the
  correct answer never reaches the browser before the server judges it.
- A board playable from the keyboard and with a screen reader, with optional spoken narration.
- Optional link to the PlayerHUD block: coins converted into PuzzleCoin, a retry that costs an item and an
  item as a reward. Without it, everything else works.
- Backup, restore and "Duplicate activity", course reset and the privacy API. Support for Moodle 4.5 to 5.3.
