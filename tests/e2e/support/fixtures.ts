import { readFileSync } from 'node:fs';
import path from 'node:path';

export type InvoiceFixture = {
    id: number;
    company_id: number;
    number: string;
    status: string;
    amount: number;
    paid: number;
    issued_at: string;
    due_at: string;
    signed_url: string;
    portal_url: string;
    admin_url: string;
};

export type Fixtures = {
    password: string;
    companies: Record<'alpha' | 'beta', { id: number; name: string }>;
    users: Record<string, { id: number; email: string; contact_id?: number }>;
    invoices: Record<string, InvoiceFixture>;
};

let cached: Fixtures | null = null;

/** The dataset written by `php artisan e2e:reset` (see tests/Support/E2E/Fixtures.php). */
export function fixtures(): Fixtures {
    if (!cached) {
        cached = JSON.parse(readFileSync(path.resolve(__dirname, '../.runtime/fixtures.json'), 'utf8')) as Fixtures;
    }
    return cached;
}

export const MOCK_URL = 'http://localhost:8090';

/** Persian/Arabic-Indic digits and separators to plain Latin, so amounts can be compared. */
export function latinDigits(text: string): string {
    return text
        .replace(/[۰-۹]/g, (d) => String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d)))
        .replace(/[٠-٩]/g, (d) => String('٠١٢٣٤٥٦٧٨٩'.indexOf(d)))
        .replace(/[٬,]/g, '');
}
