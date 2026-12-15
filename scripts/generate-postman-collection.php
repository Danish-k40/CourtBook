<?php

/**
 * Generates the Postman collection and local environment for CourtBook.
 *
 * Every saved example is captured from the running API. The script fails if any
 * status code or error_code differs from what the documentation promises.
 *
 * Usage (fresh DB: php artisan migrate:fresh --seed, then php artisan serve --port=8001):
 *   php scripts/generate-postman-collection.php http://127.0.0.1:8001 docs/postman
 */
[, $base, $outDir] = $argv + [null, null, null];
if (! $base || ! $outDir) {
    fwrite(STDERR, "Usage: php scripts/generate-postman-collection.php <base_url> <output_dir>\n");
    exit(2);
}

const COLLECTION_ID = '6f1c2a54-7c1e-4d3b-9a51-c0b7a2d1e001';
const DEFAULT_BASE_URL = 'http://127.0.0.1:8000';

$base = rtrim($base, '/');
$tz = new DateTimeZone('Asia/Kolkata');
$today = new DateTimeImmutable('now', $tz);
$day = fn (int $offset) => $today->modify("{$offset} day")->format('Y-m-d');

// Values used while capturing examples. In Postman the collection scripts compute them at run time.
$vars = [
    'username' => 'demo',
    'password' => 'password',
    'booking_date' => $day(2),
    'far_date' => $day(45),
    'past_date' => $day(-1),
    'report_month' => $today->format('n'),
    'report_year' => $today->format('Y'),
    'slot_date' => $day(2),
    'slot_start' => '10:00',
    'slot_end' => '11:00',
    'overlap_date' => $day(3),
    'overlap_start' => '12:30',
    'overlap_end' => '13:30',
];

function call(string $method, string $url, ?array $body, ?string $token): array
{
    $headers = [];
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => array_filter([
            'Accept: application/json',
            'Content-Type: application/json',
            $token ? "Authorization: Bearer {$token}" : null,
        ]),
        CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$headers) {
            if (str_contains($line, ':')) {
                [$k, $v] = array_map('trim', explode(':', $line, 2));
                $headers[$k] = $v;
            }

            return strlen($line);
        },
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    $response = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return [$status, json_decode((string) $response, true), $headers];
}

[$loginStatus, $login] = call('POST', "{$base}/api/auth/login", ['username' => 'demo', 'password' => 'password'], null);
$token = $login['data']['token'] ?? null;
if ($loginStatus !== 200 || ! $token) {
    fwrite(STDERR, "Login failed ({$loginStatus}). Is the server running on a freshly seeded DB?\n");
    exit(1);
}

// Every id is encrypted, so look the courts up exactly as a client would.
[, $courtList] = call('GET', "{$base}/api/courts?per_page=100", null, $token);
$bookable = array_values(array_filter($courtList['data'] ?? [], fn ($c) => $c['bookable']));
$inactive = array_values(array_filter($courtList['data'] ?? [], fn ($c) => ! $c['bookable']));
if (count($bookable) < 2 || ! $inactive) {
    fwrite(STDERR, "Court lookup failed: need 2 bookable courts and 1 inactive one (seeded data).\n");
    exit(1);
}
$vars += [
    'court_id' => $bookable[0]['id'],
    'venue_id' => $bookable[0]['venue']['id'],
    'inactive_court_id' => $inactive[0]['id'],
    'slot_court' => $bookable[0]['id'],
    'overlap_court' => $bookable[1]['id'],
];
$sub = fn (string $s) => preg_replace_callback('/\{\{(\w+)\}\}/', fn ($m) => $vars[$m[1]] ?? $m[0], $s);

$js = fn (string $code) => ['type' => 'text/javascript', 'exec' => explode("\n", trim($code))];
$expectStatus = fn (int $status) => "pm.test('Status is {$status}', () => pm.response.to.have.status({$status}));";
$expectError = fn (string $code) => "pm.test('error_code is {$code}', () => pm.expect(pm.response.json().error_code).to.eql('{$code}'));";

$randomSlotJs = <<<'JS'
// Pick a random slot (a bookable court from the court lookup, 1–29 days ahead, 10:00–18:00) so the request can be re-sent without conflicts.
const courts = JSON.parse(pm.variables.get('bookable_court_ids') || '[]');
const pad = (n) => String(n).padStart(2, '0');
const hour = 10 + Math.floor(Math.random() * 9);
const date = new Date(Date.now() + 330 * 60000 + (1 + Math.floor(Math.random() * 29)) * 86400000).toISOString().slice(0, 10);
pm.collectionVariables.set('slot_court', courts[Math.floor(Math.random() * courts.length)]);
pm.collectionVariables.set('slot_date', date);
pm.collectionVariables.set('slot_start', pad(hour) + ':00');
pm.collectionVariables.set('slot_end', pad(hour + 1) + ':00');
JS;

$overlapSetupJs = <<<'JS'
// Self-contained: book a random 1-hour slot first, then this request asks for the same court 30 minutes later.
const pad = (n) => String(n).padStart(2, '0');
const courts = JSON.parse(pm.variables.get('bookable_court_ids') || '[]');
const court = courts[Math.floor(Math.random() * courts.length)];
const hour = 10 + Math.floor(Math.random() * 9);
const date = new Date(Date.now() + 330 * 60000 + (1 + Math.floor(Math.random() * 29)) * 86400000).toISOString().slice(0, 10);
pm.collectionVariables.set('overlap_court', court);
pm.collectionVariables.set('overlap_date', date);
pm.collectionVariables.set('overlap_start', pad(hour) + ':30');
pm.collectionVariables.set('overlap_end', pad(hour + 1) + ':30');

