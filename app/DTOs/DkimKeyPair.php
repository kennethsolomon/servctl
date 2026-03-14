<?php

declare(strict_types=1);

namespace App\DTOs;

final readonly class DkimKeyPair
{
    public function __construct(
        public string $privateKeyEncrypted,
        public string $publicKeyDnsValue,
    ) {}
}
