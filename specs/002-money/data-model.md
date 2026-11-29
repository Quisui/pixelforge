# Data Model: Money Core

No database entities. In-memory value objects (all `final readonly`):

- `Rates(inputText, inputImage, output, reasoning)`: int nanodollars per token. Built by `Rates::fromApi(['input_text_tokens' => '5.00', ...])`; invalid strings throw `InvalidArgumentException`.
- `TokenUsage(text, image, output, reasoning)`: non-negative ints. `cost(Rates): int`.
- `PricingTable(Rates, charsPerToken, varianceBp, tokensPerImage, output[quality][size], reasoning[quality] = [min, max])`.
- `Estimate(minNano, maxNano, minCents, maxCents)`.
- Enums `Size`: `1024x1024`, `1536x1024`, `1024x1536`. `Quality`: `low`, `medium`, `high`.

Units: provider cost = nanodollars (int); charge and credits = cents (int). Constants: 1 cent = 10,000,000 nanodollars; 1 USD = 1,000,000,000.
