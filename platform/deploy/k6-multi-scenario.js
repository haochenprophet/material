import http from 'k6/http';
import { check, sleep } from 'k6';

export const options = {
  scenarios: {
    health: { executor: 'constant-vus', vus: Number(__ENV.VUS || 200), duration: __ENV.DURATION || '5m', exec: 'health' },
    catalog: { executor: 'constant-arrival-rate', rate: Number(__ENV.CATALOG_RPS || 20), timeUnit: '1s', duration: __ENV.DURATION || '5m', preAllocatedVUs: 50, maxVUs: 200, exec: 'catalog', startTime: '10s' },
  },
  thresholds: {
    http_req_failed: ['rate<0.01'],
    http_req_duration: ['p(95)<800', 'p(99)<1500'],
  },
};

const BASE = __ENV.BASE_URL || 'https://material.example.com';

export function health() {
  const r = http.get(`${BASE}/api/v1/health`, { tags: { name: 'health' } });
  check(r, { 'health 200': (x) => x.status === 200 });
  sleep(0.1);
}

export function catalog() {
  const r = http.get(`${BASE}/api/v1/materials`, { tags: { name: 'materials' } });
  check(r, { 'catalog 200/401': (x) => x.status === 200 || x.status === 401 });
}
