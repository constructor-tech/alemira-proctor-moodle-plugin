# Changelog

Notable changes to the Proctor by Constructor availability condition
(`availability_proctor`), newest first.

This file starts with v3.0.0, which also contains the v2.8 development build of
the SDK model. Earlier releases are recorded in the Git history.

## v3.0.2 (2026-12-16)

A small release that adds one optional setting. It changes no database tables;
an upgrade from v3.0.1 needs no further steps, and a site that leaves the new
setting empty behaves exactly as before.

- New optional integration setting *Path prefix*, for a Constructor Proctor
  installation that is served under a path on a shared host instead of at the
  root of its own host. With a prefix `P`, learners open the proctoring pages
  under `/P/integration/…` and Moodle calls the API under `/api/P/v2/…`. This
  applies to the Webapp model and to the calls the plugin itself makes under
  the SDK model (finishing a session, reading its status). The address the
  browser loads the SDK from does not use the prefix. Leave the setting empty
  unless the Constructor Proctor team gave you a prefix together with the URL.
- The setting first appeared in a development build on GitHub (v2.8,
  2026111800) that was never released as a package. A site running that build
  keeps its prefix, and can now be upgraded: its build number was higher than
  four upgrade steps it had never run, so an upgrade to v3.0.0 or v3.0.1
  stopped with a missing-table error. Sites installed from a release package
  or from the Moodle plugins directory were not affected.

## v3.0.1 (2026-12-15)

A maintenance release with four fixes on top of v3.0.0. It changes no settings
and no database tables; an upgrade from v3.0.0 needs no further steps.

- Under the SDK model a proctored quiz without a Moodle time limit can now be
  started. The proctoring session gets the plugin's maximum of 480 minutes, the
  same fallback the Webapp model uses, and the quiz itself keeps no time limit,
  so Moodle shows no quiz timer. v3.0.0 refused such a quiz with a message
  written for teachers, which locked every untimed proctored quiz on a site
  that switched to SDK.
- Under the SDK model a learner who reopens a quiz after Constructor Proctor
  ended their proctoring session now reads "Your proctoring session has ended"
  and is told to ask their teacher or exam organizer for a new entry, instead
  of "The exam is finished / Please visit another exam". The text follows the
  learner's Moodle language where a translation exists, can be changed through
  Moodle's language customisation, and an administrator's own SDK translation
  override for it still wins.
- Fixed the quiz *Next page* and *Finish attempt* buttons being hidden under the
  open Quiz navigation drawer during a proctored attempt (Boost-based themes).
  The quiz page now leaves room for the drawer; its content uses the theme's
  standard content width again.
- In the Constructor Proctor report the *Attempt* link in the Review column is
  now an outlined button like *Report* and *Video*.

## v3.0.0 (2026-11-25)

The first release with the SDK proctoring model, for every customer. It contains
everything from v2.9.2 and from the v2.8 development build of the SDK model, which
was not released on its own.

### Upgrade impact — read before updating a live site

An upgrade from v2.9.2 or any earlier release stays on the **Webapp** model and
preserves existing conditions, credentials, entries and report history. Clean
installations start on **SDK**. The plugin still requires Moodle 3.8 or later;
the SDK model needs Moodle 3.11 or later. The intentional behavior changes are
described below.

#### Quiz duration now comes from Moodle

Both Webapp and SDK use *Quiz settings ▸ Timing ▸ Time limit* as the proctoring
duration. The old duration stored inside the availability condition is no longer
sent. Under SDK a proctored quiz without a Moodle time limit is rejected. Under
Webapp such a quiz, like non-quiz activities, keeps the existing 480-minute
fallback. (Since v3.0.1 the SDK model uses the same 480-minute fallback and no
longer rejects such a quiz.)

Check existing quiz time limits before upgrading, especially where the old
condition duration differed from the Moodle value.

#### Scheduling controls were removed

Calendar booking and automatic rescheduling are no longer supported. The Webapp
request now always sends `schedule: false`; the unused controls have been removed,
and legacy true values can no longer reopen the booking flow.

#### Group restrictions now persist

Earlier versions displayed group choices but omitted them when Moodle rebuilt the
condition, so the saved list was empty and every learner was proctored. A group
selection made and saved after this upgrade is now stored and honoured. Existing
conditions remain empty until a teacher explicitly selects groups.

Legacy site-wide group defaults are not migrated: group IDs are course-specific,
and applying values that v2.7 never persisted could unexpectedly exempt learners.

#### Legacy Custom rules remain available

The v2.7 site-wide Custom rules text continues to prefill new restrictions on an
upgraded site. Existing restrictions keep their own saved Custom rules. This field
remains exam-level and is not added to presets.

#### Four more exam settings now keep the teacher's choice

The same save omission affected these per-exam fields:

- Main webcam view
- Allow multiple displays
- Allow virtual environment
- Check ID photo quality

