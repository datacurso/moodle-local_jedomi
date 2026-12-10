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
 * Confirmation cards of the Jedomi actions that change data. The server holds each action and runs it only through
 * local_jedomi_resolve_action, or with the other actions of the same answer through local_jedomi_resolve_actions.
 *
 * @module     local_jedomi/local/sidebar/actions
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import {g, renderInto} from './dom';
import {saveConversation} from './history';
import Selectors from './selectors';
import {cfg, hooks, state} from './state';

// The server holds the action and sends its id; it runs only through
// local_jedomi_resolve_action, which checks the owner, the expiry, the role and the keyword again.
// severity: 'critical' (red, the keyword must be typed) | 'high' (orange) | 'medium' (yellow).
const resolveAction = async(id, confirm, keyword = '') => {
    return Ajax.call([{
        methodname: 'local_jedomi_resolve_action',
        args: {id, confirm, keyword},
    }])[0];
};

// The actions held from one answer are confirmed or cancelled together; the server checks each one as above.
const resolveBatch = async(batchid, confirm, keyword = '') => {
    return Ajax.call([{
        methodname: 'local_jedomi_resolve_actions',
        args: {batchid, confirm, keyword},
    }])[0];
};

// Longest result of one action of a batch kept in the history note, in characters.
const BATCH_NOTE_RESULT = 300;

// Severities from the most to the least careful.
const SEVERITIES = ['critical', 'high', 'medium'];

// A short note keeps the outcome in the conversation, so the next answer knows it: the message (with the reason of a
// failure) and, for a confirmed web service call, the short result the server returns (such as the ids it created).
const addActionNote = (pending, message, result = '') => {
    const detail = typeof result === 'string' && result.trim() ? `\n${result.trim()}` : '';
    state.conversation.push({role: 'assistant', content: `${pending.description} — ${message}${detail}`});
    saveConversation();
};

// Returns the card element at once; its content is rendered from local_jedomi/local/sidebar/action_confirm.
export const buildActionConfirmUI = (pending) => {
    if (Array.isArray(pending?.cards)) {
        return buildBatchConfirmUI(pending);
    }
    const CS = cfg.strings || {};
    const isSend = pending.tool === 'send_messages';
    const severity = ['critical', 'high', 'medium'].includes(pending.severity) ? pending.severity : 'medium';
    const isCritical = severity === 'critical';
    const confirmKeyword = (CS.confirm_btn_yes || 'Confirm').toUpperCase();
    const preview = String(pending.preview || '');
    const [countbefore, countafter] = String(CS.confirm_send_bulk || '').split('{count}');

    const div = document.createElement('div');
    div.className = isSend ? 'jedomi-send-confirm' : `jedomi-action-pending jedomi-action-pending--${severity}`;

    const showDone = (text, note = '') => {
        renderInto(div, 'local_jedomi/local/sidebar/action_done', {text, note});
    };

    const resolve = async(confirm) => {
        const yesBtn = div.querySelector(Selectors.actions.confirmYes);
        const noBtn = div.querySelector(Selectors.actions.confirmNo);
        const resultDiv = div.querySelector(Selectors.regions.confirmResult);
        const keywordInput = div.querySelector(Selectors.regions.confirmKeyword);
        if (confirm && isCritical) {
            const inp = keywordInput;
            if (!inp || inp.value.trim().toUpperCase() !== confirmKeyword) {
                inp?.classList.add('is-invalid');
                inp?.focus();
                resultDiv.textContent = '⛔ ' + (CS.confirm_type_to_proceed || '');
                return;
            }
        }
        yesBtn.disabled = noBtn.disabled = true;
        resultDiv.textContent = confirm
            ? '⏳ ' + (isSend ? (CS.sending || '') : (CS.confirm_executing || ''))
            : '';
        try {
            const result = await resolveAction(Number(pending.id), confirm, confirm ? (keywordInput?.value || '') : '');
            const icon = result.status === 'executed' ? '✅ ' : (result.status === 'cancelled' ? '' : '❌ ');
            const note = isSend && result.status === 'executed' ? (CS.messages_recipients_note || '') : '';
            showDone(icon + result.message, note);
            addActionNote(pending, result.message, result.result || '');
        } catch (e) {
            const message = e?.message || CS.unknown_error || '';
            showDone('❌ ' + message);
            addActionNote(pending, message);
        }
        // A paused voice conversation listens again.
        hooks.actionResolved();
    };

    renderInto(div, 'local_jedomi/local/sidebar/action_confirm', {
        issend: isSend,
        countbefore: countbefore || '',
        count: Number(pending.count || 0),
        countafter: countafter || '',
        // The whole message and data are shown (JEDOMI-SEC-013); cut data only lets the user cancel.
        preview: preview,
        description: pending.description || pending.tool || '',
        hasdetails: !!pending.details,
        details: pending.details || '',
        truncated: !!pending.truncated,
        critical: isCritical,
        keyword: confirmKeyword,
        strings: CS,
    }).then(() => {
        div.querySelector(Selectors.actions.confirmYes)?.addEventListener('click', () => resolve(true));
        div.querySelector(Selectors.actions.confirmNo)?.addEventListener('click', () => resolve(false));
        return null;
    }).catch(() => null);
    return div;
};

