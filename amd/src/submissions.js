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
 * Submissions overview for graders: search, status filter and sorting without page reload,
 * confirmation dialogue for "Allow new submission".
 *
 * The page works without this module, too: the toolbar is a GET form and the server filters the rows.
 *
 * @module     mod_eportfolio/submissions
 * @copyright  2026 weQon UG {@link https://weqon.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Pending from 'core/pending';
import Notification from 'core/notification';
import ModalDeleteCancel from 'core/modal_delete_cancel';
import ModalEvents from 'core/modal_events';
import {getString} from 'core/str';

const SELECTORS = {
    form: '[data-region="epf-submissions-form"]',
    search: '[data-region="epf-search"]',
    status: 'input[name="status"]',
    resultinfo: '[data-region="epf-resultinfo"]',
    table: '[data-region="epf-submissions-table"]',
    noresults: '[data-region="epf-noresults"]',
    row: '[data-region="submission"]',
    sortheader: 'th[data-sortkey]',
    reset: '[data-epf-action="reset"]',
    resubmission: '[data-action="mod_eportfolio/allow-resubmission"]',
};

const DEBOUNCE = 150;

/**
 * Overview of the submissions.
 */
class Submissions {

    /**
     * Constructor.
     *
     * @param {HTMLElement} root The wrapper of the overview.
     */
    constructor(root) {
        this.root = root;
        this.form = root.querySelector(SELECTORS.form);
        this.search = root.querySelector(SELECTORS.search);
        this.resultinfo = root.querySelector(SELECTORS.resultinfo);
        this.table = root.querySelector(SELECTORS.table);
        this.noresults = root.querySelector(SELECTORS.noresults);
        this.tbody = this.table ? this.table.querySelector('tbody') : null;
        this.rows = Array.from(root.querySelectorAll(SELECTORS.row));
        this.timer = null;
        this.pending = null;
        this.collator = new Intl.Collator(document.documentElement.lang || undefined, {numeric: true, sensitivity: 'base'});

        this.root.classList.add('epf-js');
        this.enhanceSortHeaders();
        this.registerEventListeners();
    }

    /**
     * Get the selected status filter.
     *
     * @returns {String} all, open or graded.
     */
    getStatus() {
        const checked = this.root.querySelector(SELECTORS.status + ':checked');
        return checked ? checked.value : 'all';
    }

    /**
     * Get the search text.
     *
     * @returns {String}
     */
    getQuery() {
        return this.search ? this.search.value.trim() : '';
    }

    /**
     * Register the event listeners.
     */
    registerEventListeners() {
        if (this.form) {
            this.form.addEventListener('submit', (e) => {
                e.preventDefault();
                this.cancelDebounce();
                this.apply();
            });
            this.form.addEventListener('change', (e) => {
                if (e.target.matches(SELECTORS.status)) {
                    this.cancelDebounce();
                    this.apply();
                }
            });
        }

        if (this.search) {
            this.search.addEventListener('input', () => this.debounceApply());
        }

        this.root.addEventListener('click', (e) => {
            const reset = e.target.closest(SELECTORS.reset);
            if (reset) {
                e.preventDefault();
                this.reset();
                return;
            }

            const resubmission = e.target.closest(SELECTORS.resubmission);
            if (resubmission) {
                e.preventDefault();
                this.confirmResubmission(resubmission);
                return;
            }

            const sortbutton = e.target.closest('.epf-sortbtn');
            if (sortbutton) {
                this.sortBy(sortbutton.closest(SELECTORS.sortheader));
            }
        });
    }

    /**
     * Apply the filter after a short delay while typing.
     */
    debounceApply() {
        if (!this.pending) {
            this.pending = new Pending('mod_eportfolio/submissions:filter');
        }
        clearTimeout(this.timer);
        this.timer = setTimeout(() => {
            this.timer = null;
            this.apply();
        }, DEBOUNCE);
    }

    /**
     * Stop a delayed filter run, the filter is applied right away.
     */
    cancelDebounce() {
        if (this.timer) {
            clearTimeout(this.timer);
            this.timer = null;
        }
    }

    /**
     * Show the rows matching the status filter and the search text.
     *
     * @returns {Promise}
     */
    async apply() {
        const pending = this.pending || new Pending('mod_eportfolio/submissions:filter');
        this.pending = null;

        const status = this.getStatus();
        const query = this.getQuery().toLocaleLowerCase();
        let shown = 0;

        this.rows.forEach((row) => {
            const matches = (status === 'all' || row.dataset.status === status) &&
                (query === '' || row.dataset.search.includes(query));
            row.hidden = !matches;
            if (matches) {
                shown++;
            }
        });

        if (this.table) {
            this.table.hidden = shown === 0;
        }
        if (this.noresults) {
            this.noresults.hidden = shown !== 0;
        }

        this.updateUrl(status, this.getQuery());

        try {
            const text = await getString('submissions:resultinfo', 'mod_eportfolio', {shown: shown, total: this.rows.length});
            if (this.resultinfo && this.resultinfo.textContent !== text) {
                this.resultinfo.textContent = text;
            }
        } catch (error) {
            Notification.exception(error);
        } finally {
            pending.resolve();
        }
    }

    /**
     * Keep the URL in sync with the filter, so reloading or sharing the page shows the same list.
     *
     * @param {String} status
     * @param {String} query
     */
    updateUrl(status, query) {
        const url = new URL(window.location.href);
        url.searchParams.set('status', status);
        if (query === '') {
            url.searchParams.delete('q');
        } else {
            url.searchParams.set('q', query);
        }
        window.history.replaceState(window.history.state, '', url.toString());
    }

    /**
     * Show all submissions again.
     */
    reset() {
        const all = this.root.querySelector(SELECTORS.status + '[value="all"]');
        if (all) {
            all.checked = true;
        }
        if (this.search) {
            this.search.value = '';
        }
        this.cancelDebounce();
        this.apply();
        if (this.search) {
            this.search.focus();
        }
    }

    /**
     * Turn the sortable column headers into buttons. Without JavaScript the table is sorted by name.
     */
    enhanceSortHeaders() {
        this.root.querySelectorAll(SELECTORS.sortheader).forEach((th) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'epf-sortbtn';
            while (th.firstChild) {
                button.appendChild(th.firstChild);
            }
            const indicator = document.createElement('span');
            indicator.className = 'epf-sortbtn__indicator';
            indicator.setAttribute('aria-hidden', 'true');
            button.appendChild(indicator);
            th.appendChild(button);
        });
    }

    /**
     * Sort the rows by a column. A second click on the same column reverses the order.
     *
     * @param {HTMLElement} th Column header.
     */
    sortBy(th) {
        if (!th || !this.tbody) {
            return;
        }

        const direction = th.getAttribute('aria-sort') === 'ascending' ? 'descending' : 'ascending';
        const key = 'sort' + th.dataset.sortkey.charAt(0).toUpperCase() + th.dataset.sortkey.slice(1);
        const numeric = th.dataset.sorttype === 'number';
        const factor = direction === 'ascending' ? 1 : -1;

        const sorted = this.rows.slice().sort((a, b) => {
            let result;
            if (numeric) {
                result = Number(a.dataset[key]) - Number(b.dataset[key]);
            } else {
                result = this.collator.compare(a.dataset[key] || '', b.dataset[key] || '');
            }
            if (result === 0) {
                // Stable secondary order by name.
                result = this.collator.compare(a.dataset.sortName || '', b.dataset.sortName || '');
            }
            return result * factor;
        });

        this.root.querySelectorAll(SELECTORS.sortheader).forEach((header) => header.removeAttribute('aria-sort'));
        th.setAttribute('aria-sort', direction);

        sorted.forEach((row) => this.tbody.appendChild(row));
        this.rows = sorted;
    }

    /**
     * Ask for confirmation before the submission is removed. On confirmation the deletion is sent as POST request.
     *
     * @param {HTMLAnchorElement} link Link to actions.php.
     * @returns {Promise}
     */
    async confirmResubmission(link) {
        const pending = new Pending('mod_eportfolio/submissions:confirm');

        try {
            const [title, help, label] = await Promise.all([
                getString('delete:header', 'mod_eportfolio'),
                getString('overview:table:btn:delete:help', 'mod_eportfolio'),
                getString('overview:table:btn:delete', 'mod_eportfolio'),
            ]);

            const body = document.createElement('div');
            const what = document.createElement('p');
            const strong = document.createElement('strong');
            strong.textContent = link.dataset.rowcontext || '';
            what.appendChild(strong);
            const explanation = document.createElement('p');
            explanation.textContent = help;
            body.append(what, explanation);

            const modal = await ModalDeleteCancel.create({
                title: title,
                body: body.innerHTML,
                buttons: {delete: label},
                removeOnClose: true,
                show: true,
                returnElement: link.closest('.epf-rowmenu').querySelector('.epf-rowmenu__toggle'),
            });

            modal.getRoot().on(ModalEvents.delete, () => {
                new Pending('mod_eportfolio/submissions:delete');
                this.submitDeletion(link.href);
            });
        } catch (error) {
            Notification.exception(error);
        } finally {
            pending.resolve();
        }
    }

    /**
     * Send the deletion as POST request (normal page load).
     *
     * @param {String} href URL of actions.php including the sesskey.
     */
    submitDeletion(href) {
        const url = new URL(href, window.location.href);
        const form = document.createElement('form');
        form.method = 'post';
        form.action = url.origin + url.pathname;
        form.hidden = true;

        url.searchParams.set('confirm', '1');
        url.searchParams.forEach((value, name) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = value;
            form.appendChild(input);
        });

        document.body.appendChild(form);
        form.submit();
    }
}

/**
 * Initialise the overview.
 *
 * @param {String} selector Selector of the wrapper.
 */
export const init = (selector) => {
    const root = document.querySelector(selector);
    if (!root || root.classList.contains('epf-js')) {
        return;
    }
    new Submissions(root);
};
