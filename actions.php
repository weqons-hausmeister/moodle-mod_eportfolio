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
 * Used for all actions related to ePortfolio file.
 *
 * @package     mod_eportfolio
 * @copyright   2024 weQon UG <support@weqon.net>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/locallib.php');

$id = required_param('id', PARAM_INT);  // Course Module.
$eportid = required_param('eportid', PARAM_INT);  // ID eport.
$action = required_param('action', PARAM_ALPHA);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

$cm = get_coursemodule_from_id('eportfolio', $id, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$moduleinstance = $DB->get_record('eportfolio', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);

$modulecontext = context_module::instance($cm->id);

$redirecturl = new moodle_url('/mod/eportfolio/view.php', ['id' => $cm->id]);

if (!has_capability('mod/eportfolio:grade_eport', $modulecontext)) {
    redirect($redirecturl, get_string('error:missingcapability:actions', 'mod_eportfolio'),
            null, \core\output\notification::NOTIFY_ERROR);
}

require_sesskey();

$url = new moodle_url('/mod/eportfolio/actions.php', ['id' => $cm->id, 'eportid' => $eportid, 'action' => $action]);

// Set page layout.
$PAGE->set_url($url);
$PAGE->set_context($modulecontext);
$PAGE->set_title(format_string($moduleinstance->name));
$PAGE->set_heading(format_string($course->fullname));

if ($action === 'delete') {

    // First, get the record. It must have been shared for grading in exactly this activity.
    $eport = $DB->get_record('local_eportfolio_share', ['id' => $eportid]);

    if (empty($eport) || $eport->shareoption !== 'grade' || (int) $eport->cmid !== (int) $cm->id
            || (int) $eport->courseid !== (int) $course->id) {
        redirect($redirecturl, get_string('error:submission:wrongactivity', 'mod_eportfolio'),
                null, \core\output\notification::NOTIFY_ERROR);
    }

    if (!$confirm) {
        // Without JavaScript the link leads here: ask for confirmation first, the deletion is a POST request.
        $title = !empty($eport->title) ? $eport->title : mod_eportfolio_get_h5p_title($eport->fileidcontext);
        $users = mod_eportfolio_get_users([$eport->usermodified]);
        $name = isset($users[$eport->usermodified]) ? fullname($users[$eport->usermodified]) : get_string('unknownuser');

        $continueurl = new moodle_url('/mod/eportfolio/actions.php', ['id' => $cm->id, 'eportid' => $eport->id,
                'action' => 'delete', 'confirm' => 1, 'sesskey' => sesskey()]);
        $continue = new single_button($continueurl, get_string('overview:table:btn:delete', 'mod_eportfolio'), 'post',
                single_button::BUTTON_DANGER);

        // The confirmation box wraps the message in a paragraph, so the parts are blocks of inline elements.
        $message = html_writer::tag('strong', s(get_string('submissions:rowcontext', 'mod_eportfolio',
                        ['title' => $title, 'name' => $name])), ['class' => 'd-block mb-2']);
        $message .= html_writer::span(s(get_string('delete:checkconfirm', 'mod_eportfolio')), 'd-block mb-2');
        $message .= html_writer::span(s(get_string('overview:table:btn:delete:help', 'mod_eportfolio')), 'd-block');

        echo $OUTPUT->header();
        echo $OUTPUT->confirm($message, $continue, $redirecturl, [
                'confirmtitle' => get_string('delete:header', 'mod_eportfolio'),
                'headinglevel' => 2,
        ]);
        echo $OUTPUT->footer();
        die();
    }

    if (!data_submitted()) {
        // Only delete on a POST request (confirmation page or confirmation dialogue).
        redirect($redirecturl);
    }

    $fs = get_file_storage();
    $file = $fs->get_file_by_id($eport->fileidcontext);

    $filename = !empty($eport->title) ? $eport->title : ($file ? $file->get_filename() : '');

    // Delete the main file. If it is gone already, the grade and the share are removed anyway.
    if (!empty($file)) {

        // We use the pathnamehash to get the H5P file.
        $pathnamehash = $file->get_pathnamehash();

        $h5pfile = $DB->get_record('h5p', ['pathnamehash' => $pathnamehash]);

        // If H5P, delete it from the H5P table as well.
        // Note: H5P will create an entry when the file was viewed for the first time.
        if (!empty($h5pfile)) {
            $DB->delete_records('h5p', ['id' => $h5pfile->id]);
            // Also delete from files where context = 1, itemid = H5P id component core_h5p, filearea content.
            $fs->delete_area_files('1', 'core_h5p', 'content', $h5pfile->id);
        }

        // Finally delete the selected file.
        $file->delete();
    }

    // Delete the grade, if one exists.
    $DB->delete_records('eportfolio_grade',
            ['userid' => $eport->usermodified, 'fileidcontext' => $eport->fileidcontext, 'cmid' => $eport->cmid]);

    if ($DB->delete_records('local_eportfolio_share', ['id' => $eport->id])) {

        // Trigger event for withdrawing sharing of ePortfolio.
        $event = \mod_eportfolio\event\deleted_eportfolio::create([
                'objectid' => $eport->fileidcontext,
                'context' => $modulecontext,
                'other' => [
                        'description' => get_string('event:eportfolio:deleted', 'mod_eportfolio',
                                ['userid' => $USER->id, 'filename' => $filename,
                                        'fileidcontext' => $eport->fileidcontext]),
                ],
        ]);
        $event->add_record_snapshot('course', $course);
        $event->add_record_snapshot('eportfolio', $moduleinstance);
        $event->trigger();

        redirect($redirecturl, get_string('delete:success', 'mod_eportfolio'),
                null, \core\output\notification::NOTIFY_SUCCESS);
    }

    redirect($redirecturl, get_string('delete:error', 'mod_eportfolio'),
            null, \core\output\notification::NOTIFY_ERROR);
}

redirect($redirecturl);