pm.sendRequest({
  url: pm.variables.get('base_url') + '/api/bookings',
  method: 'POST',
  header: {
    'Accept': 'application/json',
    'Content-Type': 'application/json',
    'Authorization': 'Bearer ' + pm.variables.get('token')
  },
  body: {
    mode: 'raw',
    raw: JSON.stringify({ court_id: court, booking_date: date, start_time: pad(hour) + ':00', end_time: pad(hour + 1) + ':00' })
  }
}, (err, res) => {
  if (err || res.code !== 201) console.warn('Setup booking was not created:', err || res.text());
});
JS;

$bookingRequest = fn (int|string $court, string $date, string $start, string $end) => [
    'court_id' => $court, 'booking_date' => $date, 'start_time' => $start, 'end_time' => $end,
];

$reportQuery = [
    ['month', '{{report_month}}', 'Month 1–12. Requires `year`.', true],
    ['year', '{{report_year}}', 'Four-digit year, 2000–2100.', true],
    ['venue_id', '{{venue_id}}', 'Encrypted venue id: only this venue.', false],
    ['min_count', '5', 'Minimum confirmed booking count (inclusive).', false],
    ['max_count', '15', 'Maximum confirmed booking count (inclusive). Must be ≥ `min_count`.', false],
    ['sort_by', 'booking_count', '`booking_count` (default), `name` or `id`.', false],
    ['sort_dir', 'desc', '`asc` or `desc` (default).', false],
    ['top_n', '5', 'Size of `highest_count_venues` / `lowest_count_venues`, 1–50. Default 5.', false],
    ['page', '1', 'Page number. Default 1.', true],
    ['per_page', '20', 'Items per page, 1–100. Default 20.', true],
];

$courtQuery = [
    ['venue_id', '{{venue_id}}', 'Encrypted venue id: only this venue\'s courts.', false],
    ['bookable', 'true', '`true`: the court and its venue are both active, so it can be booked. `false`: courts that cannot be booked.', false],
    ['page', '1', 'Page number. Default 1.', true],
    ['per_page', '20', 'Items per page, 1–100. Default 20.', true],
];

$performanceQuery = [
    ['month', '{{report_month}}', 'Month 1–12. Defaults to the current month.', true],
    ['year', '{{report_year}}', 'Four-digit year. Defaults to the current year.', true],
    ['page', '1', 'Page number. Default 1.', false],
    ['per_page', '20', 'Items per page, 1–100. Default 20.', false],
];

$responsesTable = fn (array $rows) => "### Responses\n\n| Status | `error_code` | When |\n|---|---|---|\n"
    .implode("\n", array_map(fn ($r) => "| {$r[0]} | ".($r[1] ? "`{$r[1]}`" : '—')." | {$r[2]} |", $rows));

/*
 * Each endpoint is one request. Its examples document every response; an example
 * with a `scenario` title is also emitted as a runnable request under "Test Scenarios".
 */
