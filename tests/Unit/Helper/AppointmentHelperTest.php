<?php

namespace Tests\Unit\Helper;

use Tests\TestCase;

class AppointmentHelperTest extends TestCase
{
    public function testLocationFallsBackToTheService(): void
    {
        $this->assertSame('Room 1', get_appointment_location(['location' => 'Room 1'], ['location' => 'Office']));
        $this->assertSame('Office', get_appointment_location(['location' => ''], ['location' => 'Office']));
        $this->assertSame('', get_appointment_location([], []));
    }

    public function testCalendarLocationContainsTheMeetingLinkOnce(): void
    {
        $link = 'https://meet.jit.si/abc';

        $this->assertSame(
            'Office, ' . $link,
            get_appointment_calendar_location(['location' => 'Office', 'meeting_link' => $link], []),
        );
        $this->assertSame($link, get_appointment_calendar_location(['meeting_link' => $link], ['location' => null]));
        $this->assertSame($link, get_appointment_calendar_location(['location' => $link, 'meeting_link' => $link], []));
    }

    public function testPrivateServicesHaveNoCustomerLink(): void
    {
        $this->assertSame('', get_customer_appointment_link(['hash' => 'abc'], ['is_private' => 1]));
    }

    public function testOutgoingLinksAreNeverRelative(): void
    {
        $this->assertSame(
            'https://book.example.org/index.php/booking/reschedule/abc',
            trusted_site_url('booking/reschedule/abc', 'index.php', 'https://book.example.org/'),
        );

        foreach (['', '/', 'book.example.org', 'https://'] as $base_url) {
            $this->assertSame('', trusted_site_url('booking/reschedule/abc', 'index.php', $base_url));
        }
    }
}
