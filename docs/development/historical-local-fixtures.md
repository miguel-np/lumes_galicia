# Historical development-only fixtures
The repository owner confirmed on 2027-01-01 that both historical findings
were used exclusively for local development/testing and were never real
credentials. The current values are removed. Tests use an explicitly
supplied local passphrase; local Docker requires its own private database
password. Existing local volumes must keep their correct password; this is
not a migration, rotation or history rewrite.

The full-history TruffleHog scan remains offline and fails on scan errors,
invalid reports and every new or unmatched result. Only the exact
unverified literal-source matches below are documented, using immutable commit,
blob, path, line, detector and raw value from the historical Git object:
- PhraseAccessToken, 601acb6264f24b7f9b20ecbadc940a67a0e274ce,
  apps/api/phpunit.xml.dist:62.
- Postgres, 031d66a2220f3f58fa2a640575aa650e6de6ca69,
  infra/docker/docker-compose.yml:50.
- Postgres, 31c4df4721a072911b941507fe4abee98f9d8672,
  .github/ci/test-secret-scan.py:16. This third match was a fabricated
  input created solely for the scanner regression test, never used for a
  network connection. On 2027-01-01 the owner separately authorized
  documenting this exact historical test result only. The test now
  generates its input at runtime; the current tree is checked for its
  exact retired normalized DSN, not the unrelated generic password word.
  If a squash merge and branch deletion remove the draft-only Git object,
  this match is no longer authorized in the history evaluator because its
  immutable object cannot be checked. An independent SHA-256 comparison of
  current tracked DSN matches still blocks reintroduction, without keeping
  its raw value in the source.

The pinned scanner can return a different supported decoder for the same
literal and exact normalized raw result because decoded findings are
deduplicated. A recognized decoder is accepted only with the same exact
immutable location and raw value (including the secondary raw value when
provided); unknown decoders or any difference still fail. This does not
exempt any additional finding or future occurrence.

No values are logged, included in the triage source or sent to external
validators. The current tracked tree is checked independently for
reintroduction even if the scanner deduplicates history. No path, detector,
ignore comment, or future occurrence is exempt. If new information
contradicts the owner's confirmation, remove the exception and assess
rotation and history remediation before publication.
