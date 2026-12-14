# Classes, pupil accounts and assignments

Open **Innehåll** in `admin/dashboard.php` to create, publish and assign content. **Admin** opens `admin/classes.php` for classes, groups and pupil accounts. **Uppföljning** opens `admin/followup.php` for class, group and assignment views.
Pupil entry: student/. Public quiz links still work without login.

## Login and pupil status

Each pupil has a unique three-word code, a random QR identifier and a hashed four-digit PIN. The printed card's QR holds only the public login address, from `aiBaseUrl()` and overridable with `QUIZ_AI_BASE_URL`, so it identifies nobody and a lost card reveals nothing through scanning; the pupil types the three words and the PIN. The QR login route itself still works for anything that carries a pupil's token. Both login routes require the same PIN. New PINs are available on teacher cards for 15 minutes in the creating teacher's session; the data file only stores the hash. A class can be renamed, and deleted together with its pupils: deletion takes every active pupil in it out of use exactly as removing one pupil does, so rows and practice history stay. Assignments to a deleted class or group are kept and shown as "Borttagen klass" or "Borttagen grupp"; the overview tolerates the missing target instead of failing.

Reset rotates PIN and QR, revokes sessions and retains the word code. It runs for one pupil, or for several chosen in the pupil list at once — filter a class and select all for a whole class. A bulk reset issues a separate random PIN per pupil and is all-or-nothing: a foreign or removed pupil in the selection rejects the batch without writing anything. Pupil sessions expire eight hours after login and use a browser-session cookie. Teacher login renews its 30-day cookie on requests. Superadmin uses a browser-session cookie. Failed logins are limited per pupil across both routes, 8 attempts per 15 minutes. A per-IP limit of 60 applies only when the code or QR matched no pupil, since its job is to throttle enumeration of unknown codes: a class shares one school IP, and counting their PIN mistakes there refused correct logins for everyone in the room once 60 mistakes landed in the window. Guessing the PIN of a known account stays capped at 8.

A PIN reset keeps the word code, so new credentials are hashed before the write transaction opens. Hashing 30 pupils inside the lock held the class data file for about six seconds, during which every pupil's quiz save waited. Creating pupils still hashes inside the lock; it needs the existing pupils to keep word codes unique and is a rare action.

Pupils see assignments and status only. Previous scores and answer history are never rendered on their home page. The current quiz can still show its immediate result. A visible logout/switch-pupil action is provided in players. Old tabs cannot submit activity under a newly logged-in pupil.

## Classes and groups

Pupils belong to one class and may belong to multiple groups across classes owned by the same teacher. Moving class keeps group memberships. New members receive existing assignments to their class/group. Removal deactivates the pupil, removes group memberships and revokes sessions; historical practice remains visible to the teacher, marked as a removed pupil.

## Assignments and activity

Teachers assign published quizzes, generated flashcards, standalone flashcard decks or uploaded PDFs to a class/group. Activity is separate from existing public result storage, in data/classroom.json under the existing file-lock convention. A failed classroom JSON read fails closed instead of replacing the file with empty data.

In **Innehåll**, **Dela → Enskilda elever** also lets the teacher assign a published quiz to one or more active pupils. Each selected pupil gets an assignment under **Mina uppgifter**. Selecting the same pupil again for the same quiz reuses the assignment and its follow-up.

With Lärstig enabled, a teacher can assign a published trail to a class, a group or an individual pupil in the web interface, from the content library or from the trail's own page; the same dialog ends an assignment when the recipient is unticked (D31). The `larstig_assign` MCP tool takes a class. Recipients open the trail from **Mina uppgifter**. A trail's SQLite session stores one pupil's progress and pinned content version. Assigning the same trail again shares that pupil's progress. Follow-up shows **Inte påbörjat**, **Påbörjat** or **Klart**. Trail rows display status without an attempt count or last-practised time.

Each quiz or flashcard player visit creates one practice attempt when the pupil actually answers or flips a card. Quiz counters count submitted right/wrong answers, including repetitions. Flashcards count unique flipped cards per visit. Partial work is saved after each interaction; monotonic sequence numbers make retries idempotent. Failed saves show a retry action and retry on reconnect while the page is open. Pending activity is not persisted across closing/reopening an offline browser.

PDF status records an authorized download request, not whether the pupil read or retained the file. PDFs have random filenames, are limited to 20 MB (subject to PHP upload limits), validated by signature/extension and MIME when fileinfo is available, and served as attachments through an authorized endpoint. Deploy data/materials/.htaccess with the code: direct requests to that folder must be denied by Apache. Never expose that directory as static public storage on other hosts.

