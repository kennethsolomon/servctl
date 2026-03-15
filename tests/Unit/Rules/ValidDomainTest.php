<?php

declare(strict_types=1);

namespace Tests\Unit\Rules;

use App\Rules\ValidDomain;
use Tests\TestCase;

final class ValidDomainTest extends TestCase
{
    private ValidDomain $rule;

    private bool $failed;

    private string $failMessage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rule = new ValidDomain;
        $this->failed = false;
        $this->failMessage = '';
    }

    private function validate(mixed $value): bool
    {
        $this->failed = false;
        $this->failMessage = '';

        $this->rule->validate('domain', $value, function (string $message): void {
            $this->failed = true;
            $this->failMessage = $message;
        });

        return ! $this->failed;
    }

    public function test_valid_domain_passes(): void
    {
        $this->assertTrue($this->validate('example.com'));
    }

    public function test_subdomain_passes(): void
    {
        $this->assertTrue($this->validate('sub.example.com'));
    }

    public function test_multi_level_tld_passes(): void
    {
        $this->assertTrue($this->validate('my-site.co.uk'));
    }

    public function test_domain_with_hyphens_passes(): void
    {
        $this->assertTrue($this->validate('my-cool-site.com'));
    }

    public function test_valid_ipv4_passes(): void
    {
        $this->assertTrue($this->validate('192.168.1.1'));
    }

    public function test_another_valid_ip_passes(): void
    {
        $this->assertTrue($this->validate('10.0.0.1'));
    }

    public function test_empty_string_passes(): void
    {
        $this->assertTrue($this->validate(''));
    }

    public function test_null_passes(): void
    {
        $this->assertTrue($this->validate(null));
    }

    public function test_single_word_fails(): void
    {
        $this->assertFalse($this->validate('not-valid'));
    }

    public function test_underscore_domain_fails(): void
    {
        $this->assertFalse($this->validate('just_text'));
    }

    public function test_leading_hyphen_fails(): void
    {
        $this->assertFalse($this->validate('-bad.com'));
    }

    public function test_domain_with_single_char_tld_fails(): void
    {
        $this->assertFalse($this->validate('bad.c'));
    }

    public function test_fail_message_is_correct(): void
    {
        $this->validate('not-valid');

        $this->assertSame(
            'The :attribute must be a valid domain name or IP address.',
            $this->failMessage,
        );
    }

    public function test_integer_input_fails(): void
    {
        $this->assertFalse($this->validate(42));
    }

    public function test_array_input_fails(): void
    {
        $this->assertFalse($this->validate(['example.com']));
    }

    public function test_boolean_input_fails(): void
    {
        $this->assertFalse($this->validate(true));
    }
}
