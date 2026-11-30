# Research: Generate

- **Pixelforge generation object** (docs fetched 2026-11-29): `id gen_..., status, prompt, size, quality, reference_images, metadata, image_url, image_url_expires_at, usage{input_text_tokens,input_image_tokens,output_tokens,reasoning_tokens,total_tokens} (ints, null until succeeded), rates (strings, per 1M tokens, fixed at creation), error{code,message}|null, created_at, started_at, completed_at`. `GenerationSnapshot` maps exactly these; `total_tokens` is ignored.
- **Idempotency**: same key and params returns the same generation (status may have moved on) with `Idempotent-Replayed: true`; different params gives 409. Keys never expire. So retrying with a fixed key and fixed body is always safe, which is the basis of the "Confirming..." design. Replays do not count against concurrency or daily limits.
- **Rejections create nothing and bill nothing** (400, 429, 503), so failing those locally costs $0 truthfully.
- **Retry-After**: concurrency 429 sends 5, overloaded 503 sends 2, rate limit sends seconds. Docs ask for growing backoff and a cap on attempts.
- **Decision: backoff** `max(Retry-After, 5 x 2^(n-1))`, capped 300 s, 8 attempts (waits 5, 10, 20, 40, 80, 160, 300: about 10 minutes). Unknown outcome uses 30 s base, cap 300 s, until 1 hour.
- **Decision: laravel job `release()` over `backoff()`**: Retry-After varies per response; `release($seconds)` is the only way to honour it. `$tries = 0` plus our own counter and window, because Laravel's `tries` counts releases too.
- **Decision: trimming**: Laravel's `TrimStrings` would silently change the prompt after the estimate was computed on the raw string. Excluding `prompt` for the whole app keeps estimate, stored and sent strings identical.
- **Decision: lock the user row** for the in-flight rule; simpler than advisory locks, and the user row exists anyway.
- **Decision: event, not interface, for the 006 seam**: `GenerationFinalized` fires after commit; 006 adds a listener that settles the hold, 005 one that copies the image. Zero listeners now.
- **Decision: CHECK constraints** via raw `DB::statement` in the migration (Laravel has no check builder); Postgres only, which is the project's only database.
- **Risk**: `required` accepts a whitespace-only prompt once trimming is off; handled by a `regex:/\S/` rule added to `GenerationInputRules` (task T017), covered for both `/estimate` and `/generations`.
