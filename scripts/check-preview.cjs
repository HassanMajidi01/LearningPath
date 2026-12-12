'use strict';
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(process.argv[2] || 'dist');
const files = [];
function walk(directory) {for (const entry of fs.readdirSync(directory, {withFileTypes:true})) {const file=path.join(directory,entry.name);if(entry.isDirectory())walk(file);else files.push(file);}}
walk(root);
assert(fs.existsSync(path.join(root,'index.html')),'Home page missing');
assert(files.filter(file=>file.endsWith('.html')).length>=20,'Incomplete preview export');
assert(!files.some(file=>/\.(?:py|sqlite3|zip)$/.test(file)||path.basename(file).startsWith('.env')),'Backend source or private data leaked into the static output');
let links=0;
for(const file of files.filter(file=>file.endsWith('.html'))) {
  const text=fs.readFileSync(file,'utf8');
  assert(!/localhost|127\.0\.0\.1|csrfmiddlewaretoken/.test(text),'Local runtime references in '+file);
  assert(text.includes('data-static-preview="true"'),'Missing preview disclosure in '+file);
  assert(!/<iframe\b/.test(text),'Educational runner must not be hosted on the main preview origin');
  for(const match of text.matchAll(/(?:href|src)="(\/[^"\s]*)"/g)) {
    const url=new URL(match[1],'https://preview.test');
    const pathname=decodeURIComponent(url.pathname);
    const target=path.join(root,pathname);
    assert(target.startsWith(root+path.sep)||target===root,'Invalid local link');
    assert(fs.existsSync(target)||fs.existsSync(path.join(target,'index.html')),'Missing internal page or asset '+pathname+' from '+file);
    links++;
  }
}
console.log(`Static preview verified: ${files.length} files, ${links} local links and assets; no backend runtime or personal data.`);
