# PROCTOR MOODLE PLUGIN

## Requirements

Proctor by Constructor plugin was tested with Moodle versions 3.8 to 5.x.

The plugin offers two proctoring models, **Webapp** and **SDK** (see "Proctoring models" below). The Webapp model
works on every supported Moodle version; the SDK model requires Moodle 3.11 or later.

## Installation and integration

### Plugin installation

Download the latest release ZIP from https://github.com/constructor-tech/alemira-proctor-moodle-plugin/releases, login to your Moodle site as an admin, open `Site administration → Plugins → Install plugins`, 
upload the ZIP file and install it.

### Prerequisites
* If using `apache2 + mod_php` configuration, make sure that `mod_rewrite` is enabled and overrides are allowed for the plugin dir. 
  if it is impossible to enable overrides, refer to contents of `.htaccess` and implement this configuration in your `VirtualHosts` config.


### Integration setup

1. Request integration name, secret, account name and id from the Constructor Proctor team.
2. Go to `Site administration → Plugins → Availability restrictions → Constructor Proctor → Integration settings` and fill these values.
   Fill `Path prefix` only if the Constructor Proctor team gave you one with the URL; otherwise leave it empty.
3. Choose value for `Send user emails to Constructor Proctor` field, if disabled, Proctor will not receive emails of learners.
4. Choose value for `Seamless authorization`, if enabled, Proctor will be able to authorize learners into Moodle,
   if disabled, users will have to login into Moodle inside proctoring. See "Seamless authentication" below
   before enabling it.
5. Choose the `Proctoring model` for the site, `Webapp` or `SDK`. See "Proctoring models" below before changing it.

### Seamless authentication

When `Seamless authorization` is enabled, the plugin lets a learner who is already logged in to Moodle continue
into the proctored activity inside the Constructor Proctor application without typing their Moodle password
again. Site administrators should know how this works before enabling it:

* When a learner opens a proctored activity, the plugin creates a proctoring entry and a **login token** for
  that entry (a Moodle user key, see `lib/moodlelib.php: get_user_key()`). The token is passed to Constructor
  Proctor together with the exam data and is used only to bring the same learner back to `entry.php`.
* The token is **single-use**: it is deleted the moment it is consumed by `entry.php`.
* The token **expires after 8 hours** and is **bound to one proctoring entry** (`validate_user_key()` checks
  the entry id). It cannot be reused for another activity or another user.
* If the Proctor restriction is **removed from the activity** after the token was issued, the token is rejected
  (`error_proctoring_disabled`) instead of logging the user in.
* The token is also rejected once the proctoring entry is **closed** (finished, reset or cancelled;
  `error_entry_closed`). It is **revoked** when the attempt is submitted from the proctored session or the entry
  is reset, and it is **exported and deleted** together with the entry through the Privacy API.
* Every token login is recorded in Moodle's standard log as the event *"User logged in via seamless auth token"*
  (`\availability_proctor\event\user_logged_in_via_token`).
* When the option is **disabled**, no tokens are created and learners log in to Moodle normally inside the
  proctoring application.
* Under the **SDK** proctoring model the learner stays on the Moodle site, so no login token is involved in the
  normal browser. The one exception is the hand-off to Constructor Secure Browser, which has its own cookie store:
  for it the plugin issues the same kind of key (single-use, valid for 8 hours, bound to the learner and to one
  proctoring session) and consumes it in `sdk_entry.php`. That login is recorded in Moodle's standard log as the
  event *"User logged in via Secure Browser hand-off key"*
  (`\availability_proctor\event\user_logged_in_via_secure_browser_key`). Disabling `Seamless authorization`
  disables this bridge as well.

### Profile picture for the preliminary check

When the preliminary check is enabled for an exam, Constructor Proctor compares the learner with their Moodle
profile picture and fetches that picture from the Moodle site, without a Moodle login.

* Where profile pictures are public (`forcelogin` and `forceloginforprofileimage` are both off), the plugin sends
  the ordinary picture URL.
