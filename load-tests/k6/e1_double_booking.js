import http from 'k6/http';
import { check } from 'k6';
import { Counter } from 'k6/metrics';
import { SharedArray } from 'k6/data';

// Treat both 201 (winner) and 409 (expected concurrency conflict) as valid HTTP outcomes
http.setResponseCallback(http.expectedStatuses(201, 409));

const fixture = new SharedArray('e1_fixture', () => {
    return [JSON.parse(open('./e1_fixture.json'))];
})[0];

const holdsSucceeded201 = new Counter('holds_succeeded_201');
const holdsConflict409 = new Counter('holds_conflict_409');
const holdsUnexpectedOther = new Counter('holds_unexpected_other');

const BASE_URL = __ENV.BASE_URL || 'http://nginx/api/v1';

export const options = {
    scenarios: {
        e1_single_seat_race: {
            executor: 'per-vu-iterations',
            vus: fixture.tokens.length, // 200 concurrent users
            iterations: 1,
            maxDuration: '60s',
        },
    },
    thresholds: {
        holds_succeeded_201: ['count==1'],
        holds_conflict_409: [`count==${fixture.tokens.length - 1}`],
        holds_unexpected_other: ['count==0'],
        http_req_failed: ['rate==0'],
        http_req_duration: ['p(95)<2000'],
    },
};

export default function () {
    const vuIndex = __VU - 1;
    const token = fixture.tokens[vuIndex];
    const url = `${BASE_URL}/events/${fixture.event_id}/holds`;

    const payload = JSON.stringify({
        event_seat_ids: [fixture.event_seat_id],
    });

    const params = {
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            Authorization: `Bearer ${token}`,
            'Idempotency-Key': `k6-e1-${fixture.run_id}-vu-${__VU}`,
        },
        tags: { endpoint: 'hold_seat_e1' },
    };

    const res = http.post(url, payload, params);

    if (res.status === 201) {
        holdsSucceeded201.add(1);
        check(res, {
            'winner received pending order': (r) => r.json('data.status') === 'pending',
        });
    } else if (res.status === 409) {
        holdsConflict409.add(1);
        check(res, {
            'conflict returned SEAT_UNAVAILABLE': (r) => r.json('error.code') === 'SEAT_UNAVAILABLE',
        });
    } else {
        holdsUnexpectedOther.add(1);
        console.error(`VU ${__VU} unexpected status=${res.status} body=${res.body}`);
    }
}
