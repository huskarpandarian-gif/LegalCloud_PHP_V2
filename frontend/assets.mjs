import {cpSync} from 'node:fs';
for(const d of ['wasm','standard_fonts','cmaps'])cpSync('node_modules/pdfjs-dist/'+d,'dist/pdfjs/'+d,{recursive:true});
cpSync('node_modules/pdfjs-dist/legacy/build/pdf.worker.min.mjs','dist/pdf.worker.mjs');
