/**
 * Records the videos and the missing screenshots of the promo page against the demo instance.
 * Each flow is recorded once per breakpoint (same 1280 × 720 viewport, scaled video size).
 *
 *   OPINION_DEMO_URL=https://typo3-demo.ddev.site \
 *   OPINION_DEMO_ADMIN=admin OPINION_DEMO_ADMIN_PASSWORD=… \
 *   OPINION_DEMO_EDITOR=redakteur OPINION_DEMO_EDITOR_PASSWORD=… \
 *   node Build/Pages/record.mjs [flow …]
 *
 * Optional: OPINION_DEMO_MAIL_URL (Mailpit, for the email flow) and OPINION_DEMO_RESET, a shell
 * command run before each recording to bring the demo back to the same state, for example
 * "ddev snapshot restore opinion-promo" in the demo directory.
 *
 * Writes Build/Pages/media/<flow>-{mobile,tablet,desktop}.webm, <flow>-poster.webp and
 * Build/Pages/screenshots/*.webp. The demo is expected in English with Hotel Seeblick content
 * and an English feedback "The hotel opened in 1961 …" on the page "Über uns". One run sends about
 * nine feedbacks, so set the extension settings rateLimit = 0 and recipients to a neutral address
 * such as team@example.com (it is visible in the email video).
 */
import { execSync } from 'node:child_process';
import { mkdirSync, renameSync, rmSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const packagePath = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const require = createRequire(join(packagePath, 'Build', 'package.json'));
const { chromium } = require('playwright');

const env = (name) => {
  const value = process.env[name];
  if (!value) {
    throw new Error(`${name} is not set, see the header of Build/Pages/record.mjs`);
  }
  return value;
};
const base = env('OPINION_DEMO_URL').replace(/\/$/, '');
const users = {
  admin: [env('OPINION_DEMO_ADMIN'), env('OPINION_DEMO_ADMIN_PASSWORD')],
  editor: [env('OPINION_DEMO_EDITOR'), env('OPINION_DEMO_EDITOR_PASSWORD')],
};
const mediaPath = join(packagePath, 'Build', 'Pages', 'media');
const screenshotPath = join(packagePath, 'Build', 'Pages', 'screenshots');
const tmpPath = join(packagePath, '.Build', 'pages-recording');
// 16:9 like the laptop screen on the page
const viewport = { width: 1280, height: 720 };
// Neutral browser details in the collected data: no headless marker, no time zone or language of the machine
const browserOptions = {
  viewport,
  ignoreHTTPSErrors: true,
  locale: 'en-GB',
  timezoneId: 'Europe/Berlin',
  userAgent: 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36',
};
const sizes = { desktop: { width: 1280, height: 720 }, tablet: { width: 960, height: 540 }, mobile: { width: 640, height: 360 } };

// A dot that follows the mouse, so viewers can see what is clicked; re-shown above modal dialogs.
const pointerScript = () => {
  const show = () => {
    if (!document.body || window.opinionPointer) return;
    const dot = document.createElement('div');
    dot.popover = 'manual';
    dot.style.cssText = 'all:initial;position:fixed;inset:0 auto auto 0;width:22px;height:22px;margin:-11px 0 0 -11px;border-radius:50%;background:rgb(255 135 0 / .55);border:2px solid #fff;box-shadow:0 0 0 1px rgb(0 0 0 / .35);pointer-events:none;z-index:2147483647;translate:-100px -100px;transition:scale .12s;';
    document.body.append(dot);
    dot.showPopover();
    window.opinionPointer = dot;
    let modal = null;
    setInterval(() => {
      const current = document.querySelector('dialog:modal:last-of-type');
      if (current !== modal) {
        modal = current;
        dot.hidePopover();
        dot.showPopover();
      }
    }, 100);
    addEventListener('mousemove', (event) => { dot.style.translate = `${event.clientX}px ${event.clientY}px`; }, true);
    addEventListener('mousedown', () => { dot.style.scale = '0.7'; }, true);
    addEventListener('mouseup', () => { dot.style.scale = '1'; }, true);
    // Inside a frame the frame's own dot takes over
    addEventListener('mouseover', (event) => { if (event.target.tagName === 'IFRAME') dot.style.translate = '-100px -100px'; }, true);
    document.addEventListener('mouseleave', () => { dot.style.translate = '-100px -100px'; });
  };
  document.readyState === 'loading' ? addEventListener('DOMContentLoaded', show) : show();
};

const pause = (page, ms = 600) => page.waitForTimeout(ms);

// Poster frame and screenshots are taken on the desktop run only
let desktopRun = false;
let posterFrame = null;
const poster = async (page) => {
  if (desktopRun && !posterFrame) {
    await page.mouse.move(viewport.width - 2, viewport.height - 2);
    posterFrame = await page.screenshot();
  }
};
const pointerOpacity = (page, value) => Promise.all(page.frames().map((frame) => frame.evaluate((opacity) => {
  if (window.opinionPointer) window.opinionPointer.style.opacity = opacity;
}, value).catch(() => {})));
const shot = async (page, name) => {
  if (desktopRun) {
    await pointerOpacity(page, '0');
    writeFileSync(join(screenshotPath, `${name}.webp`), await encodeWebp(page.context().browser(), await page.screenshot(), 0.9));
    await pointerOpacity(page, '1');
  }
};

async function moveTo(page, locator) {
  await locator.scrollIntoViewIfNeeded();
  const box = await locator.boundingBox();
  if (!box) throw new Error(`Not visible: ${locator}`);
  await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2, { steps: 18 });
}