$endpoints = [
    [
        'folder' => 'Authentication',
        'description' => "Issues the Sanctum Bearer token used by every other endpoint.\n\n"
            .'You rarely need to call this yourself: the collection logs in automatically when `{{token}}` is empty.',
        'requests' => [[
            'name' => 'Login',
            'method' => 'POST',
            'path' => '/api/auth/login',
            'auth' => false,
            'body' => ['username' => '{{username}}', 'password' => '{{password}}'],
            'description' => "Exchanges a username and password for a Bearer token. Running this request also stores the token in `{{token}}`: in the active environment, or in the collection variables when no environment is selected.\n\n"
                ."### Body\n\n| Field | Type | Required | Notes |\n|---|---|---|---|\n"
                ."| `username` | string | yes | Seeded demo user: `demo` |\n"
                ."| `password` | string | yes | Seeded demo password: `password` |\n\n"
                .$responsesTable([
                    [200, null, 'Credentials are valid. `data.token` holds the token.'],
                    [422, 'VALIDATION_ERROR', 'Wrong credentials (`errors.username`) or missing fields.'],
                    [429, 'TOO_MANY_REQUESTS', 'More than 10 login attempts per minute.'],
                ]),
            'tests' => <<<'JS'
pm.test('Status is 200', () => pm.response.to.have.status(200));
const token = pm.response.json().data.token;
pm.test('Response contains a token', () => pm.expect(token).to.be.a('string').and.not.empty);

// Store it in the active environment (one token per server); without an environment, in the collection.
if (pm.environment.name) {
  pm.environment.set('token', token);
  pm.collectionVariables.set('token', '');
} else {
  pm.collectionVariables.set('token', token);
}
JS,
            'examples' => [
                ['name' => '200 OK', 'status' => 200],
                ['name' => '422 Invalid credentials', 'status' => 422, 'error' => 'VALIDATION_ERROR',
                    'body' => ['username' => '{{username}}', 'password' => 'wrong-password'],
                    'scenario' => 'Rejects wrong password (422)',
                    'tests' => "pm.test('Error is on username', () => pm.expect(pm.response.json().errors).to.have.property('username'));"],
                ['name' => '422 Missing fields', 'status' => 422, 'error' => 'VALIDATION_ERROR',
                    'body' => [],
                    'scenario' => 'Rejects missing credentials (422)',
                    'tests' => "pm.test('Both fields are required', () => pm.expect(pm.response.json().errors).to.have.all.keys('username', 'password'));"],
            ],
        ]],
    ],
    [
        'folder' => 'Courts',
        'description' => "Look up courts and their ids.\n\n"
            .'Every id in this API is **encrypted** (a 22-character string such as `Xb3kR9mQ2vLp0sT7aN1wZe`). '
            ."Use a court's `id` from here as `court_id` in **Bookings → Create booking**, and its `venue.id` as `venue_id` in the report filters.",
        'requests' => [[
            'name' => 'List courts',
            'method' => 'GET',
            'path' => '/api/courts',
            'query' => $courtQuery,
            'description' => "Lists courts with their venue, sorted by venue name and court name.\n\n"
                ."Use `bookable=true` to get only the courts that can be booked right now (the court and its venue are both active).\n\n"
                ."### Response fields\n\n| Field | Notes |\n|---|---|\n"
                ."| `data[].id` | Encrypted court id. Send it as `court_id` when creating a booking. |\n"
                ."| `data[].bookable` | `true` when the court and its venue are both active. |\n"
                ."| `data[].venue` | Venue details: encrypted `id`, name, city, opening hours and timezone. |\n"
                ."| `links`, `meta` | Pagination. |\n\n"
                .$responsesTable([
                    [200, null, 'Courts listed.'],
                    [401, 'UNAUTHENTICATED', 'Missing or invalid Bearer token.'],
                    [422, 'VALIDATION_ERROR', 'Invalid filter, for example a plain numeric `venue_id`.'],
                ]),
            'tests' => <<<'JS'
pm.test('Status is 200', () => pm.response.to.have.status(200));
const courts = pm.response.json().data;
pm.test('Each court has its venue and a bookable flag', () => courts.forEach((c) => {
  pm.expect(c).to.include.keys('id', 'name', 'is_active', 'bookable', 'venue');
  pm.expect(c.venue).to.include.keys('id', 'name', 'open_time', 'close_time', 'timezone');
  pm.expect(c.bookable).to.be.a('boolean');
}));
JS,
            'examples' => [
                ['name' => '200 OK', 'status' => 200, 'query' => ['page' => '1', 'per_page' => '3']],
                ['name' => '200 Bookable courts of one venue', 'status' => 200,
                    'query' => ['venue_id' => '{{venue_id}}', 'bookable' => 'true'],
                    'scenario' => 'Filters bookable courts of one venue',
                    'tests' => "pm.test('Only bookable courts of that venue', () => pm.response.json().data.forEach((c) => {\n  pm.expect(c.venue.id).to.eql(pm.variables.get('venue_id'));\n  pm.expect(c.bookable).to.eql(true);\n}));"],
                ['name' => '200 Not bookable', 'status' => 200,
                    'query' => ['bookable' => 'false'],
                    'scenario' => 'Lists courts that cannot be booked',
                    'tests' => "pm.test('No court is bookable', () => pm.response.json().data.forEach((c) => pm.expect(c.bookable).to.eql(false)));"],
                ['name' => '422 Invalid filters', 'status' => 422, 'error' => 'VALIDATION_ERROR',
                    'query' => ['venue_id' => '1', 'bookable' => 'maybe', 'per_page' => '500'],
                    'scenario' => 'Rejects invalid court filters and plain numeric ids (422)',
                    'tests' => "pm.test('Each invalid filter is reported', () => pm.expect(pm.response.json().errors).to.include.keys('venue_id', 'bookable', 'per_page'));"],
                ['name' => '401 Missing token', 'status' => 401, 'error' => 'UNAUTHENTICATED', 'auth' => false,
                    'scenario' => 'Rejects courts request without token (401)'],
            ],
        ]],
    ],
    [
        'folder' => 'Bookings',
        'description' => 'API 1: Reserve Slot (Exclusive Booking).',
        'requests' => [[
            'name' => 'Create booking',
            'method' => 'POST',
            'path' => '/api/bookings',
            'body' => $bookingRequest('{{slot_court}}', '{{slot_date}}', '{{slot_start}}', '{{slot_end}}'),
            'prerequest' => $randomSlotJs,
            'description' => "Reserves a court slot **exclusively**. The court row is locked inside a database transaction, so two concurrent requests can never book the same slot.\n\n"
                ."### Body\n\n| Field | Type | Required | Notes |\n|---|---|---|---|\n"
                ."| `court_id` | string | yes | Encrypted court id from **Courts → List courts** (`data[].id`). Plain numbers are rejected. |\n"
                ."| `booking_date` | string | yes | `YYYY-MM-DD`, in the venue's timezone. |\n"
                ."| `start_time` | string | yes | `HH:MM`, 24-hour, venue local time. |\n"
                ."| `end_time` | string | yes | `HH:MM`, after `start_time`. |\n\n"
                ."### Business rules\n\n"
                ."- Must fall within the venue's working hours.\n"
                ."- Must not overlap another confirmed booking on the same court. Back-to-back slots are allowed.\n"
                ."- At most 30 days in advance, and not in the past.\n"
                ."- Duration from 30 minutes to 2 hours.\n\n"
                .$responsesTable([
                    [201, null, 'Booking created with status `confirmed`.'],
                    [401, 'UNAUTHENTICATED', 'Missing or invalid Bearer token.'],
                    [403, 'FORBIDDEN', 'The venue or court is inactive.'],
                    [409, 'SLOT_UNAVAILABLE', 'The slot overlaps a confirmed booking. `errors.slot` lists them.'],
                    [422, 'BOOKING_RULE_VIOLATION', 'Outside working hours, too far ahead, in the past, or wrong duration.'],
                    [422, 'VALIDATION_ERROR', 'Missing or badly formatted fields, or a `court_id` that is not a valid encrypted court id.'],
                ])
                ."\n\n> A pre-request script picks a random free slot, so you can send this request repeatedly.",
            'tests' => <<<'JS'
pm.test('Status is 201', () => pm.response.to.have.status(201));
const booking = pm.response.json().data;
pm.test('Booking is confirmed', () => pm.expect(booking.status).to.eql('confirmed'));
pm.test('Booking matches the requested slot', () => {
  pm.expect(booking.court.id).to.eql(Number(pm.collectionVariables.get('slot_court')));
  pm.expect(booking.booking_date).to.eql(pm.collectionVariables.get('slot_date'));
  pm.expect(booking.start_time).to.eql(pm.collectionVariables.get('slot_start'));
  pm.expect(booking.end_time).to.eql(pm.collectionVariables.get('slot_end'));
});
JS,
            'examples' => [
                ['name' => '201 Created', 'status' => 201],
                ['name' => '409 Slot already booked', 'status' => 409, 'error' => 'SLOT_UNAVAILABLE',
                    'body' => $bookingRequest('{{overlap_court}}', '{{overlap_date}}', '{{overlap_start}}', '{{overlap_end}}'),
                    'setup' => fn () => call('POST', "{$base}/api/bookings", ['court_id' => $vars['overlap_court'], 'booking_date' => $day(3), 'start_time' => '12:00', 'end_time' => '13:00'], $token),
                    'prerequest' => $overlapSetupJs,
                    'scenario' => 'Rejects overlapping slot on the same court (409)'],
                ['name' => '422 Outside working hours', 'status' => 422, 'error' => 'BOOKING_RULE_VIOLATION',
                    'body' => $bookingRequest('{{court_id}}', '{{booking_date}}', '21:30', '22:30'),
                    'scenario' => 'Rejects slot outside working hours (422)'],
                ['name' => '422 More than 30 days ahead', 'status' => 422, 'error' => 'BOOKING_RULE_VIOLATION',
                    'body' => $bookingRequest('{{court_id}}', '{{far_date}}', '10:00', '11:00'),
                    'scenario' => 'Rejects booking more than 30 days ahead (422)'],
                ['name' => '422 Slot in the past', 'status' => 422, 'error' => 'BOOKING_RULE_VIOLATION',
                    'body' => $bookingRequest('{{court_id}}', '{{past_date}}', '10:00', '11:00'),
                    'scenario' => 'Rejects slot in the past (422)'],
                ['name' => '422 Shorter than 30 minutes', 'status' => 422, 'error' => 'BOOKING_RULE_VIOLATION',
                    'body' => $bookingRequest('{{court_id}}', '{{booking_date}}', '14:00', '14:20'),
                    'scenario' => 'Rejects duration under 30 minutes (422)'],
                ['name' => '422 Longer than 2 hours', 'status' => 422, 'error' => 'BOOKING_RULE_VIOLATION',
                    'body' => $bookingRequest('{{court_id}}', '{{booking_date}}', '14:00', '16:30'),
                    'scenario' => 'Rejects duration over 2 hours (422)'],
                ['name' => '422 Invalid input', 'status' => 422, 'error' => 'VALIDATION_ERROR',
                    'body' => ['court_id' => 1, 'booking_date' => '20-12-2026', 'start_time' => '10am', 'end_time' => '09:00'],
                    'scenario' => 'Rejects badly formatted input and plain numeric ids (422)',
                    'tests' => "pm.test('Every field has an error', () => pm.expect(pm.response.json().errors).to.include.keys('court_id', 'booking_date', 'start_time'));"],
                ['name' => '403 Inactive venue', 'status' => 403, 'error' => 'FORBIDDEN',
                    'body' => $bookingRequest('{{inactive_court_id}}', '{{booking_date}}', '10:00', '11:00'),
                    'scenario' => 'Rejects court of an inactive venue (403)'],
                ['name' => '401 Missing token', 'status' => 401, 'error' => 'UNAUTHENTICATED', 'auth' => false,
                    'body' => $bookingRequest('{{court_id}}', '{{booking_date}}', '15:00', '16:00'),
                    'scenario' => 'Rejects request without token (401)'],
            ],
        ]],
    ],
    [
        'folder' => 'Reports',
        'description' => 'API 2: Venue Reports, and API 3: Venue Performance & Ranking. Only confirmed bookings are counted.',
        'requests' => [
            [
                'name' => 'List venue booking counts',
                'method' => 'GET',
                'path' => '/api/reports/venues',
                'query' => $reportQuery,
                'description' => "Lists venues with their confirmed `booking_count`. Venues with no bookings are included with `0`.\n\n"
                    ."Enable the optional query parameters in the **Params** tab to filter and sort.\n\n"
                    ."### Response fields\n\n"
                    ."| Field | Notes |\n|---|---|\n"
                    ."| `data[]` | Venue details with `booking_count`, paginated. |\n"
                    ."| `links`, `meta` | Pagination. |\n"
                    ."| `filters` | The filters that were applied. |\n"
                    ."| `highest_count_venues` | Top N venues by count, over the whole filtered set (not just this page). |\n"
                    ."| `lowest_count_venues` | Bottom N venues by count. |\n\n"
                    .$responsesTable([
                        [200, null, 'Report generated.'],
                        [401, 'UNAUTHENTICATED', 'Missing or invalid Bearer token.'],
                        [422, 'VALIDATION_ERROR', 'Invalid filter, for example `month=13`, `max_count < min_count` or a plain numeric `venue_id`.'],
                    ]),
                'tests' => <<<'JS'
pm.test('Status is 200', () => pm.response.to.have.status(200));
const body = pm.response.json();
pm.test('Every venue has an integer booking_count', () => body.data.forEach((v) => pm.expect(v.booking_count).to.be.a('number')));
pm.test('Includes highest and lowest count venues', () => {
  pm.expect(body.highest_count_venues).to.be.an('array');
  pm.expect(body.lowest_count_venues).to.be.an('array');
});
pm.test('Includes pagination', () => pm.expect(body.meta).to.include.keys('current_page', 'per_page', 'total'));
JS,
                'examples' => [
                    ['name' => '200 Monthly report', 'status' => 200],
                    ['name' => '200 Filtered by count range', 'status' => 200,
                        'query' => ['month' => '{{report_month}}', 'year' => '{{report_year}}', 'min_count' => '5', 'max_count' => '15', 'top_n' => '3', 'page' => '1', 'per_page' => '2'],
                        'scenario' => 'Filters by min_count and max_count',
                        'tests' => "pm.test('Every count is between 5 and 15', () => pm.response.json().data.forEach((v) => pm.expect(v.booking_count).to.be.within(5, 15)));\n"
                            ."pm.test('Paginates 2 per page', () => pm.expect(pm.response.json().data.length).to.be.at.most(2));"],
                    ['name' => '200 Single venue', 'status' => 200,
                        'query' => ['month' => '{{report_month}}', 'year' => '{{report_year}}', 'venue_id' => '{{venue_id}}'],
                        'scenario' => 'Filters by venue_id',
                        'tests' => "pm.test('Only the requested venue is returned', () => pm.expect(pm.response.json().data.map((v) => v.id)).to.eql([pm.variables.get('venue_id')]));"],
                    ['name' => '200 Sorted by name', 'status' => 200,
                        'query' => ['month' => '{{report_month}}', 'year' => '{{report_year}}', 'sort_by' => 'name', 'sort_dir' => 'asc'],
                        'scenario' => 'Sorts by name ascending',
                        'tests' => "pm.test('Names are in ascending order', () => {\n  const names = pm.response.json().data.map((v) => v.name);\n  pm.expect(names).to.eql([...names].sort((a, b) => a.localeCompare(b)));\n});"],
                    ['name' => '422 Invalid filters', 'status' => 422, 'error' => 'VALIDATION_ERROR',
                        'query' => ['month' => '13', 'venue_id' => '1', 'min_count' => '10', 'max_count' => '2', 'per_page' => '500'],
                        'scenario' => 'Rejects invalid filters (422)',
                        'tests' => "pm.test('Each invalid filter is reported', () => pm.expect(pm.response.json().errors).to.include.keys('month', 'year', 'venue_id', 'max_count', 'per_page'));"],
                    ['name' => '401 Missing token', 'status' => 401, 'error' => 'UNAUTHENTICATED', 'auth' => false,
                        'scenario' => 'Rejects report request without token (401)'],
                ],
            ],
            [
                'name' => 'Venue performance and ranking',
                'method' => 'GET',
                'path' => '/api/reports/venues/performance',
                'query' => $performanceQuery,
                'description' => "Monthly category and rank for every venue.\n\n"
                    ."### Category\n\n| Category | Confirmed bookings in the month |\n|---|---|\n| A | More than 15 |\n| B | 10–15 |\n| C | 5–9 |\n| D | Less than 5 |\n\n"
                    ."### Ranking\n\n"
                    .'Rank 1 is the highest booking count. Ties use **dense rank**: tied venues share a rank and the next rank follows on (1, 2, 2, 3). Tied venues are ordered by name. '
                    ."The seeded data has two venues tied at 10 and two at 0.\n\n"
                    ."### Response fields\n\nEach item has exactly `venue_id`, `venue_name`, `booking_count`, `category`, `rank`.\n\n"
                    .$responsesTable([
                        [200, null, 'Ranking generated.'],
                        [401, 'UNAUTHENTICATED', 'Missing or invalid Bearer token.'],
                        [422, 'VALIDATION_ERROR', 'Invalid `month` or `year`.'],
                    ]),
                'tests' => <<<'JS'
pm.test('Status is 200', () => pm.response.to.have.status(200));
const rows = pm.response.json().data;
const categoryFor = (n) => (n > 15 ? 'A' : n >= 10 ? 'B' : n >= 5 ? 'C' : 'D');
pm.test('Each row has exactly the required fields', () => rows.forEach((r) => pm.expect(r).to.have.all.keys('venue_id', 'venue_name', 'booking_count', 'category', 'rank')));
pm.test('Category matches the booking count', () => rows.forEach((r) => pm.expect(r.category).to.eql(categoryFor(r.booking_count))));
pm.test('Dense rank: ties share a rank, the next rank is +1', () => rows.forEach((r, i) => {
  if (i === 0) return pm.expect(r.rank).to.eql(1);
  const prev = rows[i - 1];
  pm.expect(r.rank).to.eql(r.booking_count === prev.booking_count ? prev.rank : prev.rank + 1);
}));
JS,
                'examples' => [
                    ['name' => '200 OK', 'status' => 200],
                    ['name' => '422 Invalid month', 'status' => 422, 'error' => 'VALIDATION_ERROR',
                        'query' => ['month' => '13', 'year' => '1900'],
                        'scenario' => 'Rejects invalid month and year (422)'],
                    ['name' => '401 Missing token', 'status' => 401, 'error' => 'UNAUTHENTICATED', 'auth' => false,
                        'scenario' => 'Rejects performance request without token (401)'],
                ],
            ],
        ],
    ],
];

