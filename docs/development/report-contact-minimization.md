# Contact minimization in citizen notices (#147)

Owner decision, 1 January 2027: citizen notices are supplementary evidence,
not the primary source of confirmed incidents. The submission form has no
contact workflow, so it no longer collects a name, phone or unused contact
email. The browser does not send any contact data in the request. The form
asks the submitter not to include personal information in free text or images;
this is not a guarantee of anonymity or automatic anonymization.

The legacy `phone_hash` request property is optional and ignored, even when
present. The DTO no longer parses or validates it. Existing clients that send
it can still submit a valid notice, but should stop sending it. The historical
non-null `reporter_phone_hash` column is retained to avoid a destructive
schema transition: new notices receive a fresh random 256-bit hexadecimal
marker unrelated to any contact, not a hash of the supplied value and not a
stable submitter identity. Existing records are neither backfilled nor
removed. Legacy public `reporterName: null` response compatibility remains.
Account email, abuse limits, coordinates, image controls, review rules and
severity default (low) are unchanged. No new identity tracking.

The OpenAPI request describes the deprecated ignored field and actual private
base64 upload contract; externally provided photo URLs remain rejected.

Local regression evidence: all three API cases failed in the old implementation
(missing contact, repeated legacy value, existing record plus contactless
submission). After the change, valid contactless and legacy submissions
succeed, repeat legacy values cannot link reports, and existing synthetic
markers remain intact. The browser test initially found the name input,
then confirmed its absence and no contact keys in the real request, still
preserving coordinates on failure and storing the notice. Validation used a
disposable PostGIS/Redis database, synthetic local images, 130 unit + 188
integration/functional PHP tests (1,750 assertions), 76 web tests and 26
ordinary Chromium cases plus genuine short-token expiry. No actual contact
records, provider calls, SMTP or deployment were involved.
