# Data Model: Webhooks and Catch-up

## Table `webhook_events`

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| event_id | varchar(64) | `evt_...`, UNIQUE; the body `id` |
| type | varchar(48) | `generation.processing`, `generation.succeeded`, `generation.failed` (ping never stored) |
| payload | jsonb | the full body as received (generation object inside `data.object`) |
| generation_id | uuid null | FK to `generations.id`, `restrictOnDelete`; set by the job when resolved |
| status | varchar(24) | CHECK in (received, processed, ignored_stale, unknown_generation); default `received` |
| deliveries | smallint | default 1, CHECK >= 1; incremented on every duplicate delivery |
| attempt | smallint | highest `Pixelforge-Delivery-Attempt` seen, default 1 |
| received_at | timestamptz | first delivery |
| last_received_at | timestamptz | latest delivery (equals `received_at` when `deliveries` = 1) |
| processed_at | timestamptz null | when the outcome was written |
| created_at, updated_at | timestamptz | |

CHECKs: `status IN (...)`; `deliveries >= 1`; `status = 'received' OR processed_at IS NOT NULL`; `status = 'unknown_generation' OR status = 'received' OR generation_id IS NOT NULL` (processed and ignored events always know their generation).
Indexes: unique `event_id`; `(generation_id, received_at)` for the timeline; `(status, received_at)` for the catch-up re-dispatch.

## In-memory

- `WebhookEventStatus`: `received`, `processed`, `ignored_stale`, `unknown_generation`; `label()` for 005.
- `WebhookEvent::isDuplicated(): bool` (`deliveries > 1`), `duplicateCount(): int` (`deliveries - 1`).
- Timeline row for 005 = `type`, `status`, `received_at`, `duplicateCount()`, and `payload.data.object.status`. Query: `$generation->webhookEvents` (ordered by `received_at`, then `id`).

## Relationships

`Generation hasMany WebhookEvent` (events with null `generation_id` belong to nobody). Events are never deleted by the app. `generations` is not changed by this spec.

## State transitions

`received` -> `processed` | `ignored_stale` | `unknown_generation`, written once by `ApplyWebhookEvent` (guarded by `status = received` under a row lock). Nothing moves out of those three.
