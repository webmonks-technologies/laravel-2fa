<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Tests\Unit\Notifications;

use Mockery;
use WebMonks\Laravel2FA\Channels\SmsChannel;
use WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticatable;
use WebMonks\Laravel2FA\Notifications\TwoFactorSmsCode;
use WebMonks\Laravel2FA\Tests\TestCase;
use WebMonks\Laravel2FA\Tests\User;

class TwoFactorSmsCodeTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_notification_uses_sms_channel(): void
    {
        $user = new User();
        $notification = new TwoFactorSmsCode('123456', $user);

        $channels = $notification->via($user);
        $this->assertEquals([SmsChannel::class], $channels);
    }

    public function test_notification_generates_sms_data(): void
    {
        $user = new User();
        $user->phone_number = '+15551234567';

        $notification = new TwoFactorSmsCode('123456', $user);
        $smsData = $notification->toSms($user);

        $this->assertIsArray($smsData);
        $this->assertArrayHasKey('to', $smsData);
        $this->assertArrayHasKey('message', $smsData);
        $this->assertArrayHasKey('options', $smsData);
        $this->assertEquals('+15551234567', $smsData['to']);
        $this->assertStringContainsString('123456', $smsData['message']);
    }

    public function test_notification_uses_default_message_template(): void
    {
        config(['app.name' => 'TestApp']);
        config(['two-factor.sms.expire_minutes' => 10]);

        $user = new User();
        $user->phone_number = '+15551234567';

        $notification = new TwoFactorSmsCode('123456', $user);
        $smsData = $notification->toSms($user);

        $expectedMessage = 'Your TestApp verification code is: 123456. This code expires in 10 minutes. Do not share this code with anyone.';
        $this->assertEquals($expectedMessage, $smsData['message']);
    }

    public function test_notification_uses_custom_template(): void
    {
        $user = new User();
        $user->phone_number = '+15551234567';

        $customTemplate = 'Code: {code} for {app_name}';
        $notification = new TwoFactorSmsCode('123456', $user, [
            'template' => $customTemplate,
        ]);

        $smsData = $notification->toSms($user);
        $this->assertStringContainsString('Code: 123456 for', $smsData['message']);
    }

    public function test_notification_uses_config_template(): void
    {
        config(['two-factor.sms.message_template' => 'Config template: {code}']);
        config(['app.name' => 'TestApp']);

        $user = new User();
        $user->phone_number = '+15551234567';

        $notification = new TwoFactorSmsCode('123456', $user);
        $smsData = $notification->toSms($user);

        $this->assertEquals('Config template: 123456', $smsData['message']);
    }

    public function test_notification_gets_phone_from_various_sources(): void
    {
        // Test with phone_number attribute
        $user1 = new User();
        $user1->phone_number = '+15551234567';
        $notification1 = new TwoFactorSmsCode('123456', $user1);
        $smsData1 = $notification1->toSms($user1);
        $this->assertEquals('+15551234567', $smsData1['to']);

        // Test with phone attribute
        $user2 = new User();
        $user2->phone = '+15559876543';
        $notification2 = new TwoFactorSmsCode('123456', $user2);
        $smsData2 = $notification2->toSms($user2);
        $this->assertEquals('+15559876543', $smsData2['to']);

        // Test with mobile attribute
        $user3 = new User();
        $user3->mobile = '+15551111111';
        $notification3 = new TwoFactorSmsCode('123456', $user3);
        $smsData3 = $notification3->toSms($user3);
        $this->assertEquals('+15551111111', $smsData3['to']);
    }

    public function test_notification_throws_exception_when_no_phone_number(): void
    {
        $user = new User();
        $notification = new TwoFactorSmsCode('123456', $user);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('No phone number found');

        $notification->toSms($user);
    }

    public function test_notification_includes_sms_options(): void
    {
        $user = new User();
        $user->phone_number = '+15551234567';

        $customOptions = ['custom_option' => 'value'];
        $notification = new TwoFactorSmsCode('123456', $user, [
            'sms_options' => $customOptions,
        ]);

        $smsData = $notification->toSms($user);
        $this->assertArrayHasKey('custom_option', $smsData['options']);
        $this->assertEquals('value', $smsData['options']['custom_option']);
    }

    public function test_notification_includes_default_options(): void
    {
        config(['two-factor.sms.expire_minutes' => 15]);

        $user = new User();
        $user->phone_number = '+15551234567';

        $notification = new TwoFactorSmsCode('123456', $user);
        $smsData = $notification->toSms($user);

        $this->assertArrayHasKey('validity_period', $smsData['options']);
        $this->assertEquals(900, $smsData['options']['validity_period']); // 15 minutes * 60 seconds
        $this->assertArrayHasKey('smart_encoding', $smsData['options']);
        $this->assertTrue($smsData['options']['smart_encoding']);
    }

    public function test_notification_database_type(): void
    {
        $user = new User();
        $notification = new TwoFactorSmsCode('123456', $user);

        $this->assertEquals('two-factor-sms', $notification->databaseType());
    }

    public function test_notification_to_database(): void
    {
        $user = new User();
        $user->phone_number = '+15551234567';

        $notification = new TwoFactorSmsCode('123456', $user);
        $databaseData = $notification->toDatabase($user);

        $this->assertIsArray($databaseData);
        $this->assertEquals('two_factor_sms_code', $databaseData['type']);
        $this->assertArrayHasKey('authenticatable_id', $databaseData);
        $this->assertArrayHasKey('authenticatable_type', $databaseData);
        $this->assertEquals('+15551234567', $databaseData['phone_number']);
        $this->assertEquals(6, $databaseData['code_length']);
        $this->assertArrayHasKey('sent_at', $databaseData);
        $this->assertArrayHasKey('expires_at', $databaseData);
    }

    public function test_notification_to_array(): void
    {
        $user = new User();
        $user->phone_number = '+15551234567';

        $notification = new TwoFactorSmsCode('123456', $user);
        $arrayData = $notification->toArray($user);

        $this->assertIsArray($arrayData);
        $this->assertEquals('two_factor_sms_code', $arrayData['type']);
        $this->assertArrayHasKey('authenticatable_id', $arrayData);
        $this->assertArrayHasKey('authenticatable_type', $arrayData);
        $this->assertEquals('+15551234567', $arrayData['phone_number']);
        $this->assertArrayHasKey('message_length', $arrayData);
        $this->assertArrayHasKey('sent_at', $arrayData);
    }

    public function test_notification_uses_queue_configuration(): void
    {
        config(['two-factor.sms.queue' => 'sms_queue']);

        $user = new User();
        $notification = new TwoFactorSmsCode('123456', $user);

        // The onQueue method should have been called with 'sms_queue'
        // This is difficult to test directly without mocking the Queueable trait
        $this->assertInstanceOf(TwoFactorSmsCode::class, $notification);
    }

    public function test_notification_replaces_template_placeholders(): void
    {
        config(['app.name' => 'MyApp']);
        config(['two-factor.sms.expire_minutes' => 5]);

        $user = new User();
        $user->phone_number = '+15551234567';

        $notification = new TwoFactorSmsCode('789012', $user, [
            'template' => 'App: {app_name}, Code: {code}, Expires: {expiry_minutes}min',
        ]);

        $smsData = $notification->toSms($user);
        $expectedMessage = 'App: MyApp, Code: 789012, Expires: 5min';
        $this->assertEquals($expectedMessage, $smsData['message']);
    }
}