$statusText = [200 => 'OK', 201 => 'Created', 401 => 'Unauthorized', 403 => 'Forbidden', 404 => 'Not Found', 409 => 'Conflict', 422 => 'Unprocessable Content', 429 => 'Too Many Requests'];
$keptHeaders = ['Content-Type', 'X-Request-Id', 'X-Response-Time', 'X-RateLimit-Limit', 'X-RateLimit-Remaining'];

$buildUrl = function (string $path, array $query, callable $value) {
    $url = ['raw' => '{{base_url}}'.$path, 'host' => ['{{base_url}}'], 'path' => array_values(array_filter(explode('/', $path)))];
    if ($query) {
        $url['query'] = array_map(fn ($q) => array_filter([
            'key' => $q[0],
            'value' => $value($q[1]),
            'description' => $q[2] ?? null,
            'disabled' => ($q[3] ?? true) ? null : true,
        ], fn ($v) => $v !== null), $query);
        $enabled = array_filter($url['query'], fn ($q) => empty($q['disabled']));
        $url['raw'] .= $enabled ? '?'.implode('&', array_map(fn ($q) => "{$q['key']}={$q['value']}", $enabled)) : '';
    }

    return $url;
};

$buildRequest = function (string $method, string $path, array $query, ?array $body, bool $auth, ?string $description, callable $value) use ($buildUrl) {
    $request = array_filter([
        'auth' => $auth ? null : ['type' => 'noauth'],
        'method' => $method,
        'header' => array_values(array_filter([
            ['key' => 'Accept', 'value' => 'application/json'],
            $body !== null ? ['key' => 'Content-Type', 'value' => 'application/json'] : null,
        ])),
        'body' => $body === null ? null : [
            'mode' => 'raw',
            'raw' => $value(json_encode((object) $body, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)),
            'options' => ['raw' => ['language' => 'json']],
        ],
        'url' => $buildUrl($path, $query, $value),
        'description' => $description,
    ], fn ($v) => $v !== null);

    return $request;
};

