#!/usr/bin/env node
// Phase 15: simple load test for the LMS (no extra packages; Node 18+).
//
// Signs in as one or more test users, then keeps opening pages with several "virtual users"
// at the same time for a while, and reports how fast the site answered.
//
//   node tests/Load/load-test.mjs --url=http://127.0.0.1:8010 --users=10 --seconds=30
//
// Options (all optional):
//   --url        site address                         (default http://127.0.0.1:8010 or LMS_URL)
//   --users      virtual users at the same time       (default 10)
//   --seconds    how long to run                       (default 30)
//   --role       student | teacher | org_admin | mix   (default mix)
//   --password   password of the test accounts         (default Browser-Test-123)
//   --p95        fail if the 95th percentile is slower than this many ms (default 1500)
//
// Use a TEST copy of the site (BrowserTestSeeder), never the live one.

const arg = (name, fallback) => {
    const hit = process.argv.find((a) => a.startsWith(`--${name}=`));
    return hit ? hit.split('=').slice(1).join('=') : fallback;
};

const BASE = arg('url', process.env.LMS_URL || 'http://127.0.0.1:8010').replace(/\/$/, '');
const VUS = Number(arg('users', 10));
const SECONDS = Number(arg('seconds', 30));
const ROLE = arg('role', 'mix');
const PASSWORD = arg('password', process.env.LMS_PASSWORD || 'Browser-Test-123');
const P95_LIMIT = Number(arg('p95', 1500));

const ACCOUNTS = {
    student: { email: 'student@test.local', pages: ['/student/dashboard', '/student/courses', '/student/courses/1', '/student/courses/1/lessons/1', '/student/my-courses', '/student/progress', '/leaderboard', '/notifications'] },
    teacher: { email: 'teacher@test.local', pages: ['/teacher/dashboard', '/admin/courses', '/admin/grading', '/admin/reports', '/messages', '/forum'] },
    org_admin: { email: 'admin@test.local', pages: ['/admin/dashboard', '/admin/users', '/admin/courses', '/admin/analytics/overview', '/admin/reports', '/admin/payments'] },
};

/** A tiny browser: keeps cookies, follows redirects by hand. */
class Session {
    constructor() { this.cookies = new Map(); }

    cookieHeader() { return [...this.cookies].map(([k, v]) => `${k}=${v}`).join('; '); }

    remember(res) {
        for (const line of res.headers.getSetCookie?.() ?? []) {
            const [pair] = line.split(';');
            const i = pair.indexOf('=');
            this.cookies.set(pair.slice(0, i).trim(), pair.slice(i + 1).trim());
        }
    }

    async request(path, options = {}, hops = 5) {
        const res = await fetch(BASE + path, { ...options, redirect: 'manual', headers: { ...(options.headers || {}), Cookie: this.cookieHeader(), 'User-Agent': 'lms-load-test' } });
        this.remember(res);
        if (res.status >= 300 && res.status < 400 && hops > 0) {
            await res.arrayBuffer();
            const next = new URL(res.headers.get('location'), BASE);
            return this.request(next.pathname + next.search, {}, hops - 1);
        }
        return res;
    }

    async signIn(email) {
        const page = await (await this.request('/login')).text();
        const token = page.match(/name="_token"\s+value="([^"]+)"/)?.[1];
        if (!token) throw new Error('Could not find the sign-in form at ' + BASE + '/login');
        const res = await this.request('/login', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({ _token: token, email, password: PASSWORD }),
        });
        await res.arrayBuffer();
        if (new URL(res.url || BASE).pathname === '/login' || res.status >= 400) {
            throw new Error(`Sign-in failed for ${email} (status ${res.status}). Is the test school seeded?`);
        }
    }
}

const timings = [];
const perPage = new Map();
let errors = 0;
const errorSamples = [];

async function virtualUser(n, until) {
    const role = ROLE === 'mix' ? ['student', 'student', 'student', 'teacher', 'org_admin'][n % 5] : ROLE;
    const account = ACCOUNTS[role];
    const session = new Session();
    await session.signIn(account.email);

    let i = n;
    while (Date.now() < until) {
        const path = account.pages[i++ % account.pages.length];
        const start = performance.now();
        try {
            const res = await session.request(path);
            await res.arrayBuffer();
            const ms = performance.now() - start;
            timings.push(ms);
            if (!perPage.has(path)) perPage.set(path, []);
            perPage.get(path).push(ms);
            if (res.status >= 400) {
                errors++;
                if (errorSamples.length < 5) errorSamples.push(`${res.status} ${path}`);
            }
        } catch (e) {
            errors++;
            if (errorSamples.length < 5) errorSamples.push(`${e.message} ${path}`);
        }
    }
}

const pct = (list, p) => {
    if (!list.length) return 0;
    const sorted = [...list].sort((a, b) => a - b);
    return sorted[Math.min(sorted.length - 1, Math.ceil((p / 100) * sorted.length) - 1)];
};

console.log(`Load test: ${VUS} virtual users for ${SECONDS}s against ${BASE} (role: ${ROLE})`);
const until = Date.now() + SECONDS * 1000;
const started = Date.now();
try {
    await Promise.all(Array.from({ length: VUS }, (_, n) => virtualUser(n, until)));
} catch (e) {
    console.error('Could not start: ' + e.message);
    process.exit(2);
}
const elapsed = (Date.now() - started) / 1000;

const row = (name, list) => `${name.padEnd(34)} ${String(list.length).padStart(6)} ${pct(list, 50).toFixed(0).padStart(7)} ${pct(list, 95).toFixed(0).padStart(7)} ${Math.max(...list).toFixed(0).padStart(7)}`;
console.log('\n' + 'Page'.padEnd(34) + ' ' + 'Visits'.padStart(6) + ' ' + 'p50 ms'.padStart(7) + ' ' + 'p95 ms'.padStart(7) + ' ' + 'max ms'.padStart(7));
for (const [path, list] of [...perPage].sort()) console.log(row(path, list));
console.log('-'.repeat(65));
console.log(row('All pages', timings));
console.log(`\nPages per second: ${(timings.length / elapsed).toFixed(1)}   Errors: ${errors}${errorSamples.length ? ' (' + errorSamples.join(', ') + ')' : ''}`);

const p95 = pct(timings, 95);
if (errors > 0 || p95 > P95_LIMIT) {
    console.log(`\nRESULT: FAIL (${errors} errors, p95 ${p95.toFixed(0)} ms, limit ${P95_LIMIT} ms)`);
    process.exit(1);
}
console.log(`\nRESULT: PASS (p95 ${p95.toFixed(0)} ms, limit ${P95_LIMIT} ms)`);
