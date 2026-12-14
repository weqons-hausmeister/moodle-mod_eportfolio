<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Prints an instance of mod_eportfolio.
 *
 * @package     mod_eportfolio
 * @copyright   2024 weQon UG <support@weqon.net>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once('locallib.php');

// Course module id.
$id = optional_param('id', 0, PARAM_INT);

// Activity instance id.
$e = optional_param('e', 0, PARAM_INT);

// Status filter (all, open, graded) and search text of the submissions overview.
$status = optional_param('status', '', PARAM_ALPHA);
$query = trim(optional_param('q', '', PARAM_TEXT));

if ($id) {
    $cm = get_coursemodule_from_id('eportfolio', $id, 0, false, MUST_EXIST);
    $course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
    $moduleinstance = $DB->get_record('eportfolio', ['id' => $cm->instance], '*', MUST_EXIST);
} else {
    $moduleinstance = $DB->get_record('eportfolio', ['id' => $e], '*', MUST_EXIST);
    $course = $DB->get_record('course', ['id' => $moduleinstance->course], '*', MUST_EXIST);
    $cm = get_coursemodule_from_instance('eportfolio', $moduleinstance->id, $course->id, false, MUST_EXIST);
}

require_login($course, true, $cm);
$modulecontext = context_module::instance($cm->id);
require_capability('mod/eportfolio:view', $modulecontext);

$params = [
        'id' => $cm->id,
];

if ($status !== '') {
    $params['status'] = $status;
}

if ($query !== '') {
    $params['q'] = $query;
}

$url = new moodle_url('/mod/eportfolio/view.php', $params);

$event = \mod_eportfolio\event\course_module_viewed::create([
        'objectid' => $moduleinstance->id,
        'context' => $modulecontext,
]);
$event->add_record_snapshot('course', $course);
$event->add_record_snapshot('eportfolio', $moduleinstance);
$event->trigger();

$PAGE->set_url($url);
$PAGE->set_title(format_string($moduleinstance->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($modulecontext);

$iseportfoliocourse = mod_eportfolio_check_current_eportfolio_course($course->id);

if ($iseportfoliocourse && has_capability('mod/eportfolio:grade_eport', $modulecontext)) {
    // Search, filter, sorting and the confirmation for "Allow new submission" without page reload.
    $PAGE->requires->js_call_amd('mod_eportfolio/submissions', 'init', ['[data-region="epf-submissions"]']);
}

echo $OUTPUT->header();

if ($iseportfoliocourse) {
    // Submissions table for graders, the own submissions for everybody else.
    echo mod_eportfolio_render_overview($cm, $course, $status, $query);
} else {
    // This course is not marked as ePortfolio course.
    echo mod_eportfolio_render_noeportfolio_course($course);
}

echo $OUTPUT->footer();