// One note for the whole batch keeps every outcome in the conversation, so the next answer knows what was done: the
// summary, then one line per action with its message and the start of its result.
const addBatchNote = (cards, outcome, summary) => {
    const byId = new Map(cards.map((card) => [Number(card.id), card]));
    const lines = (outcome.results || []).map((item) => {
        const card = byId.get(Number(item.id)) || {};
        let result = typeof item.result === 'string' ? item.result.trim() : '';
        if (result.length > BATCH_NOTE_RESULT) {
            result = result.slice(0, BATCH_NOTE_RESULT) + '...';
        }
        return `- ${card.description || card.tool || ''} — ${item.message}${result ? ` — ${result}` : ''}`;
    });
    state.conversation.push({role: 'assistant', content: [summary, ...lines].join('\n')});
    saveConversation();
};

// Card of the actions held from one answer ({batchid, cards, critical}): one list, one keyword when one of them is
// critical, Confirm all and Cancel all. The actions run one after the other on the server; each item then shows its
// own result and the card a summary. Returns the card element at once; its content is rendered from
// local_jedomi/local/sidebar/action_batch_confirm.
export const buildBatchConfirmUI = (batch) => {
    const CS = cfg.strings || {};
    const cards = Array.isArray(batch.cards) ? batch.cards : [];
    const severity = SEVERITIES.find((level) => cards.some((card) => card.severity === level)) || 'medium';
    const isCritical = !!batch.critical || severity === 'critical';
    const confirmKeyword = (CS.confirm_btn_yes || 'Confirm').toUpperCase();
    const fill = (text, values) => Object.entries(values).reduce(
        (result, [key, value]) => result.split(`{${key}}`).join(String(value)), String(text || ''));

    const div = document.createElement('div');
    div.className = `jedomi-action-pending jedomi-action-pending--${severity}`;

    const showResults = (outcome) => {
        const byId = new Map((outcome.results || []).map((item) => [Number(item.id), item]));
        div.querySelectorAll(Selectors.regions.batchItem).forEach((itemEl) => {
            const item = byId.get(Number(itemEl.dataset.id));
            const resultEl = itemEl.querySelector(Selectors.regions.batchItemResult);
            if (!resultEl) {
                return;
            }
            if (!item) {
                resultEl.textContent = '❌ ' + (CS.unknown_error || '');
                return;
            }
            const icon = item.status === 'executed' ? '✓ ' : (item.status === 'cancelled' ? '' : '✗ ');
            resultEl.textContent = icon + item.message;
        });
    };

    const resolve = async(confirm) => {
        const yesBtn = div.querySelector(Selectors.actions.confirmYes);
        const noBtn = div.querySelector(Selectors.actions.confirmNo);
        const resultDiv = div.querySelector(Selectors.regions.confirmResult);
        const keywordInput = div.querySelector(Selectors.regions.confirmKeyword);
        if (confirm && isCritical) {
            if (!keywordInput || keywordInput.value.trim().toUpperCase() !== confirmKeyword) {
                keywordInput?.classList.add('is-invalid');
                keywordInput?.focus();
                resultDiv.textContent = '⛔ ' + (CS.confirm_type_to_proceed || '');
                return;
            }
        }
        [yesBtn, noBtn].forEach((btn) => {
            if (btn) {
                btn.disabled = true;
            }
        });
        resultDiv.textContent = confirm ? '⏳ ' + (CS.confirm_executing || '') : '';
        try {
            const outcome = await resolveBatch(String(batch.batchid), confirm, confirm ? (keywordInput?.value || '') : '');
            showResults(outcome);
            const summary = confirm
                ? fill(CS.pending_batch_summary, {executed: outcome.executed, failed: outcome.failed})
                : fill(CS.pending_batch_cancelled, {count: outcome.cancelled});
            yesBtn?.remove();
            noBtn?.remove();
            keywordInput?.closest('.jedomi-type-confirm-wrap')?.remove();
            resultDiv.textContent = summary;
            addBatchNote(cards, outcome, summary);
            // A paused voice conversation listens again.
            hooks.actionResolved();
        } catch (e) {
            // Nothing was resolved (such as a lost connection): the user can try again.
            resultDiv.textContent = '❌ ' + (e?.message || CS.unknown_error || '');
            [yesBtn, noBtn].forEach((btn) => {
                if (btn) {
                    btn.disabled = false;
                }
            });
        }
    };

    renderInto(div, 'local_jedomi/local/sidebar/action_batch_confirm', {
        title: fill(CS.pending_batch_needed, {count: cards.length}),
        // The whole data of each action is shown (JEDOMI-SEC-013); cut data only lets the user cancel them all.
        actions: cards.map((card) => ({
            id: Number(card.id),
            description: card.description || card.tool || '',
            hasdetails: !!(card.details || card.preview),
            details: card.details || card.preview || '',
        })),
        critical: isCritical,
        keyword: confirmKeyword,
        truncated: cards.some((card) => !!card.truncated),
        strings: CS,
    }).then(() => {
        div.querySelector(Selectors.actions.confirmYes)?.addEventListener('click', () => resolve(true));
        div.querySelector(Selectors.actions.confirmNo)?.addEventListener('click', () => resolve(false));
        return null;
    }).catch(() => null);
    return div;
};

