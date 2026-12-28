import { execFileSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import path from 'node:path';

const root = path.resolve(__dirname, '../../..');

async function reachable(url: string, deadlineMs: number): Promise<void> {
    const end = Date.now() + deadlineMs;
    let last = '';
    while (Date.now() < end) {
        try {
            const res = await fetch(url, { redirect: 'manual', signal: AbortSignal.timeout(5000) });
            if (res.status < 500) return;
            last = `HTTP ${res.status}`;
        } catch (e) {
            last = String(e);
        }
        await new Promise((r) => setTimeout(r, 1000));
    }
    throw new Error(`E2E stack not reachable at ${url}: ${last}. Run tests/e2e/bin/stack.sh up`);
}

export default async function globalSetup(): Promise<void> {
    const base = process.env.E2E_BASE_URL || 'http://localhost:8010';
    await reachable('http://localhost:8090/__mock/health', 20_000);
    await reachable(`${base}/auth/login`, 60_000);

    if (process.env.E2E_SKIP_RESET !== '1') {
        execFileSync(path.join(root, 'tests/e2e/bin/stack.sh'), ['reset'], { stdio: 'inherit', timeout: 480_000 });
    }

    if (!existsSync(path.join(root, 'tests/e2e/.runtime/fixtures.json'))) {
        throw new Error('fixtures.json missing: e2e:reset did not complete');
    }
}
