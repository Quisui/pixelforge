# Research: Money Core

- **Pricing payload** (fetched 2026-11-29, no auth): `rates{input_text_tokens,input_image_tokens,output_tokens,reasoning_tokens}` strings; `tokens{characters_per_text_token:4, text_token_variance:0.15, per_reference_image:765, output{quality{size:int}}, reasoning{quality{min,max}}}`. The plan maps exactly these keys.
- **Decision: rates as nanodollars per token.** Rate per 1M tokens x 1e9 / 1e6 = rate x 1,000. Integer when the decimal has at most 3 places. Alternative (store per-1M and divide at the end) risks fractional division; rejected.
- **Decision: ceil to cents with integer math** (`nano x 125`, add divisor minus 1, `intdiv`). Alternatives (`ceil()` on floats, BCMath) rejected: floats forbidden, BCMath adds an extension dependency for no gain.
- **Decision: variance as basis points**: JSON gives a float 0.15; `round(v x 10000)` once at the table boundary, then integers. It is a token fraction, not money.
- **Decision: cache store** = app default via `Cache::remember`, 600 s. No lock (duplicate fetches are harmless).
- **Decision: validation via a shared concern**, matching the existing `app/Concerns` style, so 003 reuses it.
- **Unknown, handled**: whether Pixelforge bills failed generations; irrelevant, user charge is 0.
