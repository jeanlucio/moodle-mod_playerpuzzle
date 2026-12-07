# 🔎 Third-party Service Disclosure

PlayerPuzzle works without any external service. Gameplay talks only to the Moodle site itself, and the
questions a student sees come from Moodle's own Question Bank (see
[Question Engine](#questions)) or from the activity's own question bank.

## Optional AI question generation

The only feature that reaches an external service is the **optional** AI question generator on
the *Manage questions* page. It is available only to users who hold the
`mod/playerpuzzle:managequestions` capability, and only when an AI source is available.

* **What is sent:** a prompt made of the topic the teacher typed, the number of questions
  requested (at most 10), the question type chosen, the name of the interface language, and fixed
  formatting instructions.
  No student data and no course content is included.
* **Where it goes:** through the companion
  [local_aihub](https://github.com/jeanlucio/moodle-local_aihub) plugin when it is installed and
  has a key configured (bring your own key), otherwise through Moodle's own `core_ai` subsystem,
  where the course or activity "Allow AI tools for this course" setting is honoured. The provider is therefore
  whichever one the administrator configured in the hub or in `core_ai`, and that provider's own
  terms and cost apply.
* **What happens to the answer:** it is treated as untrusted input. Every question is validated
  and shaped, a malformed entry is dropped, and what is kept is saved as *pending*
  (`approved = 0`). A pending question is never drawn in a match until the teacher approves it.
* **Without an AI source:** the generator is not offered, and manual entry and Question Bank
  import keep working.
* **In a course with the AI tools turned off:** when "Allow AI tools for this course" (or "Allow AI
  tools in this activity") is off (Moodle 5.1+), the generator is not offered and nothing is sent to
  any source, the AI Hub included.
