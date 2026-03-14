<?php

declare(strict_types=1);

namespace App\Jobs;

use Throwable;
use App\Models\Server;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Crypt;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;

final class BootstrapServer implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public Server $server,
    ) {}

    public function handle(): void
    {
        $sshKey = $this->server->sshKey;

        if (! $sshKey) {
            $this->server->update(['status' => 'failed']);

            return;
        }

        try {
            $privateKey = PublicKeyLoader::load(
                Crypt::decryptString($sshKey->private_key_encrypted)
            );

            $ssh = new SSH2($this->server->ip, $this->server->ssh_port);
            $ssh->setTimeout(10);

            if (! $ssh->login($this->server->ssh_user, $privateKey)) {
                $this->server->update(['status' => 'failed']);

                return;
            }

            $osRelease = $ssh->exec('cat /etc/os-release');
            $os = $this->parseOs($osRelease);

            $cpu = (int) trim($ssh->exec('nproc'));

            $ram = (int) trim($ssh->exec("free -m | awk '/^Mem:/{print $2}'"));

            $diskRaw = trim($ssh->exec("df -BG / | awk 'NR==2{print $2}'"));
            $disk = (int) str_replace('G', '', $diskRaw);

            $ssh->disconnect();

            $this->server->update([
                'os' => $os,
                'cpu' => $cpu,
                'ram' => $ram,
                'disk' => $disk,
                'status' => 'active',
            ]);
        } catch (Throwable) {
            $this->server->update(['status' => 'failed']);
        }
    }

    private function parseOs(string $osRelease): string
    {
        foreach (explode("\n", $osRelease) as $line) {
            if (str_starts_with($line, 'PRETTY_NAME=')) {
                return trim(str_replace(['PRETTY_NAME=', '"'], '', $line));
            }
        }

        return 'Unknown';
    }
}
