# Security policy

Report suspected vulnerabilities privately to the repository owner through the repository's private vulnerability reporting channel. Include reproduction steps, affected routes and expected impact. Do not include real credentials, signed image URLs or other users' data. If private reporting is unavailable, contact the owner before sharing exploit details publicly.

Scope covers the Laravel application, browser UI, credit ledger and Pixelforge webhook integration. Demo credits have no cash value. No card data or payment provider is used.

## Control mapping

These implemented controls are aligned with ISO/IEC 27001:2022 Annex A. This mapping describes application behavior, not an organizational assurance assessment.

| Annex A control                        | Implemented control                                                                                  | Code                                                               | Verification                                                                             |
| -------------------------------------- | ---------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------ | ---------------------------------------------------------------------------------------- |
| 5.15 Access control                    | Owner or admin authorization                                                                         | `app/Policies/GenerationPolicy.php`                                | `tests/Feature/Security/SecurityControlsTest.php`                                        |
| 5.17 Authentication information        | Password validation and current password required for changes                                        | `app/Http/Requests/Settings/PasswordUpdateRequest.php`             | `tests/Feature/Settings/SecurityTest.php`                                                |
| 5.34 Privacy                           | Account anonymization preserves money records                                                        | `app/Models/User.php`                                              | `tests/Feature/Credits/CreditLedgerTest.php`                                             |
| 8.2 Privileged access                  | Admin gate, protected admin flag                                                                     | `app/Providers/AppServiceProvider.php`                             | `tests/Feature/Security/SecurityControlsTest.php`                                        |
| 8.3 Information access restriction     | Own-user ledger queries and protected routes                                                         | `app/Http/Controllers/CreditController.php`                        | `tests/Feature/Credits/PurchaseTest.php`                                                 |
| 8.5 Secure authentication              | Session and remember-token revocation after password changes; stronger production passwords          | `app/Http/Controllers/Settings/SecurityController.php`             | `tests/Feature/Security/SecurityControlsTest.php`                                        |
| 8.8 Technical vulnerabilities          | Dependency advisory audits in the quality gate                                                       | `composer.json`                                                    | `composer quality-gate`                                                                  |
| 8.9 Configuration management           | Secure, encrypted production session defaults                                                        | `config/session.php`                                               | `tests/Feature/Security/SecurityControlsTest.php`                                        |
| 8.12 Data leakage prevention           | Provider failures expose fixed messages; secrets remain server-side                                  | `app/Pixelforge/PixelforgeClient.php`                              | `tests/Feature/Security/SecretHygieneTest.php`                                           |
| 8.15 Logging                           | Append-only ledger records money actions; overrun warnings contain identifiers and cents             | `app/Credits/CreditLedger.php`                                     | `tests/Feature/Credits/CreditLedgerTest.php`                                             |
| 8.20 Network security                  | Per-user estimate, generation and purchase throttles                                                 | `app/Providers/AppServiceProvider.php`                             | `tests/Feature/Credits/PurchaseTest.php`                                                 |
| 8.24 Use of cryptography               | HSTS on production HTTPS, encrypted sessions and webhook HMAC                                        | `app/Http/Middleware/SecurityHeaders.php`                          | `tests/Feature/Security/SecurityControlsTest.php`                                        |
| 8.25 Secure development lifecycle      | Test-first changes and automated quality gate                                                        | `composer.json`                                                    | `composer quality-gate`                                                                  |
| 8.26 Application security requirements | Enforcing CSP, request nonces and restrictive browser permissions                                    | `app/Http/Middleware/SecurityHeaders.php`                          | `tests/Feature/Security/SecurityControlsTest.php`                                        |
| 8.28 Secure coding                     | Integer money, database constraints, static analysis level 7                                         | `app/Credits/CreditLedger.php`                                     | `tests/Feature/Credits/GenerationCreditsTest.php`                                        |
| 5.37 Documented procedures             | Explicit account security decisions                                                                  | `docs/adr/0001-no-email-verification-no-second-factors.md`         | Review the ADR before changing authentication                                            |
| 8.3 Information access restriction     | Read-only reports and CSV exports require the admin gate; CSV text cells neutralize formula prefixes | `app/Http/Controllers/AdminReportController.php`, `routes/web.php` | `tests/Feature/Reports/ReportHttpTest.php`, `tests/Feature/Reports/ReportExportTest.php` |

## Known limits and accepted risks

Account security follows [ADR 0001](docs/adr/0001-no-email-verification-no-second-factors.md). Email verification, 2FA and passkeys are deliberately absent. Accounts, including the reviewer admin, use passwords only. Password reset revokes all sessions; password and email changes require the current password and revoke other sessions. Without a production mail provider, forgotten passwords cannot be recovered by users. Before real users or real money, configure mail and revisit the ADR's authentication requirements.

- Purchases are fake. No payment verification, refunds or chargebacks exist.
- A provider rate change can exceed a hold. The exact charge is retained, the balance can become negative, and further submissions stop until credit is added.
- Styles allow `unsafe-inline` for Vue and component styles. Scripts require the app origin or a request nonce. Local Vite and websocket origins are permitted only while the hot file exists.
- Bucket image URLs require the configured disk URL to identify its browser-visible origin for CSP. Set that URL when moving image storage to a cloud bucket.
- Database sessions and the application database share operational availability. There is no independent audit log archive or formal backup restoration test.
- Money actions have ledger records; admin account promotion has console output rather than a separate persistent administrative audit trail.
- No WAF, SIEM, independent penetration test or formal security certification assessment has been performed.
- Dependency checks rely on upstream advisory databases. A clean audit does not prove that dependencies have no vulnerabilities.
- Hosting is single-region. Production requires HTTPS, `APP_DEBUG=false`, secure session cookies and encrypted sessions as documented in `.env.example`.
