/* Vercel builds the committed presentation with Node only; Django remains in the repository. */
'use strict';
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const root = path.resolve(__dirname, '..');
const source = path.join(root, 'preview');
const destination = path.join(root, 'dist');
if (!fs.existsSync(path.join(source, '.generated-preview'))) throw new Error('Generate the preview with scripts/export_preview.py first.');
if (path.dirname(destination) !== root || path.basename(destination) !== 'dist') throw new Error('Invalid build destination');
if (fs.existsSync(destination) && fs.lstatSync(destination).isSymbolicLink()) throw new Error('Build destination must not be a symlink');
fs.rmSync(destination, {recursive:true, force:true});
fs.cpSync(source, destination, {recursive:true, filter:file => !file.endsWith('.generated-preview')});
execFileSync(process.execPath, [path.join(__dirname, 'check-preview.cjs'), destination], {stdio:'inherit'});
