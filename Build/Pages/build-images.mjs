/**
 * Writes the screenshots of the promo page as WebP into the given directory: <name>-crop.webp
 * (the relevant part, shown on the page at every width) and <name>-full.webp (the whole image,
 * opened by a click on the crop). Encoded by Playwright's Chromium, so no image tool is needed. Usage: node Build/Pages/build-images.mjs <target-dir>
 */
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const packagePath = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const require = createRequire(join(packagePath, 'Build', 'package.json'));
const { chromium } = require('playwright');

const docs = join(packagePath, 'Documentation', 'Images');
const own = join(packagePath, 'Build', 'Pages', 'screenshots');

// Crop per screenshot in source pixels: the part the section text talks about, 16:9 like the
// laptop screen (the two screenshots outside the laptop keep their own ratio). VideoRecording
// has none: the open menu and the recording bar are too far apart for a crop.
const screenshots = {
  AnnotationEditor: { dir: docs, crop: [0, 280, 1280, 720] },
  ModuleDetailView: { dir: docs, crop: [490, 870, 960, 540] },
  PageModuleFeedback: { dir: docs, crop: [560, 200, 710, 400] },
  AdminPanelPageFeedback: { dir: docs, crop: [20, 180, 760, 240] },
  DashboardWidgets: { dir: docs, crop: [255, 140, 505, 220] },
  VideoRecording: { dir: own },
  CollectedDetails: { dir: own, crop: [250, 140, 1030, 580] },
  Email: { dir: own, crop: [320, 60, 960, 540] },
  ExtensionConfiguration: { dir: own, crop: [170, 170, 960, 540] },
  // A message of the manual test in the demo, beside the text: no crop, its own ratio
  Slack: { dir: own },
};
const widths = { crop: 1280, full: 1600 };

const target = process.argv[2];
if (!target) {
  throw new Error('Usage: node Build/Pages/build-images.mjs <target-dir>');
}
mkdirSync(target, { recursive: true });

const browser = await chromium.launch();
const page = await browser.newPage();
try {
  for (const [name, { dir, crop }] of Object.entries(screenshots)) {
    // The documentation keeps PNG, the recorded screenshots are WebP
    const source = [join(dir, `${name}.webp`), join(dir, `${name}.png`)].find(existsSync);
    if (!source) throw new Error(`Missing screenshot ${name} in ${dir}`);
    const type = source.endsWith('.webp') ? 'image/webp' : 'image/png';
    const dataUrl = `data:${type};base64,${readFileSync(source).toString('base64')}`;
    for (const [variant, maxWidth] of Object.entries(widths)) {
      const result = await page.evaluate(async ({ dataUrl, crop, maxWidth }) => {
        const img = new Image();
        img.src = dataUrl;
        await img.decode();
        const [x, y, w, h] = crop ?? [0, 0, img.naturalWidth, img.naturalHeight];
        const scale = Math.min(1, maxWidth / w);
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(w * scale);
        canvas.height = Math.round(h * scale);
        const ctx = canvas.getContext('2d');
        ctx.imageSmoothingQuality = 'high';
        ctx.drawImage(img, x, y, w, h, 0, 0, canvas.width, canvas.height);
        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/webp', 0.85));
        const bytes = new Uint8Array(await blob.arrayBuffer());
        let binary = '';
        for (const byte of bytes) binary += String.fromCharCode(byte);
        return { data: btoa(binary), width: canvas.width, height: canvas.height };
      }, { dataUrl, crop: variant === 'crop' ? crop : null, maxWidth });
      writeFileSync(join(target, `${name}-${variant}.webp`), Buffer.from(result.data, 'base64'));
      console.log(`${name}-${variant}.webp ${result.width}x${result.height}`);
    }
  }
} finally {
  await browser.close();
}
