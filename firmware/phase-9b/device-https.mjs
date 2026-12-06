import { X509Certificate } from 'node:crypto';
import { readFileSync, realpathSync } from 'node:fs';
import { request as httpRequest } from 'node:http';
import { createServer } from 'node:https';
import { isIPv4 } from 'node:net';
import { networkInterfaces } from 'node:os';
import { isAbsolute, join, relative, sep } from 'node:path';
import { fileURLToPath } from 'node:url';

const routes = new Map([
    ['/api/v1/device/health', 'GET'],
    ['/api/v1/device/heartbeat', 'POST'],
    ['/api/v1/device/scan', 'POST'],
    ['/api/v1/device/collection/cancel', 'POST'],
]);
const maxBodyBytes = 2048;

function isPrivateIpv4(address) {
    if (!isIPv4(address)) return false;

    const [first, second] = address.split('.').map(Number);
    return first === 10 || (first === 172 && second >= 16 && second <= 31) || (first === 192 && second === 168);
}

function readPort(value) {
    const port = Number(value);
    if (!/^\d{1,5}$/.test(value) || port < 1 || port > 65535) {
        throw new Error('Use numeric TCP ports between 1 and 65535.');
    }

    return port;
}

function loadSettings() {
    const [lanIp, peer, directory, backend = '8000', listener = '8443'] = process.argv.slice(2);
    const localIpv4 = Object.values(networkInterfaces()).flat().filter(entry => entry.family === 'IPv4');
    if (!directory || !isPrivateIpv4(lanIp) || !localIpv4.some(entry => entry.address === lanIp)
        || (peer !== '--local-only' && (!isPrivateIpv4(peer) || peer === lanIp))) {
        throw new Error('Use the current private LAN IPv4, the ESP32 IPv4 (or --local-only), and a TLS state directory.');
    }

    const state = realpathSync(directory);
    const repository = realpathSync(fileURLToPath(new URL('../../', import.meta.url)));
    const fromRepository = relative(repository, state);
    if (fromRepository === '' || (!isAbsolute(fromRepository) && fromRepository !== '..' && !fromRepository.startsWith('..' + sep))) {
        throw new Error('Keep TLS state outside the TaskBuddy project.');
    }

    const cert = readFileSync(join(state, 'server.pem'));
    const leaf = new X509Certificate(cert);
    const ca = new X509Certificate(readFileSync(join(state, 'ca.pem')));
    if (!leaf.checkIP(lanIp) || !leaf.checkIssued(ca) || !leaf.verify(ca.publicKey)
        || leaf.validFromDate.getTime() > Date.now() || leaf.validToDate.getTime() <= Date.now()) {
        throw new Error('Generate a current server certificate for this LAN IP and local CA.');
    }

    const proxyKey = readFileSync(join(state, 'proxy.key'), 'ascii').trim();
    if (!/^[a-f0-9]{64}$/.test(proxyKey)) {
        throw new Error('Generate a valid loopback proxy key with the TLS setup script.');
    }

    return {
        lanIp,
        permittedPeers: new Set(peer === '--local-only' ? [lanIp] : [lanIp, peer]),
        listenPort: readPort(listener),
        backendPort: readPort(backend),
        proxyKey,
        tls: { cert, key: readFileSync(join(state, 'server.key')), minVersion: 'TLSv1.2' },
    };
}

function errorResponse(response, status, code, message, headers = {}) {
    if (response.headersSent) {
        response.destroy();
        return;
    }

    response.writeHead(status, {
        'Content-Type': 'application/json',
        'Cache-Control': 'no-store',
        Connection: 'close',
        ...headers,
    });
    response.end(JSON.stringify({ error: { code, message } }));
}

