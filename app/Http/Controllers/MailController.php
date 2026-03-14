<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\MailAlias;
use App\Models\Mailbox;
use App\Models\MailDomain;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class MailController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('mail/index', [
            'mailDomains' => $request->user()
                ->mailDomains()
                ->with('server')
                ->withCount('mailboxes')
                ->latest()
                ->get(),
        ]);
    }

    public function createDomain(Request $request): Response
    {
        return Inertia::render('mail/create-domain', [
            'servers' => $request->user()->servers()->latest()->get(),
        ]);
    }

    public function storeDomain(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'domain' => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z0-9][a-zA-Z0-9\-\.]+\.[a-zA-Z]{2,}$/'],
            'server_id' => ['required', Rule::exists('servers', 'id')->where('user_id', $request->user()->id)],
        ]);

        $mailDomain = $request->user()->mailDomains()->create($validated);

        return to_route('mail.show-domain', $mailDomain);
    }

    public function showDomain(MailDomain $mailDomain): Response
    {
        $this->authorize('view', $mailDomain);

        return Inertia::render('mail/show-domain', [
            'mailDomain' => $mailDomain->load(['server', 'mailboxes', 'mailAliases']),
        ]);
    }

    public function destroyDomain(MailDomain $mailDomain): RedirectResponse
    {
        $this->authorize('delete', $mailDomain);

        $mailDomain->delete();

        return to_route('mail.index');
    }

    public function verifyDns(MailDomain $mailDomain): RedirectResponse
    {
        $this->authorize('update', $mailDomain);

        $domain = $mailDomain->domain;
        $results = [];
        $allPassed = true;

        $mxRecords = dns_get_record($domain, DNS_MX);
        $hasMx = ! empty($mxRecords);
        $results[] = 'MX: '.($hasMx ? 'found' : 'missing');
        if (! $hasMx) {
            $allPassed = false;
        }

        $txtRecords = dns_get_record($domain, DNS_TXT);
        $hasSpf = false;
        $hasDmarc = false;
        foreach ($txtRecords as $record) {
            if (str_starts_with($record['txt'] ?? '', 'v=spf1')) {
                $hasSpf = true;
            }
        }
        $results[] = 'SPF: '.($hasSpf ? 'found' : 'missing');
        if (! $hasSpf) {
            $allPassed = false;
        }

        $dmarcRecords = dns_get_record('_dmarc.'.$domain, DNS_TXT);
        foreach ($dmarcRecords as $record) {
            if (str_starts_with($record['txt'] ?? '', 'v=DMARC1')) {
                $hasDmarc = true;
            }
        }
        $results[] = 'DMARC: '.($hasDmarc ? 'found' : 'missing');
        if (! $hasDmarc) {
            $allPassed = false;
        }

        if ($mailDomain->dkim_key) {
            $dkimRecords = dns_get_record('default._domainkey.'.$domain, DNS_TXT);
            $hasDkim = ! empty($dkimRecords);
            $results[] = 'DKIM: '.($hasDkim ? 'found' : 'missing');
            if (! $hasDkim) {
                $allPassed = false;
            }
        }

        $mailDomain->update(['dns_verified' => $allPassed]);

        $message = $allPassed
            ? 'DNS verification passed. All records configured correctly.'
            : 'DNS verification incomplete: '.implode(', ', $results);

        return back()->with('flash', ['message' => $message]);
    }

    public function storeMailbox(Request $request, MailDomain $mailDomain): RedirectResponse
    {
        $this->authorize('update', $mailDomain);

        $validated = $request->validate([
            'email' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'min:8'],
            'quota_mb' => ['nullable', 'integer', 'min:1', 'max:102400'],
        ]);

        $email = $validated['email'].'@'.$mailDomain->domain;

        $mailDomain->mailboxes()->create([
            'email' => $email,
            'password_encrypted' => encrypt($validated['password']),
            'quota_mb' => $validated['quota_mb'] ?? 1024,
        ]);

        return back()->with('flash', ['message' => "Mailbox {$email} created."]);
    }

    public function destroyMailbox(MailDomain $mailDomain, Mailbox $mailbox): RedirectResponse
    {
        $this->authorize('update', $mailDomain);

        abort_unless($mailbox->mail_domain_id === $mailDomain->id, 404);

        $mailbox->delete();

        return back()->with('flash', ['message' => 'Mailbox deleted.']);
    }

    public function storeAlias(Request $request, MailDomain $mailDomain): RedirectResponse
    {
        $this->authorize('update', $mailDomain);

        $validated = $request->validate([
            'source' => ['required', 'string', 'max:255'],
            'destination' => ['required', 'string', 'max:255', 'email'],
        ]);

        $mailDomain->mailAliases()->create($validated);

        return back()->with('flash', ['message' => 'Alias created.']);
    }

    public function destroyAlias(MailDomain $mailDomain, MailAlias $mailAlias): RedirectResponse
    {
        $this->authorize('update', $mailDomain);

        abort_unless($mailAlias->mail_domain_id === $mailDomain->id, 404);

        $mailAlias->delete();

        return back()->with('flash', ['message' => 'Alias deleted.']);
    }
}
