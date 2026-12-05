// Mounts a prebuilt engine release in a console that was built without the engine, the way
// a Fleetbase 0.9 console mounts a registry install at boot, and fails unless it is accepted.
// The console is served on :4200 and a stub of the registry API (the runtime manifest and the
// release files) on :8000, so the console must have been built with API_HOST=http://localhost:8000.
// Usage: node mount-check.mjs <console dist built without the engine> <release folder>
//   (the folder `fleetbase-build-engine-release` wrote for the engine, holding manifest.json)
// Env: CHROME_PATH (optional browser binary). Needs playwright-core or playwright installed.
import { createRequire } from 'node:module';
import { createReadStream, readFileSync, statSync } from 'node:fs';
import { createServer } from 'node:http';
import { extname, join, normalize, resolve, sep } from 'node:path';

const require = createRequire(join(process.cwd(), 'noop.js'));
let playwright;
// Literal package names, so nothing is required from a computed string.
for (const load of [() => require('playwright-core'), () => require('playwright')]) {
    try {
        playwright = load();
        break;
    } catch {
        // try the next package
    }
}
if (!playwright) {
    console.error('Install playwright-core first.');
    process.exit(1);
}

const [hostArg, releaseArg] = process.argv.slice(2);
if (!hostArg || !releaseArg) {
    console.error('Usage: node mount-check.mjs <console dist> <release folder>');
    process.exit(1);
}
const host = resolve(hostArg);
const release = resolve(releaseArg);
const manifest = JSON.parse(readFileSync(join(release, 'manifest.json'), 'utf8'));
const NAME = manifest.name;
const API = 'http://localhost:8000';
const FILES = `/~registry/v1/engines/files/${NAME}/${manifest.version}/`;
const types = { '.js': 'text/javascript', '.css': 'text/css', '.json': 'application/json', '.html': 'text/html', '.svg': 'image/svg+xml', '.png': 'image/png' };

function fileIn(root, urlPath) {
    const candidate = normalize(join(root, decodeURIComponent(urlPath)));
    try {
        return candidate.startsWith(root + sep) && statSync(candidate).isFile() ? candidate : null;
    } catch {
        return null;
    }
}

function send(response, file, headers = {}) {
    response.writeHead(200, { ...headers, 'content-type': types[extname(file)] || 'application/octet-stream' });
    createReadStream(file).pipe(response);
}

// The console: files from the dist, index.html for any other path.
const consoleServer = createServer((request, response) => {
    send(response, fileIn(host, new URL(request.url, 'http://x').pathname) ?? join(host, 'index.html'));
}).listen(4200);

// The registry API, as registry-bridge serves it: the runtime manifest, then the release's files.
const apiServer = createServer((request, response) => {
    const cors = {
        'access-control-allow-origin': request.headers.origin || '*',
        'access-control-allow-headers': '*',
        'access-control-allow-credentials': 'true',
        'access-control-allow-methods': '*',
    };
    const { pathname } = new URL(request.url, 'http://x');
    if (request.method === 'OPTIONS') {
        response.writeHead(204, cors);
        return response.end();
    }
    if (pathname === '/~registry/v1/engines/runtime') {
        const engine = { name: NAME, version: manifest.version, ...manifest.runtime, baseUrl: API + FILES, manifest: 'manifest.json', requires: manifest.requires.modules };
        response.writeHead(200, { ...cors, 'content-type': 'application/json' });
        return response.end(JSON.stringify({ engines: [engine] }));
    }
    const file = pathname.startsWith(FILES) ? fileIn(release, pathname.slice(FILES.length)) : null;
    if (file) {
        return send(response, file, cors);
    }
    response.writeHead(404, { ...cors, 'content-type': 'application/json' });
    response.end('{}');
}).listen(8000);

const requested = [];
const problems = [];
const browser = await playwright.chromium.launch({ executablePath: process.env.CHROME_PATH || undefined });
try {
    const page = await browser.newPage();
    page.on('request', (request) => requested.push(request.url()));
    // The stub answers only the engine endpoints, so the console's other API calls fail; those are not the check.
    page.on('console', (message) => {
        if (message.type() === 'error' && /runtime-engines/i.test(message.text())) {
            problems.push(message.text());
        }
    });
    await page.goto('http://localhost:4200/', { waitUntil: 'networkidle', timeout: 120000 });
    await page.waitForFunction(() => Boolean(window.requirejs?.entries?.['@fleetbase/ember-core/utils/runtime-engines']), null, { timeout: 60000 });

    const seen = await page.evaluate((name) => {
        const requirejs = window.requirejs;
        const runtime = requirejs('@fleetbase/ember-core/utils/runtime-engines');
        return {
            accepted: runtime.getRuntimeEngines().map((engine) => engine.name),
            rejected: runtime.getRejectedRuntimeEngines().map((engine) => `${engine.name} (${engine.reason}: ${(engine.missing ?? []).join(', ')})`),
            routes: Boolean(requirejs.entries[`${name}/routes`]),
            hostComponents: Object.keys(requirejs.entries).filter((entry) => entry.startsWith('@fleetbase/console/components/quickbooks')).length,
            config: Boolean(document.querySelector(`meta[name="${name}/config/environment"]`)),
            loader: Boolean(runtime.getRuntimeExtensionLoader(name)),
        };
    }, NAME);

    if (!seen.accepted.includes(NAME)) {
        problems.push(`the console did not accept ${NAME}: ${seen.rejected.join('; ') || 'not in the runtime manifest'}`);
    }
    for (const [what, ok] of [
        ['route map', seen.routes],
        ['host components', seen.hostComponents > 0],
        ['config meta tag', seen.config],
        ['extension loader', seen.loader],
    ]) {
        if (!ok) {
            problems.push(`the ${what} of ${NAME} was not registered`);
        }
    }
    // The engine bundle stays lazy: nothing needs the engine on the sign-in page.
    const bundle = manifest.runtime.bundle.assets.map((asset) => asset.uri).find((uri) => uri.endsWith('.js') && uri.startsWith('assets/engine-') && !uri.includes('vendor'));
    if (bundle && requested.some((url) => url.endsWith(bundle))) {
        problems.push('the engine bundle was fetched at boot; it should load when the engine is first used');
    }
    console.log(`${NAME}@${manifest.version}: ${JSON.stringify(seen)}`);
} finally {
    await browser.close();
    consoleServer.close();
    apiServer.close();
}

if (problems.length > 0) {
    console.error(problems.join('\n'));
    process.exit(1);
}
console.log('The engine is mounted in a console built without it.');
