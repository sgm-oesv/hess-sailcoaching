import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';

const root = process.cwd();
const contentPath = path.join(root, 'database/content/site-content.json');
const assetsPath = path.join(root, 'database/content/assets.json');
const content = JSON.parse(fs.readFileSync(contentPath, 'utf8'));
const assetConfig = JSON.parse(fs.readFileSync(assetsPath, 'utf8'));
const urls = [...new Set([...(assetConfig.urls ?? []), assetConfig.logo, assetConfig.favicon].filter(Boolean))];
const map = new Map();
const failures = [];
let downloaded = 0;
let reused = 0;
let totalBytes = 0;
let cursor = 0;

const extensionFor = (url) => {
  const pathname = new URL(url).pathname;
  const match = pathname.match(/\.([a-z0-9]{1,5})$/i);
  return match ? match[1].toLowerCase() : 'bin';
};

const filenameFor = (url) => {
  const pathname = decodeURIComponent(new URL(url).pathname);
  const base = pathname.split('/').pop() ?? 'asset';
  const extension = extensionFor(url);
  const stem = base.slice(0, base.length - extension.length - 1)
    .normalize('NFKD')
    .replace(/[^a-zA-Z0-9_-]+/g, '-')
    .replace(/^-+|-+$/g, '')
    .slice(0, 64)
    .toLowerCase() || 'asset';
  const hash = crypto.createHash('sha256').update(url).digest('hex').slice(0, 8);
  return `${stem}-${hash}.${extension}`;
};

const localPathFor = (url) => {
  if (url === assetConfig.logo) return 'assets/images/logo.png';
  if (url === assetConfig.favicon) return 'favicon.ico';
  const extension = extensionFor(url);
  if (extension === 'pdf') return `assets/documents/${filenameFor(url)}`;
  return `assets/images/imported/${filenameFor(url)}`;
};

const download = async (url) => {
  const localPath = localPathFor(url);
  const destination = path.join(root, 'public', localPath);
  if (fs.existsSync(destination) && fs.statSync(destination).size > 0) {
    map.set(url, localPath);
    reused++;
    totalBytes += fs.statSync(destination).size;
    return;
  }

  const response = await fetch(url, {
    redirect: 'follow',
    signal: AbortSignal.timeout(45000),
    headers: { 'User-Agent': 'HessSailcoaching-Relaunch-Asset-Import/1.0' },
  });
  if (!response.ok) throw new Error(`HTTP ${response.status}`);
  const contentType = response.headers.get('content-type') ?? '';
  if (contentType.includes('text/html')) throw new Error(`Unerwarteter HTML-Inhalt (${contentType})`);
  const buffer = Buffer.from(await response.arrayBuffer());
  if (buffer.length === 0) throw new Error('Leere Datei');
  if (buffer.length > 25 * 1024 * 1024) throw new Error('Datei größer als 25 MB');
  const extension = extensionFor(url);
  if (extension === 'pdf' && buffer.subarray(0, 4).toString() !== '%PDF') throw new Error('Keine gültige PDF-Signatur');
  if (['jpg', 'jpeg'].includes(extension) && buffer[0] !== 0xff) throw new Error('Keine gültige JPEG-Signatur');
  if (extension === 'png' && buffer.subarray(1, 4).toString() !== 'PNG') throw new Error('Keine gültige PNG-Signatur');

  fs.mkdirSync(path.dirname(destination), { recursive: true });
  fs.writeFileSync(destination, buffer);
  map.set(url, localPath);
  downloaded++;
  totalBytes += buffer.length;
};

const worker = async () => {
  while (cursor < urls.length) {
    const index = cursor++;
    const url = urls[index];
    try {
      await download(url);
      console.log(`OK   ${url} -> ${map.get(url)}`);
    } catch (error) {
      failures.push({ url, error: error.message });
      console.error(`FAIL ${url}: ${error.message}`);
    }
  }
};

await Promise.all(Array.from({ length: 6 }, () => worker()));

const replaceUrls = (value) => {
  let text = value;
  for (const [remote, local] of map) {
    text = text.split(remote).join(local);
  }
  return text;
};

for (const page of content.pages) {
  for (const translation of Object.values(page.translations)) {
    if (translation.header_image && map.has(translation.header_image)) {
      translation.header_image = map.get(translation.header_image);
    }
    translation.content = replaceUrls(translation.content);
  }
}
if (content.settings.default_header_image && map.has(content.settings.default_header_image)) {
  content.settings.default_header_image = map.get(content.settings.default_header_image);
}
for (const key of ['logo', 'favicon']) {
  if (content.assets[key] && map.has(content.assets[key])) {
    content.assets[key] = map.get(content.assets[key]);
  }
}
content.metadata.assetImports = {
  completedAt: new Date().toISOString(),
  downloaded,
  reused,
  failed: failures.length,
  totalBytes,
};

fs.writeFileSync(contentPath, JSON.stringify(content, null, 2));
fs.writeFileSync(path.join(root, 'database/content/asset-map.json'), JSON.stringify({
  map: Object.fromEntries(map),
  failures,
}, null, 2));

console.log(`\n${downloaded} geladen, ${reused} wiederverwendet, ${failures.length} Fehler, ${(totalBytes / 1024 / 1024).toFixed(2)} MB.`);
if (failures.length > 0) process.exitCode = 1;
