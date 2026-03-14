# Brainstorm Findings

## App Name
**servctl** — servctl.com (purchased)

## Problem Statement
Build a self-managed SaaS platform (cPanel + auto-deploy) that supports:
- **Bring Your Own VPS**: users register existing VPS instances, platform reads actual resources
- **Platform-Provisioned VPS**: control plane creates VPS via provider APIs (Hetzner, DigitalOcean, Vultr)

Target: small-launch, Singapore-first, lean self-managed. Commercial positioning: "Bring your own server or let us create one for you."

## Tech Stack (Agreed)
- **Backend**: Laravel (PHP 8.4+, Actions pattern, strict models, Nuno Maduro conventions)
- **Frontend**: React + TypeScript
- **Glue**: Inertia.js
- **UI Kit**: shadcn/ui (custom UI, not using Breeze defaults)
- **Real-time**: Laravel Reverb + Echo (deploy logs, server status, resource metrics)
- **Scaffold**: Nuno Maduro's Laravel starter kit via `/laravel-new`
- **Dev tooling**: claude-skills-laravel plugin (Larastan L9, Pest, Pint, Rector)

## Architecture (from plan)
- 4 logical node types: Control Plane, App Nodes, Data Nodes, Mail Nodes
- Docker-based workload isolation on Linux VPS nodes
- Control plane never hosts customer workloads
- v1 target: 20-50 active apps, single region (Singapore)

## v1 Ship Order
1. Bring Your Own VPS (first shipping path)
2. Platform-Provisioned VPS (Hetzner, DO, Vultr)
3. Mail hosting deferred until dedicated mail tier exists

## Key Decisions
- Custom UI with shadcn — not using Breeze/Jetstream auth scaffolding defaults
- Laravel Reverb for WebSocket real-time features (deploy logs, server monitoring)
- Docker per-host orchestration (no Kubernetes in v1)
- Ubuntu LTS as primary OS target
- Managed object storage for backups/artifacts where possible

## Open Questions
- Auth strategy: custom auth or adapt starter kit auth with custom UI?
- Billing provider: Stripe? Paddle? (plan mentions billing logic on control plane)
- Agent communication: SSH-based commands or dedicated agent daemon on managed nodes?
- Monitoring stack: built-in metrics collection or integrate with external tools?
- CI/CD integration scope for v1 (GitHub/GitLab webhooks for auto-deploy?)