* Where profile pictures need a login (`forcelogin` or `forceloginforprofileimage` is on), the plugin sends the
  URL of its own page `photo.php`
  with a **picture key** (a Moodle user key, see `lib/moodlelib.php: create_user_key()`). The key is **bound to one
  proctoring entry or SDK session**, **expires after 8 hours**, and `photo.php` answers it with **that learner's
  profile picture only**. It is deleted with the entry or session (reset, deletion, Privacy API) and expired keys
  are removed by the plugin's daily clean-up task.
* The learner's site-wide file-access key (`core_files`, the key Moodle puts into `tokenpluginfile.php` URLs) is
  **never sent** to Constructor Proctor. Versions before this one did send it on sites that require a login for
  profile pictures, and that key does not expire by itself. To make the keys that were already sent useless, run
  `php availability/condition/proctor/cli/revoke_file_keys.php --run` once after upgrading (without `--run` it only
  counts them). Moodle issues a new key to a learner when one is next needed; links that contain the old key, for
  example pictures in notification e-mails that were already sent, stop working.
* After the 8 hours Constructor Proctor can no longer fetch the picture from Moodle on such sites. The comparison
  itself happens when the session starts and is not affected.

## Proctoring models

The plugin can run a proctored exam in two ways. The model is one site-wide choice, made with the
`Proctoring model` option of the integration settings.

* **Webapp** - the original model. The learner is redirected to the Constructor-hosted proctoring page; the
  Constructor Proctor web application runs the proctoring session and shows the Moodle activity inside an iframe
  on its page.
* **SDK** - the Constructor Proctor SDK runs on the plugin's own launch page on the Moodle site, and the quiz is
  embedded in a same-origin iframe on that page.

| | Webapp | SDK |
|---|---|---|
| Activities | Quiz, SCORM, Assignment | Quiz only |
| Moodle version | every supported version | 3.11 or later |
| The proctoring session runs in | the Constructor Proctor web application | the plugin's launch page on the Moodle site |
| Moodle is framed by another website | yes | no |

### How to choose

* **Webapp** needs Moodle to be framed by the Constructor Proctor application: serve the site over HTTPS, enable
  `Allow frame embedding` in the Moodle site security settings, and send session cookies with `SameSite=None` and
  `Secure`.
* **SDK** keeps both the proctoring session and the quiz on the Moodle site, so nothing is framed across websites
  and no frame embedding permission is needed. Choose it for quizzes when you do not want to allow cross-site
  framing. If your web server adds a `Content-Security-Policy` header, see "Content Security Policy" below.
* SCORM and Assignment activities always use the Webapp flow, whichever model is selected.
* On a Moodle version older than 3.11 the SDK model is not offered and the plugin runs the Webapp model.
* The model can be changed at any time. The change takes effect on exams that have not started yet; a proctoring
  session that is already under way finishes the way it began. The report lists Webapp and SDK sessions together,
  also after the model was changed.
* A site that already uses the plugin stays on Webapp when it is upgraded; a new installation starts on SDK.
  See "Upgrade notes" below.

### Content Security Policy

Moodle sends no `Content-Security-Policy` header of its own. If your web server or proxy adds one, the SDK model
needs at least:

* `script-src`: `'self'` and `https://sdk.web.proctor.constructor.app`. The launch page loads the plugin's own
  module (`js/proctor.js`) and the SDK with a dynamic `import()`, started from the inline page script that
  Moodle prints on every page; a policy that works for Moodle itself needs nothing further for the plugin.
* `connect-src`: the Proctor server URL from the integration settings.
* `frame-src` and `frame-ancestors`: `'self'`, because the quiz runs in a same-origin iframe on the launch page.

The SDK may contact further Constructor services. Test a launch with the browser console open, and ask
Constructor support for the current list.

## Usage

### Setting a restriction for a module

Supported module types: **Quiz**, **SCORM**, **Assignment**.

1. In course editing mode, choose `Edit settings` for the module you want to proctor. Scroll down to
   `Restrict access`.
2. Choose `Add restriction... → Constructor Proctor` to enable proctoring for this module.
3. Choose the proctoring mode, the identity verification and camera options, and the rules and warnings for
   the session, or pick a saved preset.
4. The proctoring session takes its duration from the quiz `Time limit` (Quiz settings → Timing), under both
   models. A quiz without a time limit uses the plugin's maximum of 480 minutes under both models, as SCORM
   packages and assignments do, which have no time limit of their own. The quiz itself keeps no time limit, so
   Moodle shows no quiz timer.

