# Public report domain contract (#103)

The API's report severity enum has exactly four values: low, medium, high,
critical. Report validation (pending, validated, rejected) is distinct
from moderation workflow (pending, in_review, approved, rejected).
Validated refers to publication on this platform, not official emergency
confirmation.

The existing GET /api/reports defaults to contract 1, retaining historical
output and supported filter aliases. In that representation extremo and
critico select the same critical severity. The web application requests
contract 2 (?contract=2), whose filters and output use canonical values.
Unknown severities return a recoverable 400 instead of silently disabling
the filter. Unknown contract versions and nonpublic statuses also return
400. No private states are returned in either contract.

Web domain unions and runtime tuples are shared between the public list and
moderation. The public list validates incoming domain values and required
fields before rendering; unexpected values trigger an unavailable-data
state, not an invented moderate/pending value. The filter, badges,
statistics, legend and map markers share the same four severities and
presentation labels. GL and ES label tables map the same domain values;
this is not a new language selector or full Spanish localization.

No database migration or change to report/moderation decisions is needed.
Legacy clients can continue requesting contract 1; new integrations should
use 2. OpenAPI describes the compatibility boundary and tests verify both.

Historical municipality risk data has a separate legacy type; it must
not be interpreted as report severity or displayed as official IRDI.
