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
 * Locallib eportfolio
 *
 * @package mod_eportfolio
 * @copyright 2024 weQon UG {@link https://weqon.net}
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/** Status filter: all submissions. */
const MOD_EPORTFOLIO_FILTER_ALL = 'all';

/** Status filter: submissions without grade. */
const MOD_EPORTFOLIO_FILTER_OPEN = 'open';

/** Status filter: graded submissions. */
const MOD_EPORTFOLIO_FILTER_GRADED = 'graded';

/**
 * Check, if the current course is marked as ePortfolio course.
 *
 * @param int $courseid
 * @return bool
 */
function mod_eportfolio_check_current_eportfolio_course($courseid) {
    global $DB;

    // Check, if the current course is marked as ePortfolio course.
    $sql = "SELECT cd.*
        FROM {customfield_data} cd
        JOIN {customfield_field} cf ON cf.id = cd.fieldid
        WHERE cf.shortname = :shortname AND cd.instanceid = :instanceid";

    $params = [
            'shortname' => 'eportfolio_course',
            'instanceid' => (int) $courseid,
    ];

    $customfielddata = $DB->get_record_sql($sql, $params);

    if (empty($customfielddata) || !$customfielddata->intvalue) {
        return false;
    } else {
        return true;
    }
}

/**
 * Print the overview of the activity.
 *
 * Kept for backwards compatibility, the sort and paging parameters are not used anymore:
 * all submissions are listed at once and sorted by name. Use mod_eportfolio_render_overview() instead.
 *
 * @param int $courseid
 * @param int $cmid
 * @param string $url Not used anymore.
 * @param string $tsort Not used anymore.
 * @param int $tdir Not used anymore.
 * @param int $page Not used anymore.
 * @param int $perpage Not used anymore.
 * @return void
 */
function mod_eportfolio_render_overview_table($courseid, $cmid, $url, $tsort = null, $tdir = null, $page = null, $perpage = null) {
    $cm = get_coursemodule_from_id('eportfolio', $cmid, $courseid, false, MUST_EXIST);
    echo mod_eportfolio_render_overview($cm, get_course($courseid));
}

/**
 * Render the overview of the activity: the submissions table for graders, the own submissions for everybody else.
 *
 * @param stdClass|cm_info $cm Course module.
 * @param stdClass $course
 * @param string $status Status filter for graders (all, open, graded), empty for the default.
 * @param string $query Search text for graders.
 * @return string HTML
 */
function mod_eportfolio_render_overview($cm, $course, string $status = '', string $query = ''): string {
    global $OUTPUT, $USER;

    $context = context_module::instance($cm->id);

    if (has_capability('mod/eportfolio:grade_eport', $context)) {
        $submissions = mod_eportfolio_get_submissions($course->id, $cm->id);

        if (empty($submissions)) {
            return $OUTPUT->render_from_template('local_eportfolio/empty_state', [
                    'iconkey' => 'i/grades',
                    'iconcomponent' => 'core',
                    'heading' => get_string('submissions:empty:heading', 'mod_eportfolio'),
                    'text' => get_string('submissions:empty:text', 'mod_eportfolio'),
            ]);
        }

        $data = mod_eportfolio_export_submissions($cm, $course, $submissions, $status, $query);
        return $OUTPUT->render_from_template('mod_eportfolio/submissions', $data);
    }

    $submissions = mod_eportfolio_get_submissions($course->id, $cm->id, $USER->id);

    if (empty($submissions)) {
        return $OUTPUT->render_from_template('local_eportfolio/empty_state', [
                'iconkey' => 'i/grades',
                'iconcomponent' => 'core',
                'heading' => get_string('mysubmission:empty:heading', 'mod_eportfolio'),
                'text' => get_string('mysubmission:empty:text', 'mod_eportfolio'),
                'hasactions' => true,
                'actions' => [
                        [
                                'url' => (new moodle_url('/local/eportfolio/index.php'))->out(false),
                                'label' => get_string('mysubmission:empty:action', 'mod_eportfolio'),
                                'primary' => true,
                        ],
                ],
        ]);
    }

    $data = mod_eportfolio_export_my_submissions($cm, $submissions);
    return $OUTPUT->render_from_template('mod_eportfolio/my_submission', $data);
}

/**
 * Render the notice for activities in courses that are not marked as ePortfolio course.
 *
 * Users who can edit the course get a link to the course settings, everybody else a neutral notice.
 *
 * @param stdClass $course
 * @return string HTML
 */
function mod_eportfolio_render_noeportfolio_course($course): string {
    global $OUTPUT;

    if (has_capability('moodle/course:update', context_course::instance($course->id))) {
        return $OUTPUT->render_from_template('local_eportfolio/empty_state', [
                'iconkey' => 'i/settings',
                'iconcomponent' => 'core',
                'heading' => get_string('noeportfoliocourse:heading', 'mod_eportfolio'),
                'text' => get_string('noeportfoliocourse:text', 'mod_eportfolio'),
                'hasactions' => true,
                'actions' => [
                        [
                                'url' => (new moodle_url('/course/edit.php', ['id' => $course->id]))->out(false),
                                'label' => get_string('noeportfoliocourse:action', 'mod_eportfolio'),
                                'primary' => true,
                        ],
                ],
        ]);
    }

    return $OUTPUT->render_from_template('local_eportfolio/empty_state', [
            'iconkey' => 'i/grades',
            'iconcomponent' => 'core',
            'heading' => get_string('noeportfoliocourse:student:heading', 'mod_eportfolio'),
            'text' => get_string('noeportfoliocourse:student:text', 'mod_eportfolio'),
    ]);
}

/**
 * Get ePortfolios shared for grading in an activity.
 *
 * Each entry contains the share (eportid, title, fileidcontext, usermodified, userfullname, courseid, timecreated)
 * and the grade, if one exists (graded, gradeid, gradevalue, grade as "80%", feedbacktext, feedbackfileid, graderid,
 * timegraded).
 *
 * @param int $courseid
 * @param int $cmid
 * @param int $userid Only the entries of this user, 0 or null for all users.
 * @param string $tsort Sort column: title, userfullname or sharestart. Null keeps the order of sharing.
 * @param int $tdir Sort direction: 3 = descending, 4 = ascending.
 * @param int $page Page (starting at 0), only used together with $perpage.
 * @param int $perpage Entries per page, 0 or null for all entries.
 * @return array
 */
function mod_eportfolio_get_eportfolios($courseid, $cmid, $userid = null, $tsort = null, $tdir = null, $page = null,
        $perpage = null) {
    global $DB;

    $sql = "SELECT es.id, es.title, es.fileidcontext, es.usermodified, es.courseid, es.cmid, es.timecreated,
                   eg.id AS gradeid, eg.grade, eg.feedbacktext, eg.feedbackfileid, eg.graderid,
                   eg.timecreated AS gradetimecreated, eg.timemodified AS gradetimemodified
              FROM {local_eportfolio_share} es
         LEFT JOIN {eportfolio_grade} eg
                   ON eg.fileidcontext = es.fileidcontext AND eg.cmid = es.cmid AND eg.userid = es.usermodified
         LEFT JOIN {user} u ON u.id = es.usermodified
             WHERE es.shareoption = :esshareoption AND es.courseid = :escourseid AND es.cmid = :escmid";

    $params = [
            'esshareoption' => 'grade', // It's always grade at this point.
            'escourseid' => (int) $courseid,
            'escmid' => (int) $cmid,
    ];

    // If user ID is set, we assume the user is accessing the page.
    if (!empty($userid)) {
        $sql .= " AND es.usermodified = :esusermodified";
        $params['esusermodified'] = (int) $userid;
    }

    $direction = mod_eportfolio_get_sort_order($tdir);

    if ($tsort === 'title') {
        $sql .= " ORDER BY es.title $direction, es.id ASC";
    } else if ($tsort === 'userfullname') {
        $sql .= " ORDER BY u.lastname $direction, u.firstname $direction, es.id ASC";
    } else if ($tsort === 'sharestart') {
        $sql .= " ORDER BY es.timecreated $direction, es.id ASC";
    } else {
        $sql .= " ORDER BY es.timecreated ASC, es.id ASC";
    }

    $limitfrom = 0;
    $limitnum = 0;
    if (!empty($perpage)) {
        $limitfrom = max(0, (int) $page) * (int) $perpage;
        $limitnum = (int) $perpage;
    }

    $rs = $DB->get_recordset_sql($sql, $params, $limitfrom, $limitnum);

    $records = [];
    foreach ($rs as $es) {
        // There should only be one grade per submission. If there are more, the first one wins.
        if (!isset($records[$es->id])) {
            $records[$es->id] = $es;
        }
    }
    $rs->close();

    $users = mod_eportfolio_get_users(array_merge(array_column($records, 'usermodified'), array_column($records, 'graderid')));

    $sharedeportfolios = [];

    foreach ($records as $es) {

        $eport = new stdClass();

        $user = $users[$es->usermodified] ?? null;
        $graded = !empty($es->gradeid);

        $eport->eportid = $es->id;
        $eport->title = (!empty($es->title)) ? $es->title : mod_eportfolio_get_h5p_title($es->fileidcontext);
        $eport->fileidcontext = $es->fileidcontext;
        $eport->usermodified = $es->usermodified;
        $eport->user = $user;
        $eport->userfullname = $user ? fullname($user) : get_string('unknownuser');
        $eport->courseid = $es->courseid;
        $eport->cmid = $es->cmid;
        $eport->timecreated = $es->timecreated;
        $eport->graded = $graded;
        $eport->gradeid = $graded ? (int) $es->gradeid : 0;
        $eport->gradevalue = $graded ? (int) $es->grade : null;
        $eport->grade = $graded ? (int) $es->grade . '%' : '';
        $eport->feedbacktext = $graded ? (string) $es->feedbacktext : '';
        $eport->feedbackfileid = $graded ? (int) $es->feedbackfileid : 0;
        $eport->graderid = $graded ? (int) $es->graderid : 0;
        $eport->grader = ($graded && isset($users[$es->graderid])) ? $users[$es->graderid] : null;
        $eport->timegraded = 0;
        if ($graded) {
            $eport->timegraded = !empty($es->gradetimemodified) ? (int) $es->gradetimemodified : (int) $es->gradetimecreated;
        }

        $sharedeportfolios[] = $eport;
    }

    return $sharedeportfolios;
}

/**
 * Get the submissions of an activity in the order of the overview (by name of the participant, then title).
 *
 * @param int $courseid
 * @param int $cmid
 * @param int $userid Only the submissions of this user, 0 for all users.
 * @return array List of entries as returned by mod_eportfolio_get_eportfolios().
 */
function mod_eportfolio_get_submissions(int $courseid, int $cmid, int $userid = 0): array {
    $submissions = mod_eportfolio_get_eportfolios($courseid, $cmid, $userid);

    foreach ($submissions as $submission) {
        $submission->sortkey = $submission->userfullname . "\x01" . $submission->title . "\x01" . $submission->eportid;
    }
    core_collator::asort_objects_by_property($submissions, 'sortkey', core_collator::SORT_NATURAL);

    return array_values($submissions);
}

/**
 * Get the users with the fields needed for the name and the user picture.
 *
 * @param array $userids
 * @return array User records indexed by id.
 */
function mod_eportfolio_get_users(array $userids): array {
    global $DB;

    $userids = array_unique(array_filter(array_map('intval', $userids)));
    if (empty($userids)) {
        return [];
    }

    $fields = \core_user\fields::for_userpic()->get_required_fields();

    return $DB->get_records_list('user', 'id', $userids, '', implode(',', $fields));
}

/**
 * Get the previous and next submission of an activity, in the order of the overview.
 *
 * @param stdClass|cm_info $cm Course module.
 * @param int $shareid ID of the current submission (local_eportfolio_share).
 * @return stdClass|null Object with position, total, previd, nextid, prevurl, nexturl, nextopenid and nextopenurl
 *         (IDs are 0 and URLs empty, if there is none), null if the submission is not part of the activity.
 */
function mod_eportfolio_get_submission_navigation($cm, $shareid) {
    $submissions = mod_eportfolio_get_submissions($cm->course, $cm->id);
    $ids = array_map('intval', array_column($submissions, 'eportid'));

    $index = array_search((int) $shareid, $ids, true);
    if ($index === false) {
        return null;
    }

    $total = count($submissions);

    $nav = new stdClass();
    $nav->position = $index + 1;
    $nav->total = $total;
    $nav->previd = $index > 0 ? $ids[$index - 1] : 0;
    $nav->nextid = $index < $total - 1 ? $ids[$index + 1] : 0;

    // Next submission without grade: search after the current one, then from the start.
    $nav->nextopenid = 0;
    for ($i = 1; $i < $total; $i++) {
        $candidate = $submissions[($index + $i) % $total];
        if (!$candidate->graded) {
            $nav->nextopenid = (int) $candidate->eportid;
            break;
        }
    }

    foreach (['prev', 'next', 'nextopen'] as $key) {
        $id = $nav->{$key . 'id'};
        $nav->{$key . 'url'} = '';
        if ($id) {
            $nav->{$key . 'url'} = (new moodle_url('/mod/eportfolio/grade.php', ['id' => $cm->id, 'eportid' => $id]))->out(false);
        }
    }

    return $nav;
}

/**
 * Normalise the status filter of the overview.
 *
 * @param string $status Requested status, empty for the default.
 * @param int $opencount Number of submissions without grade.
 * @return string all, open or graded. Default is open, if there are open submissions, otherwise all.
 */
function mod_eportfolio_get_status_filter(string $status, int $opencount): string {
    $valid = [MOD_EPORTFOLIO_FILTER_ALL, MOD_EPORTFOLIO_FILTER_OPEN, MOD_EPORTFOLIO_FILTER_GRADED];
    if (in_array($status, $valid, true)) {
        return $status;
    }
    return $opencount > 0 ? MOD_EPORTFOLIO_FILTER_OPEN : MOD_EPORTFOLIO_FILTER_ALL;
}

/**
 * Check, if a submission matches the status filter and the search text of the overview.
 *
 * @param stdClass $submission Entry as returned by mod_eportfolio_get_eportfolios().
 * @param string $status all, open or graded.
 * @param string $query Search text, matched case-insensitive against name and title.
 * @return bool
 */
function mod_eportfolio_submission_matches($submission, string $status, string $query): bool {
    if ($status === MOD_EPORTFOLIO_FILTER_OPEN && $submission->graded) {
        return false;
    }
    if ($status === MOD_EPORTFOLIO_FILTER_GRADED && !$submission->graded) {
        return false;
    }
    $query = core_text::strtolower(trim($query));
    if ($query === '') {
        return true;
    }
    $haystack = core_text::strtolower($submission->userfullname . ' ' . $submission->title);
    return core_text::strpos($haystack, $query) !== false;
}

/**
 * Format a timestamp for the attribute datetime of the HTML element time.
 *
 * @param int $timestamp
 * @return string
 */
function mod_eportfolio_iso_date(int $timestamp): string {
    return gmdate('Y-m-d\TH:i:s\Z', $timestamp);
}

/**
 * Export the submissions table of the graders for the template mod_eportfolio/submissions.
 *
 * @param stdClass|cm_info $cm Course module.
 * @param stdClass $course
 * @param array $submissions As returned by mod_eportfolio_get_submissions().
 * @param string $status Requested status filter.
 * @param string $query Search text.
 * @return array Template context.
 */
function mod_eportfolio_export_submissions($cm, $course, array $submissions, string $status, string $query): array {
    global $OUTPUT;

    $total = count($submissions);
    $gradedcount = count(array_filter($submissions, function($submission) {
        return $submission->graded;
    }));
    $opencount = $total - $gradedcount;

    $status = mod_eportfolio_get_status_filter($status, $opencount);
    $query = trim($query);

    $rows = [];
    $shown = 0;
    $dateformat = get_string('strftimedatefullshort', 'langconfig');

    foreach ($submissions as $submission) {
        $matches = mod_eportfolio_submission_matches($submission, $status, $query);
        if ($matches) {
            $shown++;
        }

        $rowcontext = get_string('submissions:rowcontext', 'mod_eportfolio',
                ['title' => $submission->title, 'name' => $submission->userfullname]);

        $deleteurl = new moodle_url('/mod/eportfolio/actions.php', ['id' => $cm->id, 'eportid' => $submission->eportid,
                'action' => 'delete', 'sesskey' => sesskey()]);

        $rows[] = [
                'eportid' => $submission->eportid,
                'hidden' => !$matches,
                'status' => $submission->graded ? MOD_EPORTFOLIO_FILTER_GRADED : MOD_EPORTFOLIO_FILTER_OPEN,
                'isgraded' => $submission->graded,
                'search' => core_text::strtolower($submission->userfullname . ' ' . $submission->title),
                'userpicture' => $submission->user ? $OUTPUT->user_picture($submission->user,
                        ['size' => 35, 'courseid' => $course->id, 'link' => false, 'alttext' => false]) : '',
                'fullname' => $submission->userfullname,
                'title' => $submission->title,
                'timecreated' => (int) $submission->timecreated,
                'timeiso' => mod_eportfolio_iso_date((int) $submission->timecreated),
                'timeformatted' => userdate($submission->timecreated, $dateformat),
                'gradevalue' => $submission->graded ? $submission->gradevalue : -1,
                'gradeformatted' => $submission->graded ? get_string('grade:percent', 'mod_eportfolio',
                        $submission->gradevalue) : '',
                'hasfeedback' => $submission->graded && (trim($submission->feedbacktext) !== '' ||
                        !empty($submission->feedbackfileid)),
                'gradeurl' => (new moodle_url('/mod/eportfolio/grade.php', ['id' => $cm->id,
                        'eportid' => $submission->eportid]))->out(false),
                'deleteurl' => $deleteurl->out(false),
                'rowcontext' => $rowcontext,
                'moreactionslabel' => get_string('submissions:moreactions', 'mod_eportfolio', $rowcontext),
        ];
    }

    $filters = [];
    $counts = [
            MOD_EPORTFOLIO_FILTER_ALL => $total,
            MOD_EPORTFOLIO_FILTER_OPEN => $opencount,
            MOD_EPORTFOLIO_FILTER_GRADED => $gradedcount,
    ];
    foreach ($counts as $value => $count) {
        $filters[] = [
                'value' => $value,
                'label' => get_string('submissions:filter:' . $value, 'mod_eportfolio', $count),
                'checked' => $value === $status,
        ];
    }

    $resetparams = ['id' => $cm->id, 'status' => MOD_EPORTFOLIO_FILTER_ALL];

    return [
            'cmid' => $cm->id,
            'formaction' => (new moodle_url('/mod/eportfolio/view.php'))->out(false),
            'query' => $query,
            'status' => $status,
            'total' => $total,
            'gradedcount' => $gradedcount,
            'percent' => $total ? (int) round($gradedcount / $total * 100) : 0,
            'progresstext' => get_string('submissions:progress', 'mod_eportfolio',
                    ['graded' => $gradedcount, 'total' => $total]),
            'filters' => $filters,
            'shown' => $shown,
            'resultinfo' => get_string('submissions:resultinfo', 'mod_eportfolio', ['shown' => $shown, 'total' => $total]),
            'noresults' => $shown === 0,
            'rows' => $rows,
            'noresultsstate' => [
                    'iconkey' => 'a/search',
                    'iconcomponent' => 'core',
                    'heading' => get_string('submissions:noresults:heading', 'mod_eportfolio'),
                    'text' => get_string('submissions:noresults:text', 'mod_eportfolio'),
                    'h3' => true,
                    'resetfilter' => true,
                    'hasactions' => true,
                    'actions' => [
                            [
                                    'url' => (new moodle_url('/mod/eportfolio/view.php', $resetparams))->out(false),
                                    'label' => get_string('submissions:filter:reset', 'mod_eportfolio'),
                                    'primary' => false,
                            ],
                    ],
            ],
    ];
}

/**
 * Export the own submissions of a participant for the template mod_eportfolio/my_submission.
 *
 * @param stdClass|cm_info $cm Course module.
 * @param array $submissions As returned by mod_eportfolio_get_submissions().
 * @return array Template context.
 */
function mod_eportfolio_export_my_submissions($cm, array $submissions): array {
    global $DB;

    $context = context_module::instance($cm->id);
    $feedbacktype = (int) $DB->get_field('eportfolio', 'feedbacktype', ['id' => $cm->instance]);
    $dateformat = get_string('strftimedatefullshort', 'langconfig');
    $datetimeformat = get_string('strftimedatetimeshort', 'langconfig');

    $list = [];
    foreach ($submissions as $submission) {
        $entry = [
                'title' => $submission->title,
                'isgraded' => $submission->graded,
                'timeiso' => mod_eportfolio_iso_date((int) $submission->timecreated),
                'timeformatted' => userdate($submission->timecreated, $dateformat),
                'viewurl' => (new moodle_url('/mod/eportfolio/grade.php', ['id' => $cm->id,
                        'eportid' => $submission->eportid]))->out(false),
                'gradeformatted' => '',
                'gradername' => '',
                'gradediso' => '',
                'gradedformatted' => '',
                'feedback' => '',
                'feedbackfileurl' => '',
                'feedbackfilename' => '',
        ];

        if ($submission->graded) {
            $entry['gradeformatted'] = get_string('grade:percent', 'mod_eportfolio', $submission->gradevalue);
            $entry['gradername'] = $submission->grader ? fullname($submission->grader) : get_string('unknownuser');
            if ($submission->timegraded) {
                $entry['gradediso'] = mod_eportfolio_iso_date($submission->timegraded);
                $entry['gradedformatted'] = userdate($submission->timegraded, $datetimeformat);
            }

            if ($feedbacktype === 0 && trim($submission->feedbacktext) !== '') {
                $entry['feedback'] = format_text($submission->feedbacktext, FORMAT_MOODLE, ['context' => $context]);
            } else if ($feedbacktype === 1 && !empty($submission->feedbackfileid)) {
                $file = mod_eportfolio_get_feedback_file($submission->feedbackfileid, $context);
                if ($file) {
                    $entry['feedbackfileurl'] = $file->url;
                    $entry['feedbackfilename'] = $file->filename;
                }
            }
        }

        $list[] = $entry;
    }

    return [
            'submissions' => $list,
    ];
}

/**
 * Export the head of the grading page for the template mod_eportfolio/submission_header.
 *
 * @param stdClass|cm_info $cm Course module.
 * @param stdClass $course
 * @param stdClass $eport Record of local_eportfolio_share.
 * @param string $title Title of the submission.
 * @param bool $graded True, if the submission has a grade.
 * @param bool $withnavigation True, to add the links to the previous and next submission (graders only).
 * @return array Template context.
 */
function mod_eportfolio_export_submission_header($cm, $course, $eport, string $title, bool $graded,
        bool $withnavigation): array {
    global $OUTPUT;

    $users = mod_eportfolio_get_users([$eport->usermodified]);
    $user = $users[$eport->usermodified] ?? null;

    $data = [
            'backurl' => (new moodle_url('/mod/eportfolio/view.php', ['id' => $cm->id]))->out(false),
            'userpicture' => $user ? $OUTPUT->user_picture($user,
                    ['size' => 35, 'courseid' => $course->id, 'link' => false, 'alttext' => false]) : '',
            'userfullname' => $user ? fullname($user) : get_string('unknownuser'),
            'timeiso' => mod_eportfolio_iso_date((int) $eport->timecreated),
            'timeformatted' => userdate($eport->timecreated, get_string('strftimedatefullshort', 'langconfig')),
            'isgraded' => $graded,
            'title' => $title,
            'navigation' => false,
    ];

    if ($withnavigation) {
        $nav = mod_eportfolio_get_submission_navigation($cm, $eport->id);
        if ($nav && $nav->total > 1) {
            $data['navigation'] = [
                    'prevurl' => $nav->prevurl,
                    'nexturl' => $nav->nexturl,
                    'positiontext' => get_string('grading:position', 'mod_eportfolio',
                            ['position' => $nav->position, 'total' => $nav->total]),
            ];
        }
    }

    return $data;
}

/**
 * Get the URL and name of a feedback file.
 *
 * @param int $fileid
 * @param context_module $context The feedback file must belong to this context.
 * @return stdClass|null Object with url and filename, null if the file does not exist (anymore).
 */
function mod_eportfolio_get_feedback_file($fileid, context_module $context) {
    if (empty($fileid)) {
        return null;
    }

    $file = get_file_storage()->get_file_by_id($fileid);

    if (!$file || $file->is_directory() || $file->get_component() !== 'mod_eportfolio'
            || $file->get_filearea() !== 'feedbackfile' || (int) $file->get_contextid() !== (int) $context->id) {
        return null;
    }

    $url = moodle_url::make_pluginfile_url($file->get_contextid(), $file->get_component(), $file->get_filearea(),
            $file->get_itemid(), $file->get_filepath(), $file->get_filename(), false);

    return (object) [
            'url' => $url->out(false),
            'filename' => $file->get_filename(),
    ];
}

/**
 * Render the H5P player of a submission.
 *
 * @param stored_file|false $file
 * @param context_module $context
 * @return string HTML, empty if the file does not exist (anymore).
 */
function mod_eportfolio_render_h5p_player($file, context_module $context): string {
    if (!$file) {
        return '';
    }

    // Convert display options to a valid object.
    $factory = new \core_h5p\factory();
    $config = \core_h5p\helper::decode_display_options($factory->get_core(), $context->id);

    $fileurl = moodle_url::make_pluginfile_url($file->get_contextid(), $file->get_component(),
            $file->get_filearea(), $file->get_itemid(), $file->get_filepath(),
            $file->get_filename(), false);

    return \core_h5p\player::display($fileurl, $config, false, 'mod_eportfolio', false);
}

/**
 *  Output content based on set sort order.
 *
 * @param int $sortorder
 * @return string
 */
function mod_eportfolio_get_sort_order($sortorder) {
    switch ($sortorder) {
        case '3':
            return 'DESC';
        case '4':
            return 'ASC';
        default:
            return 'ASC';
    }
}

/**
 * Get the H5P file title.
 *
 * @param int $fileidcontext
 * @return string The title, an empty string if the file or the H5P content does not exist or has no title.
 */
function mod_eportfolio_get_h5p_title($fileidcontext) {
    global $DB;

    $file = get_file_storage()->get_file_by_id($fileidcontext);
    if (!$file) {
        return '';
    }

    $h5pfile = $DB->get_record('h5p', ['pathnamehash' => $file->get_pathnamehash()]);

    if ($h5pfile) {
        $jsondecode = json_decode($h5pfile->jsoncontent);

        if (!empty($jsondecode->metadata->title)) {
            return (string) $jsondecode->metadata->title;
        }
        if (!empty($jsondecode->title)) {
            return (string) $jsondecode->title;
        }
    }

    return '';
}

/**
 * Get the upload max file size.
 *
 * @return int
 */
function mod_eportfolio_get_upload_max_file_size() {
    global $CFG;

    $config = get_config('mod_eportfolio');

    if ($config->maxbytes != 0) {
        // Check, if plugin has an upload limit set.
        $filemaxbytes = $config->maxbytes;
    } else if ($CFG->maxbytes == 0) {
        // In case global setting is set to default.
        $filemaxbytes = get_max_upload_file_size();
    } else if ($CFG->maxbytes != 0) {
        // Check, if the global upload limit was set.
        $filemaxbytes = $CFG->maxbytes;
    } else {
        // Just in case.
        $filemaxbytes = $CFG->maxbytes;
    }

    // Check, if global upload limit is lower than the limit set by plugin.
    // Just in case the global upload limit was lowered afterwards.
    if ($config->maxbytes != 0 && $CFG->maxbytes != 0 && $config->maxbytes > $CFG->maxbytes) {
        $filemaxbytes = $CFG->maxbytes;
    }

    return (int) $filemaxbytes;

}
