# Public report status (#97, partial #96)

The public list already excludes pending and rejected reports. Direct
lookup by UUID must follow the same rule: a UUID is an identifier, not
authorization. Missing, invalid and nonvalidated IDs return the same
404 response and no-store header. The direct endpoint now also consumes
the existing global read limiter.

The public status DTO exposes only the validated status, severity,
resolved municipality/province/source, public identifier and timestamps.
No raw scores, AI labels, EXIF, precise coordinates, contact information,
private files or moderation notes are returned. This also avoids exposing
an unassessed score as a false zero. Authorized assigned moderators retain
their existing private queue and detailed review APIs.

This is an intentional security correction to the former public contract,
which returned private states and evidence by identifier. No new reporter
identity or tracking capability has been introduced. Private status
tracking for anonymous or signed-in submitters, if desired, requires a
separate reviewed authorization and privacy design; UUID possession alone
does not suffice. The public listing's location and descriptive-text policy
remains a separate issue (#96).
