# Registration resilience and abuse controls (partial #55 / #147)

Registration requests are bounded before JSON parsing and password hashing.
Only string emails and passwords are accepted, email length fits the existing
database index, and passwords are limited to the supported hasher byte limit.
A concurrent duplicate insertion is handled by the actual database unique
constraint and returns the same 409 as a pre-existing duplicate.

Registration still has the existing five-attempt token bucket, now isolated
from the anonymous report quota and coordinated by Redis cache and lock
across workers. An unavailable limiter rejects registration with recoverable
503. The existing reporting quotas are unchanged; registration cannot
consume the budget needed for anonymous emergency notices.

A notification/rendering error cannot make a committed account appear to
have failed. Logs contain generic outcome categories, no recipient or raw
provider exception. Tests use synthetic inputs and the existing null mailer
or mocks, never actual email.

This is not a full account lifecycle or coordinated-abuse solution. Email
verification, case-insensitive identity collisions, account enumeration,
stricter reporting/registration policies, data retention and device
fingerprinting require a separate reviewed design. In particular no new
tracking of users or devices or new policy allowing/rejecting citizen reports
has been introduced.

Local regression evidence: four affected endpoint cases failed before the
fix. On an isolated PostgreSQL/Redis instance and four PHP HTTP workers,
ten simultaneous distinct registrations from one loopback address returned
five 201 and five 429 responses. Four simultaneous requests for the same
synthetic email from a separate loopback address returned one 201 and three
409 responses. The real database contained exactly six synthetic users.
This is a concurrency correctness test, not a production capacity estimate.
