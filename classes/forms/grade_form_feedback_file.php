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
 * Grading form with feedback as file.
 *
 * @package     mod_eportfolio
 * @copyright   2025 weQon UG {@link https://weqon.net}
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/grade_form_base.php');
require_once($CFG->dirroot . "/mod/eportfolio/locallib.php");

/**
 * Viewing the grade form.
 */
class grade_form_feedback_file extends grade_form_base {

    /**
     * Building the form.
     *
     * @return void
     */
    public function definition() {

        $mform = $this->_form; // Don't forget the underscore!

        $customdata = $this->_customdata;

        $this->add_grade_elements();

        $mform->addElement('filemanager', 'feedbackfile', get_string('gradeform:feedbackfile', 'mod_eportfolio'), null,
                $customdata['filemanageropts']);
        $mform->setDefault('feedbackfile', $customdata['feedbackfile']);

        $this->add_grade_buttons();
    }

}
