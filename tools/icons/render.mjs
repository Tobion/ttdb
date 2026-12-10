// Renders the PNG icons from public/favicon.svg (browser tab fallback, home screen, web manifest) and
// public/favicon.ico (the 32 px PNG in an ICO container), with the Playwright of tools/screenshots:
//   docker run --rm --user "$(id -u):$(id -g)" -e HOME=/tmp -v "$PWD":/work -w /work/tools/icons \
//       mcr.microsoft.com/playwright:v1.58.0-noble node render.mjs
import { chromium } from '../screenshots/node_modules/playwright/index.mjs';
import { readFileSync, writeFileSync } from 'node:fs';
const svg = readFileSync('../../public/favicon.svg', 'utf8');
// Home screen icons need an opaque background (iOS fills transparency with black): the clipboard at
// its natural size on a full-bleed square of the app's red (the system rounds the corners).
const square = svg.replace(
    /<g id="clipboard" transform="[^"]*">/,
    '<rect width="64" height="64" fill="#c8102e"/><g id="clipboard">',
);
const browser = await chromium.launch();
for (const [file, size, source] of [
  ['favicon-32.png', 32, svg],
  ['apple-touch-icon.png', 180, square],
  ['icon-192.png', 192, square],
  ['icon-512.png', 512, square],
]) {
  const page = await browser.newPage({ viewport: { width: size, height: size } });
  const uri = 'data:image/svg+xml;base64,' + Buffer.from(source).toString('base64');
  await page.setContent(`<body style="margin:0"><img src="${uri}" width="${size}" height="${size}" style="display:block"></body>`);
  await page.screenshot({ path: '../../public/' + file, omitBackground: true });
  await page.close();
}
await browser.close();

// favicon.ico for clients that ask for it without reading the page: one 32 px PNG in an ICO container.
const png = readFileSync('../../public/favicon-32.png');
const header = Buffer.alloc(22);
header.writeUInt16LE(0, 0);
header.writeUInt16LE(1, 2);
header.writeUInt16LE(1, 4);
header.writeUInt8(32, 6);
header.writeUInt8(32, 7);
header.writeUInt16LE(1, 10);
header.writeUInt16LE(32, 12);
header.writeUInt32LE(png.length, 14);
header.writeUInt32LE(22, 18);
writeFileSync('../../public/favicon.ico', Buffer.concat([header, png]));
