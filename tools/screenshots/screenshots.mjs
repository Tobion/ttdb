// Screenshots for the guides (docs/*.md): one per feature, desktop
// width, light mode, from the local dev instance with the dev fixtures (fake data). Run via `make
// screenshots` (all) or `make screenshots only=match-dates` (some, separated by spaces); logs in with the login link
// from Mailpit. Output: assets/guide/<name>.png
import { chromium } from 'playwright';
import { readFileSync } from 'node:fs';

const base = process.env.BASE_URL ?? 'http://localhost:8080';
const mailpit = process.env.MAILPIT_URL ?? 'http://localhost:8025';
const out = new URL('../../assets/guide/', import.meta.url).pathname;
const ids = JSON.parse(readFileSync(new URL('urls.json', import.meta.url), 'utf8'));

// name, path, optional: element to scroll into view (sections further down a page) and where (start/center)
const clubAdminShots = [
    ['club-overview', `/club-admin/${ids.club}`],
    ['club-players', `/club-admin/${ids.club}/players`],
    ['club-teams', `/club-admin/${ids.club}/teams`],
    ['club-tournaments', `/club-admin/${ids.club}/tournaments`],
    ['club-venues', `/club-admin/${ids.club}/venues`],
    ['club-profile', `/club-admin/${ids.club}/profile`],
    ['match-report', `/match/${ids.openMatch}/edit`],
    ['match-dates', `/match/${ids.openMatch}/dates`],
    ['club-calendar', `/club/${ids.club}`, '.calendar-links', 'center'],
];
const tkShots = [
    ['admin-dashboard', '/admin'],
    ['admin-seasons', '/admin/season'],
    ['admin-accounts', '/admin/app-user'],
    ['admin-registrations', `/admin/player-registration?filters[season][comparison]==&filters[season][value]=${ids.seasonId}`],
    ['admin-teams', '/admin/team'],
    ['admin-schedule', `/admin/match-group/${ids.group}/schedule`],
    ['admin-matches', '/admin/team-match'],
    ['match-tk', `/match/${ids.playedMatch}/edit`, '.admin-section'],
    ['admin-cup-draw', `/admin/category/${ids.cupCategory}/cup-draw`],
    ['admin-tournament-entries', `/admin/competition/${ids.tournament}/entries`],
    ['admin-tournament-draw', `/admin/tournament-round/${ids.round}/draw?category=${ids.roundCategory}`],
    ['tournament-results', `/tournament-group/${ids.tournamentGroup}/edit`],
    ['admin-texts', '/admin/content-block'],
];

async function loggedIn(browser, email) {
    const context = await browser.newContext({ viewport: { width: 1280, height: 860 }, colorScheme: 'light', locale: 'de-CH' });
    const page = await context.newPage();
    const since = Date.now();
    await page.goto(`${base}/login`);
    await page.locator('input[type="email"]').fill(email);
    await page.locator('form button[type="submit"]').click();
    await page.waitForLoadState('networkidle');

    let link = null;
    for (let attempt = 0; attempt < 20 && null === link; attempt++) {
        const search = await (await fetch(`${mailpit}/api/v1/search?query=${encodeURIComponent(`to:"${email}"`)}&limit=1`)).json();
        const message = search.messages?.[0];
        if (message && Date.parse(message.Created) >= since - 1000) {
            const body = await (await fetch(`${mailpit}/api/v1/message/${message.ID}`)).json();
            link = (body.Text ?? '').match(/https?:\/\/\S+\/login\/check\S*/)?.[0] ?? null;
        }
        if (null === link) await new Promise((resolve) => setTimeout(resolve, 250));
    }
    if (null === link) throw new Error(`No login link for ${email} in Mailpit.`);

    // The link carries the configured host; open it on the instance being screenshotted.
    const url = new URL(link);
    await page.goto(base + url.pathname + url.search);
    return { context, page };
}

async function shoot(page, [name, path, scrollTo, block = 'start']) {
    await page.goto(base + path, { waitUntil: 'networkidle' });
    await page.addStyleTag({ content: '.sf-toolbar, .sf-minitoolbar { display: none !important; }' });
    if (scrollTo) {
        await page.locator(scrollTo).first().evaluate((element, where) => element.scrollIntoView({ block: where }), block);
    }
    await page.screenshot({ path: `${out}${name}.png` });
    console.log(`${name}.png  ${path}`);
}

// Swiss German UI and date inputs (dd.mm.yyyy instead of the browser's US default)
const only = process.argv.slice(2);
const browser = await chromium.launch({ args: ['--lang=de-CH'] });
for (const [email, all] of [[ids.clubAdmin, clubAdminShots], [ids.tk, tkShots]]) {
    const shots = all.filter(([name]) => 0 === only.length || only.includes(name));
    if (0 === shots.length) continue;
    const { context, page } = await loggedIn(browser, email);
    for (const shot of shots) await shoot(page, shot);
    await context.close();
}
await browser.close();