They are now stored per exam and take precedence over the preset. Existing exams
keep their effective behavior until a teacher saves a new choice.

#### Site defaults become a preset

A site that still holds the values of the former site-defaults page gets them as
a global preset "Site defaults (migrated)", which becomes the default preset.
Check the default preset after upgrading.

#### Revoke the file-access keys earlier versions sent

On a site that requires a login to see profile pictures, earlier versions sent
the learner's site-wide file-access key to Constructor Proctor. Run once after
upgrading:

    php availability/condition/proctor/cli/revoke_file_keys.php --run

Without `--run` it only counts the keys. A link that still carries one of those
keys stops working; Moodle issues a new key when it needs one.

### Changes in this release

- The SDK model identifies the learner by username and the exam by course
  module id, as the Webapp model does, so a site that switches models keeps
  its identities in Constructor Proctor. An enabled "allow" rule also switches
  its warning off under the SDK model, as under Webapp.
- Added a "Video calls" exam setting for Live proctoring (off by default).
- Czech and Croatian are passed to Constructor Proctor as the proctoring
  language.
- Reopening or reloading the exam link from Constructor Proctor no longer fails
  with "Incorrect key" when seamless authorization is on. The login key stays
  single-use; a key that was already used is ignored and Moodle's normal login
  check applies.
- The site defaults of the former site-defaults page are migrated into a global
  preset "Site defaults (migrated)" on every site that still holds them, and
  that preset becomes the default preset.
- No request data is read from PHP superglobals, the SDK preset options are
  cleaned with typed parameters, the launch page starts from the template's
  `js` block instead of an inline script element, and a Secure Browser login
  is recorded in Moodle's log, like the Webapp token login.
- Expired login and picture keys of the plugin are removed by the daily
  clean-up task, which also removes SDK sessions of quiz attempts that were
  deleted without an event (as a course reset does). Deleting entries,
  sessions, quizzes or courses revokes the keys issued for them, and
  uninstalling the plugin removes all of its keys.
- Under the SDK model, an attempt is bound to a proctoring session only if
  Constructor Proctor knows that session; a session whose token was fetched
  while the SDK never ran is refused. The result webhook refuses tokens that
  carry learner claims, and the "Video calls" setting is now sent under the SDK
  model as well.
- A session bound to an attempt that no longer exists is replaced instead of
  reused, so a learner is not locked out of the quiz after a course reset.
- Learners exempt from proctoring no longer get the locked-down attempt page.
- Fixed a quiz staying open without proctoring after the SDK closed
  unexpectedly. The attempt is now blocked until an instructor creates a New
  entry, as it already was when Constructor ended the session.
- Fixed a learner exempt from proctoring being sent to Proctor in the middle of
  a quiz attempt under the Webapp model. The exemption now covers the attempt
  pages, not only the start of the attempt.
- Fixed a command-line install starting on the Webapp proctoring model while a
  web install started on SDK. The setting's default is now the model a clean
  install picks. Upgraded sites keep their recorded model.
