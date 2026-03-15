<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\GenerateDkimKeyPair;
use App\DTOs\DkimKeyPair;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

final class GenerateDkimKeyPairTest extends TestCase
{
    public function test_it_returns_a_dkim_key_pair_dto(): void
    {
        $action = new GenerateDkimKeyPair;

        $result = $action->execute();

        $this->assertInstanceOf(DkimKeyPair::class, $result);
    }

    public function test_private_key_is_encrypted(): void
    {
        $action = new GenerateDkimKeyPair;

        $result = $action->execute();

        $decrypted = Crypt::decryptString($result->privateKeyEncrypted);

        $this->assertStringContainsString('-----BEGIN PRIVATE KEY-----', $decrypted);
        $this->assertStringContainsString('-----END PRIVATE KEY-----', $decrypted);
    }

    public function test_public_key_dns_value_contains_dkim_format(): void
    {
        $action = new GenerateDkimKeyPair;

        $result = $action->execute();

        $this->assertStringStartsWith('v=DKIM1; k=rsa; p=', $result->publicKeyDnsValue);
    }

    public function test_public_key_dns_value_has_no_pem_headers(): void
    {
        $action = new GenerateDkimKeyPair;

        $result = $action->execute();

        $this->assertStringNotContainsString('-----BEGIN PUBLIC KEY-----', $result->publicKeyDnsValue);
        $this->assertStringNotContainsString('-----END PUBLIC KEY-----', $result->publicKeyDnsValue);
        $this->assertStringNotContainsString("\n", $result->publicKeyDnsValue);
    }

    public function test_decrypted_private_key_is_valid_rsa(): void
    {
        $action = new GenerateDkimKeyPair;

        $result = $action->execute();

        $decrypted = Crypt::decryptString($result->privateKeyEncrypted);
        $key = openssl_pkey_get_private($decrypted);

        $this->assertNotFalse($key);

        $details = openssl_pkey_get_details($key);
        $this->assertNotFalse($details);
        $this->assertEquals(OPENSSL_KEYTYPE_RSA, $details['type']);
        $this->assertEquals(2048, $details['bits']);
    }

    public function test_each_invocation_generates_unique_keys(): void
    {
        $action = new GenerateDkimKeyPair;

        $result1 = $action->execute();
        $result2 = $action->execute();

        $this->assertNotEquals(
            Crypt::decryptString($result1->privateKeyEncrypted),
            Crypt::decryptString($result2->privateKeyEncrypted),
        );
        $this->assertNotEquals($result1->publicKeyDnsValue, $result2->publicKeyDnsValue);
    }
}