$events = fn (?string $pre, ?string $test) => array_values(array_filter([
    $pre ? ['listen' => 'prerequest', 'script' => $js($pre)] : null,
    $test ? ['listen' => 'test', 'script' => $js($test)] : null,
]));

$items = [];
$scenarios = [];
$failures = 0;

foreach ($endpoints as $folder) {
    $folderItems = [];
    $folderScenarios = [];

    foreach ($folder['requests'] as $endpoint) {
        $responses = [];
        $definedQuery = $endpoint['query'] ?? [];

        foreach ($endpoint['examples'] as $example) {
            $auth = $example['auth'] ?? $endpoint['auth'] ?? true;
            $body = array_key_exists('body', $example) ? $example['body'] : ($endpoint['body'] ?? null);
            $query = isset($example['query'])
                ? array_map(fn ($k, $v) => [$k, $v], array_keys($example['query']), $example['query'])
                : array_values(array_filter($definedQuery, fn ($q) => $q[3]));

            ($example['setup'] ?? null) && $example['setup']();

            $urlForCall = $buildUrl($endpoint['path'], $query, $sub);
            $realBody = $body === null ? null : json_decode($sub(json_encode((object) $body)), true);
            [$status, $json, $headers] = call($endpoint['method'], str_replace('{{base_url}}', $base, $urlForCall['raw']), $realBody, $auth ? $token : null);

            $expectedError = $example['error'] ?? null;
            if ($status !== $example['status'] || ($expectedError && ($json['error_code'] ?? null) !== $expectedError)) {
                $failures++;
                fwrite(STDERR, "MISMATCH {$endpoint['name']} / {$example['name']}: got {$status} ".($json['error_code'] ?? '')."\n".json_encode($json)."\n");
            }
            echo str_pad((string) $status, 5)."{$endpoint['name']} / {$example['name']}\n";

            if (isset($json['data']['token'])) {
                $json['data']['token'] = str_repeat('x', 48);
            }

            $responses[] = [
                'name' => $example['name'],
                'originalRequest' => $buildRequest($endpoint['method'], $endpoint['path'], $query, $body, $auth, null, $sub),
                'status' => $statusText[$status] ?? 'Unknown',
                'code' => $status,
                '_postman_previewlanguage' => 'json',
                'header' => array_values(array_map(
                    fn ($k) => ['key' => $k, 'value' => $headers[$k]],
                    array_filter($keptHeaders, fn ($k) => isset($headers[$k]))
                )),
                'body' => json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ];

            if (isset($example['scenario'])) {
                $tests = implode("\n", array_filter([
                    $expectStatus($example['status']),
                    $expectedError ? $expectError($expectedError) : null,
                    $example['tests'] ?? null,
                ]));
                $folderScenarios[] = [
                    'name' => $example['scenario'],
                    'event' => $events($example['prerequest'] ?? null, $tests),
                    'request' => $buildRequest($endpoint['method'], $endpoint['path'], $query, $body, $auth,
                        "Checks: **{$example['name']}**. See *{$folder['folder']} / {$endpoint['name']}* for the full documentation.", fn ($s) => $s),
                ];
            }
        }

        $folderItems[] = [
            'name' => $endpoint['name'],
            'event' => $events($endpoint['prerequest'] ?? null, $endpoint['tests'] ?? null),
            'request' => $buildRequest($endpoint['method'], $endpoint['path'], $definedQuery, $endpoint['body'] ?? null, $endpoint['auth'] ?? true, $endpoint['description'], fn ($s) => $s),
            'response' => $responses,
        ];
    }

    $items[] = ['name' => $folder['folder'], 'description' => $folder['description'], 'item' => $folderItems];
    if ($folderScenarios) {
        $scenarios[] = ['name' => $folder['folder'], 'item' => $folderScenarios];
    }
}

