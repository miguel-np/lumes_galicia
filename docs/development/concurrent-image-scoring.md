# Optional image provider concurrency (#102)

External processing of private incident photographs remains disabled by
default; no configuration enables it. A provider call cannot approve,
reject or publish a report. Human moderation and the private original
remain authoritative. A future decision to enable external processing
requires a separate privacy, retention, cost and provider review.

The optional service starts all eligible requests before consuming their
responses, then multiplexes the streams using the Symfony HTTP client.
Each provider uses its own Redis circuit breaker. The operation has a
single monotonic deadline (1–45 seconds); each request also has a
bounded transport timeout, no redirects and a 2 MiB response limit.
A failed or timed-out provider is recorded once and cancelled, while
successful independent results remain available. No combined confidence
is fabricated from unrelated classifiers.

Only validated image bytes are accepted. Before optional transmission,
a new JPEG is encoded at a maximum long edge of 1536 pixels and a
maximum encoded size of 4 MiB, removing container metadata without
forwarding the original or storage URLs. This is data minimization,
not anonymization: recognizable faces and locations may remain.
Google credentials are sent in the API-key header, not the URL.
AWS requests use the already installed SDK's Signature V4 implementation.
No live provider credentials or contacts are needed for tests.

The mock regression tests cover dispatch order, signatures, key location,
metadata removal, malformed result isolation, and timeout isolation.
A separate local-only benchmark using a threaded HTTP server and
synthetic JPEGs measured the previous serial behavior at 1.516 seconds
for 650 ms and 850 ms artificial response delays, and the concurrent
behavior at 0.862 seconds. Server timestamps confirmed both requests
started before either completed. A 3-second slow-provider fixture with
a 2-second budget completed in 2.017 seconds, retaining the 850 ms
provider's valid result. A further local 3 MiB response was rejected
while the independent valid provider still completed in 0.875 seconds.
These are local transport observations, not
measurements of external services or production capacity.

References:
- [Symfony HTTP Client: concurrent requests and streaming](https://symfony.com/doc/7.4/http_client.html)
- [Google Cloud API key security guidance](https://docs.cloud.google.com/docs/authentication/api-keys-best-practices)