async function click(page, locator) {
  await moveTo(page, locator);
  await pause(page, 250);
  await page.mouse.down();
  await page.mouse.up();
  await pause(page, 450);
}

// Clicks the start of a link that wraps over several lines; its centre can be a gap
async function clickStart(page, locator) {
  await locator.scrollIntoViewIfNeeded();
  const box = await locator.boundingBox();
  await page.mouse.move(box.x + 12, box.y + 9, { steps: 18 });
  await pause(page, 250);
  await locator.click({ position: { x: 12, y: 9 } });
  await pause(page, 450);
}

async function type(page, locator, text) {
  await click(page, locator);
  await locator.pressSequentially(text, { delay: 35 });
  await pause(page);
}

async function drag(page, canvas, from, to) {
  const box = await canvas.boundingBox();
  const point = ([x, y]) => [box.x + box.width * x, box.y + box.height * y];
  const [x1, y1] = point(from);
  const [x2, y2] = point(to);
  await page.mouse.move(x1, y1, { steps: 15 });
  await page.mouse.down();
  await page.mouse.move(x2, y2, { steps: 20 });
  await page.mouse.up();
  await pause(page);
}

async function login(browser, user) {
  const context = await browser.newContext(browserOptions);
  const page = await context.newPage();
  // The first request after a database restore can fail while the demo warms up
  for (let attempt = 0; attempt < 5; attempt++) {
    await page.goto(`${base}/typo3/`).catch(() => {});
    if (await page.locator('input[name=username]').count()) break;
    await page.waitForTimeout(3000);
  }
  await page.fill('input[name=username]', users[user][0]);
  await page.fill('input[type=password]', users[user][1]);
  await page.click('button[type=submit]');
  await page.waitForURL(/\/typo3\/(?!login)/);
  await page.goto(`${base}/ueber-uns`);
  const consent = page.getByRole('button', { name: 'Got it!' });
  if (await consent.count()) await consent.click();
  const state = await context.storageState();
  await context.close();
  return state;
}

const adminPanel = (page) => page.locator('.typo3-adminPanel').first();
const annotation = (page) => page.locator('dialog.opinion-annotation');
const tool = (page, name) => annotation(page).getByRole('radio', { name, exact: true })
  .or(annotation(page).getByRole('button', { name, exact: true }));
const moduleFrame = (page) => page.frameLocator('iframe[name=list_frame]');
const openModule = async (page, identifier) => {
  await click(page, page.locator(`[data-modulemenu-identifier=${identifier}]`).first());
  await page.waitForLoadState('networkidle');
  await pause(page, 900);
};
const openDialog = async (page, message) => {
  await page.goto(`${base}/ueber-uns`);
  await pause(page, 1200);
  await click(page, adminPanel(page).getByText('Feedback', { exact: true }).first());
  await type(page, page.getByRole('textbox', { name: 'Description' }), message);
};
const send = async (page) => {
  await click(page, page.getByRole('button', { name: 'Send', exact: true }));
  await page.getByText('Your feedback has been sent').waitFor({ timeout: 60000 });
  await pause(page, 2500);
};

