import { check } from 'k6';
import { browser } from 'k6/browser';

const TARGET = __ENV.TARGET_URL || 'https://mixasian.yzz.me/up';
const VUS = Number(__ENV.VUS || 10);
const DURATION = __ENV.DURATION || '30s';
const ITERATIONS = Number(__ENV.ITERATIONS || 0);
const DEBUG = __ENV.DEBUG === '1' || __ENV.DEBUG === 'true';
const TIMEOUT_MS = Number(__ENV.TIMEOUT_MS || 30000);
const SETTLE_MS = Number(__ENV.SETTLE_MS || 500);
const WAIT_UNTIL = __ENV.WAIT_UNTIL || 'domcontentloaded';

const browserScenario =
    ITERATIONS > 0
        ? {
              executor: 'shared-iterations',
              vus: VUS,
              iterations: ITERATIONS,
              options: {
                  browser: {
                      type: 'chromium',
                  },
              },
          }
        : {
              executor: 'constant-vus',
              vus: VUS,
              duration: DURATION,
              options: {
                  browser: {
                      type: 'chromium',
                  },
              },
          };

export const options = {
    scenarios: {
        browser_up: browserScenario,
    },
    thresholds: {
        checks: ['rate>0.9'],
    },
    summaryTrendStats: ['avg', 'min', 'med', 'p(90)', 'p(95)', 'p(99)', 'max'],
};

export default async function () {
    const context = await browser.newContext();
    const page = await context.newPage();
    page.setDefaultTimeout(TIMEOUT_MS);

    try {
        const res = await page.goto(TARGET, { waitUntil: WAIT_UNTIL });

        // Beri jeda singkat agar redirect berbasis JS / cookie challenge selesai jika ada
        await page.waitForTimeout(SETTLE_MS);

        const status = res ? res.status() : 0;
        const finalUrl = page.url();
        const title = await page.title();
        const bodyText = (await page.locator('body').innerText()).trim();
        const cookies = await context.cookies();

        if (DEBUG) {
            console.log(
                JSON.stringify(
                    {
                        status,
                        finalUrl,
                        title,
                        cookies: cookies.map((c) => `${c.name}=${c.value}`),
                        bodyPreview: bodyText.slice(0, 500),
                    },
                    null,
                    2,
                ),
            );
        }

        check(
            { status, bodyText, cookies },
            {
                'status is 200': (data) => data.status === 200,
                'body is not empty': (data) => data.bodyText.length > 0,
                'js executed (not noscript fallback)': (data) =>
                    !/enable javascript|requires javascript|javascript is disabled/i.test(
                        data.bodyText,
                    ),
            },
        );
    } finally {
        await page.close();
        await context.close();
    }
}
