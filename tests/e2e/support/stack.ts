import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { APIRequestContext, expect } from '@playwright/test';
import { MOCK_URL } from './fixtures';

const root = path.resolve(__dirname, '../../..');
const compose = path.join(root, 'docker-compose.e2e.yml');

/** Runs an artisan command inside the app container (bounded) and returns stdout. */
export function artisan(...args: string[]): string {
    return execFileSync('docker', ['compose', '-f', compose, 'exec', '-T', 'app', 'php', 'artisan', ...args], {
        encoding: 'utf8',
        timeout: 120_000,
    });
}

export type Inspection = {
    invoice: { id: number; status: string; amount: string; currency_code: string };
    transactions: Array<{ id: number; amount: string; payment_method: string; reference: string | null }>;
    paid_total: number;
};

/** Database truth for one invoice (tests/Support/E2E/InspectCommand.php). */
export function inspect(invoiceId: number): Inspection {
    const out = artisan('e2e:inspect', String(invoiceId)).trim().split('\n').pop() as string;
    return JSON.parse(out) as Inspection;
}

export async function mockReset(request: APIRequestContext): Promise<void> {
    expect((await request.post(`${MOCK_URL}/__mock/reset`)).ok()).toBeTruthy();
}

export async function mockScenario(request: APIRequestContext, scenario: Record<string, Record<string, string | number>>): Promise<void> {
    expect((await request.post(`${MOCK_URL}/__mock/scenario`, { data: scenario })).ok()).toBeTruthy();
}

export async function mockRequests(request: APIRequestContext, service: 'kavenegar'): Promise<Array<Record<string, any>>> {
    return (await request.get(`${MOCK_URL}/__mock/requests?service=${service}`)).json();
}

/** Freezes the server clock at unix seconds (tests/Support/E2E/ClockCommand.php). */
export function setServerClock(unixSeconds: number): void {
    artisan('e2e:clock', 'set', String(unixSeconds));
}

export function clearServerClock(): void {
    artisan('e2e:clock', 'clear');
}

/** Income between two calendar dates, summed from the transactions table (reference for dashboard totals). */
export function incomeTotal(companyId: number, start: string, end: string): number {
    return JSON.parse(artisan('e2e:income-total', String(companyId), start, end).trim()).total;
}

export type SmsState = {
    key_stored: boolean;
    key_encrypted_at_rest: boolean | null;
    plain_key_in_settings: boolean | null;
    plain_key_in_outbox: boolean | null;
    messages: Array<{
        id: number;
        event: string;
        status: string;
        document_id: number | null;
        transaction_id: number | null;
        receptor: string | null;
        provider_message_id: string | null;
        provider_status: number | null;
        attempts: number;
        last_code: number | null;
        last_error: string | null;
        skip_reason: string | null;
    }>;
};

/** SMS settings and outbox of a company, without the key, full numbers or texts. */
export function smsState(companyId: number, plainKey = ''): SmsState {
    const args = ['e2e:sms', String(companyId)];
    if (plainKey) args.push(`--plain=${plainKey}`);

    return JSON.parse(artisan(...args).trim());
}

/** Messages the Kavenegar mock accepted (receptor, message, localid, status). */
export async function mockSms(request: APIRequestContext): Promise<Array<{ messageid: number; message: string; receptor: string; localid: string | null; status: number }>> {
    return (await request.get(`${MOCK_URL}/__mock/sms`)).json();
}

/** Changes a company setting that has no screen (only keys allowed by e2e:setting). */
export function setCompanySetting(companyId: number, key: string, value: string): void {
    artisan('e2e:setting', String(companyId), key, value);
}

export type UserSecurity = {
    user_id: number;
    enabled: boolean;
    secret_encrypted_at_rest: boolean | null;
    pending: boolean;
    last_used_step: number | null;
    recovery_codes_unused: number;
    recovery_codes_used: number;
    remember_token_fingerprint: string | null;
    events: Array<{ event: string; actor: string; detail: string | null }>;
};

export function userSecurity(email: string): UserSecurity {
    return JSON.parse(artisan('e2e:user-security', email).trim().split('\n').pop() as string) as UserSecurity;
}
