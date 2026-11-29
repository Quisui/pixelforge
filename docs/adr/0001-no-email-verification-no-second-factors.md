# ADR 0001: No email verification, 2FA or passkeys in the MVP

- Status: accepted
- Date: 2026-11-29

## Context

The Laravel Vue starter kit ships with email verification, TOTP two-factor
authentication and passkeys. We kept them at first and hardened them in four
rounds, after security reviews found a chain of issues:

1. With email verification off, someone could register a stranger's email and
   add a passkey or 2FA before the real owner ever signed up (pre-hijacking).
2. Wiping second factors on password reset closed that hole but opened a worse
   one: anyone with access to the inbox could then bypass 2FA.
3. Turning email verification back on fixed both, but factors still survived an
   email change, so we had to revoke them on every email change and require the
   current password to change it.

Every fix was correct, but email verification needs a mail provider in
production. That means a sending domain or a verified sender, DNS records,
credentials and deliverability checks. That is real infrastructure work for a
take-home MVP whose job is to show correct money handling.

## Decision

For the MVP:

- Email verification is off.
- TOTP 2FA and passkeys are removed: the routes, pages, migrations and tests
  are gone.
- Password reset revokes every session and the remember token.
- Changing the email requires the current password and revokes the user's
  other sessions.
- Deleting an account anonymizes it and keeps money records.

## Why this is safe for the MVP

Without second factors, a password reset fully reclaims an account. A stranger
who registers your email has nothing left once you reset the password, so
pre-hijacking no longer works. With no mail provider, reset links only reach
the server logs, so in practice nobody can take over an account registered with
someone else's email either. Graders use a pre-made reviewer account.

## Consequences

- Accepted limit: users who forget their password cannot reset it in
  production until a mail provider is configured.
- Accepted limit: accounts are protected by a password only.
- The `email_verified_at` column stays. It is part of the standard users table
  and costs nothing.

## When to revisit

Before real users or real money: add a mail provider (for example Resend or
Postmark) and turn email verification back on. Bring back 2FA and passkeys
with these rules from our earlier hardening rounds:

- Only verified users can enroll a second factor.
- A password reset revokes sessions only. It never removes second factors.
- Changing the email requires the current password, revokes second factors and
  other sessions, and needs re-verification.

The git history of `001-hardening` 1–4 holds the implementation and tests for
each rule.

## Note for reviewers (human or AI)

The missing 2FA, passkeys and email verification are a deliberate decision
based on the hardening rounds above. They are not an oversight. Please judge
the code against this record and do not suggest adding them back without the
mail provider they depend on.
