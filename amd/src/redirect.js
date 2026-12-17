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
 * Submits the hand-over form rendered by templates/redirect.mustache so the
 * learner is taken into the Constructor Proctor application. The form keeps a
 * visible button as a fallback and the submit is retried in case the first
 * attempt was blocked.
 *
 * @module     availability_proctor/redirect
 * @copyright  2019-2026 Maksim Burnin <maksim.burnin@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define([], function() {

    var FORM_ID = 'availability_proctor_redirect_form';

    /**
     * Submit the hand-over form if it is present.
     */
    var submitForm = function() {
        var form = document.getElementById(FORM_ID);
        if (!form) {
            return;
        }
        try {
            form.submit();
        } catch (e) {
            window.console.error('availability_proctor/redirect', e);
        }
    };

    return {
        /**
         * Submit now and retry after 5 and 10 seconds.
         */
        init: function() {
            submitForm();
            setTimeout(submitForm, 5000);
            setTimeout(submitForm, 10000);
        }
    };
});
