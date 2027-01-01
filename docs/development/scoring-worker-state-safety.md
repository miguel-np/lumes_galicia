# Worker state safety, transport conformance and SSRF regression

Related: #90, #91, #92 and #148 (partial).

Scoring is evidence for a pending review, not a way to revise a final
moderation decision. The worker no longer reads a private photograph
when a delayed scoring command targets a terminal report. It performs
provider/storage work outside a DB write lock. Before updating evidence,
it refreshes the report under a PostgreSQL pessimistic row lock and
rechecks pending state and storage key. A decision committed on another
connection during scoring wins; the worker does not overwrite its
scores, status, publication or freshness.

The separately approved #91 post-publication watcher checks only
already-stored local evidence, without reading photos or calling scoring
services, and never modifies public state or reporter reputation. Its
unique private review row and exact publication instant are checked
under a row lock; retries cannot replace a completed result. See
local-post-publication-review.md for the scheduling and evidence policy.

Local real PostgreSQL Doctrine workers are explicitly exercised on the
high-priority and standard scoring queues and post-publication watcher.
The scoring concurrency regression commits a terminal decision through
an independent DB connection during a synthetic assessment and verifies
that scoring cannot write late evidence. The separate watcher tests
verify delayed atomic approval, rejected/stale/early commands, local-only
recorded findings, no private storage or scoring call, and idempotent
redelivery.

The submitted photo URL regression covers arbitrary domains, loopback
IPv4/IPv6, link-local/private address ranges, DNS-rebinding-shaped
domains and redirect-shaped URLs. All URL inputs are rejected before
storage or report persistence. No DNS resolution, redirect following,
external request or metadata endpoint contact is required in these
tests because the URL input itself is forbidden.

Messenger audit middleware stores only controlled exception class,
message class, timestamp and a random correlation identifier, not raw
provider responses, error text or fictitious client IP. Failure
propagation/retry behavior is unchanged. This corrects that audit layer,
not a blanket guarantee about all framework/third-party logs.

No provider is enabled, no model accuracy is claimed, and no data or
production workers are deployed. Reporter reputation remains disabled
under the separately approved #91 policy.
