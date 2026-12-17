<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Availability plugin for integration with Proctor by Constructor.
 *
 * @package    availability_proctor
 * @copyright  2019-2022 Maksim Burnin <maksim.burnin@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * availability proctor upgrade
 * @param string $oldversion Oldversion
 * @return bool
 */
function xmldb_availability_proctor_upgrade($oldversion) {
    global $CFG, $DB;
    $dbman = $DB->get_manager();

    // Build 2026111800 was published only as a development build on GitHub: the
    // v2.7 schema (2026070200) plus the path prefix setting. Its number is higher
    // than four steps below that it never ran, which would leave such a site
    // without the presets table and stop the upgrade at the first step that needs
    // it. Record the site as the v2.7 schema it has, so that every step and
    // savepoint below runs in order. No released package carries this number.
    if ((int) $oldversion === 2026111800) {
        $oldversion = 2026070200;
        set_config('version', $oldversion, 'availability_proctor');
    }

    if ($oldversion < 2026082801) {
        // Create the new presets table.
        $table = new xmldb_table('availability_proctor_presets');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
            $table->add_field('is_default', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('is_system', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('type', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'global');
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('mode', XMLDB_TYPE_CHAR, '30', null, null, null, null);
            $table->add_field('schedulingrequired', XMLDB_TYPE_INTEGER, '1', null, null, null, null);
            $table->add_field('autorescheduling', XMLDB_TYPE_INTEGER, '1', null, null, null, null);
            $table->add_field('identification', XMLDB_TYPE_CHAR, '30', null, null, null, null);
            $table->add_field('checkidphotoquality', XMLDB_TYPE_INTEGER, '1', null, null, null, null);
            $table->add_field('useragreementurl', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('preliminarycheck', XMLDB_TYPE_INTEGER, '1', null, null, null, null);
            $table->add_field('webcameramainview', XMLDB_TYPE_CHAR, '10', null, null, null, null);
            $table->add_field('auxiliarycamera', XMLDB_TYPE_INTEGER, '1', null, null, null, null);
            $table->add_field('allowroomscanauxcamera', XMLDB_TYPE_INTEGER, '1', null, null, null, null);
            $table->add_field('streamspreset', XMLDB_TYPE_CHAR, '30', null, null, null, null);
            $table->add_field('sendmanualwarningstolearner', XMLDB_TYPE_INTEGER, '1', null, null, null, null);
            $table->add_field('securebrowser', XMLDB_TYPE_INTEGER, '1', null, null, null, null);
            $table->add_field('securebrowserlevel', XMLDB_TYPE_CHAR, '10', null, null, null, null);
            $table->add_field('allowedprocesses', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('forbiddenprocesses', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('allowvirtualenvironment', XMLDB_TYPE_INTEGER, '1', null, null, null, null);
            $table->add_field('allowtouseadditionalresources', XMLDB_TYPE_INTEGER, '1', null, null, null, null);
            $table->add_field('allowmultipledisplays', XMLDB_TYPE_INTEGER, '1', null, null, null, null);
            $table->add_field('calculator', XMLDB_TYPE_CHAR, '20', null, null, null, null);
            $table->add_field('rules', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('warnings', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('scoring', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);

            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
            $table->add_index('type_default', XMLDB_INDEX_NOTUNIQUE, ['type', 'is_default']);

            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026082801, 'availability', 'proctor');
    }

    if ($oldversion < 2026082802) {
        // Seed the three recommended starter presets, unless the site already has system
        // presets (sites whose earlier releases seeded them under other savepoints).
        if (!$DB->record_exists('availability_proctor_presets', ['is_system' => 1])) {
            \availability_proctor\preset::seed_initial_presets();
        }
        upgrade_plugin_savepoint(true, 2026082802, 'availability', 'proctor');
    }

    if ($oldversion < 2026082803) {
        // Rename previously-seeded system presets from their localized names
        // to locale-independent canonicals, so future upgrades dedupe correctly
        // regardless of $CFG->lang. Only matches rows still bearing a known
        // localized seed name AND flagged is_system=1 — admin-renamed rows
        // are left untouched.
        $renames = [
            \availability_proctor\preset::SEED_NAME_HIGH_STAKES => [
                'High-stakes exam', 'Экзамен с высокой ставкой',
            ],
            \availability_proctor\preset::SEED_NAME_LOW_STAKES => [
                'Low-stakes exam', 'Экзамен с низкой ставкой',
            ],
            \availability_proctor\preset::SEED_NAME_OPEN_BOOK => [
                'Open-book exam', 'Экзамен с открытыми материалами',
            ],
        ];
        foreach ($renames as $canonical => $aliases) {
            // Skip if the canonical name is already in use by another row.
            if (
                $DB->record_exists(
                    'availability_proctor_presets',
                    ['name' => $canonical, 'type' => 'global']
                )
            ) {
                continue;
            }
            // PHP 7.0 requires long list syntax.
            // phpcs:disable Universal.Lists.DisallowLongListSyntax.Found
            list($insql, $params) = $DB->get_in_or_equal($aliases, SQL_PARAMS_NAMED, 'alias');
            $params['type'] = 'global';
            $params['issystem'] = 1;
            $DB->set_field_select(
                'availability_proctor_presets',
                'name',
                $canonical,
                "type = :type AND is_system = :issystem AND name $insql",
                $params
            );
        }
        upgrade_plugin_savepoint(true, 2026082803, 'availability', 'proctor');
    }

    if ($oldversion < 2026111100) {
        // Video calls toggle (Live mode only), off for every existing preset.
        $table = new xmldb_table('availability_proctor_presets');
        $field = new xmldb_field(
            'videocall',
            XMLDB_TYPE_INTEGER,
            '1',
            null,
            null,
            null,
            null,
            'sendmanualwarningstolearner'
        );
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $DB->set_field('availability_proctor_presets', 'videocall', 0);
        upgrade_plugin_savepoint(true, 2026111100, 'availability', 'proctor');
    }

    // NTG-185: the SDK proctoring model.
    //
    // The steps below are numbered above every version released so far (the
    // Moodle Marketplace build 2026101300 and the 2026111100 schema step), so
    // that they run on every existing site. Development builds of the SDK branch
    // carried the same changes under lower numbers (2026081700 to 2026082401);
    // every step is therefore guarded on what is actually in the database and
    // does nothing on a site that already ran one of those builds.

    if ($oldversion < 2026112301) {
        // This site already has exams running under the Webapp model, so pin it
        // explicitly. get_config() returns false only when nothing was written;
        // a model an administrator (or a development build) already chose is kept.
        // Without the row, the setting would fall to its default in settings.php,
        // which is the SDK model on a new installation.
        if (get_config('availability_proctor', 'proctormodel') === false) {
            set_config('proctormodel', 'webapp', 'availability_proctor');
        }
        upgrade_plugin_savepoint(true, 2026112301, 'availability', 'proctor');
    }

    if ($oldversion < 2026112302) {
        // The two tables the SDK model keeps its sessions in. Both stay empty on a
        // site running the Webapp model. Keep every field, key and index identical
        // to db/install.xml.

        // SDK proctoring sessions. New entry may later create sequential rows for
        // one Moodle attempt, so attemptid is deliberately not unique.
        $table = new xmldb_table('availability_proctor_sess');
        if (!$dbman->table_exists($table)) {
            // attemptid is nullable because the session is created before the
            // attempt exists: the student is handed off to core's startattempt.php,
            // which runs the pre-flight chain and only then creates the attempt.
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('attemptid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('quizid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            // 230 is the maximum the Developer Guide allows for the sessionId claim.
            $table->add_field('sessionkey', XMLDB_TYPE_CHAR, '230', null, XMLDB_NOTNULL, null, null);
            $table->add_field('state', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'pending');
            $table->add_field('reason', XMLDB_TYPE_CHAR, '100', null, null, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            // One stamp per state entry, each written only on first entry.
            $table->add_field('timeactive', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('timebound', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('timefinishing', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('timefinished', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('timeabandoned', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            // Outside the state machine: both can resolve after the row is terminal.
            $table->add_field('videouploaded', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('timefinishsent', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            // Written by the result webhook.
            $table->add_field('conclusion', XMLDB_TYPE_CHAR, '20', null, null, null, null);
            $table->add_field('score', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('comment', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('threshold', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('reporturl', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('archiveurl', XMLDB_TYPE_TEXT, null, null, null, null, null);
            // Named apart from the per-exam visibleWarnings setting, which is a
            // different thing entirely.
            $table->add_field('resultwarnings', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('warningtitles', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('sessionstart', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('sessionend', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('timeresult', XMLDB_TYPE_INTEGER, '10', null, null, null, null);

            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);

            $table->add_index('sessionkey', XMLDB_INDEX_UNIQUE, ['sessionkey']);
            // Deliberately not unique. Normal launches need nullable unbound rows,
            // and New entry intentionally permits sequential Constructor sessions
            // to share one Moodle attempt while every video remains reportable.
            $table->add_index('attemptid', XMLDB_INDEX_NOTUNIQUE, ['attemptid']);
            $table->add_index('quizid_userid_state', XMLDB_INDEX_NOTUNIQUE, ['quizid', 'userid', 'state']);

            $dbman->create_table($table);
        }

        // Blocked access attempts, written by the SDK access guard through
        // session::record_denial().
        $table = new xmldb_table('availability_proctor_deny');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('attemptid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('quizid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            // No foreign key on sessionid: the session row may be pruned while the
            // denial record is kept.
            $table->add_field('sessionid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('sessionstate', XMLDB_TYPE_CHAR, '20', null, null, null, null);
            $table->add_field('reason', XMLDB_TYPE_CHAR, '40', null, XMLDB_NOTNULL, null, null);
            $table->add_field('script', XMLDB_TYPE_CHAR, '40', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);

            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);

            $table->add_index(
                'attemptid_reason_time',
                XMLDB_INDEX_NOTUNIQUE,
                ['attemptid', 'reason', 'timecreated']
            );

            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026112302, 'availability', 'proctor');
    }

    if ($oldversion < 2026112303) {
        // The SDK init() parameters, as preset columns. Booleans are stored as
        // explicit yes/no text; Room Scan seconds are text as well, so that '0'
        // ("hide the screen") stays distinct from a missing value. Every column is
        // nullable with no database default; the next step writes the values.
        $table = new xmldb_table('availability_proctor_presets');

        $charfields = [
            'sdkallowcameraselection', 'sdkalwaysshowchat', 'sdkbeforeexamlist',
            'sdkdesktopcheckfirst', 'sdkexperimentwatchwindowsize',
            'sdkfocusrespectsrules', 'sdkfullscreenwatchfocusalert',
            'sdkobserveworkspace', 'sdkopenagreementlinksiniframe',
            'sdkaudionotification', 'sdkshowfinishexambutton',
            'sdkshowsyschecksupportnew',
        ];
        foreach ($charfields as $name) {
            $field = new xmldb_field($name, XMLDB_TYPE_CHAR, '10', null, null, null, null);
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        $textfields = [
            'sdkdisabledworkers', 'sdkidentificationbullets',
            'sdksyscheckhelpurl', 'sdktranslationsoverride',
        ];
        foreach ($textfields as $name) {
            $field = new xmldb_field($name, XMLDB_TYPE_TEXT, null, null, null, null, null);
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        // One development build created this column on a clean install; its name
        // is longer than Moodle's 30-character limit and nothing ever wrote to it.
        $oldfield = new xmldb_field('sdkshouldenableaudionotification', XMLDB_TYPE_CHAR, '10', null, null, null, null);
        if ($dbman->field_exists($table, $oldfield)) {
            $dbman->drop_field($table, $oldfield);
        }

        upgrade_plugin_savepoint(true, 2026112303, 'availability', 'proctor');
    }

    if ($oldversion < 2026112304) {
        // Give every existing preset a complete value for all sixteen SDK fields.
        // The values are the defaults this release ships, written out literally so
        // that the step keeps doing the same thing whatever later releases change.
        // Only missing values are filled; nothing an administrator saved is touched.
        $defaults = [
            'sdkallowcameraselection' => 'no',
            'sdkalwaysshowchat' => 'no',
            'sdkbeforeexamlist' => 'no',
            'sdkdesktopcheckfirst' => 'no',
            'sdkexperimentwatchwindowsize' => 'no',
            'sdkfocusrespectsrules' => 'yes',
            'sdkfullscreenwatchfocusalert' => 'yes',
            'sdkobserveworkspace' => '15',
            'sdkopenagreementlinksiniframe' => 'no',
            'sdkaudionotification' => 'yes',
            'sdkshowfinishexambutton' => 'no',
            'sdkshowsyschecksupportnew' => 'no',
        ];
        foreach ($defaults as $name => $value) {
            $DB->set_field_select(
                'availability_proctor_presets',
                $name,
                $value,
                $name . ' IS NULL OR ' . $name . " = ''"
            );
        }

        // The four text columns default to "nothing configured".
        foreach (['sdkdisabledworkers', 'sdkidentificationbullets', 'sdksyscheckhelpurl', 'sdktranslationsoverride'] as $name) {
            $DB->set_field_select('availability_proctor_presets', $name, '', $name . ' IS NULL');
        }

        upgrade_plugin_savepoint(true, 2026112304, 'availability', 'proctor');
    }

    if ($oldversion < 2026112305) {
        // Carry the old site-wide defaults into a preset.
        //
        // Before presets, the plugin held one set of site defaults as a JSON blob
        // in config_plugins under 'default_proctoring_settings', written by the
        // former site-defaults page. Presets replaced that page, and since then a
        // new restriction has started from the seeded Low-stakes preset instead of
        // what the institution had configured. This step turns the stored defaults
        // into a normal, editable preset and makes it the default again.
        //
        // It runs on every site that still has the blob. A site that never used
        // the site-defaults page has none and is not touched; a site that already
        // has the migrated preset (from a development build of this release) keeps
        // it as it is.
        $json = get_config('availability_proctor', 'default_proctoring_settings');
        $blob = empty($json) ? null : json_decode($json);

        // A name collision would make preset::save() throw and fail the whole
        // upgrade, so an existing row wins and this does nothing.
        $migratedname = 'Site defaults (migrated)';
        $alreadythere = $DB->record_exists('availability_proctor_presets', [
            'name' => $migratedname,
            'type' => 'global',
        ]);

        if (is_object($blob) && !$alreadythere) {
            // Only the fields a preset can hold. Groups is not migrated: its ids
            // are course-level.
            $fields = [];
            foreach (\availability_proctor\condition::PRESET_FIELDS as $key) {
                if (isset($blob->$key)) {
                    $fields[$key] = $blob->$key;
                }
            }

            if ($fields) {
                // Layered over the shipped defaults so a column the blob says
                // nothing about gets the value a seeded preset carries.
                $data = (object) array_merge(
                    \availability_proctor\preset::default_field_values(),
                    $fields
                );
                $data->name = $migratedname;
                $data->type = 'global';
                $data->is_system = 0;
                // These values were what every new restriction started from, so
                // the migrated preset becomes the default; preset::save() clears
                // the flag on the preset that held it.
                $data->is_default = 1;

                \availability_proctor\preset::save($data);
            }
        }

        // The config row is left in place: frontend.php still reads its Custom
        // rules value, and keeping it makes the migration reversible by hand.
        upgrade_plugin_savepoint(true, 2026112305, 'availability', 'proctor');
    }

    return true;
}
