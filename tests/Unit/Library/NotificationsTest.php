<?php

namespace Tests\Unit\Library;

use Notifications;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;
use Tests\TestCase;

class NotificationsTest extends TestCase
{
    private function call(string $method, array $arguments): mixed
    {
        require_once APPPATH . 'libraries/Notifications.php';

        $reflection = new ReflectionClass(Notifications::class);

        // The constructor only loads CodeIgniter dependencies that these checks do not need.
        return $reflection->getMethod($method)->invokeArgs($reflection->newInstanceWithoutConstructor(), $arguments);
    }

    public function testEachAddressIsNotifiedOnce(): void
    {
        $notified_emails = [];
        $sent = [];

        foreach (['pat@example.org', 'Pat@Example.org ', 'admin@example.org'] as $email) {
            $send = function () use (&$sent, $email) {
                $sent[] = $email;
            };

            $this->call('notify_once', [&$notified_emails, $email, 'test', 1, $send]);
        }

        $this->assertSame(['pat@example.org', 'admin@example.org'], $sent);
    }

    public function testFailedNotificationDoesNotBlockTheNextOne(): void
    {
        $notified_emails = [];

        $fail = fn() => throw new RuntimeException('SMTP error');

        $this->call('notify_once', [&$notified_emails, 'pat@example.org', 'test', 1, $fail]);

        $this->assertSame([], $notified_emails);
    }

    public function testSyncedAppointmentIsInProviderCalendar(): void
    {
        $appointment = ['id_google_calendar' => 'event-id', 'id_caldav_calendar' => null];

        $this->assertTrue(
            $this->call('is_in_provider_calendar', [$appointment, ['settings' => ['google_sync' => '1']]]),
        );
        $this->assertFalse(
            $this->call('is_in_provider_calendar', [$appointment, ['settings' => ['google_sync' => '0']]]),
        );
        $this->assertFalse(
            $this->call('is_in_provider_calendar', [
                ['id_google_calendar' => null],
                ['settings' => ['google_sync' => '1', 'caldav_sync' => '1']],
            ]),
        );
    }

    public static function staffTimezoneProvider(): array
    {
        return [
            'default UTC' => [['timezone' => 'UTC'], 'Europe/Amsterdam'],
            'null' => [['timezone' => null], 'Europe/Amsterdam'],
            'empty' => [['timezone' => ''], 'Europe/Amsterdam'],
            'missing' => [[], 'Europe/Amsterdam'],
            'own timezone' => [['timezone' => 'America/New_York'], 'America/New_York'],
        ];
    }

    #[DataProvider('staffTimezoneProvider')]
    public function testStaffTimezoneFallsBackToProvider(array $user, string $expected): void
    {
        require_once APPPATH . 'libraries/Notifications.php';

        // The constructor only loads CodeIgniter dependencies, which the timezone selection does not need.
        $notifications = (new ReflectionClass(Notifications::class))->newInstanceWithoutConstructor();

        $method = new ReflectionMethod($notifications, 'get_staff_timezone');

        $this->assertSame($expected, $method->invoke($notifications, $user, ['timezone' => 'Europe/Amsterdam']));
    }
}
