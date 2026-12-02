'use strict';

const { after, before, test } = require('node:test');
const assert = require('node:assert/strict');
const { createSmsServer } = require('../src/services/sms-sandbox');

const { server, messages } = createSmsServer({ token: 'test-secret' });
let baseUrl;

before(async () => {
    await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
    baseUrl = `http://127.0.0.1:${server.address().port}`;
});

after(async () => {
    await new Promise((resolve, reject) => server.close(error => error ? reject(error) : resolve()));
});

test('sandbox accepts and records an SMS with authentication', async () => {
    const response = await fetch(`${baseUrl}/messages`, {
        method: 'POST',
        headers: { authorization: 'Bearer test-secret', 'content-type': 'application/json' },
        body: JSON.stringify({ to: '+1 555 123 4567', message: 'Your token is Q-001.' }),
    });
    assert.equal(response.status, 201);
    assert.equal((await response.json()).status, 'sandbox-delivered');
    assert.equal(messages.length, 1);
    assert.equal(messages[0].to, '+1 555 123 4567');
});

test('sandbox rejects missing authentication and invalid messages', async () => {
    const unauthorized = await fetch(`${baseUrl}/messages`, {
        method: 'POST',
        headers: { 'content-type': 'application/json' },
        body: JSON.stringify({ to: '+1 555 123 4567', message: 'Hello' }),
    });
    assert.equal(unauthorized.status, 401);

    const invalid = await fetch(`${baseUrl}/messages`, {
        method: 'POST',
        headers: { authorization: 'Bearer test-secret', 'content-type': 'application/json' },
        body: JSON.stringify({ to: 'not-a-phone', message: '' }),
    });
    assert.equal(invalid.status, 400);
    assert.equal(messages.length, 1);
});

test('health endpoint identifies sandbox mode', async () => {
    const response = await fetch(`${baseUrl}/health`, {
        headers: { authorization: 'Bearer test-secret' },
    });
    assert.equal(response.status, 200);
    assert.deepEqual(await response.json(), { status: 'ok', mode: 'sandbox' });
});