$items[] = [
    'name' => 'Test Scenarios',
    'description' => "Runnable checks for every rule in the requirement. Each request asserts one behaviour.\n\n"
        .'Right-click this folder → **Run folder** (or run the whole collection) and every test should pass. '
        .'The requests are self-contained, so they can run in any order and be re-run.',
    'item' => $scenarios,
];

$collectionPreRequest = <<<'JS'
// Dates in the venue timezone (Asia/Kolkata, UTC+05:30), so the collection never goes stale.
const ist = (days) => new Date(Date.now() + 330 * 60000 + days * 86400000).toISOString().slice(0, 10);
pm.collectionVariables.set('booking_date', ist(2));
pm.collectionVariables.set('far_date', ist(45));
pm.collectionVariables.set('past_date', ist(-1));
pm.collectionVariables.set('report_month', String(Number(ist(0).slice(5, 7))));
pm.collectionVariables.set('report_year', ist(0).slice(0, 4));

// Automatic setup, before every request:
//   1. Log in when there is no Bearer token.
//   2. Look up the encrypted court and venue ids (every id in this API is encrypted) when they are missing.
// Both are stored in the active environment, so each server keeps its own; without one, in the collection.
const baseUrl = pm.variables.get('base_url');
const where = pm.environment.name ? 'environment "' + pm.environment.name + '"' : 'the collection variables';
const store = (key, value) => {
  if (pm.environment.name) {
    pm.environment.set(key, value);
    pm.collectionVariables.set(key, '');
  } else {
    pm.collectionVariables.set(key, value);
  }
};

