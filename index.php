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

require_once('../../../config.php');
require_once($CFG->libdir . "/formslib.php");
require_once($CFG->libdir . '/adminlib.php');

$context = context_system::instance();

require_login();
require_capability('availability/proctor:logaccess', $context);
if (has_capability('moodle/site:config', $context)) {
    // The admin tree (settings.php) only exists for site administrators: set the page up as the
    // registered report so that the admin navigation and breadcrumbs are shown.
    admin_externalpage_setup('availability_proctor_log', '', []);
}

global $PAGE;

$baseurl = '/availability/condition/proctor/index.php';

$action = optional_param('action', 'index', PARAM_ALPHA);
if (!in_array($action, ['index', 'show', 'renew'], true)) {
    $action = 'index';
}

if ($action == 'renew') {
    require_sesskey();
    $id = required_param('id', PARAM_INT);
    $force = optional_param('force', false, PARAM_BOOL);
    // Public v2.7 links do not carry a model and must remain Webapp actions.
    $model = optional_param('model', \availability_proctor\config::MODEL_WEBAPP, PARAM_ALPHA);

    if (!in_array($model, \availability_proctor\config::MODEL_OPTIONS, true)) {
        throw new \invalid_parameter_exception('Unknown proctoring model.');
    }

    // The same course scoping as the report list applies to both models, and it is
    // checked on the row of the model's own table before anything is changed.
    if ($model === \availability_proctor\config::MODEL_SDK) {
        $session = $DB->get_record(\availability_proctor\session::TABLE, ['id' => $id], '*', MUST_EXIST);
        \availability_proctor\log::require_session_access($session);

        try {
            $created = \availability_proctor\session::create_new_entry($id);
        } catch (\moodle_exception $e) {
            // The message may quote the proctoring service, so it is shown as plain text.
            redirect(
                'index.php',
                s($e->getMessage()),
                null,
                \core\output\notification::NOTIFY_ERROR
            );
        }
    } else {
        $entry = $DB->get_record('availability_proctor_entries', ['id' => $id], '*', MUST_EXIST);
        \availability_proctor\log::require_entry_access($entry);

        $created = \availability_proctor\common::reset_entry(['id' => $id], $force);
    }

    if ($created) {
        redirect(
            'index.php',
            get_string('new_entry_created', 'availability_proctor'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    } else {
        redirect(
            'index.php',
            get_string('entry_exist', 'availability_proctor'),
            null,
            \core\output\notification::NOTIFY_ERROR
        );
    }
}

$pagetitle = get_string('log_section', 'availability_proctor', get_string('pluginname', 'availability_proctor'));

if ($action == 'index') {
    $PAGE->set_url(new \moodle_url($baseurl));
    $PAGE->set_context($context);
    $PAGE->set_pagelayout('admin');
    $PAGE->set_title($pagetitle);
    $PAGE->set_heading($pagetitle);

    echo $OUTPUT->header();
    echo html_writer::start_div('availability-proctor-report');
    echo $OUTPUT->heading(get_string('report_heading', 'availability_proctor'));
    echo html_writer::tag(
        'p',
        get_string('report_intro', 'availability_proctor'),
        ['class' => 'availability-proctor-report-intro']
    );
    $filters = [
        'courseid'     => optional_param('courseid', null, PARAM_INT),
        'timefinish'   => optional_param('timefinish', null, PARAM_INT),
        'userquery'    => optional_param('userquery', null, PARAM_TEXT),
        'status'       => optional_param('status', null, PARAM_ALPHANUMEXT),
    ];

    // The filter form submits the day, month and year selectors (from[...] and to[...]),
    // as the public plugin always did; the sorting and paging links of the report carry
    // the same dates as fromdate / todate (YYYY-MM-DD). Both are accepted and validated.
    $datefilters = [
        'fromdate' => \availability_proctor\log::date_filter_value(
            optional_param('fromdate', '', PARAM_ALPHANUMEXT),
            optional_param_array('from', [], PARAM_INT)
        ),
        'todate' => \availability_proctor\log::date_filter_value(
            optional_param('todate', '', PARAM_ALPHANUMEXT),
            optional_param_array('to', [], PARAM_INT)
        ),
    ];
    foreach ($datefilters as $name => $value) {
        if ($value !== '') {
            $filters[$name] = $value;
        }
    }

    $page = optional_param('page', 0, PARAM_INT);
    $log = new \availability_proctor\log($filters, $page);
    $log->render_filter_form();
    $log->render_table();
    echo html_writer::end_div();
}

if ($action == 'show') {
    $id = required_param('id', PARAM_INT);
    // Old marketplace links predate SDK reports and therefore point to Webapp.
    // New links always carry the source so equal numeric ids cannot cross tables.
    $model = optional_param('model', \availability_proctor\config::MODEL_WEBAPP, PARAM_ALPHA);
    if (!in_array($model, \availability_proctor\config::MODEL_OPTIONS, true)) {
        throw new \invalid_parameter_exception('Unknown proctoring model.');
    }

    $url = new \moodle_url($baseurl, ['action' => $action, 'id' => $id, 'model' => $model]);
    $PAGE->set_url($url);
    $PAGE->set_context($context);
    $PAGE->set_pagelayout('admin');
    $PAGE->set_title($pagetitle);
    $PAGE->set_heading($pagetitle);
    if (!has_capability('moodle/site:config', $context)) {
        // Site administrators already get the report node from admin_externalpage_setup().
        $PAGE->navbar->add($pagetitle, new \moodle_url($baseurl));
    }

    echo $OUTPUT->header();
    echo html_writer::start_div('availability-proctor-report');
    echo $OUTPUT->heading(get_string('report_details_heading', 'availability_proctor'));

    // The details page checks that the current user may see this entry or session.
    $logdetails = new \availability_proctor\log_details($id, $url, $model);
    $logdetails->render();
    echo html_writer::end_div();
}


echo $OUTPUT->footer();
