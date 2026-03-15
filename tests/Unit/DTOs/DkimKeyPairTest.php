<?php

declare(strict_types=1);

namespace Tests\Unit\DTOs;

use App\DTOs\DkimKeyPair;
use Tests\TestCase;

final class DkimKeyPairTest extends TestCase
{
    public function test_it_is_readonly(): void
    {
        $dto = new DkimKeyPair(
            privateKeyEncrypted: 'encrypted-private',
            publicKeyDnsValue: 'v=DKIM1; k=rsa; p=abc123',
        );

        $this->assertEquals('encrypted-private', $dto->privateKeyEncrypted);
        $this->assertEquals('v=DKIM1; k=rsa; p=abc123', $dto->publicKeyDnsValue);
    }

    public function test_properties_are_accessible(): void
    {
        $dto = new DkimKeyPair(
            privateKeyEncrypted: 'enc-key',
            publicKeyDnsValue: 'dns-value',
        );

        $reflection = new \ReflectionClass($dto);

        $this->assertTrue($reflection->isReadOnly());
        $this->assertTrue($reflection->isFinal());
        $this->assertCount(2, $reflection->getProperties());
    }
}
