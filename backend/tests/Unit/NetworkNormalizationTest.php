<?php
namespace Tests\Unit;

use App\Services\NetworkValidationService;
use PHPUnit\Framework\TestCase;

class NetworkNormalizationTest extends TestCase
{
    public function test_standard_addresses_and_networks(): void
    {
        self::assertSame('45.119.135.61', NetworkValidationService::normalize('45.119.135.61/32'));
        self::assertSame('45.119.135.0/24', NetworkValidationService::normalize('45.119.135.61/24'));
        self::assertSame('2001:db8:1234::/48', NetworkValidationService::normalize('2001:0DB8:1234::42/48'));
    }

    public function test_rejects_overbroad_networks(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        NetworkValidationService::normalize('0.0.0.0/0');
    }
}
