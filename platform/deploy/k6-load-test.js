import http from 'k6/http';
import { check, sleep } from 'k6';

export const options = {
  scenarios: {
    health: {
      executor: 'constant-vus',
      vus: Number(__ENV.VUS || 50),
      duration: __ENV.DURATION || '30s',
      exec: 'health',
    },
  },
  thresholds: {
    http_req_failed: ['rate<0.01'],
    http_req_duration: ['p(95)<800', 'p(99)<1500'],
  },
};

const BASE = __ENV.BASE_URL || 'http://127.0.0.1:8095';

export function health() {
  const res = http.get(`${BASE}/api/v1/health`, { tags: { name: 'health' } });
  check(res, { 'status 200': (r) => r.status === 200 });
  sleep(0.1);
}