Under the **SDK** model (quizzes only):

* The SDK interface options (for example camera selection, chat, the pre-exam checklist or the support link) are
  part of the presets. They are shown on the preset form only while the site uses the SDK model. Selecting a
  preset copies them into the quiz restriction as a snapshot; editing the preset later does not change quizzes
  that are already configured, select the preset again to refresh them. The exception is a quiz that was
  configured with a preset before the upgrade to the release with the SDK model: it has no snapshot yet and
  follows the SDK options of its preset until the quiz settings are saved again.
* SCORM and Assignment activities keep using the Webapp flow.

> **Navigation lockdown:** When a learner accesses a proctored SCORM or Assignment through Proctor, the Moodle
> navigation chrome (top header, left sidebar) is automatically hidden so only the activity content is visible.


### Adding a new entry

If the student attempted the module once, for every following attempt a new Constructor Proctor entry must be created in the following way.
1. Login as an admin. Go to `Site administration → Reports → Constructor Proctor log`.
2. Find the exam you want to allow a new attempt for. Click the button `New entry`.

The report shows Webapp and SDK sessions together. For an SDK session the `New entry` button is available on the
latest ended session while its Moodle quiz attempt is still in progress. It starts a new Constructor Proctor
session and recording and keeps the learner's Moodle attempt, saved answers and remaining time. The current
session must be confirmed as ended first, so two recordings cannot be active for the same attempt.


### Special accommodation field
The plugin allows passing learner's special accommodation to Constructor Proctor, a custom profile field has to be created for that.
1. Go to `Admin -> Users -> User profile fields`
2. Click `Create a new profile field -> Text area`
3. Set short name to `proctor_special_accommodations`, set name to something readable, e.g. "Proctoring special accommodations"

The field is sent with the Webapp flow. Sessions started under the SDK model do not transmit it.


### Backup and restore

The proctoring restriction is part of the activity settings, so it is included in course backups and is restored
(and duplicated) together with the activity; references to course groups are remapped on restore. Proctoring session
records (the entries listed in the report) belong to a learner's attempt and to a session registered with the
Constructor Proctor service, so they are deliberately not included in backups.

## Upgrade notes

* A site that already uses the plugin stays on the **Webapp** model and keeps its stored restrictions, proctoring
  entries and report history. The SDK model is used only after an administrator selects it in the integration
  settings. New installations start on the SDK model.
* The tables of the SDK model are created during the upgrade and stay empty while the site runs Webapp. Existing
  presets receive the default values of the SDK interface options.
* On a site that still holds the site defaults of the former site-defaults page (v2.7 or earlier), the values that
  fit the preset model are migrated into an editable global preset named "Site defaults (migrated)", and that
  preset becomes the default preset. This also happens on a site that has been using presets since, so check the
  default preset after upgrading. The legacy site-wide custom rules text continues to prefill new restrictions.
  Legacy site-wide group defaults are not applied, because group IDs are course-specific.
* The profile picture URL sent for the preliminary check no longer contains the learner's file-access key; see
  "Profile picture for the preliminary check" for the one-off command that revokes keys sent by earlier versions.

See [CHANGELOG.md](CHANGELOG.md) for the complete list of changes and their impact.

## Support and bug reports

* Bug tracker: https://github.com/constructor-tech/alemira-proctor-moodle-plugin/issues
* Source code: https://github.com/constructor-tech/alemira-proctor-moodle-plugin
* Constructor Proctor product and integration questions: https://constructor.tech/support

## Structure

### Entrypoints