const flows = {
  // An editor opens the dialog in the admin panel, takes and marks up a screenshot and sends it.
  screenshot: { user: 'editor', async run(page) {
    await openDialog(page, 'The hotel opened in 1961, not 1962. Please correct the year.');
    await click(page, page.getByRole('button', { name: 'Take screenshot' }));
    await page.locator('.opinion-dialog__preview-wrapper:not([hidden])').waitFor();
    await pause(page);
    await click(page, page.getByRole('button', { name: 'Mark up' }));
    const canvas = annotation(page).locator('.opinion-annotation__canvas');
    await canvas.waitFor();
    await pause(page);
    await click(page, tool(page, 'Rectangle'));
    await drag(page, canvas, [0.064, 0.273], [0.818, 0.335]);
    await click(page, tool(page, 'Blue'));
    await click(page, tool(page, 'Arrow'));
    await drag(page, canvas, [0.405, 0.537], [0.298, 0.33]);
    await click(page, tool(page, 'Red'));
    await click(page, tool(page, 'Pin with comment'));
    await drag(page, canvas, [0.298, 0.268], [0.298, 0.268]);
    await type(page, annotation(page).getByRole('textbox', { name: 'Comment for pin 1' }), 'The chronicle says 1961.');
    await click(page, annotation(page).getByRole('button', { name: 'Add' }));
    await click(page, tool(page, 'Black out'));
    await drag(page, canvas, [0.361, 0.289], [0.447, 0.325]);
    await poster(page);
    await pause(page, 900);
    await click(page, annotation(page).getByRole('button', { name: 'Apply' }));
    await pause(page, 900);
    await send(page);
  } },

  // An editor records the tab with a few clicks on the page and sends the video.
  video: { user: 'editor', async run(page) {
    await openDialog(page, 'The menu Erleben closes before I can reach a sub page.');
    await click(page, page.getByRole('switch'));
    await poster(page);
    await click(page, page.getByRole('button', { name: 'Start recording' }));
    await page.locator('dialog.opinion-dialog[open]').waitFor({ state: 'detached' }).catch(() => {});
    await page.getByRole('region', { name: 'Recording' }).waitFor();
    await pause(page, 1200);
    // The dropdown toggle next to "Erleben"; following a link would end the recording
    const toggle = page.locator('nav [aria-expanded]').first();
    await click(page, toggle);
    await pause(page, 400);
    await shot(page, 'VideoRecording');
    await pause(page, 1500);
    await click(page, toggle);
    await pause(page, 800);
    await click(page, page.getByText('Gut zu wissen'));
    await pause(page, 800);
    await page.mouse.wheel(0, 400);
    await pause(page, 1500);
    await page.mouse.wheel(0, -400);
    await pause(page, 1000);
    await click(page, page.getByRole('region', { name: 'Recording' }).getByRole('button', { name: 'Stop' }));
    await page.locator('dialog.opinion-dialog video').waitFor();
    await pause(page, 1500);
    await send(page);
  } },

  // An administrator answers in the conversation, sets a status and opens the collected details.
  backend: { user: 'admin', async run(page) {
    await page.goto(`${base}/typo3/`);
    await pause(page, 1000);
    await openModule(page, 'opinion_feedback');
    await clickStart(page, moduleFrame(page).getByRole('link').filter({ hasText: 'The hotel opened' }).first());
    await page.waitForLoadState('networkidle');
    await pause(page, 1200);
    await type(page, moduleFrame(page).locator('textarea[name=message]'), 'Thank you, we correct the year today.');
    await moveTo(page, moduleFrame(page).locator('select[name=status]'));
    await moduleFrame(page).locator('select[name=status]').selectOption({ label: 'In progress' });
    await pause(page);
    await click(page, moduleFrame(page).getByRole('button', { name: 'Save' }));
    await page.waitForLoadState('networkidle');
    await pause(page, 1500);
    await moduleFrame(page).getByRole('heading', { name: 'Conversation' }).evaluate((element) => element.scrollIntoView({ behavior: 'smooth', block: 'start' }));
    await pause(page, 1500);
    await poster(page);
    const details = moduleFrame(page).locator('summary').filter({ hasText: 'Browser and device' });
    await details.evaluate((element) => element.scrollIntoView({ behavior: 'smooth', block: 'center' }));
    await pause(page, 1000);
    await click(page, details);
    await pause(page, 1200);
    await moduleFrame(page).getByText('Collected details', { exact: true }).evaluate((element) => {
      scrollTo({ top: element.getBoundingClientRect().top + scrollY - 150, behavior: 'smooth' });
    });
    await pause(page, 2000);
    await shot(page, 'CollectedDetails');
    await pause(page, 3000);
  } },

  // The open feedback of a page in the admin panel, in the page module and on the dashboard.
  'open-feedback': { user: 'editor', async run(page) {
    await page.goto(`${base}/ueber-uns`);
    await pause(page, 1200);
    await click(page, adminPanel(page).getByText('Feedback on this page').first());
    await pause(page, 2500);
    await poster(page);
    await page.goto(`${base}/typo3/`);
    await pause(page, 800);
    await openModule(page, 'web_layout');
    await type(page, page.getByPlaceholder('Search page tree'), 'Über uns');
    await pause(page, 1200);
    await click(page, page.getByRole('treeitem').filter({ hasText: 'Über uns' }).last());
    await page.waitForLoadState('networkidle');
    await pause(page, 3000);
    await openModule(page, 'dashboard');
    await pause(page, 3000);
  } },

  // The email of a feedback in Mailpit; the feedback is sent first, outside the recording.
  email: { user: 'admin', prepare: 'screenshot', async run(page) {
    const mail = (process.env.OPINION_DEMO_MAIL_URL ?? base.replace(/(:\d+)?$/, ':8026')).replace(/\/$/, '');
    await page.goto(mail);
    await pause(page, 1500);
    await click(page, page.getByText('The hotel opened in 1961').first());
    await page.waitForLoadState('networkidle');
    await pause(page, 3000);
    await shot(page, 'Email');
    const body = page.frameLocator('iframe').first().locator('body');
    await moveTo(page, body);
    for (let i = 0; i < 10; i++) {
      await page.mouse.wheel(0, 200);
      await pause(page, 1100);
    }
    await poster(page);
    await pause(page, 5000);
  } },

  // Extension configuration, screenshot only.
  configuration: { user: 'admin', video: false, async run(page) {
    await page.goto(`${base}/typo3/`);
    await openModule(page, 'system_settings');
    const verify = page.locator('input[type=password]:visible');
    if (await verify.count()) {
      await verify.fill(users.admin[1]);
      await verify.press('Enter');
      await page.waitForLoadState('networkidle');
      await pause(page, 1500);
    }
    await click(page, moduleFrame(page).getByRole('button', { name: /Configure extensions/i }).first());
    await pause(page, 1500);
    await click(page, page.getByText('opinion', { exact: true }).first());
    await pause(page, 1500);
    // Typed for the picture only, the form is not saved
    await type(page, page.getByRole('textbox', { name: /Disabled delivery channels/ }).or(page.locator('input[name*=disabledDeliveryChannels]')).first(), 'email');
    await pause(page, 500);
    await shot(page, 'ExtensionConfiguration');
  } },
};

