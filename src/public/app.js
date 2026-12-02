const bookingForm = document.querySelector('#booking-form');
const dateInput = document.querySelector('#booking-date');
const timeSelect = document.querySelector('#booking-time');
const bookingResult = document.querySelector('#booking-result');
const queueNode = document.querySelector('#public-queue');
const queueSummary = document.querySelector('#queue-summary');
const today = new Date();
const localDate = new Date(today.getTime() - today.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
dateInput.min = localDate;
dateInput.value = localDate;

async function api(url, options = {}) {
    const response = await fetch(url, { headers: { 'Content-Type': 'application/json', ...(options.headers || {}) }, ...options });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(data.error || 'The request could not be completed.');
    return data;
}

function showNotice(node, message, success = false) {
    node.textContent = message;
    node.classList.toggle('success', success);
    node.classList.remove('hidden');
}

async function loadSlots() {
    timeSelect.replaceChildren(new Option('Loading available times…', ''));
    try {
        const { slots } = await api(`/api/slots?date=${encodeURIComponent(dateInput.value)}`);
        const available = slots.filter(slot => slot.available > 0);
        timeSelect.replaceChildren(new Option(available.length ? 'Select a time' : 'No times available', ''));
        for (const slot of available) {
            timeSelect.add(new Option(`${slot.time} · ${slot.available} left`, slot.time));
        }
    } catch (error) {
        timeSelect.replaceChildren(new Option('Times unavailable', ''));
        showNotice(bookingResult, error.message);
    }
}

async function loadQueue() {
    try {
        const { queue } = await api(`/api/queue?date=${encodeURIComponent(localDate)}`);
        queueSummary.textContent = `${queue.length} ${queue.length === 1 ? 'appointment' : 'appointments'} scheduled today`;
        queueNode.replaceChildren();
        if (!queue.length) {
            queueNode.innerHTML = '<p class="empty-state">No appointments yet. Book a visit to get started.</p>';
            return;
        }
        for (const entry of queue) {
            const item = document.createElement('article');
            item.className = 'queue-item';
            const identity = document.createElement('div');
            const token = document.createElement('div');
            token.className = 'queue-token';
            token.textContent = entry.token;
            const time = document.createElement('div');
            time.className = 'queue-time';
            time.textContent = entry.time;
            identity.append(token, time);
            const spacer = document.createElement('span');
            const status = document.createElement('span');
            status.className = `status status-${entry.status.toLowerCase()}`;
            status.textContent = entry.status.replaceAll('_', ' ');
            item.append(identity, spacer, status);
            queueNode.append(item);
        }
    } catch (error) {
        queueSummary.textContent = error.message;
    }
}

dateInput.addEventListener('change', loadSlots);
bookingForm.addEventListener('submit', async event => {
    event.preventDefault();
    const submit = bookingForm.querySelector('button[type="submit"]');
    submit.disabled = true;
    try {
        const appointment = await api('/api/bookings', { method: 'POST', body: JSON.stringify(Object.fromEntries(new FormData(bookingForm))) });
        const smsMessage = appointment.appointment.smsStatus === 'SENT'
            ? 'A confirmation was recorded in the SMS sandbox.'
            : 'The appointment is saved, but the SMS sandbox is unavailable.';
        showNotice(bookingResult, `Your appointment is confirmed. Queue token ${appointment.appointment.token} for ${appointment.appointment.date} at ${appointment.appointment.time}. ${smsMessage}`, true);
        bookingForm.reset();
        dateInput.value = localDate;
        await Promise.all([loadSlots(), loadQueue()]);
    } catch (error) {
        showNotice(bookingResult, error.message);
    } finally {
        submit.disabled = false;
    }
});

loadSlots();
loadQueue();
window.setInterval(loadQueue, 10000);
