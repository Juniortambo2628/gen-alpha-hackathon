// Writes the deck icon set (config/decks.php → icons) as plain SVG files in resources/icons, for the PDF
// renderer (the server has no Node). Re-run after changing the icon list: node scripts/export-deck-icons.mjs
import { execFileSync } from 'node:child_process';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { pathToFileURL } from 'node:url';

const require = createRequire(import.meta.url);
const names = JSON.parse(execFileSync('php', ['-r', "echo json_encode((require 'config/decks.php')['icons']);"]).toString());
const dir = require.resolve('lucide-react').replace(/dist\/.*$/, 'dist/esm/icons/');
mkdirSync('resources/icons', { recursive: true });

const attrs = (o) => Object.entries(o).filter(([k]) => k !== 'key').map(([k, v]) => `${k}="${v}"`).join(' ');
for (const name of names) {
    // Old names are re-exports of the current icon: follow them.
    let file = `${name}.mjs`;
    let data;
    for (let hops = 0; hops < 3 && !data; hops++) {
        const mod = await import(pathToFileURL(dir + file).href);
        data = mod.__iconData;
        if (!data) file = readFileSync(dir + file, 'utf8').match(/from '\.\/([^']+)'/)?.[1];
    }
    if (!data) throw new Error(`No icon data for ${name}`);
    const body = data.node.map(([tag, a]) => `<${tag} ${attrs(a)}/>`).join('');
    writeFileSync(`resources/icons/${name}.svg`,
        `<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${body}</svg>\n`);
}
console.log(`Wrote ${names.length} icons to resources/icons (lucide, ISC licence).`);
