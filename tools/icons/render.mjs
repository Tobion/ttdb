// Renders the PNG icons from public/favicon.svg (browser tab fallback, home screen, web manifest incl. maskable), the
// web manifest shortcut icons from shortcuts/*.svg and
// public/favicon.ico (the 32 px PNG in an ICO container), with the Playwright of tools/screenshots:
//   docker run --rm --user "$(id -u):$(id -g)" -e HOME=/tmp -v "$PWD":/work -w /work/tools/icons \
//       mcr.microsoft.com/playwright:v1.58.0-noble node render.mjs
import { chromium } from '../screenshots/node_modules/playwright/index.mjs';
import { readFileSync, writeFileSync } from 'node:fs';
const svg = readFileSync('../../public/favicon.svg', 'utf8');
// The clipboard on white, scaled by s around its centre (the board spans y 5.5–57 of the 64 box).
const onWhite = (background, s) => svg.replace(
    /<g id="clipboard" transform="[^"]*">/,
    `${background}<g id="clipboard" transform="translate(32 32) scale(${s}) translate(-32 -31.25)">`,
);
// Web manifest "maskable" (Android): white to the edges, the clipboard inside the safe zone (the central
// circle of 80 % diameter), so the system's circle mask shows the same white circle.
const maskable = onWhite('<rect width="64" height="64" fill="#fff"/>', 0.6);
// iPhone home screen: must be opaque (iOS fills transparency with black) and is rounded by the system.
const square = onWhite('<rect width="64" height="64" fill="#fff"/>', 0.8);
const browser = await chromium.launch();
for (const [file, size, source] of [
  ['favicon-32.png', 32, svg],
  ['apple-touch-icon.png', 180, square],
  // Web manifest ("any": desktop install, link previews): transparent like the favicon.
  ['icon-192.png', 192, svg],
  ['icon-512.png', 512, svg],
  ['icon-maskable-512.png', 512, maskable],
  // Web manifest shortcuts (long press on the installed app): maskable, the glyph inside the safe zone.
  ...['profile', 'players', 'clubs'].map((name) => [
    `shortcut-${name}.png`,
    192,
    readFileSync(`shortcuts/${name}.svg`, 'utf8'),
  ]),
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
