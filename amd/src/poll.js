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
 * Interactive confirmation dialogs and selection counters for mod_praisonslotpoll.
 *
 * @module     mod_praisonslotpoll/poll
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Notification from 'core/notification';
import {getString} from 'core/str';

const SELECTORS = {
    CONFIRM_FORM: 'form[data-action="praisonslotpoll-confirm-action"]',
    VOTE_FORM: 'form[data-region="praisonslotpoll-vote-form"]',
    SLOT_INPUT: 'input[data-region="praisonslotpoll-slot-input"]',
    SLOT_CARD: '[data-region="praisonslotpoll-slot-card"]',
    SELECTION_COUNTER: '[data-region="praisonslotpoll-selection-count"]',
};

/**
 * Update visual selected state and accessible live count on slot cards.
 *
 * @param {HTMLFormElement} form The voting form element.
 */
const updateSelectionState = (form) => {
    const inputs = form.querySelectorAll(SELECTORS.SLOT_INPUT);
    let selectedCount = 0;

    inputs.forEach((input) => {
        const card = input.closest(SELECTORS.SLOT_CARD);
        if (input.checked) {
            selectedCount += 1;
            if (card) {
                card.classList.add('mod-praisonslotpoll-slot-card-selected');
            }
        } else if (card) {
            card.classList.remove('mod-praisonslotpoll-slot-card-selected');
        }
    });

    const counter = form.querySelector(SELECTORS.SELECTION_COUNTER);
    if (counter) {
        const label = counter.dataset.labelTemplate || '';
        if (label) {
            counter.textContent = label.replace('{$a}', String(selectedCount));
        } else {
            counter.textContent = String(selectedCount);
        }
    }
};

/**
 * Attach accessible Moodle save/cancel modal confirmation to teacher action forms.
 *
 * @param {HTMLFormElement} form The form requiring confirmation.
 */
const enhanceConfirmForm = (form) => {
    if (form.dataset.modalEnhanced === '1') {
        return;
    }
    form.dataset.modalEnhanced = '1';

    form.addEventListener('submit', async(event) => {
        if (form.dataset.modalConfirmed === '1') {
            return;
        }
        event.preventDefault();
        if (form.dataset.modalPending === '1') {
            return;
        }
        form.dataset.modalPending = '1';

        const titleKey = form.dataset.confirmTitleKey || 'confirmactiontitle';
        const bodyKey = form.dataset.confirmBodyKey || 'confirmactionbody';
        const buttonKey = form.dataset.confirmButtonKey || 'confirm';
        const trigger = event.submitter || form.querySelector('button[type="submit"]');

        try {
            const [title, body, saveLabel] = await Promise.all([
                getString(titleKey, 'mod_praisonslotpoll'),
                getString(bodyKey, 'mod_praisonslotpoll'),
                getString(buttonKey, 'mod_praisonslotpoll'),
            ]);

            await Notification.saveCancelPromise(title, body, saveLabel, {
                triggerElement: trigger,
            });

            form.dataset.modalConfirmed = '1';
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit(trigger || undefined);
            } else {
                form.submit();
            }
        } catch {
            // User cancelled the modal; keep focus restored by Moodle's modal handler.
        } finally {
            delete form.dataset.modalPending;
        }
    });
};

/**
 * Initialise slot poll interactive behaviours on the current page.
 */
export const init = () => {
    const voteForm = document.querySelector(SELECTORS.VOTE_FORM);
    if (voteForm && voteForm.dataset.pollInitialized !== '1') {
        voteForm.dataset.pollInitialized = '1';
        voteForm.addEventListener('change', (event) => {
            if (event.target && event.target.matches(SELECTORS.SLOT_INPUT)) {
                updateSelectionState(voteForm);
            }
        });
        updateSelectionState(voteForm);
    }

    const confirmForms = document.querySelectorAll(SELECTORS.CONFIRM_FORM);
    confirmForms.forEach((form) => {
        enhanceConfirmForm(form);
    });
};
