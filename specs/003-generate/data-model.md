# Data Model: Generate

## Table `generations`

| Column | Type | Notes |
|---|---|---|
| id | uuid PK | idempotency key, `metadata.local_id`, route key |
| user_id | foreignId | `restrictOnDelete`; index with status |
| pixelforge_id | varchar(64) null | unique; set once |
| status | varchar(16) | CHECK in (pending, submitting, queued, processing, succeeded, failed) |
| prompt | text | exact string, untrimmed |
| size, quality | varchar | enum values |
| reference_images | jsonb | array of URLs, default `[]` |
| metadata | jsonb | `{"local_id": "<uuid>"}` |
| rates | jsonb null | frozen API strings; write-once |
| usage | jsonb null | the four token counts |
| estimate_min_nano, estimate_max_nano | bigint | |
| estimate_min_cents, estimate_max_cents | integer | |
| provider_cost_nano | bigint null | CHECK >= 0; set once at final |
| charged_cents | integer null | CHECK >= 0; set once at final |
| error_code, error_message | varchar null, text null | |
| image_url | text null | provider signed URL (24 h); 005 copies |
| image_url_expires_at | timestamptz null | |
| submit_attempts | smallint | default 0 |
| started_at, completed_at | timestamptz null | |
| created_at, updated_at | timestamptz | |

CHECKs: `status IN (...)`; `provider_cost_nano >= 0`; `charged_cents >= 0`; `status <> 'failed' OR (provider_cost_nano = 0 AND charged_cents = 0)`; `status NOT IN ('succeeded','failed') OR (completed_at IS NOT NULL AND provider_cost_nano IS NOT NULL AND charged_cents IS NOT NULL)`.
Indexes: `(user_id, status)`, `(user_id, created_at)`, unique `pixelforge_id`.

## In-memory

- `GenerationStatus`: pending 0, submitting 1, queued 2, processing 3, succeeded 4, failed 4. `isFinal`: rank 4. `isInFlight`: not final.
- `GenerationSnapshot(id, status, rates[4 strings], usage?, errorCode?, errorMessage?, imageUrl?, imageUrlExpiresAt?, startedAt?, completedAt?)`.
- `PixelforgeErrorCode`: invalid_api_key, validation_failed, content_policy_violation, not_found, idempotency_key_reused, rate_limit_exceeded, concurrency_limit_exceeded, daily_limit_exceeded, overloaded, plus `Unknown`. Retryable: rate_limit_exceeded, concurrency_limit_exceeded, overloaded.
- `GenerationFinalized(Generation)`.

## Relationships

`User hasMany Generation`. Anonymizing a user never touches generations; hard delete is refused by the FK.
