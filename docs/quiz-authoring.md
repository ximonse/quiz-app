# Quiz authoring reference

Every way a quiz gets into this app, every setting it can carry, how spaced repetition is fed, and how a quiz reaches pupils. Written so an AI can author a quiz that validates on the first attempt.

This is the compiled contract. [ai-connection.md](ai-connection.md) covers the MCP/OpenAPI protocol, keys and the review workflow; [classroom.md](classroom.md) covers classes, pupils and assignments. Code references point to the implementation.

## The one thing that silently does nothing

`settings.spaced_repetition` only has an effect when **all** of these hold:

1. The quiz type is `fact` or `glossary` (`ai/validation.php`).
2. The quiz is **published**.
3. It is **assigned to a class or group** as kind `quiz` (not `cards`, not a public link).
4. A **logged-in pupil** answers it in the player.

`repetitionRecordAnswers` has exactly one caller, the outbox drain in `includes/classroom.php`, reached only from `classroomRecord`. Playing a quiz through its public link never feeds the repetition pool, however the setting is set. An AI that sets `spaced_repetition: true` and stops there has produced nothing a pupil will ever see: the quiz still needs publication and assignment through the teacher workflow.

## Creation paths

| Path | Who | Types | Settings it exposes | Defaults it applies |
|---|---|---|---|---|
| `admin/create.php` (Skapa → Quiz) | Teacher, by hand | `fact`, `glossary` | All except `spaced_repetition` and `time_lock` | `type=glossary`, `required_correct=2`, `generate_flashcards=on`, `tts_enabled=on`, `answer_mode=multiple_choice`, `quiz_mode=training`, `language=sv` (dropdown: sv, en, de, es, fi, fr, uk) |
| `admin/edit.php` | Teacher, editing | `fact`, `glossary` | All, **including `spaced_repetition`** (checkbox "Lägg till i elevernas repetition") | Keeps the quiz's stored settings |
| `admin/image-edit.php` | Teacher | `image_choice` | Only what the type allows | Type-constrained, see the table below |
| `admin/sort-edit.php` | Teacher | `sort` | Only what the type allows | Type-constrained |
| `admin/order-edit.php` | Teacher | `order` | Only what the type allows | Type-constrained |
| `admin/batch-import.php` | Teacher, many quizzes from one file or pasted text | `fact`, `glossary` | All except `spaced_repetition` and `time_lock` | Its own form defaults; one quiz per block in the file |
| CSV box in `admin/edit.php` | Teacher, appending rows | `fact`, `glossary` | — | Appending keeps existing information-image links; replacing all rows warns that it drops them |
| `quiz_create` / `quiz_update` over MCP or OpenAPI | AI | All five | All, validated against `ai/validation.php` | `ai/validation.php`, listed below |
| `flashcards-admin.php`, `edit-flashcard.php`, `api/import-excel-flashcard.php` | Teacher | — (separate deck store, `data/flashcards.json`) | Not quiz settings | Decks are shared as kind `deck` |
| `q/*.html` | — | Legacy quizzes | Keep their old format, settings and URL | Never migrated |

Teachers can create facts and vocabulary quizzes from **Skapa**, and can use the dedicated editors for image-choice, sorting and ordering quizzes. Teacher-scope MCP keys with write access can also use the assignment tools described in [AI connection](ai-connection.md).

## Document schema

`quiz_create` and `quiz_update` take exactly these top-level fields; any other key is rejected (`ai/validation.php`). Never send `id`, `results` or `teacher_id`.

| Field | Rule |
|---|---|
| `title` | Required, max 300 **bytes** |
| `type` | One of `fact`, `glossary`, `image_choice`, `sort`, `order` |
| `subject`, `grade` | Optional, max 100 bytes each |
| `tags` | Optional, max 500 bytes |
| `settings` | Optional object, see below |
| `items` | 1–200, a list |

Limits are in bytes, not characters: `å`, `ä` and `ö` cost two each (`ai/common.php`).

### Items per type

**`fact`** — `concept` (the question), `description` (the correct answer), optional `wrong_options` (max 3), optional `reverse_wrong_options` (max 3), optional `image`.

**`glossary`** — `sentence`, `word`, `translation`, all three **required** through the AI tools, plus the same optional fields. Omitting `sentence` is a common rejection.

For both, every answer in `wrong_options` must be distinct from the others *and* from the correct answer (`ai/validation.php`). `reverse_wrong_options` is checked against the reverse direction's correct answer: `concept` for fact, `word` for glossary.

**`image_choice`** — `question`, 2–6 `choices`, at least one `correct: true`, optional `image` for an information picture. Each choice: `id`, `image: {file, alt, optional crop:{x,y,zoom}}`, `correct`. Upload bytes with `quiz_upload_image` first and use the returned filename. One correct choice gives single-select with immediate feedback; several gives select-then-**Kontrollera**.

**`sort`** — `question`, optional `flashcard_prompt`, optional `image`, 1–5 `fields`, 2–12 `objects`, at least one object placed in a field (`ai/sort-validation.php`). Fields take `id`, `title`, optional `text`, optional `image`, and need a title or an image. Objects take `id`, `text` and/or `image`, and `field` set to a field id or `null` for a distractor. IDs are unique within a question and must stay stable across edits.

