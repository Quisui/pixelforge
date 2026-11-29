# Data Model: Generate and History UI

## Table change

`generations.image_path` varchar(255) null. Set once by `StoreGenerationImage` to `generations/{uuid}.png` (relative to the private disk). No index. No other column changes.

## Read-only dependencies

- `generations` (003): status, prompt, size, quality, reference_images, estimate_*_cents/_nano, rates, usage, provider_cost_nano, charged_cents, error_code, error_message, image_url, image_url_expires_at, created_at, completed_at.
- `webhook_events` (004, minimal contract): `event_id` unique, `generation_id` uuid null, `type`, `status` in (processed, duplicate, ignored_stale, unknown_generation), `deliveries` int >= 1, `first_received_at`, `last_received_at`.

## In memory

- `Receipt` (readonly): `lines[4]` each `{label, tokens:int, rate:string, amount:string}`, `subtotal:string`, `fee:string`, `rounding:string`, `charged:string`. Built only when usage and frozen rates exist and recomputed cents equal `charged_cents`.
- Marker: `{basis_points:int 0..10000, verdict}`; `basis_points = clamp(round_half_up((charge - min) * 10000 / (max - min)))` with integer math; min == max gives 10000.
- Image: `{kind: stored|provider|expired|none, url: ?string}`.
- Outcome words: processed "Applied", duplicate "Duplicate, ignored", ignored_stale "Late, ignored", unknown_generation "No matching generation".
- Filesystem: disk `generation_images` (local private) in dev and tests; production disk set by env to the Laravel Cloud bucket.

## Retention

Stored images live as long as the generation row (graders look days later). No deletion path in this spec; deleting a generation is not a feature.