Existing anonymous history is not automatically assigned to pupils from names or browser IDs. Public practice remains available. Logged-in practice on a matching assignment is recorded in the classroom overview; unrelated public quizzes do not become assignments automatically.

## Spaced repetition (FSRS)

A teacher can mark a fact or glossary quiz with settings.spaced_repetition (checkbox "Lägg till i elevernas repetition" in admin/edit.php). Not available on sort/order/image_choice quizzes — there is no review player for those yet.

Once a pupil has done such a quiz as a normal assignment, classroomRecord() creates one card per question in data/repetition.json, keyed `<student_id>:<quiz_id>:<question_index>`. Each engine (quiz-engine.js, order-engine.js, image-choice-engine.js, sort-engine.js) now returns `itemIndex`/`itemFinal` on submit; the players use that to count, per question, how many wrong tries happened before it was mastered, and report it once via the new `ClassroomTracker.question(key, wrongAttempts)` (separate from the existing `.answer()`, which still counts every raw attempt for the pupil's flawless/done/shaky grading — unchanged). 0 wrong attempts maps to an FSRS "Good" rating, 1 to "Hard", 2+ to "Again" (a lapse).

includes/repetition.php implements a local FSRS DSR model (Stability/Difficulty/Retrievability), without local training. The parameter values were copied during implementation; exact upstream parity has not been independently verified. `student/index.php` shows a calm "Repetition" panel (no counts of right/wrong, no timers) when `repetitionDueQueue()` has due cards, max 10 per visit (not a persisted daily allowance), linking to play/review.php — a small standalone multiple-choice player, independent of the per-type engines, that only pulls fact/glossary questions. api/repetition-review.php records each answer there.

Known limitation: cards are keyed by the question's array index, so reordering a marked quiz's questions can misattribute a card's history. Accepted trade-off, not worth a migration for now.

## Practice views

**Uppföljning** shows completion and repetition for the selected class or group. Open an assignment for its recipient rows or a pupil for that pupil's practice history. Quiz statistics from **Innehåll** cover the quiz across deliveries.

Each attempt stores `content_id` and `kind` alongside `assignment_id`, written by both writers (`classroomRecord` and the material download in `student/open.php`), so practice can later be summed per quiz across several deliveries. No view reads it yet; totals per quiz are deliberately left for later. Rows written before this keep resolving through `assignment_id`.

`admin/class.php?id=<class>` lists class assignments, individual assignments to its pupils, and group assignments that reach at least one of its pupils, marked "via grupp X". Adding `&assignment=<id>` shows the recipients and their status. Quiz and flashcard rows also show the latest attempt, number of attempts and last-practised time. Pupils who have not started are listed too. `admin/pupil.php` does the same per pupil, one row per assignment, with a name search that also finds removed pupils. Both are read-only, reuse `includes/classroom-practice.php`, and read the saved assignment title so practice stays visible after a quiz is unpublished or deleted. Name folding for the search avoids mbstring, which is not loaded everywhere the app runs.

Where two attempts on the same assignment share a second, "latest" falls back to insertion order; the overview has always behaved this way.

## Validation

- python tests/classroom-http.test.py: isolated temporary app copy and synthetic accounts, including ownership, classes/groups, both login routes, PIN limits/reset, partial/completed activity, status privacy, materials and removal.
- Add --robots to run 32 synthetic pupils against four PHP server processes sharing fixture-only data and sessions. The suite checks simultaneous quiz/card activity, partial work, reconnection snapshots, duplicate/out-of-order requests, cross-group isolation, shared-device changes, reset/removal and all 128 legacy result saves.
- Add --serve to leave the synthetic fixture running for browser QA until interrupted. No real data or config.local.php is copied.
- node --test tests/classroom-tracker.test.js: partial progress, unique card flips, offline retry, in-flight updates.
- php tests/repetition.test.php: FSRS stability/difficulty/due-date math, wrong-attempt-to-rating mapping, due-queue filtering/capping.
- Existing PHP service, browser-ID and quiz-engine suites remain applicable.

## Reliable saves

All JSON transactions now reject unreadable or malformed existing data. Result players display save status and retry with the same request ID; server receipts prevent duplicate results. Classroom-to-repetition delivery uses a durable outbox and receipts across the two files. See [storage and retry contracts](development.md#lagringskontrakt) for recovery and offline limits.
