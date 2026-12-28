import { check } from 'k6';
import http from 'k6/http';

const TARGET = __ENV.TARGET_URL || 'https://performance.mixasian.com/login.php';
const VUS = Number(__ENV.VUS || 200);
const DURATION = __ENV.DURATION || '10s';

export const options = {
    vus: VUS,
    duration: DURATION,
    noConnectionReuse: false,
    summaryTrendStats: ['avg', 'min', 'med', 'p(90)', 'p(95)', 'p(99)', 'max'],
};

export default function () {
    const res = http.get(TARGET, { timeout: '10s' });
    check(res, {
        'status is 200': (r) => r.status === 200,
    });
}
