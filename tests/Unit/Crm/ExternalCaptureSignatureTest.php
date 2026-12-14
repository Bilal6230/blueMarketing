<?php
namespace Tests\Unit\Crm;

use App\Support\Crm\ExternalLeadCapture;
use PHPUnit\Framework\TestCase;

final class ExternalCaptureSignatureTest extends TestCase
{
    public function test_signature_binds_exact_body_and_rejects_missing_credentials(): void
    {
        $secret=str_repeat('s',32);
        $body='{"event_id":"example"}';
        $signature='sha256='.hash_hmac('sha256',$body,$secret);
        self::assertTrue(ExternalLeadCapture::signed($body,$signature,$secret));
        self::assertFalse(ExternalLeadCapture::signed($body.' ',$signature,$secret));
        self::assertFalse(ExternalLeadCapture::signed($body,$signature,null));
        self::assertFalse(ExternalLeadCapture::signed($body,null,$secret));
        self::assertFalse(ExternalLeadCapture::signed($body,$signature,'short'));
    }
}
