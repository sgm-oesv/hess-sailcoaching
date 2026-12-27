import http from 'node:http';

let PHP;
let PHPRequestHandler;
let loadNodeRuntime;
let createNodeFsMountHandler;
try {
  ({ PHP, PHPRequestHandler } = await import('@php-wasm/universal'));
  ({ loadNodeRuntime, createNodeFsMountHandler } = await import('@php-wasm/node'));
} catch {
  ({ PHP, PHPRequestHandler } = await import('../.tools/php-wasm/node_modules/@php-wasm/universal/index.js'));
  ({ loadNodeRuntime, createNodeFsMountHandler } = await import('../.tools/php-wasm/node_modules/@php-wasm/node/index.js'));
}

const root = process.cwd();
const port = Number(process.env.PORT ?? 8085);
const origin = `http://127.0.0.1:${port}`;
const php = new PHP(await loadNodeRuntime(process.env.PHP_VERSION ?? '8.3', { emscriptenOptions: { processId: process.pid } }));
await php.mount('/workspace', createNodeFsMountHandler(root));
php.chdir('/workspace');
const handler = new PHPRequestHandler({
  php,
  documentRoot: '/workspace/public',
  absoluteUrl: origin,
  cookieStore: false,
  rewriteRules: [{
    match: /^\/(?!assets\/|uploads\/|favicon\.ico|index\.php|router\.php)(.*)$/,
    replacement: '/index.php?route=$1',
  }],
});

const server = http.createServer(async (request, response) => {
  try {
    const chunks = [];
    for await (const chunk of request) chunks.push(chunk);
    const headers = {};
    for (const [name, value] of Object.entries(request.headers)) {
      if (value !== undefined) headers[name] = Array.isArray(value) ? value.join(', ') : value;
    }
    headers.host = `127.0.0.1:${port}`;
    const result = await handler.request({
      url: request.url ?? '/',
      method: request.method ?? 'GET',
      headers,
      body: new Uint8Array(Buffer.concat(chunks)),
    });
    response.writeHead(result.httpStatusCode, result.headers);
    response.end(Buffer.from(result.bytes));
  } catch (error) {
    console.error(error);
    response.writeHead(500, { 'Content-Type': 'text/plain; charset=utf-8' });
    response.end('Preview-Fehler: ' + error.message);
  }
});

server.listen(port, '127.0.0.1', () => {
  console.log(`Hess Sailcoaching Preview: ${origin}`);
});

const shutdown = async () => {
  server.close();
  try { await handler[Symbol.asyncDispose](); } catch {}
  process.exit(0);
};
process.on('SIGINT', shutdown);
process.on('SIGTERM', shutdown);
