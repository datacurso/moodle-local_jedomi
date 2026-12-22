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
 * Privacy notice of the Jedomi sidebar (JEDOMI404-SEC-015).
 *
 * While the server says the notice must be accepted, the message field, the attach, microphone, voice conversation and
 * send buttons and the quick actions stay locked. The "I accept" button records the acceptance on the server; the
 * server refuses every chat, file and speech request until then, so this lock is only the visible side of the check.
 *
 * @module     local_jedomi/local/sidebar/privacy_notice
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Log from 'core/log';
import {g} from './dom';
import {cfg, state} from './state';

// Controls of the composer that send something to the AI.
const COMPOSER_IDS = ['jedomi-input', 'jedomi-send', 'jedomi-attach-btn', 'jedomi-voice-btn', 'jedomi-voice-mode-btn'];

/**
 * Whether the privacy notice still has to be accepted.
 *
 * @returns {boolean}
 */
export const privacyPending = () => !!state.privacyPending;

/**
 * Disable the quick action buttons while the notice is pending (they are rendered again on navigation).
 */
export const lockQuickActions = () => {
    const container = g('jedomi-quick-actions');
    if (!container) {
        return;
    }
    const locked = privacyPending();
    container.toggleAttribute('inert', locked);
    container.querySelectorAll('button').forEach((button) => {
        button.disabled = locked;
    });
};

/**
 * Lock or unlock the composer and the quick actions.
 *
 * @param {boolean} locked Whether the notice is pending.
 */
const setLocked = (locked) => {
    state.privacyPending = locked;
    COMPOSER_IDS.forEach((id) => {
        const control = g(id);
        if (control) {
            control.disabled = locked;
        }
    });
    lockQuickActions();
};

/**
 * Address of the endpoint that records the acceptance: the configuration endpoint of the panel.
 *
 * @returns {string}
 */
const acceptUrl = () => state.configUrl || `${cfg.wwwroot || ''}/local/jedomi/ajax/sidebar_config.php`;

/**
 * Record the acceptance on the server, then remove the notice and unlock the composer.
 *
 * @param {HTMLButtonElement} button The accept button.
 */
const accept = async(button) => {
    button.disabled = true;
    try {
        const body = new URLSearchParams();
        body.append('action', 'accept_privacy');
        body.append('sesskey', cfg.sesskey || '');
        const res = await fetch(acceptUrl(), {method: 'POST', credentials: 'same-origin', body});
        const data = await res.json();
        if (!res.ok || !data || !data.accepted) {
            throw new Error(data?.message || `HTTP ${res.status}`);
        }
        if (cfg.privacy_notice) {
            cfg.privacy_notice.required = false;
        }
        g('jedomi-privacy-notice')?.remove();
        setLocked(false);
        g('jedomi-input')?.focus();
    } catch (error) {
        Log.debug('Jedomi: the privacy notice could not be accepted', error);
        button.disabled = false;
        button.focus();
    }
};

/**
 * Show the notice when the server asks for it: lock the composer and wire the accept button.
 */
export const initPrivacyNotice = () => {
    const button = g('jedomi-privacy-accept');
    if (!cfg.privacy_notice?.required || !button) {
        state.privacyPending = false;
        return;
    }
    setLocked(true);
    // A native button: Enter and Space press it.
    button.addEventListener('click', () => accept(button));
};
