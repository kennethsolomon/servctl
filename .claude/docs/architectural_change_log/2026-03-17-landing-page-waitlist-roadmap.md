# Architectural Change Log — 2026-03-17

## Summary

Phase 19: Added public marketing surface (landing page, waitlist, roadmap) with a full invite-gated registration system secured by session-based token validation, rate limiting, and atomic DB transactions.

## Type of Architectural Change

**New Subsystem + Data Model + Auth Flow + Public Routes**

## What Changed

### New Public Routes (routes/web.php)
Three new public routes added alongside the existing authenticated app:
- `GET /` — landing page (replaces placeholder welcome)
- `POST /waitlist` — waitlist signup with `throttle:5,1`
- `GET /join/{token}` — invite redemption with `signed` + `throttle:20,1`
- `GET /roadmap` — public roadmap (no auth)

### New Database Table: `waitlists`
```sql
id, email (unique), name (nullable), referral_token (unique, 12-char),
invite_token (nullable, unique, 32-char), referred_by_id (FK self nullable),
position (unsignedInt), invited_at (nullable), redeemed_at (nullable), timestamps
```
Two separate token types:
- `referral_token` — public, shareable, used for referral tracking only
- `invite_token` — private, one-use, used for the signed invite URL

### New Invite-Gate on Registration (CreateNewUser.php)
Registration is now restricted to users with a valid invite session token:
1. `/join/{token}` sets `session(['waitlist_invite_token' => $token])` after validating the signed URL, confirming `invited_at` is set, and rejecting `redeemed_at` is null
2. `CreateNewUser::create()` reads `Session::get(Waitlist::SESSION_INVITE_KEY)`, queries for a valid unredeemed invite, creates the user + marks `redeemed_at` atomically in `DB::transaction()`
3. Direct `/register` without a prior `/join/{token}` visit returns 403

### New Artisan Command: `waitlist:invite`
```bash
php artisan waitlist:invite --batch=50
```
- Fetches oldest uninvited entries (`invited_at IS NULL`) ordered by position
- Batch capped at 500 to prevent OOM/rate-limit exhaustion
- Calls `InviteFromWaitlist::handle()` for each, which generates `invite_token`, sets `invited_at`, sends `WaitlistInviteMail` with 7-day signed URL

### New Actions
- `JoinWaitlist::handle()` — atomic position assignment via `lockForUpdate()->max('position')` in transaction; silently returns existing entry for duplicate emails (prevents enumeration)
- `InviteFromWaitlist::handle()` — generates private invite token, stamps `invited_at`, sends mail

## Before & After

**Before:**
- `/` served placeholder Inertia welcome page
- `/register` was publicly accessible to anyone
- No waitlist or pre-launch mechanism

**After:**
- `/` is a full Deep Space marketing landing page with waitlist CTA
- `/register` requires a valid `waitlist_invite_token` in session (set only via signed `/join/{token}`)
- Full invite lifecycle: signup → confirmation email → CLI invite → signed join URL → gated registration

## Affected Components

- `routes/web.php` — 4 new public routes
- `app/Models/Waitlist.php` — new model with self-referential relationships
- `app/Actions/JoinWaitlist.php` — new action (atomic, enumeration-safe)
- `app/Actions/InviteFromWaitlist.php` — new action (invite dispatch)
- `app/Actions/Fortify/CreateNewUser.php` — modified with invite gate + atomic redemption
- `app/Http/Controllers/WaitlistController.php` — new controller (store + join)
- `app/Console/Commands/WaitlistInvite.php` — new command
- `app/Mail/` — 2 new mailable classes (WaitlistConfirmationMail, WaitlistInviteMail)
- `resources/js/pages/welcome.tsx` — replaced with landing page
- `resources/js/pages/roadmap.tsx` — new page
- `resources/js/pages/join.tsx` — new page
- `resources/js/components/waitlist-form.tsx` — new component
- `resources/js/layouts/landing-layout.tsx` — new layout

## Migration/Compatibility

- **Non-breaking** — existing authenticated app routes unchanged
- **Registration change** — direct `/register` now requires a prior `/join/{token}` visit. Any existing tests that POST to `/register` without session setup will need `visitJoin()` first (updated in `RegistrationTest.php`)
- **New migration** — `2026_03_16_133325_create_waitlists_table.php` + `2026_03_16_200000_add_invite_token_and_redeemed_at_to_waitlists.php`

## Verification

- [x] All affected code paths tested (1097 Pest + 20 Vitest passing)
- [x] Security audit completed — 0 open findings (1 High + 4 Medium + 4 Low resolved)
- [x] PHPStan level 9 clean
- [x] No breaking changes to existing authenticated routes