function forward(request, response, settings) {
    if (!settings.permittedPeers.has(request.socket.remoteAddress)) {
        errorResponse(response, 403, 'peer_not_allowed', 'This device address is not permitted.');
        return;
    }
    if (request.headers.host !== settings.lanIp + ':' + settings.listenPort
        && !(settings.listenPort === 443 && request.headers.host === settings.lanIp)) {
        errorResponse(response, 400, 'invalid_host', 'Use the LAN address in the server certificate.');
        return;
    }
    if (Object.keys(request.headers).some(name => name === 'forwarded' || name.startsWith('x-forwarded-')
        || name === 'x-real-ip' || name === 'x-taskbuddy-proxy-key')) {
        errorResponse(response, 400, 'untrusted_forwarding_headers', 'Do not send proxy forwarding headers.');
        return;
    }

    const method = routes.get(request.url);
    if (!method) {
        errorResponse(response, 404, 'unsupported_operation', 'This device operation is unavailable.');
        return;
    }
    if (request.method !== method) {
        errorResponse(response, 405, 'unsupported_operation', 'Use the method defined for this endpoint.', { Allow: method });
        return;
    }

    const contentLength = request.headers['content-length'];
    if (request.headers['transfer-encoding'] || (method === 'POST' && !/^\d+$/.test(contentLength ?? ''))
        || (method === 'GET' && contentLength !== undefined && contentLength !== '0')) {
        errorResponse(response, 400, 'invalid_request_length', 'Send device JSON with a Content-Length header.');
        return;
    }
    if (Number(contentLength) > maxBodyBytes) {
        errorResponse(response, 413, 'request_too_large', 'The device request exceeds 2048 bytes.');
        return;
    }

    const headers = {
        Accept: 'application/json',
        'X-Forwarded-Proto': 'https',
        'X-TaskBuddy-Proxy-Key': settings.proxyKey,
        Connection: 'close',
    };
    if (request.headers.authorization) headers.Authorization = request.headers.authorization;
    if (request.headers['content-type']) headers['Content-Type'] = request.headers['content-type'];
    if (contentLength !== undefined) headers['Content-Length'] = contentLength;

    const upstream = httpRequest({
        hostname: '127.0.0.1',
        port: settings.backendPort,
        path: request.url,
        method,
        headers,
        agent: false,
    }, result => {
        const status = result.statusCode;
        if ((status !== 200 && (status < 400 || status >= 500)) || !/^application\/json\b/i.test(result.headers['content-type'] ?? '')) {
            result.resume();
            errorResponse(response, 502, 'backend_unavailable', 'The device backend is unavailable.');
            return;
        }

        const outgoing = { 'Content-Type': 'application/json', 'Cache-Control': 'no-store', Connection: 'close' };
        if (result.headers['retry-after']) outgoing['Retry-After'] = result.headers['retry-after'];
        if (result.headers['www-authenticate']) outgoing['WWW-Authenticate'] = result.headers['www-authenticate'];
        response.writeHead(status, outgoing);
        result.on('error', () => response.destroy());
        result.pipe(response);
    });

    upstream.setTimeout(8000, () => upstream.destroy());
    upstream.on('error', () => errorResponse(response, 502, 'backend_unavailable', 'The device backend is unavailable.'));
    response.on('close', () => {
        if (!response.writableFinished) upstream.destroy();
    });
    request.on('error', () => upstream.destroy());
    request.pipe(upstream);
}

try {
    const settings = loadSettings();
    const server = createServer({
        ...settings.tls,
        maxHeaderSize: 4096,
        headersTimeout: 8000,
        requestTimeout: 12000,
        keepAliveTimeout: 3000,
    }, (request, response) => forward(request, response, settings));
    server.setTimeout(12000, socket => socket.destroy());
    server.on('error', error => {
        console.error('HTTPS listener could not start (' + (error.code ?? 'startup_error') + ').');
        process.exitCode = 1;
    });
    server.listen(settings.listenPort, settings.lanIp, () => {
        console.log('Device HTTPS on https://' + settings.lanIp + ':' + settings.listenPort + ' → 127.0.0.1:' + settings.backendPort);
    });
} catch (error) {
    console.error(error.code ? 'HTTPS configuration could not be loaded (' + error.code + ').' : error.message);
    process.exitCode = 1;
}