const loadCourtIds = (token) => {
  if (pm.variables.get('court_id') && pm.variables.get('bookable_court_ids')) return;
  pm.sendRequest({
    url: baseUrl + '/api/courts?per_page=100',
    method: 'GET',
    header: { 'Accept': 'application/json', 'Authorization': 'Bearer ' + token }
  }, (err, res) => {
    if (err || res.code !== 200) {
      console.error('Court lookup failed.', err || res.text());
      return;
    }
    const courts = res.json().data;
    const bookable = courts.filter((c) => c.bookable);
    const inactive = courts.find((c) => !c.bookable);
    store('bookable_court_ids', JSON.stringify(bookable.map((c) => c.id)));
    store('court_id', bookable[0].id);
    store('venue_id', bookable[0].venue.id);
    store('inactive_court_id', inactive ? inactive.id : '');
    console.log('Court ids loaded into ' + where + ': ' + bookable.length + ' bookable courts.');
  });
};

const token = pm.variables.get('token');
if (token) {
  loadCourtIds(token);
} else {
  pm.sendRequest({
    url: baseUrl + '/api/auth/login',
    method: 'POST',
    header: { 'Accept': 'application/json', 'Content-Type': 'application/json' },
    body: {
      mode: 'raw',
      raw: JSON.stringify({ username: pm.variables.get('username'), password: pm.variables.get('password') })
    }
  }, (err, res) => {
    if (err || res.code !== 200) {
      console.error('Auto-login failed. Check that the server is running and the database is seeded.', err || res.text());
      return;
    }
    const newToken = res.json().data.token;
    store('token', newToken);
    console.log('Auto-login OK: token stored in ' + where + '.');
    loadCourtIds(newToken);
  });
}
JS;

$collectionTest = <<<'JS'
// Every response uses the same JSON envelope.
pm.test('Response is JSON', () => pm.response.to.be.json);
let envelope = {};
try { envelope = pm.response.json(); } catch (e) { /* reported by the test above */ }
pm.test('Envelope: success matches the status code', () => pm.expect(envelope.success).to.eql(pm.response.code < 400));
pm.test('Envelope: message is present', () => pm.expect(envelope.message).to.be.a('string').and.not.empty);
if (pm.response.code >= 400) {
  pm.test('Envelope: error_code is present', () => pm.expect(envelope.error_code).to.be.a('string').and.not.empty);
}

// No response may expose a database id: every `id` / `*_id` value is a 22-character encrypted string.
const ids = [];
const collectIds = (node, key) => {
  if (Array.isArray(node)) return node.forEach((value) => collectIds(value, key));
  if (node && typeof node === 'object') return Object.entries(node).forEach(([k, value]) => collectIds(value, k));
  if (/(^|_)id$/.test(key) && node !== null) ids.push(node);
};
const { errors, ...withoutErrors } = envelope;
collectIds(withoutErrors, '');
if (ids.length) {
  pm.test('All ids are encrypted', () => ids.forEach((id) => pm.expect(String(id)).to.match(/^[A-Za-z0-9_-]{22}$/)));
}

// A 401 on a request that sent the token means it expired (e.g. the database was re-seeded): log in again next time.
// Inherited auth leaves pm.request.auth undefined, so only requests explicitly set to "No Auth" keep the token.
const sentNoAuth = pm.request.auth && pm.request.auth.type === 'noauth';
if (pm.response.code === 401 && !sentNoAuth) {
  if (pm.environment.name) pm.environment.set('token', '');
  pm.collectionVariables.set('token', '');
}
JS;

$collectionDescription = <<<'MD'
Badminton Venue Booking Module: reserve court slots exclusively, and report on venue bookings and monthly performance.

## Getting started

1. Run the API: `php artisan migrate:fresh --seed`, then `php artisan serve`.
2. Import this collection and, optionally, the **CourtBook – Local** environment.
3. If the API is not on `http://127.0.0.1:8000`, change `base_url` (environment or collection variables).
4. Send any request. Authentication is automatic.

## Authentication

Every endpoint except **Login** requires a Sanctum Bearer token. The collection handles it for you:

- Before each request, a collection script logs in with `{{username}}` / `{{password}}` (demo / password) if `{{token}}` is empty.
- Every request inherits `Authorization: Bearer {{token}}` from the collection.
- If the token stops working (for example after re-seeding), it is cleared and the next request logs in again.
- The token is stored in the **active environment**, so each server (local, staging, …) keeps its own. With no environment selected, it is stored in the collection variables.

