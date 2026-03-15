<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\GenerateDkimKeyPair;
use App\Actions\LogActivity;
use App\Actions\RemoveMailAlias;
use App\Actions\RemoveMailbox;
use App\Actions\RemoveMailDomain;
use App\Enums\MailMode;
use App\Jobs\ProvisionMailAliasJob;
use App\Jobs\ProvisionMailboxJob;
use App\Jobs\ProvisionMailServerJob;
use App\Jobs\RequestMailCertificateJob;
use App\Jobs\ToggleSpamFilteringJob;
use App\Jobs\ToggleWebmailJob;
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

    public function storeDomain(Request $request, GenerateDkimKeyPair $generateDkim): RedirectResponse
    {
        $validated = $request->validate([
            'domain' => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z0-9][a-zA-Z0-9\-\.]+\.[a-zA-Z]{2,}$/'],
            'server_id' => ['required', Rule::exists('servers', 'id')->where('user_id', $request->user()->id)],
            'mail_mode' => ['required', Rule::enum(MailMode::class)],
        ]);

        $createData = [
            'domain' => $validated['domain'],
            'server_id' => $validated['server_id'],
            'mail_mode' => $validated['mail_mode'],
        ];

        $dkim = null;

        // Auto-generate DKIM for standard/full modes
        if ($validated['mail_mode'] !== MailMode::None->value) {
            $dkim = $generateDkim->execute();
            $createData['dkim_key'] = $dkim->publicKeyDnsValue;
            $createData['status'] = 'provisioning';
        }

        /** @var MailDomain $mailDomain */
        $mailDomain = $request->user()->mailDomains()->create($createData);

        if ($dkim) {
            $mailDomain->forceFill(['dkim_private_key_encrypted' => $dkim->privateKeyEncrypted])->save();
        }

        // Dispatch provisioning for standard/full modes
        if ($mailDomain->mail_mode !== MailMode::None) {
            ProvisionMailServerJob::dispatch($mailDomain);
        }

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

        app(RemoveMailDomain::class)->execute($mailDomain);
        $mailDomain->delete();

        return to_route('mail.index');
    }

    public function verifyDns(MailDomain $mailDomain): RedirectResponse
    {
        $this->authorize('update', $mailDomain);

        $domain = $mailDomain->domain;
        $results = [];
        $allPassed = true;

        $mxRecords = dns_get_record($domain, DNS_MX) ?: [];
        $hasMx = ! empty($mxRecords);
        $results[] = 'MX: '.($hasMx ? 'found' : 'missing');
        if (! $hasMx) {
            $allPassed = false;
        }

        $txtRecords = dns_get_record($domain, DNS_TXT) ?: [];
        $hasSpf = false;
        foreach ($txtRecords as $record) {
            if (str_starts_with($record['txt'] ?? '', 'v=spf1')) {
                $hasSpf = true;
            }
        }
        $results[] = 'SPF: '.($hasSpf ? 'found' : 'missing');
        if (! $hasSpf) {
            $allPassed = false;
        }

        $dmarcRecords = dns_get_record('_dmarc.'.$domain, DNS_TXT) ?: [];
        $hasDmarc = false;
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

        LogActivity::log('mail_domain.dns_verified', $mailDomain, ['domain' => $mailDomain->domain, 'passed' => $allPassed]);

        // Auto-request TLS cert when DNS passes and mail is provisioned
        if ($allPassed && $mailDomain->mail_mode !== MailMode::None && $mailDomain->mail_server_provisioned) {
            RequestMailCertificateJob::dispatch($mailDomain);
        }

        $message = $allPassed
            ? 'DNS verification passed. All records configured correctly. TLS certificate is being requested.'
            : 'DNS verification incomplete: '.implode(', ', $results);

        return back()->with('flash', ['message' => $message]);
    }

    public function regenerateDkim(MailDomain $mailDomain, GenerateDkimKeyPair $generateDkim): RedirectResponse
    {
        $this->authorize('update', $mailDomain);

        $dkim = $generateDkim->execute();

        $mailDomain->update([
            'dkim_key' => $dkim->publicKeyDnsValue,
            'dns_verified' => false,
        ]);
        $mailDomain->forceFill(['dkim_private_key_encrypted' => $dkim->privateKeyEncrypted])->save();

        LogActivity::log('mail_domain.dkim_regenerated', $mailDomain, ['domain' => $mailDomain->domain]);

        return back()->with('flash', ['message' => 'DKIM key regenerated. Update your DNS records.']);
    }

    public function updateMailMode(Request $request, MailDomain $mailDomain): RedirectResponse
    {
        $this->authorize('update', $mailDomain);

        $validated = $request->validate([
            'mail_mode' => ['required', Rule::enum(MailMode::class)],
        ]);

        $newMode = MailMode::from($validated['mail_mode']);
        $oldMode = $mailDomain->mail_mode;

        if ($newMode === $oldMode) {
            return back();
        }

        $updateData = ['mail_mode' => $newMode];

        // Generate DKIM if upgrading from None
        $dkim = null;
        if ($oldMode === MailMode::None && $newMode !== MailMode::None && ! $mailDomain->dkim_key) {
            $dkim = app(GenerateDkimKeyPair::class)->execute();
            $updateData['dkim_key'] = $dkim->publicKeyDnsValue;
        }

        // Handle spam filtering flag
        $updateData['spam_filtering_enabled'] = $newMode === MailMode::Full;

        if ($newMode !== MailMode::None) {
            $updateData['status'] = 'provisioning';
        }

        $mailDomain->update($updateData);

        if ($dkim) {
            $mailDomain->forceFill(['dkim_private_key_encrypted' => $dkim->privateKeyEncrypted])->save();
        }

        // Dispatch provisioning if upgrading to standard/full
        if ($newMode !== MailMode::None) {
            ProvisionMailServerJob::dispatch($mailDomain);
        }

        LogActivity::log('mail_domain.mode_changed', $mailDomain, [
            'domain' => $mailDomain->domain,
            'from' => $oldMode instanceof MailMode ? $oldMode->value : (string) $oldMode,
            'to' => $newMode->value,
        ]);

        $message = match ($newMode) {
            MailMode::None => 'Mail services disabled.',
            MailMode::Standard => 'Provisioning standard mail server...',
            MailMode::Full => 'Provisioning mail server with spam filtering...',
        };

        return back()->with('flash', ['message' => $message]);
    }

    public function storeMailbox(Request $request, MailDomain $mailDomain): RedirectResponse
    {
        $this->authorize('update', $mailDomain);

        abort_unless($mailDomain->mail_mode !== MailMode::None, 403, 'Mail services are disabled for this domain.');

        $validated = $request->validate([
            'email' => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z0-9][a-zA-Z0-9._-]*$/'],
            'password' => ['required', 'string', 'min:8'],
            'quota_mb' => ['nullable', 'integer', 'min:1', 'max:102400'],
        ]);

        $email = $validated['email'].'@'.$mailDomain->domain;

        /** @var Mailbox $mailbox */
        $mailbox = $mailDomain->mailboxes()->create([
            'email' => $email,
            'password_encrypted' => encrypt($validated['password']),
            'quota_mb' => $validated['quota_mb'] ?? 1024,
            'status' => 'provisioning',
        ]);

        ProvisionMailboxJob::dispatch($mailbox);

        return back()->with('flash', ['message' => "Mailbox {$email} created. Provisioning in progress."]);
    }

    public function destroyMailbox(MailDomain $mailDomain, Mailbox $mailbox): RedirectResponse
    {
        $this->authorize('update', $mailDomain);

        abort_unless($mailbox->mail_domain_id === $mailDomain->id, 404);

        app(RemoveMailbox::class)->execute($mailbox);
        $mailbox->delete();

        return back()->with('flash', ['message' => 'Mailbox deleted.']);
    }

    public function storeAlias(Request $request, MailDomain $mailDomain): RedirectResponse
    {
        $this->authorize('update', $mailDomain);

        abort_unless($mailDomain->mail_mode !== MailMode::None, 403, 'Mail services are disabled for this domain.');

        $validated = $request->validate([
            'source' => ['required', 'string', 'max:255', 'email', 'ends_with:@'.$mailDomain->domain],
            'destination' => ['required', 'string', 'max:255', 'email'],
        ]);

        /** @var MailAlias $alias */
        $alias = $mailDomain->mailAliases()->create($validated);

        ProvisionMailAliasJob::dispatch($alias);

        return back()->with('flash', ['message' => 'Alias created. Provisioning in progress.']);
    }

    public function destroyAlias(MailDomain $mailDomain, MailAlias $mailAlias): RedirectResponse
    {
        $this->authorize('update', $mailDomain);

        abort_unless($mailAlias->mail_domain_id === $mailDomain->id, 404);

        app(RemoveMailAlias::class)->execute($mailAlias);
        $mailAlias->delete();

        return back()->with('flash', ['message' => 'Alias deleted.']);
    }

    public function toggleSpamFiltering(MailDomain $mailDomain): RedirectResponse
    {
        $this->authorize('update', $mailDomain);

        abort_unless($mailDomain->mail_mode !== MailMode::None, 403, 'Mail services are disabled for this domain.');

        $enabling = ! $mailDomain->spam_filtering_enabled;

        $mailDomain->update([
            'spam_filtering_enabled' => $enabling,
            'mail_mode' => $enabling ? MailMode::Full : MailMode::Standard,
        ]);

        LogActivity::log('mail_domain.spam_filtering_toggled', $mailDomain, [
            'domain' => $mailDomain->domain,
            'enabled' => $enabling,
        ]);

        ToggleSpamFilteringJob::dispatch($mailDomain, $enabling);

        $message = $enabling
            ? 'Spam filtering is being enabled. rspamd will be installed (~200MB RAM).'
            : 'Spam filtering is being disabled.';

        return back()->with('flash', ['message' => $message]);
    }

    public function enableWebmail(MailDomain $mailDomain): RedirectResponse
    {
        $this->authorize('update', $mailDomain);

        abort_unless($mailDomain->mail_mode !== MailMode::None, 403, 'Mail services are disabled for this domain.');

        $mailDomain->update(['webmail_enabled' => true]);

        LogActivity::log('mail_domain.webmail_toggled', $mailDomain, ['domain' => $mailDomain->domain, 'enabled' => true]);

        ToggleWebmailJob::dispatch($mailDomain, true);

        return back()->with('flash', ['message' => 'Webmail is being enabled. Roundcube will be installed.']);
    }

    public function disableWebmail(MailDomain $mailDomain): RedirectResponse
    {
        $this->authorize('update', $mailDomain);

        $mailDomain->update(['webmail_enabled' => false]);

        LogActivity::log('mail_domain.webmail_toggled', $mailDomain, ['domain' => $mailDomain->domain, 'enabled' => false]);

        ToggleWebmailJob::dispatch($mailDomain, false);

        return back()->with('flash', ['message' => 'Webmail is being disabled.']);
    }
}
