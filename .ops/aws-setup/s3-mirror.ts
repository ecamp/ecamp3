import { AccessKey, Policy, User, UserPolicyAttachment } from '@pulumi/aws/iam'
import { Bucket, BucketPublicAccessBlock } from '@pulumi/aws/s3'
import { Config, interpolate } from '@pulumi/pulumi'

const config = new Config()
const environment = config.require('env')
const enabled = config.getBoolean('enableS3Mirror') ?? false

const bucket = enabled
  ? new Bucket(`ecamp3-${environment}-s3-mirror`, {}, { protect: true })
  : undefined

let accessKey
if (bucket) {
  new BucketPublicAccessBlock(`ecamp3-${environment}-s3-mirror-public-access`, {
    bucket: bucket.id,
    blockPublicAcls: true,
    blockPublicPolicy: true,
    ignorePublicAcls: true,
    restrictPublicBuckets: true,
  })

  const policy = new Policy(`ecamp3-${environment}-s3-mirror-policy`, {
    policy: {
      Version: '2012-10-17',
      Statement: [
        {
          Effect: 'Allow',
          Action: ['s3:ListBucket', 's3:GetBucketLocation'],
          Resource: bucket.arn,
        },
        {
          Effect: 'Allow',
          Action: [
            's3:GetObject',
            's3:PutObject',
            's3:DeleteObject',
            's3:AbortMultipartUpload',
            's3:ListMultipartUploadParts',
          ],
          Resource: interpolate`${bucket.arn}/*`,
        },
      ],
    },
  })
  const user = new User(`ecamp3-${environment}-s3-mirror-user`, {
    permissionsBoundary: policy.arn,
  })
  new UserPolicyAttachment(`ecamp3-${environment}-s3-mirror-policy-attachment`, {
    user: user.name,
    policyArn: policy.arn,
  })
  accessKey = new AccessKey(`ecamp3-${environment}-s3-mirror-access-key`, {
    user: user.name,
  })
}

export const mirrorBucketName = bucket?.bucket
export const mirrorAccessKeyId = accessKey?.id
export const mirrorSecretAccessKey = accessKey?.secret