* `index.php` - List of student `entries` or proctoring sessions in Admin panel
* `presets.php`, `preset_edit.php` - Management of exam presets (reusable sets of proctoring settings)
* `api.php` - Webhook implementing Proctor Simple API - receives information on session status changes and scheduled exams
* `entry.php` - Learner is redirected here inside proctoring. Handles seamless auths and redirects to quiz/SCORM/assignment
* `scorm.php` - Bridge page for SCORM proctoring. Proctor's content frame lands here, sets the session cookie, then redirects to the SCORM view page
* `assign.php` - Bridge page for Assignment proctoring. Same role as `scorm.php` for assignment activities
* `launch.php` - SDK model: launch page that hosts the Constructor Proctor SDK and embeds the quiz attempt in a same-origin iframe (script: `js/proctor.js`, an ES module that is deliberately kept out of `amd/src`)
* `token.php` - SDK model: AJAX endpoint that returns the signed session token and the SDK configuration to the launch page
* `event.php` - SDK model: AJAX endpoint that records the SDK session events reported by the launch page
* `api_sdk.php` - SDK model: webhook that receives the proctoring result of an SDK session (the SDK counterpart of `api.php`)
* `sdk_entry.php` - SDK model: single-use Moodle login bridge for an SDK session in Secure Browser
* `photo.php` - Serves one learner's profile picture to Constructor Proctor for the preliminary check, against a short-lived picture key (used only where profile pictures need a login)

### Navigation lockdown

When a learner accesses a proctored **SCORM** or **Assignment** through Proctor, the plugin automatically hides
Moodle's navigation chrome (top header, left sidebar, breadcrumbs) so only the activity content is visible.

The mechanism mirrors how quiz proctoring works:

1. `scorm.php` / `assign.php` bridge pages set `state::$lockdown = true` via `handle_start_attempt_scorm/assign`
2. Before output starts, the plugin adds the `availability-proctor-lockdown` body class; the rules in `styles.css`
   hide the navigation chrome for that class only
3. The `availability_proctor/hidechrome` AMD module keeps navigation elements hidden even if Moodle's own
   JavaScript tries to restore them
4. The lockdown also applies to the SCORM player page (`/mod/scorm/player.php`) after the learner clicks Enter

### Local development

* Install moodle by following the official [installation guide](https://docs.moodle.org/500/en/Installing_Moodle). 
  Use a PHP version required for your Moodle version of choice. The setup process will guide you through additional requirements.
* Clone this repository into `[moodle_dir]/availability/condition/proctor`
* Enable Developer mode and debug messages output in `Site administration → Development`
* For rebuilding the frontend part, you have to use YUI and Shifter, see the [official guide](https://moodledev.io/docs/5.0/guides/javascript/yui)
* Ready-made Docker stands for several Moodle versions are described in the
  [development guide](https://github.com/constructor-tech/alemira-proctor-moodle-plugin/blob/master/dev/README.md) (`dev/README.md`)


### Testing

The automated tests live in `tests/`. They are part of the source repository and are not included in the release ZIP.

PHPUnit tests need a Moodle installation whose PHPUnit environment is initialised (`admin/tool/phpunit/cli/init.php`),
with the plugin installed or symlinked at `availability/condition/proctor`:
```
make test MOODLE_ROOT=/path/to/moodle
make test MOODLE_ROOT=/path/to/moodle FILTER=test_name
```

PHP and YUI source syntax check (needs `php` and `node` on the PATH):
```
make lint
```

Release packaging test and launch page script test:
```
python3 tests/release_test.py
node --experimental-vm-modules --test tests/proctor_start_test.cjs
```


### Build and release

Local build requirements (no Docker):
- Node.js 24 + npm
- Python 3
- zip
- shifter (`npm install -g shifter`)

Local release build:
```
make release
```

Local YUI-only build:
```
make yui-build
```

Dockerized release build (no local deps needed beyond Docker):
```
make release-docker
```

Dockerized YUI-only build:
```
make yui-build-docker
```

`make release` and `make release-docker` rebuild only the YUI module and pack the release ZIPs
(`python3 utils/release.py`). They do not rebuild the AMD modules: the files in `amd/build/*` are produced with
Moodle's own grunt from a Moodle checkout (`npx grunt amd --root=<plugin dir>`) and are committed.

`utils/release.py` never changes `version.php`. If a ZIP for the current version already exists in `releases/`,
it stops with an error: bump the version, or pass `--force` (`python3 utils/release.py --force`) to deliberately
overwrite the archive of the same version. Every archive is checked after packing, and the build fails if it
contains development files (tests, build tooling, local notes).

### How to release new version of the plugin

The release steps are kept in one place, [`utils/RELEASING.md`](utils/RELEASING.md) in the repository (the file is
not part of the release ZIP): preparing the release change, the tag, the packages, the Moodle plugins directory and
the GitHub release.
