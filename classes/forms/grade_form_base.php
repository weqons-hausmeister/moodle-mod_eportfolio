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
 * Common parts of the grading forms.
 *
 * @package     mod_eportfolio
 * @copyright   2024 weQon UG {@link https://weqon.net}
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once("$CFG->libdir/formslib.php");

/**
 * Common parts of the grading forms: hidden fields, grade field, buttons and validation.
 */
abstract class grade_form_base extends moodleform {

    /** @var int Lowest grade. */
    const GRADE_MIN = 0;

    /** @var int Highest grade. */
    const GRADE_MAX = 100;

    /**
     * Add the hidden fields and the grade field.
     *
     * The hidden fields are only kept for compatibility, grade.php takes the values from the submission itself.
     *
     * @return void
     */
    protected function add_grade_elements(): void {
        $mform = $this->_form;

        foreach (['eportid', 'userid', 'cmid', 'fileidcontext', 'courseid'] as $name) {
            $mform->addElement('hidden', $name, $this->_customdata[$name]);
            $mform->setType($name, PARAM_INT);
        }

        $mform->addElement('text', 'grade', get_string('gradeform:grade', 'mod_eportfolio'), [
                'size' => '4',
                'min' => self::GRADE_MIN,
                'max' => self::GRADE_MAX,
                'step' => 1,
                'inputmode' => 'numeric',
        ]);
        // Validated in validation(), cast to int when saving.
        $mform->setType('grade', PARAM_RAW_TRIMMED);
        $mform->addRule('grade', null, 'required', null, 'client');
        $mform->addHelpButton('grade', 'gradeform:grade', 'mod_eportfolio');
    }

    /**
     * Add the buttons "Save and next open", "Save" and "Cancel".
     *
     * @return void
     */
    protected function add_grade_buttons(): void {
        $mform = $this->_form;

        $buttonarray = [];
        $buttonarray[] = $mform->createElement('submit', 'saveandnext', get_string('gradeform:saveandnext', 'mod_eportfolio'),
                null, true);
        $buttonarray[] = $mform->createElement('submit', 'save', get_string('gradeform:save', 'mod_eportfolio'), null, false);
        $buttonarray[] = $mform->createElement('cancel');
        $mform->addGroup($buttonarray, 'buttonar', '', ' ', false);
        $mform->closeHeaderBefore('buttonar');
    }

    /**
     * Validate the grade: an integer between 0 and 100.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);

        $grade = trim((string) ($data['grade'] ?? ''));
        if (!preg_match('/^\d{1,3}$/', $grade) || (int) $grade < self::GRADE_MIN || (int) $grade > self::GRADE_MAX) {
            $errors['grade'] = get_string('gradeform:grade:error', 'mod_eportfolio');
        }

        return $errors;
    }

    /**
     * Render the form and show the grade as number field.
     *
     * The core template of the text element always writes type="text", the attributes min, max and step are already set.
     *
     * @return string
     */
    public function render() {
        $html = parent::render();
        return preg_replace('/<input type="text"(\s+class="[^"]*"\s+name="grade")/', '<input type="number"$1', $html, 1);
    }
}
