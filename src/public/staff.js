const loginPanel = document.querySelector('#login-panel');
const loginForm = document.querySelector('#login-form');
const dashboard = document.querySelector('#dashboard');
const loginMessage = document.querySelector('#login-message');
const staffMessage = document.querySelector('#staff-message');
const staffQueue = document.querySelector('#staff-queue');
const staffDate = document.querySelector('#staff-date');
const walkinPanel = document.querySelector('#walkin-panel');
const localToday = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
let csrfToken = '';
staffDate.value = localToday;

async function api(url, options = {}) {
    const response = await fetch(url, {
        headers: { 'Content-Type': 'application/json', ...(csrfToken ? { 'X-CSRF-Token': csrfToken } : {}), ...(options.headers || {}) },
        ...options,
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(data.error || 'The request could not be completed.');
    return data;
}

function notice(message, success = false) {
    staffMessage.textContent = message;
    staffMessage.classList.toggle('success', success);
    staffMessage.classList.remove('hidden');
    window.setTimeout(() => staffMessage.classList.add('hidden'), 5000);
}

function actionButton(label, status, id) {
    const button = document.createElement('button');
    button.className = 'button button-secondary';
    button.type = 'button';
    button.textContent = label;
    button.addEventListener('click', async () => {
        try {
            await api(`/api/staff/bookings/${id}/status`, { method: 'PATCH', body: JSON.stringify({ status }) });
            notice(`Queue status updated to ${status.replaceAll('_', ' ')}.`, true);
            await loadStaffQueue();
        } catch (error) {
            notice(error.message);
        }
    });
    return button;
}

function renderRow(entry) {
    const row = document.createElement('tr');
    const tokenCell = document.createElement('td');
    const token = document.createElement('strong');
    token.textContent = entry.token;
    const time = document.createElement('small');
    time.textContent = `${entry.time}${Number(entry.walkIn) ? ' · Walk-in' : ''}`;
    tokenCell.append(token, time);

    const studentCell = document.createElement('td');
    const studentName = document.createElement('strong');
    studentName.textContent = entry.name;
    const studentInfo = document.createElement('small');
    studentInfo.textContent = `${entry.studentId} · ${entry.phone}`;
    studentCell.append(studentName, studentInfo);

    const reason = document.createElement('td');
    reason.textContent = entry.reason;
    const statusCell = document.createElement('td');
    const badge = document.createElement('span');
    badge.className = `status status-${entry.status.toLowerCase()}`;
    badge.textContent = entry.status.replaceAll('_', ' ');
    statusCell.append(badge);

    const actions = document.createElement('td');
    if (entry.status === 'IN_CONSULTATION') {
        const box = document.createElement('div');
        box.className = 'notes-box';
        const notes = document.createElement('textarea');
        notes.maxLength = 5000;
        notes.placeholder = 'Consultation notes (staff only)';
        notes.value = entry.notes || '';
        const save = document.createElement('button');
        save.className = 'button button-secondary';
        save.type = 'button';
        save.textContent = 'Save notes';
        save.addEventListener('click', async () => {
            try {
                await api(`/api/staff/bookings/${entry.id}/notes`, { method: 'PATCH', body: JSON.stringify({ notes: notes.value }) });
                notice(`Notes saved for ${entry.token}.`, true);
            } catch (error) {
                notice(error.message);
            }
        });
        box.append(notes, save);
        actions.append(box);
    }
    const controls = document.createElement('div');
    controls.className = 'staff-row-actions';
    if (entry.status === 'BOOKED') {
        controls.append(actionButton('Check in', 'CHECKED_IN', entry.id), actionButton('No-show', 'NO_SHOW', entry.id), actionButton('Cancel', 'CANCELLED', entry.id));
    } else if (entry.status === 'CHECKED_IN') {
        controls.append(actionButton('Start visit', 'IN_CONSULTATION', entry.id), actionButton('No-show', 'NO_SHOW', entry.id), actionButton('Cancel', 'CANCELLED', entry.id));
    } else if (entry.status === 'IN_CONSULTATION') {
        controls.append(actionButton('Complete visit', 'COMPLETED', entry.id));
    }
    actions.append(controls);
    row.append(tokenCell, studentCell, reason, statusCell, actions);
    return row;
}

async function loadStaffQueue() {
    try {
        const { queue } = await api(`/api/staff/queue?date=${encodeURIComponent(staffDate.value)}`);
        staffQueue.replaceChildren();
        if (!queue.length) {
            const row = document.createElement('tr');
            const cell = document.createElement('td');
            cell.colSpan = 5;
            cell.className = 'empty-state';
            cell.textContent = 'No appointments for this date.';
            row.append(cell);
            staffQueue.append(row);
        } else {
            queue.forEach(entry => staffQueue.append(renderRow(entry)));
        }
    } catch (error) {
        notice(error.message);
    }
}

function showDashboard() {
    loginPanel.classList.add('hidden');
    dashboard.classList.remove('hidden');
    loadStaffQueue();
}

loginForm.addEventListener('submit', async event => {
    event.preventDefault();
    const message = Object.fromEntries(new FormData(loginForm));
    try {
        const result = await api('/api/staff/login', { method: 'POST', body: JSON.stringify(message) });
        csrfToken = result.csrfToken;
        showDashboard();
    } catch (error) {
        loginMessage.textContent = error.message;
        loginMessage.classList.remove('hidden');
    }
});

document.querySelector('#logout').addEventListener('click', async () => {
    try {
        await api('/api/staff/logout', { method: 'POST' });
        csrfToken = '';
        dashboard.classList.add('hidden');
        loginPanel.classList.remove('hidden');
    } catch (error) {
        notice(error.message);
    }
});
document.querySelector('#walkin-toggle').addEventListener('click', () => walkinPanel.classList.toggle('hidden'));
document.querySelector('#walkin-form').addEventListener('submit', async event => {
    event.preventDefault();
    try {
        const result = await api('/api/staff/walk-ins', {
            method: 'POST',
            body: JSON.stringify(Object.fromEntries(new FormData(event.currentTarget))),
        });
        event.currentTarget.reset();
        walkinPanel.classList.add('hidden');
        const smsMessage = result.appointment.smsStatus === 'SENT'
            ? 'Sandbox confirmation recorded.'
            : 'Walk-in saved, but sandbox confirmation failed.';
        notice(`Walk-in added with token ${result.appointment.token}. ${smsMessage}`, result.appointment.smsStatus === 'SENT');
        await loadStaffQueue();
    } catch (error) {
        notice(error.message);
    }
});
staffDate.addEventListener('change', loadStaffQueue);

api('/api/session').then(session => {
    if (session.staff) {
        csrfToken = session.csrfToken;
        showDashboard();
    }
}).catch(error => {
    loginMessage.textContent = error.message;
    loginMessage.classList.remove('hidden');
});
window.setInterval(() => {
    if (!dashboard.classList.contains('hidden')) loadStaffQueue();
}, 12000);
