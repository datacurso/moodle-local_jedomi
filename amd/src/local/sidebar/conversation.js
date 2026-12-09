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
 * Conversation of the Jedomi chat as a whole: a new conversation and its download.
 *
 * @module     local_jedomi/local/sidebar/conversation
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Notification from 'core/notification';
import {add as addToast} from 'core/toast';
import {g, renderInto} from './dom';
import {historyRequest} from './history';
import {cfg, state} from './state';

// New conversation from the keyboard shortcut: a conversation in progress is only cleared after a confirmation.
export const confirmNewConversation = () => {
    if (!state.conversation.length) {
        clearChat();
        return;
    }
    const S = cfg.strings || {};
    Notification.saveCancelPromise(S.new_conversation || '', S.new_conversation_confirm || '', S.new_conversation || '')
        .then(() => {
            clearChat();
            g('jedomi-input')?.focus();
            return null;
        })
        .catch(() => g('jedomi-input')?.focus());
};

// Start a new conversation: the chat, its history on the server and the session are cleared.
export const clearChat = () => {
    // An answer in progress is stopped: it belongs to the conversation that is cleared.
    if (state.chatController) {
        const controller = state.chatController;
        controller.cleared = true;
        controller.abort();
    }
    state.conversation = [];
    // Clear it on the server (Moodle session cache).
    historyRequest({action: 'clear'});
    // New session after clearing.
    state.sessionId = crypto.randomUUID ? crypto.randomUUID()
        : Date.now().toString(36) + Math.random().toString(36).slice(2);
    localStorage.setItem('jedomi_session_id', state.sessionId);
    const msgs = g('jedomi-messages');
    if (msgs) {
        renderInto(msgs, 'local_jedomi/local/sidebar/notice', {text: (cfg.strings || {}).new_conversation_msg || ''});
    }
};

// A date and time in the language of the user, in the time zone of the browser.
const formatDateTime = (seconds) => {
    const date = new Date(seconds * 1000);
    const options = {dateStyle: 'medium', timeStyle: 'short'};
    try {
        return date.toLocaleString(document.documentElement.lang || undefined, options);
    } catch (error) {
        return date.toLocaleString(undefined, options);
    }
};

// The text of the downloaded conversation: a header with the date, the site and the course, then each message with
// its author and time. Names and labels are language strings, in the language of the user.
export const buildConversationText = (messages, L, details) => {
    const authors = {
        user: details.userName || L.export_role_user || 'user',
        assistant: details.assistantName || L.export_role_assistant || 'assistant',
    };
    const header = [
        L.export_title || 'Jedomi',
        '='.repeat(40),
        `${L.export_date || 'Date'}: ${formatDateTime(details.now)}`,
        `${L.export_site || 'Site'}: ${details.siteName}`,
    ];
    if (details.courseName) {
        header.push(`${L.export_course || 'Course'}: ${details.courseName}`);
    }
    const lines = messages.map(m => {
        const content = typeof m.content === 'string' ? m.content : JSON.stringify(m.content);
        const time = m.time ? `[${formatDateTime(m.time)}] ` : '';
        return `${time}${authors[m.role] || m.role}:\n${content}\n`;
    });
    return `${header.join('\n')}\n\n${lines.join('\n---\n\n')}`;
};

// Download the conversation as a text file; with nothing said yet, tell the user instead.
export const downloadConversation = async() => {
    const L = cfg.strings || {};
    if (!state.conversation.length) {
        addToast(L.download_empty || '');
        return;
    }
    const text = buildConversationText(state.conversation, L, {
        now: Math.floor(Date.now() / 1000),
        siteName: cfg.site_name || '',
        courseName: cfg.course_name || '',
        userName: cfg.user_name || '',
        assistantName: (cfg.assistant || {}).name || '',
    });
    const blob = new Blob([text], {type: 'text/plain'});
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    const filename = L.export_filename || 'jedomi-conversation';
    a.download = `${filename}-${new Date().toISOString().slice(0, 10)}.txt`;
    a.click();
    URL.revokeObjectURL(a.href);
};
