<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Server;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;
use RuntimeException;

final class ProvisionMailServer
{
    public function execute(Server $server, bool $withSpamFiltering = false): void
    {
        $ssh = $this->connect($server);

        try {
            // Install Postfix + Dovecot + OpenDKIM
            $this->installPackages($ssh, $withSpamFiltering);
            $this->configurePostfix($ssh);
            $this->configureDovecot($ssh);
            $this->configureOpenDkim($ssh);

            if ($withSpamFiltering) {
                $this->configureRspamd($ssh);
            }

            $this->openFirewallPorts($ssh);
            $this->startServices($ssh, $withSpamFiltering);
        } finally {
            $ssh->disconnect();
        }
    }

    private function connect(Server $server): SSH2
    {
        $sshKey = $server->sshKey;

        if (! $sshKey) {
            throw new RuntimeException('No SSH key found for server.');
        }

        $privateKey = PublicKeyLoader::load(
            Crypt::decryptString($sshKey->private_key_encrypted)
        );

        $ssh = new SSH2($server->ip, $server->ssh_port);
        $ssh->setTimeout(300);

        if (! $ssh->login($server->ssh_user, $privateKey)) {
            throw new RuntimeException('SSH authentication failed.');
        }

        return $ssh;
    }

    private function installPackages(SSH2 $ssh, bool $withSpamFiltering): void
    {
        // Pre-configure Postfix to avoid interactive prompts
        $ssh->exec('echo "postfix postfix/mailname string $(hostname -f)" | debconf-set-selections');
        $ssh->exec('echo "postfix postfix/main_mailer_type string \'Internet Site\'" | debconf-set-selections');

        $packages = 'postfix dovecot-core dovecot-imapd dovecot-lmtpd opendkim opendkim-tools';

        if ($withSpamFiltering) {
            $packages .= ' rspamd';
        }

        $ssh->exec('DEBIAN_FRONTEND=noninteractive apt-get update -y 2>&1');
        $result = $ssh->exec("DEBIAN_FRONTEND=noninteractive apt-get install -y {$packages} 2>&1");

        if (str_contains($result, 'E: Unable to locate package')) {
            Log::error('Mail package installation failed', ['output' => $result]);

            throw new RuntimeException('Package installation failed. Check server logs for details.');
        }
    }

    private function configurePostfix(SSH2 $ssh): void
    {
        $mainCf = <<<'CONF'
# Managed by servctl — do not edit manually
smtpd_banner = $myhostname ESMTP
biff = no
append_dot_mydomain = no
readme_directory = no

# TLS parameters (updated when cert is provisioned)
smtpd_tls_cert_file=/etc/ssl/certs/ssl-cert-snakeoil.pem
smtpd_tls_key_file=/etc/ssl/private/ssl-cert-snakeoil.key
smtpd_tls_security_level=may
smtp_tls_security_level=may

# SASL authentication via Dovecot
smtpd_sasl_type = dovecot
smtpd_sasl_path = private/auth
smtpd_sasl_auth_enable = yes
smtpd_sasl_security_options = noanonymous
smtpd_sasl_local_domain = $myhostname

# Restrictions
smtpd_recipient_restrictions = permit_sasl_authenticated, permit_mynetworks, reject_unauth_destination
smtpd_relay_restrictions = permit_sasl_authenticated, permit_mynetworks, reject_unauth_destination

# Virtual mailbox configuration
virtual_transport = lmtp:unix:private/dovecot-lmtp
virtual_mailbox_domains = hash:/etc/postfix/virtual_domains
virtual_mailbox_maps = hash:/etc/postfix/virtual_mailboxes
virtual_alias_maps = hash:/etc/postfix/virtual_aliases

# DKIM milter
milter_protocol = 6
milter_default_action = accept
smtpd_milters = inet:localhost:8891
non_smtpd_milters = inet:localhost:8891

# General
myhostname = SERVCTL_HOSTNAME
mydestination = localhost
mynetworks = 127.0.0.0/8 [::ffff:127.0.0.0]/104 [::1]/128
mailbox_size_limit = 0
recipient_delimiter = +
inet_interfaces = all
inet_protocols = all
CONF;

        $hostname = trim($ssh->exec('hostname -f'));
        $mainCf = str_replace('SERVCTL_HOSTNAME', $hostname, $mainCf);

        $ssh->exec('echo '.escapeshellarg($mainCf).' | tee /etc/postfix/main.cf');

        // Submission port (587) configuration in master.cf
        $submissionConf = <<<'CONF'
submission inet n       -       y       -       -       smtpd
  -o syslog_name=postfix/submission
  -o smtpd_tls_security_level=encrypt
  -o smtpd_sasl_auth_enable=yes
  -o smtpd_sasl_type=dovecot
  -o smtpd_sasl_path=private/auth
  -o smtpd_recipient_restrictions=permit_sasl_authenticated,reject
  -o milter_macro_daemon_name=ORIGINATING
CONF;

        // Append submission config if not already present
        $ssh->exec('grep -q "^submission" /etc/postfix/master.cf || echo '.escapeshellarg($submissionConf).' >> /etc/postfix/master.cf');

        // Create empty virtual map files
        $ssh->exec('touch /etc/postfix/virtual_domains /etc/postfix/virtual_mailboxes /etc/postfix/virtual_aliases');
        $ssh->exec('postmap /etc/postfix/virtual_domains');
        $ssh->exec('postmap /etc/postfix/virtual_mailboxes');
        $ssh->exec('postmap /etc/postfix/virtual_aliases');
    }

