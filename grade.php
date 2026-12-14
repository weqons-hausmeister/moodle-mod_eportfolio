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
 * Grading for mod_eportfolio.
 *
 * @package     mod_eportfolio
 * @copyright   2024 weQon UG <support@weqon.net>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/locallib.php');
require_once(__DIR__ . '/classes/forms/grade_form_feedback_text.php');
require_once(__DIR__ . '/classes/forms/grade_form_feedback_file.php');

// Course module id.
$id = optional_param('id', 0, PARAM_INT);
$eportid = required_param('eportid', PARAM_INT);

$cm = get_coursemodule_from_id('eportfolio', $id, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$moduleinstance = $DB->get_record('eportfolio', ['id' => $cm->instance], '*', MUST_EXIST);
$eport = $DB->get_record('local_eportfolio_share', ['id' => $eportid], '*', MUST_EXIST);

require_login($course, true, $cm);

$modulecontext = context_module::instance($cm->id);
require_capability('mod/eportfolio:view', $modulecontext);

$overviewurl = new moodle_url('/mod/eportfolio/view.php', ['id' => $cm->id]);

// The submission must have been shared for grading in exactly this activity.
if ($eport->shareoption !== 'grade' || (int) $eport->cmid !== (int) $cm->id || (int) $eport->courseid !== (int) $course->id) {
    redirect($overviewurl, get_string('error:submission:wrongactivity', 'mod_eportfolio'),
            null, \core\output\notification::NOTIFY_ERROR);
}

$isgrader = has_capability('mod/eportfolio:grade_eport', $modulecontext) || is_siteadmin();

// Without grading capability only the owner of the submission may see it.
if (!$isgrader && (int) $eport->usermodified !== (int) $USER->id) {
    throw new required_capability_exception($modulecontext, 'mod/eportfolio:grade_eport', 'nopermissions', '');
}

$gradeurl = new moodle_url('/mod/eportfolio/grade.php', ['id' => $cm->id, 'eportid' => $eport->id]);

$PAGE->set_url($gradeurl);
$PAGE->set_title(format_string($moduleinstance->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($modulecontext);

// Check if this course is marked as eportfolio course.
if (!mod_eportfolio_check_current_eportfolio_course($course->id)) {
    // This course is not marked as ePortfolio course.
    echo $OUTPUT->header();
    echo mod_eportfolio_render_noeportfolio_course($course);
    echo $OUTPUT->footer();
    die();
}

$fs = get_file_storage();
$file = $fs->get_file_by_id($eport->fileidcontext);

// Title of the submission: title of the share, title of the H5P content or file name.
$title = $eport->title;
if (empty($title)) {
    $title = mod_eportfolio_get_h5p_title($eport->fileidcontext);
}
if (empty($title) && $file) {
    $title = $file->get_filename();
}
$title = (string) $title;

// Check, if a grade exists.
$gradeexists = $DB->get_record('eportfolio_grade',
        ['userid' => $eport->usermodified, 'fileidcontext' => $eport->fileidcontext, 'cmid' => $cm->id], '*', IGNORE_MULTIPLE);

if ($isgrader) {

    $customdata = [
            'eportid' => $eport->id,
            'userid' => $eport->usermodified,
            'cmid' => $cm->id,
            'fileidcontext' => $eport->fileidcontext,
            'courseid' => $course->id,
    ];

    $setdata = [];

    if (!empty($gradeexists)) {
        $setdata['grade'] = $gradeexists->grade;
        if ($moduleinstance->feedbacktype == 0) {
            $setdata['feedbacktext'] = $gradeexists->feedbacktext;
        }
    }

    $filemanageropts = [];

    if ($moduleinstance->feedbacktype == 1) {
        $filemaxbytes = mod_eportfolio_get_upload_max_file_size();

        // ToDo: Make this configurable.
        $filemanageropts = [
                'subdirs' => 0,
                'maxbytes' => $filemaxbytes,
                'areamaxbytes' => $filemaxbytes,
                'maxfiles' => 1,
                'context' => $modulecontext,
                'accepted_types' => ['*'],
        ];

        $draftid = file_get_submitted_draft_itemid('feedbackfile');
        file_prepare_draft_area($draftid, $modulecontext->id, 'mod_eportfolio', 'feedbackfile',
                $eport->id, $filemanageropts);

        $setdata['feedbackfile'] = $draftid;

        $customdata['filemanageropts'] = $filemanageropts;
        $customdata['feedbackfile'] = $draftid;
        $mform = new grade_form_feedback_file($gradeurl->out(false), $customdata);
    } else {
        $mform = new grade_form_feedback_text($gradeurl->out(false), $customdata);
    }

    $mform->set_data($setdata);

    if ($mform->is_cancelled()) {
        redirect($overviewurl, get_string('grade:cancelled', 'mod_eportfolio'),
                null, \core\output\notification::NOTIFY_WARNING);
    } else if ($formdata = $mform->get_data()) {

        // Never trust the hidden form fields, they could point to another activity or user.
        $data = new stdClass();
        $data->shareid = $eport->id;
        $data->instance = $moduleinstance->id;
        $data->fileidcontext = $eport->fileidcontext;
        $data->courseid = $course->id;
        $data->cmid = $cm->id;
        $data->userid = $eport->usermodified;
        $data->graderid = $USER->id;
        $data->grade = (int) $formdata->grade;
        $data->usermodified = $USER->id;
        $data->feedbacktext = '';
        $data->feedbackfileid = 0;

        if ($moduleinstance->feedbacktype == 1) {
            file_save_draft_area_files($formdata->feedbackfile, $modulecontext->id, 'mod_eportfolio', 'feedbackfile',
                    $eport->id, $filemanageropts);

            $files = $fs->get_area_files($modulecontext->id, 'mod_eportfolio', 'feedbackfile',
                    $eport->id, 'id', false);

            $feedbackfile = reset($files);

            if ($feedbackfile) {
                $data->feedbackfileid = $feedbackfile->get_id();
            }
        } else {
            $data->feedbacktext = (string) $formdata->feedbacktext;
        }

        if (!empty($gradeexists)) {
            $data->id = $gradeexists->id;
            $data->timemodified = time();
            $success = $DB->update_record('eportfolio_grade', $data);
            $successstring = 'grade:update:success';
            $errorstring = 'grade:update:error';
        } else {
            $data->timecreated = time();
            $success = (bool) $DB->insert_record('eportfolio_grade', $data);
            $successstring = 'grade:insert:success';
            $errorstring = 'grade:insert:error';
        }

        if (!$success) {
            redirect($overviewurl, get_string($errorstring, 'mod_eportfolio'),
                    null, \core\output\notification::NOTIFY_ERROR);
        }

        // Send message to inform user about new or updated grade.
        $task = new \mod_eportfolio\task\send_messages();

        $taskdata = new stdClass();
        $taskdata->courseid = $data->courseid;
        $taskdata->cmid = $data->cmid;
        $taskdata->userfrom = $data->graderid;
        $taskdata->userto = $data->userid;
        $taskdata->filename = $title;
        $taskdata->fileid = $data->fileidcontext;

        $task->set_custom_data($taskdata);

        // Queue the task.
        \core\task\manager::queue_adhoc_task($task);

        $event = \mod_eportfolio\event\grading_updated::create([
                'objectid' => $moduleinstance->id,
                'context' => $modulecontext,
                'other' => [
                        'description' => get_string('event:eportfolio:updatedgrade', 'mod_eportfolio',
                                ['userid' => $USER->id, 'filename' => $title,
                                        'fileidcontext' => $eport->fileidcontext]),
                ],
        ]);
        $event->add_record_snapshot('course', $course);
        $event->add_record_snapshot('eportfolio', $moduleinstance);
        $event->trigger();

        if (!empty($formdata->saveandnext)) {
            // Continue with the next submission without grade, in the order of the overview.
            $navigation = mod_eportfolio_get_submission_navigation($cm, $eport->id);

            if ($navigation && $navigation->nextopenurl) {
                redirect(new moodle_url($navigation->nextopenurl), get_string($successstring, 'mod_eportfolio'),
                        null, \core\output\notification::NOTIFY_SUCCESS);
            }

            redirect($overviewurl, get_string('grade:allgraded', 'mod_eportfolio'),
                    null, \core\output\notification::NOTIFY_SUCCESS);
        }

        redirect($overviewurl, get_string($successstring, 'mod_eportfolio'),
                null, \core\output\notification::NOTIFY_SUCCESS);
    }

    $data = mod_eportfolio_export_submission_header($cm, $course, $eport, $title, !empty($gradeexists), true);
    $data['h5pplayer'] = mod_eportfolio_render_h5p_player($file, $modulecontext);
    $data['gradeform'] = $mform->render();

    $template = 'mod_eportfolio/grade_eportfolio';

} else {
    // The owner is viewing the grade of the own submission.
    $data = mod_eportfolio_export_submission_header($cm, $course, $eport, $title, !empty($gradeexists), false);
    $data['h5pplayer'] = mod_eportfolio_render_h5p_player($file, $modulecontext);
    $data['grade'] = '';
    $data['grader'] = '';
    $data['dategraded'] = '';
    $data['dategradediso'] = '';
    $data['gradetext'] = '';
    $data['gradefile'] = '';
    $data['gradefilename'] = '';

    if (!empty($gradeexists)) {
        $graders = mod_eportfolio_get_users([$gradeexists->graderid]);
        $grader = $graders[$gradeexists->graderid] ?? null;
        $timegraded = !empty($gradeexists->timemodified) ? $gradeexists->timemodified : $gradeexists->timecreated;

        $data['grade'] = get_string('grade:percent', 'mod_eportfolio', (int) $gradeexists->grade);
        $data['grader'] = $grader ? fullname($grader) : get_string('unknownuser');
        $data['dategraded'] = userdate($timegraded, get_string('strftimedatetimeshort', 'langconfig'));
        $data['dategradediso'] = mod_eportfolio_iso_date((int) $timegraded);

        // Check if we have feedback as comment or file.
        if ($moduleinstance->feedbacktype == 0) {
            if (trim((string) $gradeexists->feedbacktext) !== '') {
                $data['gradetext'] = format_text($gradeexists->feedbacktext, FORMAT_MOODLE, ['context' => $modulecontext]);
            }
        } else if ($moduleinstance->feedbacktype == 1) {
            $feedbackfile = mod_eportfolio_get_feedback_file($gradeexists->feedbackfileid, $modulecontext);
            if ($feedbackfile) {
                $data['gradefile'] = $feedbackfile->url;
                $data['gradefilename'] = $feedbackfile->filename;
            }
        }
    }

    $template = 'mod_eportfolio/view_eportfolio';
}

$event = \mod_eportfolio\event\grading_viewed::create([
        'objectid' => $moduleinstance->id,
        'context' => $modulecontext,
        'other' => [
                'description' => get_string('event:eportfolio:viewgrading', 'mod_eportfolio',
                        ['userid' => $USER->id, 'filename' => $title,
                                'fileidcontext' => $eport->fileidcontext]),
        ],
]);
$event->add_record_snapshot('course', $course);
$event->add_record_snapshot('eportfolio', $moduleinstance);
$event->trigger();

echo $OUTPUT->header();
echo $OUTPUT->render_from_template($template, $data);
echo $OUTPUT->footer();
