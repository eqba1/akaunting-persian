import { execFileSync } from 'node:child_process';
import { mkdtempSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import path from 'node:path';

/** Text of every page (NFKC, so Arabic presentation forms become ordinary letters). */
export async function pdfText(bytes: Buffer): Promise<{ pages: number; text: string }> {
    const pdfjs = await import('pdfjs-dist/legacy/build/pdf.mjs');
    const document = await pdfjs.getDocument({ data: new Uint8Array(bytes), useSystemFonts: true, isEvalSupported: false }).promise;
    let text = '';
    for (let i = 1; i <= document.numPages; i++) {
        const page = await document.getPage(i);
        const content = await page.getTextContent();
        text += content.items.map((item: any) => ('str' in item ? item.str : '')).join(' ') + '\n';
    }
    return { pages: document.numPages, text: text.normalize('NFKC') };
}

/** Renders the first PDF page to PNG with macOS `sips` for a visual check; returns the PNG path. */
export function renderFirstPage(bytes: Buffer, outputPng: string): string {
    const dir = mkdtempSync(path.join(tmpdir(), 'invoice-pdf-'));
    const pdfPath = path.join(dir, 'invoice.pdf');
    writeFileSync(pdfPath, bytes);
    execFileSync('sips', ['-s', 'format', 'png', pdfPath, '--out', outputPng], { timeout: 60_000, stdio: 'pipe' });
    return outputPng;
}