    private function configureDovecot(SSH2 $ssh): void
    {
        // Create vmail user for virtual mailboxes
        $ssh->exec('id -u vmail &>/dev/null || useradd -r -u 5000 -g mail -d /var/mail/vhosts -s /usr/sbin/nologin vmail');
        $ssh->exec('mkdir -p /var/mail/vhosts');
        $ssh->exec('chown -R vmail:mail /var/mail/vhosts');

        $dovecotConf = <<<'CONF'
# Managed by servctl — do not edit manually
protocols = imap lmtp

# Authentication
disable_plaintext_auth = yes
auth_mechanisms = plain login

# Virtual user authentication via passwd-file
passdb {
  driver = passwd-file
  args = scheme=BLF-CRYPT username_format=%u /etc/dovecot/users
}
userdb {
  driver = static
  args = uid=vmail gid=mail home=/var/mail/vhosts/%d/%n
}

# Mail location
mail_location = maildir:/var/mail/vhosts/%d/%n/Maildir

# SSL (updated when cert is provisioned)
ssl = required
ssl_cert = </etc/ssl/certs/ssl-cert-snakeoil.pem
ssl_key = </etc/ssl/private/ssl-cert-snakeoil.key
ssl_min_protocol = TLSv1.2

# LMTP service for Postfix delivery
service lmtp {
  unix_listener /var/spool/postfix/private/dovecot-lmtp {
    mode = 0600
    user = postfix
    group = postfix
  }
}

# Auth service for Postfix SASL
service auth {
  unix_listener /var/spool/postfix/private/auth {
    mode = 0660
    user = postfix
    group = postfix
  }
}

# Quota plugin
plugin {
  quota = maildir:User quota
  quota_rule = *:storage=1G
  quota_grace = 10%%
}

protocol imap {
  mail_plugins = quota
}

# Logging
log_path = /var/log/dovecot.log
info_log_path = /var/log/dovecot-info.log
CONF;

        $ssh->exec('echo '.escapeshellarg($dovecotConf).' | tee /etc/dovecot/dovecot.conf');

        // Create empty users file
        $ssh->exec('touch /etc/dovecot/users');
        $ssh->exec('chmod 600 /etc/dovecot/users');
        $ssh->exec('chown dovecot:dovecot /etc/dovecot/users');
    }

    private function configureOpenDkim(SSH2 $ssh): void
    {
        $ssh->exec('mkdir -p /etc/opendkim/keys');
        $ssh->exec('chown -R opendkim:opendkim /etc/opendkim');

        $openDkimConf = <<<'CONF'
# Managed by servctl
Syslog yes
SyslogSuccess yes
LogWhy yes
Mode sv
Canonicalization relaxed/simple
KeyTable /etc/opendkim/key.table
SigningTable refile:/etc/opendkim/signing.table
ExternalIgnoreList /etc/opendkim/trusted.hosts
InternalHosts /etc/opendkim/trusted.hosts
Socket inet:8891@localhost
PidFile /run/opendkim/opendkim.pid
UMask 007
UserID opendkim
CONF;

        $ssh->exec('echo '.escapeshellarg($openDkimConf).' | tee /etc/opendkim.conf');

        // Create empty OpenDKIM tables
        $ssh->exec('touch /etc/opendkim/key.table /etc/opendkim/signing.table');

        $trustedHosts = "127.0.0.1\nlocalhost\n";
        $ssh->exec('echo '.escapeshellarg($trustedHosts).' | tee /etc/opendkim/trusted.hosts');
    }

    private function configureRspamd(SSH2 $ssh): void
    {
        // rspamd milter integration with Postfix
        $ssh->exec('grep -q "rspamd" /etc/postfix/main.cf && sed -i "s|smtpd_milters.*|smtpd_milters = inet:localhost:11332, inet:localhost:8891|" /etc/postfix/main.cf || sed -i "s|smtpd_milters.*|smtpd_milters = inet:localhost:11332, inet:localhost:8891|" /etc/postfix/main.cf');
        $ssh->exec('sed -i "s|non_smtpd_milters.*|non_smtpd_milters = inet:localhost:11332, inet:localhost:8891|" /etc/postfix/main.cf');

        // Basic rspamd worker configuration
        $workerConf = <<<'CONF'
# Managed by servctl
bind_socket = "localhost:11332";
CONF;

        $ssh->exec('mkdir -p /etc/rspamd/local.d');
        $ssh->exec('echo '.escapeshellarg($workerConf).' | tee /etc/rspamd/local.d/worker-proxy.inc');
    }

    private function openFirewallPorts(SSH2 $ssh): void
    {
        $ssh->exec('ufw allow 25/tcp 2>&1');   // SMTP
        $ssh->exec('ufw allow 587/tcp 2>&1');  // Submission
        $ssh->exec('ufw allow 465/tcp 2>&1');  // SMTPS
        $ssh->exec('ufw allow 993/tcp 2>&1');  // IMAPS
    }

    private function startServices(SSH2 $ssh, bool $withSpamFiltering): void
    {
        $ssh->exec('systemctl enable postfix dovecot opendkim 2>&1');
        $ssh->exec('systemctl restart postfix dovecot opendkim 2>&1');

        if ($withSpamFiltering) {
            $ssh->exec('systemctl enable rspamd 2>&1');
            $ssh->exec('systemctl restart rspamd 2>&1');
        }
    }
}