- The learner's site-wide file-access key (`core_files`) is no longer sent to
  Constructor Proctor (plugin review issue #46). On sites that require a login
  to see profile pictures, the picture URL for the preliminary check now points
  to the plugin's own `photo.php` and carries a picture key that is bound to
  one proctoring entry or SDK session, expires after eight hours and opens that
  one picture only. On other sites the ordinary public URL is sent, without any
  key. `cli/revoke_file_keys.php --run` revokes the keys that earlier versions
  already sent.
- Fixed user and group quiz overrides being ignored in the duration sent to
  Constructor Proctor, and under the SDK model also in the exam window. A
  learner with extra time or a later close date now gets it in Proctor too.
- Under the Webapp model a quiz with no time limit keeps the plugin's maximum
  of 480 minutes, the duration an untimed quiz always had, so existing quizzes
  keep working after the upgrade. Only the SDK model requires a quiz time
  limit (until v3.0.1, which gives it the same fallback).
- Fixed quiz answers still being autosaved after the Constructor session ended
  under the SDK model. Autosave is now refused like page navigation and submit.
- Fixed teachers being sent to Proctor when opening a proctored assignment or
  SCORM activity, which blocked grading. Users who can grade the assignment or
  view SCORM reports now see the normal Moodle page, as quiz previews already
  did.
- Demo (trial) exams now always start in post-exam review mode instead of the
  preset's proctoring mode, under both the Webapp and SDK models, so a demo
  session is never connected to a live proctor.
- Fixed the Proctor entry limit ignoring Moodle quiz attempt overrides. A learner
  granted extra attempts by a user or group override can now start a new
  proctored attempt instead of being returned to their last finished one.
- Added the missing `cachedef_session` language string and replaced raw SQL in
  the upgrade steps with Moodle's DML API (plugin review issues #39 and #40).
- Fixed SDK relaunch after an earlier session was activated but never bound to a
  quiz attempt. Expired unbound sessions are now replaced before Moodle creates
  the attempt, preventing a live attempt from being stranded with `no_session`.
- Moved the site-wide Proctoring model selector below Seamless authorization.
- Moved all sixteen SDK configuration parameters exclusively into global and
  personal presets. The integration settings page and activity restriction form
  no longer expose editable SDK configuration controls. Preset forms show the
  five SDK groups only under the SDK model, without a redundant outer section;
  Webapp edits keep the stored values hidden and unchanged.
- Selecting a preset now copies all sixteen SDK values into the condition as a
  hidden snapshot. Unlinking a preset by editing another exam field displays
  **Custom** and preserves the snapshot; later preset edits are not retroactive,
  while explicitly re-selecting the preset refreshes it. A condition saved before
  the SDK model has no snapshot yet and follows its preset's SDK values until the
  activity is saved again.
- Added preset validation for non-negative whole Room Scan seconds, optional
  HTTP(S) support URLs, and the two support-managed JSON fields. Duplicate and
  Save as personal preset deep-copy the complete SDK snapshot.
- Fixed the SDK hand-off to Constructor Secure Browser so Chrome does not show
  an unnecessary leave-page confirmation before opening the native app.
- Added a session-bound, single-use seamless-login bridge for SDK Secure Browser
  sessions. The native app can open the protected Moodle quiz without asking the
  learner to log in again, while ordinary top-level quiz tabs remain blocked.
- Pass the seamless-login bridge through the SDK's `LDBLaunchUrl` parameter.
  Without this explicit parameter, the SDK launches the current Moodle launch
  page in the native app's empty cookie store and Moodle displays its login page.
- After authenticating Secure Browser, return to the SDK launch page rather than
  opening the quiz directly. This ensures system checks and recording start
  before Moodle permits the attempt.
- Fixed SDK token generation on Moodle 3.11 when developer debugging requires
  the quiz module context before generating the learner profile image URL.
- Fixed PHP 7.0 compatibility by avoiding PHP 7.1 array-destructuring syntax
  in production code.
- Fixed SDK launch with preliminary identity checks on Moodle 3.11 by using the
  cross-version global `user_picture` output class.

### From the v2.8 development build (changes against v2.7)

#### Added

- **SDK proctoring model.** The Constructor Proctor SDK runs on the plugin launch
  page with the quiz in a same-origin iframe.
  - The model is selected site-wide in the plugin settings.
  - SDK is available for quizzes on Moodle 3.11 or later.
  - Moodle 3.8–3.10 continues to run Webapp, even if an SDK value was restored
    into the database.
  - Assignment and SCORM always use Webapp.
- Sixteen SDK interface settings stored only on presets and copied into each
  configured quiz as an independent snapshot.
- Capability `availability/proctor:exemptproctoring`, granted to no role by
  default and enforced under both models for quizzes.
- A nightly task that removes SDK records belonging to deleted quizzes.
- Privacy API coverage for the SDK session tables.
- Instructor-controlled **New entry** recovery for an ended SDK session. It
  starts a new Constructor session and recording without deleting the learner's
  in-progress Moodle attempt, saved answers or remaining time.

#### Changed

- SDK quiz pre-flight pages now hide Moodle site and course navigation after
  proctoring starts. Quiz attempt pages keep their right-hand Quiz navigation
  while continuing to hide links that leave the protected activity.
- SDK session records use `availability_proctor_sess` and
  `availability_proctor_deny`. Webapp continues to use
  `availability_proctor_entries`; no historical rows are migrated.
- Reports show Webapp and SDK history together regardless of the active model.
  Detail links carry the source model so equal numeric IDs cannot open a row from
  the wrong table.
- Reports now use responsive filters, clear status and model badges, contextual
  scores, grouped review actions and a consistent detail view. External report
  links are limited to HTTP(S), and user identity fields follow Moodle's access
  rules. Technical Webapp and SDK states are grouped into six reviewer-facing
  statuses; exact source values remain available in session details. Legacy
  Webapp `success` outcomes are displayed and filtered as Accepted. Completed
  sessions default to newest-first order, with unfinished sessions below them.
- The brief SDK preparation screen now uses a centered, responsive loading state
  with clearer progress and leave-page guidance.
- SDK reports recognize terminal webhook data even when the browser-owned local
  state is stale. Ended sessions block quiz access until an instructor creates a
  New entry, and sequential sessions remain visible as separate report rows.

#### Fixed

- Upgraded sites retain their v2.7 Custom rules default for new restrictions.
- Group restrictions and the four per-exam fields listed above are now persisted.
- **Send user emails** now works under SDK; it previously read the wrong setting
  name. Webapp was not affected.
- Missing SDK snapshots on upgraded conditions resolve from the migrated/default
  preset and then shipped-safe values; malformed stored fields fall back safely.
- SDK HTTP requests now load Moodle's HTTP client library explicitly, so New
  entry status checks and background finish retries do not depend on another page
  having loaded that library first.
