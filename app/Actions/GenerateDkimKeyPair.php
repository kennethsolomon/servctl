<?php

declare(strict_types=1);

namespace App\Actions;

use App\DTOs\DkimKeyPair;
use Illuminate\Support\Facades\Crypt;
use phpseclib3\Crypt\RSA;
use phpseclib3\Crypt\RSA\PrivateKey;

final class GenerateDkimKeyPair
{
    public function execute(): DkimKeyPair
    {
        /** @var PrivateKey $privateKey */
        $privateKey = RSA::createKey(2048);
        $privateKeyPem = $privateKey->toString('PKCS8');

        $publicKey = $privateKey->getPublicKey();
        $publicKeyPem = $publicKey->toString('PKCS8');

        // Extract the base64 key data (strip PEM headers/footers) for DNS TXT record
        $publicKeyBase64 = str_replace(
            ["\n", "\r", '-----BEGIN PUBLIC KEY-----', '-----END PUBLIC KEY-----'],
            '',
            $publicKeyPem,
        );

        $dnsValue = "v=DKIM1; k=rsa; p={$publicKeyBase64}";

        return new DkimKeyPair(
            privateKeyEncrypted: Crypt::encryptString($privateKeyPem),
            publicKeyDnsValue: $dnsValue,
        );
    }
}