// Cards restored after a reload, the actions of the same batch together again: a batch of one action keeps the card of
// a single action.
const groupRestoredCards = (cards) => {
    const groups = [];
    const batches = new Map();
    cards.forEach((card) => {
        const batchid = card.batchid || '';
        if (batchid === '') {
            groups.push(card);
            return;
        }
        if (!batches.has(batchid)) {
            const batch = {batchid, cards: [], critical: false};
            batches.set(batchid, batch);
            groups.push(batch);
        }
        const batch = batches.get(batchid);
        batch.cards.push(card);
        batch.critical = batch.critical || card.severity === 'critical';
    });
    return groups.map((group) => (Array.isArray(group.cards) && group.cards.length === 1 ? group.cards[0] : group));
};

// Cards of the actions the server still holds for the user, each card or batch in its own answer bubble.
export const showRestoredActions = (cards) => {
    const msgs = g('jedomi-messages');
    if (!msgs || !cards.length) {
        return;
    }
    groupRestoredCards(cards).forEach((pending) => {
        const wrap = document.createElement('div');
        wrap.className = 'jedomi-message jedomi-message-assistant';
        const bubble = document.createElement('div');
        bubble.className = 'jedomi-bubble';
        bubble.appendChild(buildActionConfirmUI(pending));
        wrap.appendChild(bubble);
        msgs.appendChild(wrap);
    });
    msgs.scrollTop = msgs.scrollHeight;
};
