<?php

namespace Tests\Unit;

use App\Support\DataMasker;
use PHPUnit\Framework\TestCase;

class DataMaskerPrivacyTest extends TestCase
{
    public function test_cf50_exposes_only_allowed_identity_digits(): void
    {
        $this->assertSame('001******456', DataMasker::maskIdentityCard('001099123456'));
        $this->assertSame('123***789', DataMasker::maskIdentityCard('123456789'));
        $this->assertSame('*******678', DataMasker::maskPhone('0912345678'));
    }

    public function test_short_identifiers_are_never_returned_in_plain_text(): void
    {
        $this->assertSame('***', DataMasker::maskPhone('123'));
        $this->assertSame('******', DataMasker::maskIdentityCard('123456'));
        $this->assertSame('***', DataMasker::maskHealthInsurance('ABC'));
        $this->assertNull(DataMasker::maskIdentityCard(null));
    }
}
