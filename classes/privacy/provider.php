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

namespace availability_proctor\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\writer;
use core_privacy\local\request\transform;
use availability_proctor\common;
use availability_proctor\photo;
use availability_proctor\secure_browser;
use availability_proctor\session;

/**
 * Implementation of the privacy subsystem plugin provider.
 *
 * @package    availability_proctor
 * @copyright  2019-2022 Maksim Burnin <maksim.burnin@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Declare the personal data this plugin stores.
     *
     * @param collection $collection the metadata collection to add items to
     * @return collection the same collection (with proctor entry fields added)
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(
            'availability_proctor_entries',
            [
                'courseid' => 'privacy:metadata:availability_proctor_entries:courseid',
                'cmid' => 'privacy:metadata:availability_proctor_entries:cmid',
                'attemptid' => 'privacy:metadata:availability_proctor_entries:attemptid',
                'userid' => 'privacy:metadata:availability_proctor_entries:userid',
                'accesscode' => 'privacy:metadata:availability_proctor_entries:accesscode',
                'status' => 'privacy:metadata:availability_proctor_entries:status',
                'review_link' => 'privacy:metadata:availability_proctor_entries:review_link',
                'archiveurl' => 'privacy:metadata:availability_proctor_entries:archiveurl',
                'timecreated' => 'privacy:metadata:availability_proctor_entries:timecreated',
                'timemodified' => 'privacy:metadata:availability_proctor_entries:timemodified',
                'timescheduled' => 'privacy:metadata:availability_proctor_entries:timescheduled',
                'score' => 'privacy:metadata:availability_proctor_entries:score',
                'comment' => 'privacy:metadata:availability_proctor_entries:comment',
                'threshold' => 'privacy:metadata:availability_proctor_entries:threshold',
                'warnings' => 'privacy:metadata:availability_proctor_entries:warnings',
                'warningstitles' => 'privacy:metadata:availability_proctor_entries:warningstitles',
                'sessionstart' => 'privacy:metadata:availability_proctor_entries:sessionstart',
                'sessionend' => 'privacy:metadata:availability_proctor_entries:sessionend',
            ],
            'privacy:metadata:availability_proctor_entries'
        );

        $collection->add_database_table(
            'availability_proctor_presets',
            [
                'userid'                        => 'privacy:metadata:availability_proctor_presets:userid',
                'name'                          => 'privacy:metadata:availability_proctor_presets:name',
                'mode'                          => 'privacy:metadata:availability_proctor_presets:mode',
                'schedulingrequired'            => 'privacy:metadata:availability_proctor_presets:schedulingrequired',
                'autorescheduling'              => 'privacy:metadata:availability_proctor_presets:autorescheduling',
                'identification'                => 'privacy:metadata:availability_proctor_presets:identification',
                'checkidphotoquality'           => 'privacy:metadata:availability_proctor_presets:checkidphotoquality',
                'useragreementurl'              => 'privacy:metadata:availability_proctor_presets:useragreementurl',
                'preliminarycheck'              => 'privacy:metadata:availability_proctor_presets:preliminarycheck',
                'webcameramainview'             => 'privacy:metadata:availability_proctor_presets:webcameramainview',
                'auxiliarycamera'               => 'privacy:metadata:availability_proctor_presets:auxiliarycamera',
                'allowroomscanauxcamera'        => 'privacy:metadata:availability_proctor_presets:allowroomscanauxcamera',
                'streamspreset'                 => 'privacy:metadata:availability_proctor_presets:streamspreset',
                'sendmanualwarningstolearner'   => 'privacy:metadata:availability_proctor_presets:sendmanualwarningstolearner',
                'videocall'                     => 'privacy:metadata:availability_proctor_presets:videocall',
                'securebrowser'                 => 'privacy:metadata:availability_proctor_presets:securebrowser',
                'securebrowserlevel'            => 'privacy:metadata:availability_proctor_presets:securebrowserlevel',
                'allowedprocesses'              => 'privacy:metadata:availability_proctor_presets:allowedprocesses',
                'forbiddenprocesses'            => 'privacy:metadata:availability_proctor_presets:forbiddenprocesses',
                'allowvirtualenvironment'       => 'privacy:metadata:availability_proctor_presets:allowvirtualenvironment',
                'allowtouseadditionalresources' => 'privacy:metadata:availability_proctor_presets:allowtouseadditionalresources',
                'allowmultipledisplays'         => 'privacy:metadata:availability_proctor_presets:allowmultipledisplays',
                'calculator'                    => 'privacy:metadata:availability_proctor_presets:calculator',
                'rules'                         => 'privacy:metadata:availability_proctor_presets:rules',
                'warnings'                      => 'privacy:metadata:availability_proctor_presets:warnings',
                'scoring'                       => 'privacy:metadata:availability_proctor_presets:scoring',
                'sdkallowcameraselection'       => 'privacy:metadata:availability_proctor_presets:sdkallowcameraselection',
                'sdkalwaysshowchat'              => 'privacy:metadata:availability_proctor_presets:sdkalwaysshowchat',
                'sdkbeforeexamlist'              => 'privacy:metadata:availability_proctor_presets:sdkbeforeexamlist',
                'sdkdesktopcheckfirst'           => 'privacy:metadata:availability_proctor_presets:sdkdesktopcheckfirst',
                'sdkdisabledworkers'             => 'privacy:metadata:availability_proctor_presets:sdkdisabledworkers',
                'sdkexperimentwatchwindowsize'  => 'privacy:metadata:availability_proctor_presets:sdkexperimentwatchwindowsize',
                'sdkfocusrespectsrules'          => 'privacy:metadata:availability_proctor_presets:sdkfocusrespectsrules',
                'sdkfullscreenwatchfocusalert'  => 'privacy:metadata:availability_proctor_presets:sdkfullscreenwatchfocusalert',
                'sdkidentificationbullets'      => 'privacy:metadata:availability_proctor_presets:sdkidentificationbullets',
                'sdkobserveworkspace'            => 'privacy:metadata:availability_proctor_presets:sdkobserveworkspace',
                'sdkopenagreementlinksiniframe' => 'privacy:metadata:availability_proctor_presets:sdkopenagreementlinksiniframe',
                'sdkaudionotification'           => 'privacy:metadata:availability_proctor_presets:sdkaudionotification',
                'sdkshowfinishexambutton'        => 'privacy:metadata:availability_proctor_presets:sdkshowfinishexambutton',
                'sdkshowsyschecksupportnew'      => 'privacy:metadata:availability_proctor_presets:sdkshowsyschecksupportnew',
                'sdksyscheckhelpurl'             => 'privacy:metadata:availability_proctor_presets:sdksyscheckhelpurl',
                'sdktranslationsoverride'        => 'privacy:metadata:availability_proctor_presets:sdktranslationsoverride',
                'timecreated'                   => 'privacy:metadata:availability_proctor_presets:timecreated',
                'timemodified'                  => 'privacy:metadata:availability_proctor_presets:timemodified',
                'type'                          => 'privacy:metadata:availability_proctor_presets:type',
                'is_default'                    => 'privacy:metadata:availability_proctor_presets:is_default',
                'is_system'                     => 'privacy:metadata:availability_proctor_presets:is_system',
            ],
            'privacy:metadata:availability_proctor_presets'
        );

        // Seamless authentication issues single-use login keys (core user keys) per proctoring entry.
        $collection->add_subsystem_link('core_userkey', [], 'privacy:metadata:core_userkey');

        // NTG-185: the SDK proctoring model's two tables.
        //
        // sessionkey is declared but deliberately NOT exported -- see
        // export_user_data(). Declaring it is still right: the site does store it
        // against the student, and this collection is a statement of what is held,
        // not of what is handed back.
        $collection->add_database_table(
            session::TABLE,
            [
                'attemptid' => 'privacy:metadata:availability_proctor_sess:attemptid',
                'quizid' => 'privacy:metadata:availability_proctor_sess:quizid',
                'userid' => 'privacy:metadata:availability_proctor_sess:userid',
                'sessionkey' => 'privacy:metadata:availability_proctor_sess:sessionkey',
                'state' => 'privacy:metadata:availability_proctor_sess:state',
                'reason' => 'privacy:metadata:availability_proctor_sess:reason',
                'timecreated' => 'privacy:metadata:availability_proctor_sess:timecreated',
                'timemodified' => 'privacy:metadata:availability_proctor_sess:timemodified',
                'timeactive' => 'privacy:metadata:availability_proctor_sess:timeactive',
                'timebound' => 'privacy:metadata:availability_proctor_sess:timebound',
                'timefinishing' => 'privacy:metadata:availability_proctor_sess:timefinishing',
                'timefinished' => 'privacy:metadata:availability_proctor_sess:timefinished',
                'timeabandoned' => 'privacy:metadata:availability_proctor_sess:timeabandoned',
                'videouploaded' => 'privacy:metadata:availability_proctor_sess:videouploaded',
                'timefinishsent' => 'privacy:metadata:availability_proctor_sess:timefinishsent',
                'conclusion' => 'privacy:metadata:availability_proctor_sess:conclusion',
                'score' => 'privacy:metadata:availability_proctor_sess:score',
                'comment' => 'privacy:metadata:availability_proctor_sess:comment',
                'threshold' => 'privacy:metadata:availability_proctor_sess:threshold',
                'reporturl' => 'privacy:metadata:availability_proctor_sess:reporturl',
                'archiveurl' => 'privacy:metadata:availability_proctor_sess:archiveurl',
                'resultwarnings' => 'privacy:metadata:availability_proctor_sess:resultwarnings',
                'warningtitles' => 'privacy:metadata:availability_proctor_sess:warningtitles',
                'sessionstart' => 'privacy:metadata:availability_proctor_sess:sessionstart',
                'sessionend' => 'privacy:metadata:availability_proctor_sess:sessionend',
                'timeresult' => 'privacy:metadata:availability_proctor_sess:timeresult',
            ],
            'privacy:metadata:availability_proctor_sess'
        );

        // Refusals recorded by the SDK access guard (session::record_denial()).
        $collection->add_database_table(
            session::TABLE_DENIED,
            [
                'attemptid' => 'privacy:metadata:availability_proctor_deny:attemptid',
                'quizid' => 'privacy:metadata:availability_proctor_deny:quizid',
                'userid' => 'privacy:metadata:availability_proctor_deny:userid',
                'sessionid' => 'privacy:metadata:availability_proctor_deny:sessionid',
                'sessionstate' => 'privacy:metadata:availability_proctor_deny:sessionstate',
                'reason' => 'privacy:metadata:availability_proctor_deny:reason',
                'script' => 'privacy:metadata:availability_proctor_deny:script',
                'timecreated' => 'privacy:metadata:availability_proctor_deny:timecreated',
            ],
            'privacy:metadata:availability_proctor_deny'
        );

        $collection->add_external_location_link(
            'proctor_service',
            [
                'userid'                  => 'privacy:metadata:proctor_service:userid',
                'firstname'               => 'privacy:metadata:proctor_service:firstname',
                'lastname'                => 'privacy:metadata:proctor_service:lastname',
                'middlename'              => 'privacy:metadata:proctor_service:middlename',
                'email'                   => 'privacy:metadata:proctor_service:email',
                'photo_url'               => 'privacy:metadata:proctor_service:photo_url',
                'language'                => 'privacy:metadata:proctor_service:language',
                'specialaccommodationsinfo' => 'privacy:metadata:proctor_service:specialaccommodationsinfo',
                'proctoremails'           => 'privacy:metadata:proctor_service:proctoremails',
                'sessionurl'              => 'privacy:metadata:proctor_service:sessionurl',
            ],
            'privacy:metadata:proctor_service'
        );

        return $collection;
    }

    /**
     * Get the list of users who have data within a context.
     *
     * @param userlist $userlist The userlist containing the list of users who have data in this context/plugin combination.
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();

        if (is_a($context, \context_module::class)) {
            $sql = "SELECT userid FROM {availability_proctor_entries} WHERE cmid = :cmid";
            $userlist->add_from_sql('userid', $sql, ['cmid' => $context->instanceid]);

            // NTG-185: the SDK tables key on quizid, not cmid, so the module has to be
            // resolved. The {modules} join is not decoration -- cm.instance is only
            // unique within a module type, so without it a quiz id would match an
            // assignment with the same instance id and attribute one activity's
            // students to another.
            //
            // Both tables, not just the sessions: a student can hold denial rows on a
            // quiz where no session row was ever created, since a refusal can happen
            // before the launch page runs. This list is what a "delete data for these
            // users in this context" request is built from, so a student missing from
            // it does not get their data erased.
            foreach ([session::TABLE, session::TABLE_DENIED] as $table) {
                $sql = "SELECT pd.userid
                          FROM {" . $table . "} pd
                          JOIN {quiz} q ON q.id = pd.quizid
                          JOIN {course_modules} cm ON cm.instance = q.id
                          JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                         WHERE cm.id = :cmid";

                $userlist->add_from_sql('userid', $sql, [
                    'modname' => 'quiz',
                    'cmid' => $context->instanceid,
                ]);
            }
        }

        if (is_a($context, \context_system::class)) {
            $sql = "SELECT userid FROM {availability_proctor_presets} WHERE type = 'user' AND userid IS NOT NULL";
            $userlist->add_from_sql('userid', $sql, []);
        }
    }

    /**
     * Get the list of contexts that contain user information for the specified user.
     *
     * @param   int           $userid       The user to search.
     * @return  contextlist   $contextlist  The list of contexts used in this plugin.
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;
        $contextlist = new contextlist();

        $sql = "SELECT c.id
                  FROM {context} c
                  JOIN {course_modules} cm ON cm.id = c.instanceid
                  JOIN {availability_proctor_entries} pe ON pe.cmid = cm.id
                 WHERE pe.userid = :userid AND contextlevel = :contextlevel
        ";

        $contextlist->add_from_sql($sql, ['userid' => $userid, 'contextlevel' => CONTEXT_MODULE]);

        // NTG-185: the SDK tables, keyed on quizid. Both of them, for the same reason
        // get_users_in_context() reads both -- a context missing from this list is a
        // context the export skips and the erasure never reaches.
        foreach ([session::TABLE, session::TABLE_DENIED] as $table) {
            $sql = "SELECT ctx.id
                      FROM {" . $table . "} pd
                      JOIN {quiz} q ON q.id = pd.quizid
                      JOIN {course_modules} cm ON cm.instance = q.id
                      JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                      JOIN {context} ctx ON ctx.instanceid = cm.id AND ctx.contextlevel = :contextlevel
                     WHERE pd.userid = :userid";

            $contextlist->add_from_sql($sql, [
                'modname' => 'quiz',
                'contextlevel' => CONTEXT_MODULE,
                'userid' => $userid,
            ]);
        }

        if ($DB->record_exists('availability_proctor_presets', ['userid' => $userid, 'type' => 'user'])) {
            $contextlist->add_system_context();
        }

        return $contextlist;
    }

    /**
     * Export all user data for the specified user, in the specified contexts, using the supplied exporter instance.
     *
     * @param approved_contextlist $contextlist The approved contexts to export information for.
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;

        $user = $contextlist->get_user();
        $userid = $user->id;

        [$contextsql, $contextparams] = $DB->get_in_or_equal($contextlist->get_contextids(), SQL_PARAMS_NAMED);
        $params = $contextparams;

        $sql = "SELECT
                    pe.*
                  FROM {context} c
                  JOIN {course_modules} cm ON cm.id = c.instanceid
                  JOIN {availability_proctor_entries} pe ON pe.cmid = cm.id
                 WHERE (
                    pe.userid = :userid AND
                    c.id {$contextsql}
                )
        ";

        $params['userid'] = $userid;
        $data = $DB->get_records_sql($sql, $params);

        foreach ($data as $entry) {
            $context = \context_module::instance($entry->cmid);

            $datetimes = ['timecreated', 'timemodified', 'timescheduled', 'sessionstart', 'sessionend'];
            foreach ($datetimes as $field) {
                if ($entry->{$field}) {
                    $entry->{$field} = transform::datetime($entry->{$field});
                }
            }

            // One sub-folder per entry: a learner can have several entries in the same activity.
            $subcontext = [get_string('privacy:path', 'availability_proctor'), (string) $entry->id];
            writer::with_context($context)->export_data($subcontext, $entry);
            // Any still-valid seamless-authentication key issued for this entry.
            \core_userkey\privacy\provider::export_userkeys($context, $subcontext, 'availability_proctor', $entry->id);
            // Any profile picture key issued for this entry. In a folder of its own: core writes
            // one key file per folder, so the entry's folder would lose the login keys above.
            $picturekeys = array_merge($subcontext, [get_string('privacy:path:picturekeys', 'availability_proctor')]);
            \core_userkey\privacy\provider::export_userkeys($context, $picturekeys, photo::KEY_SCRIPT_ENTRY, $entry->id);
        }

        // NTG-185: the SDK model's sessions and denials, exported per module context.
        //
        // Resolved through get_coursemodule_from_id() rather than the SQL join the two
        // lookup methods use: here the context is already known, so the cm gives
        // cm->instance directly and there is no ambiguity to guard against.
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_module) {
                continue;
            }

            $cm = get_coursemodule_from_id('quiz', $context->instanceid, 0, false, IGNORE_MISSING);
            if (!$cm) {
                continue;
            }

            $sessions = $DB->get_records(session::TABLE, [
                'quizid' => $cm->instance,
                'userid' => $userid,
            ], 'timecreated ASC');

            // Both tables, because both are declared in get_metadata() and both are
            // erased by all three deletion paths. Exporting only the sessions would
            // make the plugin claim to hold denial records, delete them on request,
            // and never show them to the person asking what is held about them.
            $denials = $DB->get_records(session::TABLE_DENIED, [
                'quizid' => $cm->instance,
                'userid' => $userid,
            ], 'timecreated ASC');

            if (!$sessions && !$denials) {
                continue;
            }

            $sessionexport = [];
            foreach ($sessions as $sessionrow) {
                // Built field by field rather than exporting the row, so that adding a
                // column to the table cannot start leaking it. Two are left out
                // deliberately:
                //
                // sessionkey is the JWT sessionId claim -- a live credential for the
                // Constructor side of the session, not information about the student.
                // Exporting it would hand a usable key to whoever receives the file.
                //
                // warningtitles holds translated labels for warning *types*, identical
                // for every student on the site. The Webapp export drops the equivalent
                // warningstitles column for the same reason.
                $sessionexport[] = [
                    'state' => $sessionrow->state,
                    'reason' => $sessionrow->reason,
                    'conclusion' => $sessionrow->conclusion,
                    'score' => $sessionrow->score,
                    'comment' => $sessionrow->comment,
                    'threshold' => $sessionrow->threshold,
                    'reporturl' => $sessionrow->reporturl,
                    'archiveurl' => $sessionrow->archiveurl,
                    'resultwarnings' => $sessionrow->resultwarnings,
                    'timecreated' => self::datetime($sessionrow->timecreated),
                    'timeactive' => self::datetime($sessionrow->timeactive),
                    'timebound' => self::datetime($sessionrow->timebound),
                    'timefinishing' => self::datetime($sessionrow->timefinishing),
                    'timefinished' => self::datetime($sessionrow->timefinished),
                    'timeabandoned' => self::datetime($sessionrow->timeabandoned),
                    'videouploaded' => self::datetime($sessionrow->videouploaded),
                    'sessionstart' => self::datetime($sessionrow->sessionstart),
                    'sessionend' => self::datetime($sessionrow->sessionend),
                ];
            }

            $denialexport = [];
            foreach ($denials as $denial) {
                // The reason and the script are the substance: they say what was refused
                // and where. Kept as the stored codes rather than prose, because those
                // are what a reviewer sees, so the subject sees the same value that was
                // recorded about them.
                $denialexport[] = [
                    'reason' => $denial->reason,
                    'script' => $denial->script,
                    'sessionstate' => $denial->sessionstate,
                    'timecreated' => self::datetime($denial->timecreated),
                ];
            }

            writer::with_context($context)->export_data(
                [get_string('privacy:path:sdk', 'availability_proctor')],
                (object) ['sessions' => $sessionexport, 'denials' => $denialexport]
            );

            // The keys issued for these sessions: the Secure Browser hand-off key and the
            // profile picture key. One folder per session and kind, because core writes
            // one key file per folder.
            foreach ($sessions as $sessionrow) {
                $sessionpath = [get_string('privacy:path:sdk', 'availability_proctor'), (string) $sessionrow->id];
                \core_userkey\privacy\provider::export_userkeys(
                    $context,
                    array_merge($sessionpath, [get_string('privacy:path:loginkeys', 'availability_proctor')]),
                    secure_browser::KEY_SCRIPT,
                    $sessionrow->id
                );
                \core_userkey\privacy\provider::export_userkeys(
                    $context,
                    array_merge($sessionpath, [get_string('privacy:path:picturekeys', 'availability_proctor')]),
                    photo::KEY_SCRIPT_SESSION,
                    $sessionrow->id
                );
            }
        }

        $systemcontext = \context_system::instance();
        if (in_array($systemcontext->id, $contextlist->get_contextids())) {
            $presets = $DB->get_records('availability_proctor_presets', ['userid' => $userid, 'type' => 'user']);
            foreach ($presets as $preset) {
                foreach (['timecreated', 'timemodified'] as $field) {
                    if ($preset->{$field}) {
                        $preset->{$field} = transform::datetime($preset->{$field});
                    }
                }
                writer::with_context($systemcontext)
                    ->export_data([get_string('privacy:path:presets', 'availability_proctor'), $preset->name], $preset);
            }
        }
    }

    /**
     * Delete all personal data for all users in the specified context.
     *
     * @param context $context Context to delete data from.
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;

        if ($context->contextlevel == CONTEXT_MODULE) {
            $entryids = $DB->get_fieldset_select('availability_proctor_entries', 'id', 'cmid = ?', [$context->instanceid]);
            common::revoke_entry_keys($entryids);
            $DB->delete_records('availability_proctor_entries', ['cmid' => $context->instanceid]);

            // NTG-185: the SDK tables, by quizid.
            $cm = get_coursemodule_from_id('quiz', $context->instanceid, 0, false, IGNORE_MISSING);
            if ($cm) {
                session::revoke_keys($DB->get_fieldset_select(session::TABLE, 'id', 'quizid = ?', [$cm->instance]));
                $DB->delete_records(session::TABLE, ['quizid' => $cm->instance]);
                $DB->delete_records(session::TABLE_DENIED, ['quizid' => $cm->instance]);
            }
        }

        if ($context->contextlevel == CONTEXT_SYSTEM) {
            $DB->delete_records('availability_proctor_presets', ['type' => 'user']);
        }
    }

    /**
     * Render a nullable timestamp for export.
     *
     * transform::datetime() renders 0 as a real date, so an unset timestamp would be
     * exported as 1970 -- a date the subject would read as a fact about their exam.
     * Empty string instead.
     *
     * @param int|null $timestamp The timestamp, or null/0 when unset.
     * @return string
     */
    protected static function datetime($timestamp): string {
        if (empty($timestamp)) {
            return '';
        }

        return transform::datetime($timestamp);
    }

    /**
     * Delete multiple users within a single context.
     *
     * @param approved_userlist $userlist The approved context and user information to delete information for.
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        global $DB;

        $context = $userlist->get_context();
        $userids = $userlist->get_userids();
        if (empty($userids)) {
            return;
        }
        [$userinsql, $userinparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);

        if ($context->contextlevel == CONTEXT_MODULE) {
            $params = array_merge(['cmid' => $context->instanceid], $userinparams);
            $select = "cmid = :cmid AND userid {$userinsql}";
            $entryids = $DB->get_fieldset_select('availability_proctor_entries', 'id', $select, $params);
            common::revoke_entry_keys($entryids);
            $DB->delete_records_select('availability_proctor_entries', "cmid = :cmid AND userid {$userinsql}", $params);

            // NTG-185: the SDK tables, by quizid.
            $cm = get_coursemodule_from_id('quiz', $context->instanceid, 0, false, IGNORE_MISSING);
            if ($cm) {
                $sdkparams = array_merge(['quizid' => $cm->instance], $userinparams);
                session::revoke_keys($DB->get_fieldset_select(
                    session::TABLE,
                    'id',
                    "quizid = :quizid AND userid {$userinsql}",
                    $sdkparams
                ));
                foreach ([session::TABLE, session::TABLE_DENIED] as $table) {
                    $DB->delete_records_select($table, "quizid = :quizid AND userid {$userinsql}", $sdkparams);
                }
            }
        }

        if ($context->contextlevel == CONTEXT_SYSTEM) {
            $DB->delete_records_select('availability_proctor_presets', "type = 'user' AND userid {$userinsql}", $userinparams);
        }
    }

    /**
     * Delete personal information for a specific user and context(s)
     *
     * @param approved_contextlist $contextlist list of context for deletetion
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        global $DB;
        $user = $contextlist->get_user();
        $userid = $user->id;
        foreach ($contextlist as $context) {
            if ($context->contextlevel == CONTEXT_MODULE) {
                $conditions = ['cmid' => $context->instanceid, 'userid' => $userid];
                $select = 'cmid = :cmid AND userid = :userid';
                $entryids = $DB->get_fieldset_select('availability_proctor_entries', 'id', $select, $conditions);
                common::revoke_entry_keys($entryids);
                $DB->delete_records('availability_proctor_entries', $conditions);

                // NTG-185: the SDK tables, by quizid.
                $cm = get_coursemodule_from_id('quiz', $context->instanceid, 0, false, IGNORE_MISSING);
                if ($cm) {
                    session::revoke_keys($DB->get_fieldset_select(
                        session::TABLE,
                        'id',
                        'quizid = :quizid AND userid = :userid',
                        ['quizid' => $cm->instance, 'userid' => $userid]
                    ));
                    foreach ([session::TABLE, session::TABLE_DENIED] as $table) {
                        $DB->delete_records($table, [
                            'quizid' => $cm->instance,
                            'userid' => $userid,
                        ]);
                    }
                }
            }

            if ($context->contextlevel == CONTEXT_SYSTEM) {
                $DB->delete_records('availability_proctor_presets', ['userid' => $userid, 'type' => 'user']);
            }
        }
    }
}