async function encodeWebp(browser, png, quality = 0.8) {
  const page = await browser.newPage();
  const data = await page.evaluate(async ([dataUrl, quality]) => {
    const img = new Image();
    img.src = dataUrl;
    await img.decode();
    const canvas = document.createElement('canvas');
    canvas.width = img.naturalWidth;
    canvas.height = img.naturalHeight;
    canvas.getContext('2d').drawImage(img, 0, 0);
    const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/webp', quality));
    const bytes = new Uint8Array(await blob.arrayBuffer());
    let binary = '';
    for (const byte of bytes) binary += String.fromCharCode(byte);
    return btoa(binary);
  }, [`data:image/png;base64,${png.toString('base64')}`, quality]);
  await page.close();
  return Buffer.from(data, 'base64');
}

const only = process.argv.slice(2);
const names = only.length ? only : Object.keys(flows);
const variants = Object.entries(sizes).filter(([variant]) => !process.env.RECORD_VARIANTS || process.env.RECORD_VARIANTS.includes(variant));
mkdirSync(mediaPath, { recursive: true });
mkdirSync(screenshotPath, { recursive: true });

// The "chromium" channel runs the new headless mode, which supports tab capture
const browser = await chromium.launch({ args: ['--auto-accept-this-tab-capture'], channel: 'chromium' });
try {
  for (const name of names) {
    const flow = flows[name];
    for (const [variant, size] of flow.video === false ? [['desktop', null]] : variants) {
      if (process.env.OPINION_DEMO_RESET) {
        execSync(process.env.OPINION_DEMO_RESET, { stdio: 'ignore' });
      }
      if (flow.prepare) {
        desktopRun = false;
        const prepare = await browser.newContext({ ...browserOptions, storageState: await login(browser, flows[flow.prepare].user) });
        await flows[flow.prepare].run(await prepare.newPage());
        await prepare.close();
      }
      // After the reset: a restored database has no sessions from before
      const state = await login(browser, flow.user);
      rmSync(tmpPath, { recursive: true, force: true });
      const context = await browser.newContext({
        ...browserOptions,
        storageState: state,
        ...(size ? { recordVideo: { dir: tmpPath, size } } : {}),
      });
      await context.addInitScript(pointerScript);
      const page = await context.newPage();
      desktopRun = variant === 'desktop';
      posterFrame = null;
      const started = Date.now();
      try {
        await flow.run(page);
      } catch (error) {
        await page.screenshot({ path: join(packagePath, '.Build', `pages-recording-${name}-failed.png`) });
        throw error;
      }
      const video = page.video();
      await context.close();
      if (posterFrame) {
        writeFileSync(join(mediaPath, `${name}-poster.webp`), await encodeWebp(browser, posterFrame));
      }
      if (video) {
        renameSync(await video.path(), join(mediaPath, `${name}-${variant}.webm`));
      }
      console.log(`${name}-${variant} ${((Date.now() - started) / 1000).toFixed(1)} s`);
    }
  }
} finally {
  await browser.close();
  rmSync(tmpPath, { recursive: true, force: true });
}
