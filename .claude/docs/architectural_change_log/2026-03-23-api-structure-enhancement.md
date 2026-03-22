# Server Reboot + Offline Status Propagation (March 23, 2026)

## Summary

Added server reboot endpoint and computed offline status propagation to all child resource pages.

## Type of Architectural Change

**Control Flow + API**

## What Changed

**API/Route Changes (1):**
- `POST /servers/{server}/reboot` — new endpoint with `throttle:5,1` middleware

**New Action (1):**
- `app/Actions/RebootServer.php` — SSH `sudo reboot` with graceful disconnect handling

**Frontend Changes (5 pages):**
- `servers/show.tsx` — reboot button with ConfirmModal, offline banner, computed site status dots
- `sites/show.tsx` — offline banner + disabled SSH-dependent buttons
- `databases/show.tsx` — offline banner + disabled SSH-dependent buttons
- `mail/show-domain.tsx` — offline banner + disabled SSH-dependent buttons
- `deployments/show.tsx` — offline banner + disabled rollback

**Statistics:**
- Lines added: 696
- Lines removed: 63
- Files modified: 17

## Impact

- One new API endpoint (non-breaking addition)
- No database changes — status computed at read time from `server.status`

## Detailed Changes

Added `RebootServer` action following existing action pattern (DI constructor, `handle()` method). Sends `sudo reboot` via SSH, catches `Throwable` on both `exec()` and `disconnect()` since SSH connection drops during reboot. Marks server as `offline` and logs activity.

Frontend pages compute `isServerOffline` from the server relationship already available in Inertia props. No new data fetching or props needed.

## Before & After

**Before:**
- Reboot button existed in UI but had no click handler
- Server could be offline while child resources showed "active" status
- Users could attempt SSH actions (deploy, manage workers) on offline servers

**After:**
- Reboot button sends `sudo reboot` via SSH with confirmation modal
- All child pages show "Server offline" banner when server is down
- SSH-dependent buttons disabled; delete/navigation buttons remain enabled
- Auto-recovery via existing `services:check` (every 5 min) + 30s frontend polling

## Affected Components

- `ServerController` — new `reboot()` method
- `routes/web.php` — new POST route
- 5 frontend pages — UI state changes only

## Migration/Compatibility

Backward compatibility confirmed. No database migration. No breaking API changes. New endpoint only.

## Verification

- [x] All affected code paths tested (10 BE + 10 FE tests)
- [x] Related documentation updated (CHANGELOG.md)
- [x] No breaking changes
- [x] Dependent systems verified (existing CheckServiceStatus handles recovery)
