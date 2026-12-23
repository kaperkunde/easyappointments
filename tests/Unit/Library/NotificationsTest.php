<?php

namespace Tests\Unit\Library;

use Notifications;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

class NotificationsTest extends TestCase
{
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
