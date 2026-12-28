import { check } from 'k6';
import http from 'k6/http';

const TARGET = __ENV.TARGET_URL || 'https://mixasian.yzz.me/up';
const VUS = Number(__ENV.VUS || 10);
const DURATION = __ENV.DURATION || '10s';
const RAW_COOKIE = (__ENV.COOKIE || '').trim();
const COOKIE = RAW_COOKIE
    ? RAW_COOKIE.includes('=')
        ? RAW_COOKIE
        : `__test=${RAW_COOKIE}`
    : '';

export const options = {
    vus: VUS,
    duration: DURATION,
    noConnectionReuse: false,
    summaryTrendStats: ['avg', 'min', 'med', 'p(90)', 'p(95)', 'p(99)', 'max'],
};

const requestParams = {
    timeout: '10s',
    ...(COOKIE ? { headers: { Cookie: COOKIE } } : {}),
};

export default function () {
    const res = http.get(TARGET, requestParams);
    const body = typeof res.body === 'string' ? res.body : '';

    check(res, {
        'status is 200': (r) => r.status === 200,
        'not hosting challenge': () =>
            !body.includes('/aes.js') && !body.includes('__test='),
    });
}