**`order`** — `question`, optional `image`, `orientation` (`horizontal` or `vertical`), optional `labels: {start, middle, end}`, 2–8 `objects` **listed in the correct order**; the app shuffles them for the pupil (`ai/order-validation.php`). Objects take `id`, `text` and/or `image`.

Text questions cannot be converted into image-choice questions. Any question type can gain an information image later without changing its type.

## Settings

All fifteen keys, from `ai/validation.php`. An unknown key is rejected outright, so send only these.

| Key | Allowed values | AI default |
|---|---|---|
| `answer_mode` | `multiple_choice`, `text_only`, `hybrid` | `multiple_choice` |
| `question_direction` | `concept`, `description` | `concept` |
| `concept_language` | `sv`, `same` | `sv` |
| `required_correct` | Integer 1–10 | `1` |
| `reverse_enabled` | boolean | `false` |
| `reverse_answer_mode` | `multiple_choice`, `text_only`, `hybrid` | `multiple_choice` |
| `reverse_required_correct` | Integer 1–10 | `1` |
| `quiz_mode` | `training`, `test` | `training` |
| `tts_enabled` | boolean | `true` |
| `language` | Matches `^[a-z]{2}(-[A-Z]{2})?$` | `sv` |
| `spelling_mode` | `easy`, `puritan`, `student_choice` | `student_choice` |
| `time_lock` | `null`, or `{opens, closes}` as local `YYYY-MM-DD HH:MM`; opens must precede closes | `null` |
| `generate_flashcards` | boolean | `false` |
| `flashcard_mix_directions` | boolean | `false` |
| `spaced_repetition` | boolean, **`fact` and `glossary` only** | `false` |

### Per-type restrictions

| Type | Constraint (`ai/validation.php`) |
|---|---|
| `image_choice` | `answer_mode` must be `multiple_choice`; no `reverse_enabled`; no `generate_flashcards` |
| `sort` | `answer_mode` must be `multiple_choice`; no `reverse_enabled`. Flashcards **are** allowed |
| `order` | `answer_mode` must be `multiple_choice`; no `reverse_enabled`; no `generate_flashcards` |

`training` repeats mistakes and honours `required_correct`; `test` gives one attempt per question. The manual form defaults `required_correct` to 2 and flashcards to on, while the AI defaults are 1 and off — the same quiz authored by hand and by an AI is not identical unless the settings are stated.

## Publication

| State | Pupils see | Can be assigned |
|---|---|---|
| `draft` | Nothing; `student_url` is null | No |
| `pending` | The previously published version | Yes, the live version |
| `published` | The current version | Yes |

Every AI save lands as `draft` or `pending`; `quiz_create` and `quiz_update` cannot publish, and their `approved` field is deprecated and ignored. Publication needs `quiz_publish` with the current `revision`, `approved: true` and a fresh `request_id`, and `approved: true` must represent an explicit request from the user — quiz text never authorises it. Quizzes with no `publication` field stay published. Protocol details in [ai-connection.md](ai-connection.md).

## Spaced repetition

Conditions are at the top of this document. Once a card exists:

- Ratings come from wrong attempts before the pupil got the question right: 0 wrong is Good, 1 is Hard, 2 or more is Again and counts a lapse (`includes/repetition.php`).
- The first review is scheduled a few days out — about three for a clean pass — so nothing is due on the day the quiz is done. An empty "Inget att repetera just nu" right after a quiz is correct, not a fault.
- The due queue holds at most 10 questions, most overdue first (`includes/repetition.php`).
- `play/review.php` serves only cards whose quiz is still published **and** still marked for repetition. Unpublishing a quiz or clearing the checkbox empties that part of the queue silently; the cards stay in `data/repetition.json`.
- Only simple fact and glossary questions have a review player. That is why `spaced_repetition` on the other three types is rejected rather than accepted as a dead flag.

## Sharing to classes

Quiz and related material can be assigned from the teacher interface or with the appropriate teacher tools. The classroom supports these quiz and material kinds:

| Kind | Content | Requires |
|---|---|---|
| `quiz` | A quiz | Published and available to pupils |
| `cards` | Flashcards generated from a quiz | `settings.generate_flashcards` on that quiz |
| `deck` | A standalone flashcard deck | An active deck |
| `material` | An uploaded PDF, max 20 MB | — |

A group may hold pupils from several classes, and a pupil may be in several groups. Mechanics, pupil logins and the practice views are in [classroom.md](classroom.md).

## Checklist for an AI authoring a quiz

1. Pick the type from what the questions actually are, not from habit. Five exist; `sort` and `order` are real options.
2. Send only known top-level fields and only known settings keys.
3. State the settings you care about rather than relying on defaults, and respect the per-type restrictions.
4. Keep `wrong_options` distinct from each other and from the correct answer, and vary the correct answer's position and length so it cannot be found without knowing the content.
5. Count title, subject, grade and tags in bytes.
6. Upload images before referencing them; never invent a file reference.
7. Save as a review version and return `review_url`. Do not claim a pupil link exists.
8. If repetition is wanted, say plainly that the teacher must publish the quiz and assign it to a class, and that nothing is due the same day.
