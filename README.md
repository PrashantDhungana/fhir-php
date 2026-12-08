# FHIR R4 PHP Client (Laravel-ready)

[![Latest Version on Packagist](https://img.shields.io/packagist/v/prashantdhungana/fhir-php.svg?style=flat-square)](https://packagist.org/packages/prashantdhungana/fhir-php)
[![Total Downloads](https://img.shields.io/packagist/dt/prashantdhungana/fhir-php.svg?style=flat-square)](https://packagist.org/packages/prashantdhungana/fhir-php)
[![PHP Version](https://img.shields.io/packagist/php-v/prashantdhungana/fhir-php.svg?style=flat-square)](https://packagist.org/packages/prashantdhungana/fhir-php)
[![License](https://img.shields.io/packagist/l/prashantdhungana/fhir-php.svg?style=flat-square)](LICENSE)
[![CI](https://github.com/PrashantDhungana/fhir-php/actions/workflows/ci.yml/badge.svg)](https://github.com/PrashantDhungana/fhir-php/actions/workflows/ci.yml)

A small, framework-agnostic **FHIR R4** toolkit for PHP 8.2+.

- **Client** on top of any PSR-18 HTTP client: read, search, create, update, delete, operations, `$binary-access-read/write`
- **OAuth 2.0 client credentials** with token caching (PSR-16)
- **Safe pagination**: follows `Bundle.link[next]` exactly as the server sent it
- **Safe updates**: `If-Match` versioning and a `modify()` helper that never overwrites someone else's edit
- **Search via POST** so names, emails and identifiers stay out of URLs and access logs
- **Transactions and batches** with placeholder references and conditional create
- **Laravel integration**: config file, multiple connections, `Fhir` facade, injectable `FhirClient`
- **Data-type helpers** for the fiddly bits: CodeableConcept, Identifier, ContactPoint, HumanName, Reference, dateTime, Extension
- **Read-only views** of AllergyIntolerance, DocumentReference and Appointment
- **Fluent Appointment builder** that checks FHIR's start/end and participant rules

Resources stay plain arrays (decoded JSON), so it works with any profile or implementation guide (US Core, AU Core, vendor profiles) without code generation.

## Installation

```bash
composer require prashantdhungana/fhir-php guzzlehttp/guzzle
```

Guzzle is only a suggestion. Any PSR-18 client with PSR-17 factories works (Symfony HttpClient, Buzz...).

## Quick start

```php
use PrashantDhungana\Fhir\Auth\ClientCredentialsTokenProvider;
use PrashantDhungana\Fhir\Client\FhirClient;

$tokens = ClientCredentialsTokenProvider::make(
    tokenUrl: 'https://auth.example.org/oauth/token',
    clientId: getenv('FHIR_CLIENT_ID'),
    clientSecret: getenv('FHIR_CLIENT_SECRET'),
    cache: $psr16Cache,           // optional: share the token across requests/workers
    scopes: ['system/*.read'],    // optional
);

$fhir = FhirClient::make('https://fhir.example.org/r4', $tokens);

$patient = $fhir->read('Patient', '123');
```

`make()` uses whichever HTTP library is installed (Guzzle, Symfony HttpClient, nyholm/psr7). To control the client yourself, use the constructor:

```php
$http = new \GuzzleHttp\Client(['timeout' => 30, 'verify' => '/path/to/ca-bundle.pem']);
$factory = new \GuzzleHttp\Psr7\HttpFactory();

$fhir = new FhirClient('https://fhir.example.org/r4', $http, $factory, $factory, $tokens);
```

## Laravel

The service provider is auto-discovered. Add your server to `.env`:

```dotenv
FHIR_BASE_URL=https://fhir.example.org/r4
FHIR_TOKEN_URL=https://auth.example.org/oauth/token
FHIR_CLIENT_ID=...
FHIR_CLIENT_SECRET=...
# Optional
FHIR_SCOPES="system/*.read system/*.write"
FHIR_SEARCH_VIA_POST=true
FHIR_VERIFY_SSL=/path/to/ca-bundle.pem
```

Then use the facade or inject the client:

```php
use PrashantDhungana\Fhir\Laravel\Facades\Fhir;

$patient = Fhir::read('Patient', '123');

public function __construct(private \PrashantDhungana\Fhir\Client\FhirClient $fhir) {}
```

Tokens are cached in Laravel's cache (`FHIR_CACHE_STORE` picks the store), so queue workers share one token instead of each logging in.

For several servers or environments (sandbox and production, two vendors...), publish the config and add connections:

```bash
php artisan vendor:publish --tag=fhir-config
```

```php
// config/fhir.php
'connections' => [
    'default' => [ /* ... */ ],
    'sandbox' => [
        'base_url' => env('FHIR_SANDBOX_BASE_URL'),
        'auth' => ['driver' => 'client_credentials', /* ... */],
    ],
],
```

```php
Fhir::connection('sandbox')->search('Patient', ['active' => true]);
```

The auth drivers are `client_credentials`, `token` (a fixed bearer token) and `none`.

In tests, send everything through a fake PSR-18 client, including token requests:

```php
Fhir::useHttpClient($fakeHttpClient);
```

## Searching

```php
use PrashantDhungana\Fhir\Bundle;
use PrashantDhungana\Fhir\DataType\DateTime;

// One page
$bundle = $fhir->search('Appointment', [
    'actor' => 'Patient/123',
    'status' => 'booked,arrived',            // comma = OR
    'date' => ['ge2026-11-01', 'lt2026-12-01'], // list = repeat the parameter (AND)
    'service-type:code' => '101,102',        // modifiers are fine
    '_count' => 100,
]);

foreach (Bundle::matches($bundle) as $appointment) { /* ... */ }

// Every page, lazily
foreach ($fhir->searchAll('Patient', ['active' => true]) as $patient) { /* ... */ }

// Incremental sync: only what changed since the last run
$changed = $fhir->searchAll('AllergyIntolerance', [
    'patient' => 'Patient/123',
    '_lastUpdated' => DateTime::after($lastSyncedAt), // "gt2026-11-16T00:00:00Z"
]);
```

`searchAll()` skips `_include` resources and OperationOutcome entries. Use `pages()` if you want whole Bundles, or `Bundle::included()` for the included resources.

### Keeping search values out of URLs

A GET search puts its values in the URL: `Patient?email=jane@example.com`. URLs are written to web server access logs, proxies, load balancers and APM tools, so patient details end up in places you don't control. FHIR also allows `POST [type]/_search` with the values in the request body:

```php
$fhir->search('Patient', ['email' => $email], viaPost: true);

// Or for every search on this client
$fhir = FhirClient::make($baseUrl, $tokens, searchViaPost: true);
```

Paging then continues with the server's `next` links as usual. POST searches are retried like reads. Some servers put the search values back into their `next` links, so check what yours returns.

### Why pagination is handled specially

Many servers put an opaque, already-encoded token in the `next` link (for example `?_getpages=a1b2%2Fc3...`). HTTP wrappers that parse the query string and rebuild it (Laravel's `Http::get($url, [])` does this) can change that encoding and the server rejects the page. `FhirClient` sends the link byte-for-byte. It also refuses to follow a link to a different host, so your bearer token never leaves the FHIR server's origin.

## Writing

```php
$created = $fhir->create(['resourceType' => 'Patient', 'name' => [['family' => 'Citizen']]]);
// Works with "Prefer: return=minimal" servers too: the id comes from the Location header.

$patient['active'] = false;
$fhir->update($patient);           // PUT Patient/{id}

$fhir->delete('Patient', '123');

// Conditional create: returns the existing match instead of creating a duplicate
$fhir->create($patient, ifNoneExist: 'identifier=http://example.org/mrn|12345');
```

### Updating without losing someone else's change

A plain `update()` replaces whatever is on the server. If a receptionist edits an appointment between your read and your write, their edit is lost without any error. FHIR prevents this with versions: send `If-Match`, and the server refuses the write if the resource changed.

The easy way is `modify()`. It reads, applies your change, writes with `If-Match`, and on a conflict reads the fresh copy and applies your change again:

```php
$fhir->modify('Appointment', $id, function (array $appointment) {
    $appointment['status'] = 'cancelled';

    return $appointment;
});
```

The callback may run more than once, so keep side effects (emails, database writes) outside it. If nothing changed, no write is sent. If the server doesn't version resources, `modify()` throws instead of quietly overwriting.

To manage it yourself:

```php
$appointment = $fhir->read('Appointment', $id);   // has meta.versionId
$appointment['status'] = 'cancelled';

try {
    $fhir->updateIfUnchanged($appointment);
} catch (\PrashantDhungana\Fhir\Exception\VersionConflictException $e) {
    // Changed on the server since you read it
}

$fhir->update($resource, ifMatch: '3');           // explicit version
$fhir->delete('Appointment', $id, ifMatch: '3');
```

## Transactions and batches

A transaction saves several resources in one request, all or nothing. `create()` returns a placeholder reference that other entries can point to; the server replaces it with the real id.

```php
use PrashantDhungana\Fhir\Builder\{AppointmentBuilder, BundleBuilder};

$tx = BundleBuilder::transaction();

$patientRef = $tx->create($patient, ifNoneExist: 'identifier=http://example.org/mrn|12345');

$tx->create(
    AppointmentBuilder::make()
        ->patient($patientRef)          // "urn:uuid:..." is kept as-is
        ->primaryPerformer('456')
        ->between($start, $end)
        ->toArray()
);

$tx->updateIfUnchanged($coverage);      // also: update(), conditionalUpdate(), delete(), conditionalDelete()

$response = $fhir->submit($tx);

$patientId = $response->id($patientRef);
```

If any entry fails, the server rejects the whole transaction and `submit()` throws `RequestException`.

A batch runs each entry on its own, which is handy for fetching several things in one round trip:

```php
$batch = BundleBuilder::batch()
    ->read('Patient/123')
    ->read('AllergyIntolerance?patient=Patient/123')
    ->read('Appointment?patient=Patient/123&date=ge2026-11-01');

$response = $fhir->submit($batch);

$patient = $response->resource(0);
$failed = $response->failures();          // positions that did not succeed
$response->status(1);                     // e.g. 200
$response->outcome(2);                    // OperationOutcome for a failed entry
```

## Operations and binaries

```php
$slots = $fhir->operation('Slot/$find', ['schedule' => 'Schedule/abc', 'start' => '2026-11-20']);
$everything = $fhir->operation('Patient/123/$everything');

use PrashantDhungana\Fhir\Resource\DocumentReference;

$file = $fhir->binaryAccessRead('DocumentReference', 'doc-1', DocumentReference::ATTACHMENT_PATH);
file_put_contents('letter.pdf', $file->content); // $file->contentType === 'application/pdf'

$fhir->binaryAccessWrite('DocumentReference', 'doc-1', DocumentReference::ATTACHMENT_PATH, $bytes, 'image/png');
```

## Data-type helpers

```php
use PrashantDhungana\Fhir\DataType\{CodeableConcept, ContactPoint, HumanName, Identifier, Reference};

Identifier::value($patient['identifier'] ?? [], 'http://ns.electronichealth.net.au/id/medicare-number');
Identifier::valueByType($patient['identifier'] ?? [], 'MR');

ContactPoint::email($patient['telecom'] ?? []);          // lower-cased, skips ended entries
ContactPoint::value($patient['telecom'] ?? [], 'phone', 'mobile');

HumanName::given(HumanName::find($patient['name'] ?? [], 'usual'));
HumanName::full(HumanName::primary($patient['name'] ?? []));

CodeableConcept::text($allergy['code']);                 // text, else display, else code
CodeableConcept::code($concept, 'http://snomed.info/sct');

Reference::id('https://server/fhir/Patient/123/_history/2');  // "123"
Reference::id($patient['managingOrganization'], 'Organization');
Reference::make('Schedule', 'abc');                           // "Schedule/abc"
```

## Reading resources

```php
use PrashantDhungana\Fhir\Resource\{AllergyIntolerance, Appointment, DocumentReference, ParticipationType};

$allergy = AllergyIntolerance::fromArray($resource);
$allergy->name;            // from code, or the first reaction's substance
$allergy->clinicalStatus;  // "active" (CodeableConcept or plain string accepted)
$allergy->reactions[0]->manifestations;

$appointment = Appointment::fromArray($resource);
$appointment->participantId('Patient');
$appointment->participantId('Practitioner', ParticipationType::PRIMARY_PERFORMER);
$appointment->scheduleId();        // from a contained Slot
$appointment->description;         // "comment", falling back to "description"

$document = DocumentReference::fromArray($resource);
$document->primaryAttachment()?->contentType;
```

Every view has `toArray()` for storing or returning as JSON. Profile-specific extensions are left as-is in `$appointment->extensions`. Read them with `Extension::find()`.

## Building an Appointment

```php
use PrashantDhungana\Fhir\Builder\AppointmentBuilder;

$appointment = AppointmentBuilder::make()
    ->status('proposed')
    ->between($startUtc, $endUtc)
    ->inTimezone('Australia/Sydney')   // send local offset; the instant is unchanged
    ->patient('123')                   // => Patient/123, type SBJ
    ->primaryPerformer('456')          // => Practitioner/456, type PPRF
    ->attender('PractitionerRole/789', 'Nurse')
    ->location('HealthcareService/hs-1')
    ->serviceType('http://example.org/appointment-type', '101', 'Initial consult')
    ->minutesDuration(15)
    ->identifier('http://example.org/booking-id', 'MyApp~0b8f...')
    ->containedSlot('Schedule/abc')    // for servers that book against an inline Slot
    ->toArray();

$created = $fhir->create($appointment);
```

`toArray()` throws if there are no participants, if only one of start/end is set, if end is before start, or if a contained Slot has no times.

## Errors

| Exception | When |
|---|---|
| `Exception\RequestException` | Non-2xx response. Has `statusCode`, `path`, `operationOutcome`, `issues()` |
| `Exception\VersionConflictException` | The resource changed since you read it (412, or 409 on a request with `If-Match`). Extends `RequestException` |
| `Exception\ConnectionException` | Network failure after retries |
| `Exception\AuthenticationException` | The token could not be obtained |
| `Exception\FhirException` | Base class; also invalid JSON or a link to a different host |

A 401 invalidates the cached token and retries once. GET, PUT, DELETE and POST `_search` are retried (up to `maxRetries`, default 2) on 429, 502, 503, 504 and connection errors, and `Retry-After` is respected. Other POSTs (creates, transactions, operations) are never retried, because that could create duplicates.

## Handling secrets and patient data

- The client secret is never put in exception messages, and is hidden from `var_dump`/`print_r` and stack traces (`#[\SensitiveParameter]`).
- Exception messages contain the request **path only**. Search values such as names, emails or Medicare numbers in the query string stay out of your logs.
- Turn on `searchViaPost` to keep those values out of URLs altogether, and so out of server and proxy logs.
- The package does no logging of its own. If you add logging around it, log the status and the resource type, not the response body: FHIR responses are health records.

## Testing

```bash
composer install
composer test
```

The unit tests use a fake HTTP client and need no network.

### Against a real server

An integration suite runs the client against a live FHIR R4 server: metadata, create, conditional create, GET and POST search, paging through server next links, versioned updates and conflicts, `modify()`, a transaction with placeholder references, a batch with a failing entry, AllergyIntolerance and DocumentReference round trips, `$binary-access-read`, and a 404. It is not part of `composer test`.

```bash
composer test:integration
```

It defaults to the public HAPI test server (`https://hapi.fhir.org/baseR4`). To use another server:

```bash
FHIR_INTEGRATION_URL=https://your-sandbox.example/fhir FHIR_INTEGRATION_TOKEN=... composer test:integration
```

It writes only synthetic resources under the identifier system `http://example.org/fhir-php-integration-test` and deletes them afterwards. **Only point it at a test server**, never one with real patients. A server that has switched off an optional feature (the public HAPI server has no `$binary-access-read`) shows that test as incomplete, not failed.

In GitHub Actions, the "Integration" workflow runs weekly and on demand, kept separate from pull request checks so a slow public server can't block a merge.

## License

MIT
