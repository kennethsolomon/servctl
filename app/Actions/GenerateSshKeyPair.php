<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Server;
use App\Models\ServerSshKey;
use Illuminate\Support\Facades\Crypt;
use phpseclib3\Crypt\RSA;

final class GenerateSshKeyPair
{
    public function handle(Server $server): ServerSshKey
    {
        $privateKey = RSA::createKey(4096);
        $publicKey = $privateKey->getPublicKey();

        $publicKeyString = $publicKey->toString('OpenSSH');
        $privateKeyString = $privateKey->toString('OpenSSH');

        $fingerprint = md5(base64_decode(
            explode(' ', (string) $publicKeyString)[1]
        ));

        $fingerprint = implode(':', str_split($fingerprint, 2));

        return $server->sshKey()->create([
            'public_key' => $publicKeyString,
            'private_key_encrypted' => Crypt::encryptString($privateKeyString),
            'fingerprint' => $fingerprint,
        ]);
    }
}
