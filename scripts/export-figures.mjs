// Export the versioned geometry bank from sequential_math_fresh to PNG for quiz uploads.
// Usage: node scripts/export-figures.mjs [path/to/sequential_math_fresh]
import fs from 'node:fs';
import path from 'node:path';
import {createRequire} from 'node:module';
import {fileURLToPath, pathToFileURL} from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const source = path.resolve(process.argv[2] || path.join(root, '../../sequential_math_fresh'));
const bank = await import(pathToFileURL(path.join(source, 'src/domains/arithmetic/screeningFigures.js')).href);
const {chromium} = createRequire(path.join(root, 'tests/browser/package.json'))('playwright');
const out = path.join(root, 'assets/figures');
fs.mkdirSync(out, {recursive:true});

const slug = name => name.toLocaleLowerCase('sv').replace(/[åä]/g, 'a').replace(/ö/g, 'o')
    .replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');

const browser = await chromium.launch();
const page = await browser.newPage({viewport:{width:160, height:130}, deviceScaleFactor:3});
const index = [];
for (const figure of bank.screeningFigures) {
    const svg = bank.screeningFigureSvg(figure.id, figure.version);
    await page.setContent(`<body style="margin:0;background:#fff">${svg.replace('<svg ', '<svg width="160" height="130" ')}</body>`);
    const file = `${slug(figure.nameSv)}.png`;
    await page.screenshot({path:path.join(out, file)});
    index.push({file, id:figure.id, version:figure.version, nameSv:figure.nameSv, tags:figure.tags,
        properties:figure.properties, dimensions:figure.dimensions});
}
await browser.close();
fs.writeFileSync(path.join(out, 'index.json'), JSON.stringify(index, null, 2) + '\n');
console.log(`Exported ${index.length} figures to ${path.relative(root, out)}`);
