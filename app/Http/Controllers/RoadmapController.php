<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

final class RoadmapController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('roadmap', [
            'groups' => [
                [
                    'status' => 'shipped',
                    'label' => 'Shipped',
                    'items' => [
                        ['title' => 'Server Management', 'description' => 'Connect and manage VPS instances via SSH'],
                        ['title' => 'One-Click Deployments', 'description' => 'Git-based deployments with rollback support'],
                        ['title' => 'Database Management', 'description' => 'MySQL and PostgreSQL provisioning'],
                        ['title' => 'Worker & Scheduler', 'description' => 'Queue workers and cron job management'],
                        ['title' => 'Email Server', 'description' => 'Full mail server with DKIM, spam filtering, webmail'],
                        ['title' => 'Server Monitoring', 'description' => 'Real-time CPU, RAM, and disk metrics'],
                    ],
                ],
                [
                    'status' => 'in-progress',
                    'label' => 'In Progress',
                    'items' => [
                        ['title' => 'Landing Page & Waitlist', 'description' => 'Public marketing site with early access signup'],
                        ['title' => 'Activity Log v2', 'description' => 'Enhanced audit trail with filtering and search'],
                        ['title' => 'Roadmap Page', 'description' => 'This page — public visibility into what we\'re building'],
                    ],
                ],
                [
                    'status' => 'coming-soon',
                    'label' => 'Coming Soon',
                    'items' => [
                        ['title' => 'Team Collaboration', 'description' => 'Invite teammates, roles and permissions'],
                        ['title' => 'Billing', 'description' => 'Stripe integration with usage-based pricing'],
                        ['title' => 'Documentation', 'description' => 'Full docs site powered by Mintlify'],
                        ['title' => 'Kubernetes Support', 'description' => 'Deploy and manage K8s clusters'],
                    ],
                ],
            ],
        ]);
    }
}
