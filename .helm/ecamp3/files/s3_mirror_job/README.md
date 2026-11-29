# S3 mirror

The hourly Kubernetes job mirrors content-addressed objects from DigitalOcean Spaces to a
dedicated AWS S3 bucket. It defaults to disabled and, when enabled, to dry-run mode.

Each run inventories both locations and checks an rclone dry-run report. Empty sources,
listing errors, changed objects and inconsistent reports stop the job. New objects have
no count limit. Copies use immutable mode and checksum comparison; when the backend does
not provide a common checksum, rclone falls back to size comparison. Object names are
assumed to identify immutable contents; the job does not download every existing object
to verify its content hash.

After successful copying, the job deletes at most `floor(initial AWS object count / 1000)`
objects missing from the source. Candidates are ordered by AWS `LastModified`, oldest
first, with path as a tie breaker. New uploads do not increase the deletion budget.
The job rechecks source absence and destination metadata before each deletion. Remaining
candidates wait for the next hourly run. Below 1,000 destination objects, nothing is deleted.

Inventory and dry-run changes must agree. Concurrent uploads may therefore defer a run
until the next hour. The source check and AWS deletion cannot be atomic across providers.
The job does not overlap scheduled runs or retry failed jobs; manually starting additional
jobs would grant additional deletion budgets. An interrupted run may have copied or deleted
some objects already.

## Configuration

Provision the dedicated AWS bucket using the `enableS3Mirror` Pulumi setting in
`.ops/aws-setup`. It has no versioning or object expiration. Use a separate read-only Spaces
key with object listing and reading permissions. The AWS mirror user can list, read, write
and delete objects only in its own bucket.

Create a Kubernetes Secret in the deployment namespace named, for example,
`s3-mirror-credentials`, containing a `rclone.conf` key:

```ini
[source]
type = s3
provider = DigitalOcean
endpoint = https://fra1.digitaloceanspaces.com
access_key_id = REPLACE_WITH_READ_ONLY_SPACES_KEY
secret_access_key = REPLACE_WITH_SPACES_SECRET

[backup]
type = s3
provider = AWS
region = eu-west-3
access_key_id = REPLACE_WITH_MIRROR_ACCESS_KEY
secret_access_key = REPLACE_WITH_MIRROR_SECRET
```

Keep the configuration with real credentials outside Git. The buckets must already exist;
the job does not create buckets. Configure the deployment environment:

```json
{
  "S3_MIRROR_ENABLED": true,
  "S3_MIRROR_DRY_RUN": true,
  "S3_MIRROR_SOURCE": "source:my-spaces-bucket",
  "S3_MIRROR_DESTINATION": "backup:my-aws-bucket",
  "S3_MIRROR_CREDENTIALS_SECRET": "s3-mirror-credentials"
}
```

Both locations may include a prefix. Use a dedicated destination location and configure
each bucket pair in only one deployment. After reviewing the dry-run logs, set
`S3_MIRROR_DRY_RUN` to `false`. The first run can populate an empty destination without a
separate initialization mode. The deadline is 55 minutes; large initial transfers may need
several runs. Plan and completion records are JSON in the job logs; failures exit nonzero.
Configure operational alerts for failed or missing jobs in your cluster monitoring.

## Checks

Run `npm run test:s3-mirror` and `npm run lint:check:s3-mirror` from the repository root
inside a Node development service with the repository mounted. Building the image also
runs the tests, including the local rclone integration test. The integration test skips
when rclone is unavailable outside the image. Build discovery includes the image in the
existing image publishing workflow.
