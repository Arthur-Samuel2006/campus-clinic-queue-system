'use strict';

const http = require('node:http');
const fs = require('node:fs');
const path = require('node:path');

function loadEnvFile() {
    const envPath = path.resolve(__dirname, '..', '..', '.env');
    if (!fs.existsSync(envPath)) return;
    for (const rawLine of fs.readFileSync(envPath, 'utf8').split(/\r?\n/)) {
        const line = rawLine.trim();
        if (!line || line.startsWith('#')) continue;
        const separator = line.indexOf('=');
        if (separator < 1) continue;
        const key = line.slice(0, separator).trim();
        if (process.env[key] === undefined) process.env[key] = line.slice(separator + 1).trim();
    }
}

function createSmsServer(options = {}) {
    const token = options.token ?? process.env.SMS_SANDBOX_TOKEN ?? '';
    const messages = [];
    const server = http.createServer((request, response) => {
        response.setHeader('Content-Type', 'application/json; charset=utf-8');
        response.setHeader('Cache-Control', 'no-store');

        if (token && request.headers.authorization !== `Bearer ${token}`) {
            response.writeHead(401);
            response.end(JSON.stringify({ error: 'Invalid sandbox token.' }));
            return;
        }
        if (request.method === 'GET' && request.url === '/health') {
            response.writeHead(200);
            response.end(JSON.stringify({ status: 'ok', mode: 'sandbox' }));
            return;
        }
        if (request.method === 'GET' && request.url === '/messages') {
            response.writeHead(200);
            response.end(JSON.stringify({ messages }));
            return;
        }
        if (request.method !== 'POST' || request.url !== '/messages') {
            response.writeHead(404);
            response.end(JSON.stringify({ error: 'Route not found.' }));
            return;
        }

        let body = '';
        request.on('data', chunk => {
            body += chunk;
            if (body.length > 8192) request.destroy();
        });
        request.on('end', () => {
            let payload;
            try {
                payload = JSON.parse(body);
            } catch {
                response.writeHead(400);
                response.end(JSON.stringify({ error: 'Request body must be valid JSON.' }));
                return;
            }
            if (typeof payload.to !== 'string' || !/^\+?[0-9][0-9 ()-]{6,28}$/.test(payload.to) ||
                typeof payload.message !== 'string' || !payload.message.trim() || payload.message.length > 1000) {
                response.writeHead(400);
                response.end(JSON.stringify({ error: 'A valid destination number and message are required.' }));
                return;
            }
            const record = {
                id: messages.length + 1,
                to: payload.to.trim(),
                message: payload.message.trim(),
                createdAt: new Date().toISOString(),
                status: 'sandbox-delivered',
            };
            messages.push(record);
            if (messages.length > 500) messages.shift();
            console.log(`[SMS SANDBOX] ${record.to}: ${record.message}`);
            response.writeHead(201);
            response.end(JSON.stringify({ id: record.id, status: record.status }));
        });
    });

    return { server, messages };
}

if (require.main === module) {
    loadEnvFile();
    const { server } = createSmsServer();
    const port = Number(process.env.SMS_PORT || 3100);
    server.listen(port, '127.0.0.1', () => {
        console.log(`SMS sandbox listening on http://127.0.0.1:${port}`);
    });
}

module.exports = { createSmsServer };