## Structure

| Folder | Contents |
|---|---|
| **Authentication** | Login |
| **Courts** | List courts: look up the encrypted court and venue ids |
| **Bookings** | API 1: Create booking |
| **Reports** | API 2: List venue booking counts. API 3: Venue performance and ranking |
| **Test Scenarios** | One runnable request per rule, with tests. Run the folder to check every requirement. |

Each endpoint has saved example responses for every outcome (open the request, then **Examples**). All examples were captured from the real API.

## IDs

Every id in this API is **encrypted**: a 22-character string such as `Xb3kR9mQ2vLp0sT7aN1wZe`, never a database number.

- Get court and venue ids from **Courts → List courts**, then send them back as `court_id` / `venue_id`.
- Plain numbers, ids of the wrong type (a venue id sent as `court_id`) and edited ids are rejected with `422`.
- The collection looks the ids up automatically and stores them in `{{court_id}}`, `{{venue_id}}`, `{{inactive_court_id}}` and `{{bookable_court_ids}}`.

## Response format

```json
{ "success": true,  "message": "…", "data": { } }
{ "success": false, "message": "…", "error_code": "SLOT_UNAVAILABLE", "errors": { } }
```

| Status | `error_code` |
|---|---|
| 401 | `UNAUTHENTICATED` |
| 403 | `FORBIDDEN` |
| 404 | `NOT_FOUND` |
| 409 | `SLOT_UNAVAILABLE` |
| 422 | `VALIDATION_ERROR`, `BOOKING_RULE_VIOLATION` |
| 429 | `TOO_MANY_REQUESTS` |

Every response carries `X-Request-Id` and `X-Response-Time` headers. The collection checks every response for the envelope and for encrypted ids.

## Conventions

- Dates are `YYYY-MM-DD` and times `HH:MM` (24-hour), in the venue's timezone (default Asia/Kolkata).
- Only confirmed bookings are counted in reports.
MD;

$variable = fn (string $key, string $value, string $description) => compact('key', 'value') + ['type' => 'string', 'description' => $description];

$collection = [
    'info' => [
        '_postman_id' => COLLECTION_ID,
        'name' => 'CourtBook API',
        'description' => $collectionDescription,
        'version' => '1.0.0',
        'schema' => 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
    ],
    'auth' => ['type' => 'bearer', 'bearer' => [['key' => 'token', 'value' => '{{token}}', 'type' => 'string']]],
    'event' => $events($collectionPreRequest, $collectionTest),
    'variable' => [
        $variable('base_url', DEFAULT_BASE_URL, 'API root. Overridden by the environment, if selected.'),
        $variable('username', 'demo', 'Login username (seeded demo user).'),
        $variable('password', 'password', 'Login password (seeded demo user).'),
        $variable('token', '', 'Bearer token, used only when no environment is selected (otherwise it is kept in the environment). Filled automatically.'),
        $variable('court_id', '', 'Set by script: encrypted id of the first bookable court (from List courts).'),
        $variable('venue_id', '', 'Set by script: encrypted id of that court\'s venue.'),
        $variable('inactive_court_id', '', 'Set by script: encrypted id of a court that cannot be booked.'),
        $variable('bookable_court_ids', '', 'Set by script: JSON list of every bookable court id, for random slots.'),
        $variable('report_month', '', 'Set by script: current month in Asia/Kolkata.'),
        $variable('report_year', '', 'Set by script: current year in Asia/Kolkata.'),
        $variable('booking_date', '', 'Set by script: today + 2 days.'),
        $variable('far_date', '', 'Set by script: today + 45 days (beyond the 30-day limit).'),
        $variable('past_date', '', 'Set by script: yesterday.'),
        $variable('slot_court', '', 'Set by script: random court for "Create booking".'),
        $variable('slot_date', '', 'Set by script: random date for "Create booking".'),
        $variable('slot_start', '', 'Set by script: random start time for "Create booking".'),
        $variable('slot_end', '', 'Set by script: random end time for "Create booking".'),
        $variable('overlap_court', '', 'Set by script: court used by the overlap scenario.'),
        $variable('overlap_date', '', 'Set by script: date used by the overlap scenario.'),
        $variable('overlap_start', '', 'Set by script: start time that overlaps the setup booking.'),
        $variable('overlap_end', '', 'Set by script: end time that overlaps the setup booking.'),
    ],
    'item' => $items,
];

$environment = [
    'id' => '6f1c2a54-7c1e-4d3b-9a51-c0b7a2d1e002',
    'name' => 'CourtBook – Local',
    'values' => [
        ['key' => 'base_url', 'value' => DEFAULT_BASE_URL, 'type' => 'default', 'enabled' => true],
        ['key' => 'username', 'value' => 'demo', 'type' => 'default', 'enabled' => true],
        ['key' => 'password', 'value' => 'password', 'type' => 'secret', 'enabled' => true],
        ['key' => 'token', 'value' => '', 'type' => 'secret', 'enabled' => true],
    ],
    '_postman_variable_scope' => 'environment',
];

@mkdir($outDir, 0777, true);
$write = fn (string $file, array $data) => file_put_contents(
    "{$outDir}/{$file}",
    str_replace($base, DEFAULT_BASE_URL, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))."\n"
);
$write('CourtBook.postman_collection.json', $collection);
$write('CourtBook.local.postman_environment.json', $environment);

echo "\nWritten: {$outDir}/CourtBook.postman_collection.json\nWritten: {$outDir}/CourtBook.local.postman_environment.json\nMismatches: {$failures}\n";
exit($failures ? 1 : 0);
