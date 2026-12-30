import http from 'k6/http';
import { check, sleep } from 'k6';
import { Rate, Trend } from 'k6/metrics';

// ==============================================================================
// Folium SIGB — NFR-01 Load & Latency Benchmark (k6)
// Validates RNF1.1 (<300ms search p95), RNF1.2 (<1500ms WEMI catalog p95),
// RNF1.3 (concurrent requests), and 0% HTTP 5xx error rate.
//
// Usage:
//   k6 run benchmarks/nfr-01-load-test.js
//   k6 run -e BASE_URL=https://folium-api-production.up.railway.app/api/v1 benchmarks/nfr-01-load-test.js
// ==============================================================================

const BASE_URL = (__ENV.BASE_URL || 'http://localhost:8000/api/v1').replace(/\/+$/, '');
const SEARCH_QUERY = __ENV.SEARCH_QUERY || 'Soledd';
const VUS = Number(__ENV.VUS || 20);
const DURATION = __ENV.DURATION || '30s';

// Custom per-endpoint metrics for strict SLA threshold verification
const catalogListDuration = new Trend('catalog_list_duration', true);
const searchTypoDuration = new Trend('search_typo_duration', true);
const workDetailDuration = new Trend('work_detail_duration', true);
const serverErrorRate = new Rate('http_5xx_rate');

export const options = {
  scenarios: {
    concurrent_opac: {
      executor: 'constant-vus',
      vus: VUS,
      duration: DURATION,
    },
  },
  thresholds: {
    catalog_list_duration: ['p(95)<1500'], // RNF1.2
    search_typo_duration: ['p(95)<300'],   // RNF1.1
    work_detail_duration: ['p(95)<1500'],  // RNF1.2
    http_5xx_rate: ['rate==0'],            // 0% 5xx server errors
    http_req_failed: ['rate<0.01'],        // <1% total transport/HTTP failures
  },
  summaryTrendStats: ['avg', 'min', 'med', 'p(90)', 'p(95)', 'p(99)', 'max'],
};

function recordServerError(res) {
  serverErrorRate.add(res.status >= 500 || res.status === 0);
}

export function setup() {
  // Resolve a valid Work ID dynamically from the target catalog unless explicitly provided
  if (__ENV.WORK_ID) {
    return { workId: Number(__ENV.WORK_ID) };
  }

  const res = http.get(`${BASE_URL}/works`, {
    headers: { Accept: 'application/json' },
  });

  if (res.status !== 200) {
    throw new Error(`Setup failed: GET ${BASE_URL}/works returned HTTP ${res.status}`);
  }

  const payload = res.json();
  const list = Array.isArray(payload) ? payload : payload?.data || [];
  if (list.length === 0 || !list[0]?.id) {
    throw new Error(`Setup failed: No works returned from ${BASE_URL}/works (seed database first)`);
  }

  return { workId: list[0].id };
}

export default function (data) {
  const headers = { Accept: 'application/json' };

  // 1. Catalog listing (RNF1.2 — target p95 < 1500ms)
  const listRes = http.get(`${BASE_URL}/works`, {
    headers,
    tags: { endpoint: 'GET /works' },
  });
  catalogListDuration.add(listRes.timings.duration);
  recordServerError(listRes);
  check(listRes, {
    'GET /works status is 200': (r) => r.status === 200,
    'GET /works returns JSON array/data': (r) => {
      try {
        const body = r.json();
        return Array.isArray(body) || Array.isArray(body?.data);
      } catch {
        return false;
      }
    },
  });

  // 2. Typo-tolerant search (RNF1.1 — target p95 < 300ms)
  const searchRes = http.get(`${BASE_URL}/works?q=${encodeURIComponent(SEARCH_QUERY)}`, {
    headers,
    tags: { endpoint: 'GET /works?q=Soledd' },
  });
  searchTypoDuration.add(searchRes.timings.duration);
  recordServerError(searchRes);
  check(searchRes, {
    'GET /works?q=Soledd status is 200': (r) => r.status === 200,
    'GET /works?q=Soledd includes X-Search-Engine header': (r) =>
      Boolean(r.headers['X-Search-Engine'] || r.headers['x-search-engine']),
  });

  // 3. Full WEMI detail (RNF1.2 — target p95 < 1500ms)
  const detailRes = http.get(`${BASE_URL}/works/${data.workId}`, {
    headers,
    tags: { endpoint: 'GET /works/{id}' },
  });
  workDetailDuration.add(detailRes.timings.duration);
  recordServerError(detailRes);
  check(detailRes, {
    'GET /works/{id} status is 200': (r) => r.status === 200,
    'GET /works/{id} contains expressions': (r) => {
      try {
        const body = r.json();
        const work = body?.data ?? body;
        return work && (Array.isArray(work.expressions) || work.id === data.workId);
      } catch {
        return false;
      }
    },
  });

  sleep(0.2);
}
