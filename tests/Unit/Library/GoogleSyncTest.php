<?php

namespace Tests\Unit\Library;

use Google\Service\Calendar\ConferenceData;
use Google\Service\Calendar\ConferenceRequestStatus;
use Google\Service\Calendar\CreateConferenceRequest;
use Google\Service\Calendar\EntryPoint;
use Google\Service\Calendar\Event;
use Google_Service_Calendar;
use Google_sync;
use ReflectionClass;
use Tests\TestCase;

class GoogleSyncTest extends TestCase
{
    private function event(?ConferenceData $conference_data): Event
    {
        $event = new Event();
        $event->setId('event-id');
        if ($conference_data) {
            $event->setConferenceData($conference_data);
        }

        return $event;
    }

    private function conference_data(?string $uri, ?string $status_code): ConferenceData
    {
        $conference_data = new ConferenceData();

        if ($uri) {
            $entry_point = new EntryPoint();
            $entry_point->setEntryPointType('video');
            $entry_point->setUri($uri);
            $conference_data->setEntryPoints([$entry_point]);
        }

        if ($status_code) {
            $status = new ConferenceRequestStatus();
            $status->setStatusCode($status_code);
            $create_request = new CreateConferenceRequest();
            $create_request->setStatus($status);
            $conference_data->setCreateRequest($create_request);
        }

        return $conference_data;
    }

    /**
     * @param Event[] $events Events to be returned by the consecutive Google Calendar fetches.
     */
    private function get_meeting_link(Event $event, array $events = []): ?string
    {
        require_once APPPATH . 'libraries/Google_sync.php';

        // The constructor only loads CodeIgniter dependencies that this check does not need.
        $google_sync = (new ReflectionClass(Google_sync::class))->newInstanceWithoutConstructor();

        $service = (new ReflectionClass(Google_Service_Calendar::class))->newInstanceWithoutConstructor();

        $service->events = new class ($events) {
            public function __construct(private array $events) {}

            public function get($calendar_id, $event_id, $params = []): Event
            {
                return array_shift($this->events);
            }
        };

        $service_property = (new ReflectionClass(Google_sync::class))->getProperty('service');
        $service_property->setAccessible(true);
        $service_property->setValue($google_sync, $service);

        $method = (new ReflectionClass(Google_sync::class))->getMethod('get_meeting_link');
        $method->setAccessible(true);

        return $method->invoke($google_sync, $event, 'calendar-id');
    }

    public function testMeetingLinkIsReadFromTheResponse()
    {
        $event = $this->event($this->conference_data('https://meet.google.com/abc-defg-hij', 'success'));

        $this->assertEquals('https://meet.google.com/abc-defg-hij', $this->get_meeting_link($event));
    }

    public function testPendingConferenceIsFetchedAgain()
    {
        $event = $this->event($this->conference_data(null, 'pending'));

        $resolved_event = $this->event($this->conference_data('https://meet.google.com/abc-defg-hij', 'success'));

        $this->assertEquals('https://meet.google.com/abc-defg-hij', $this->get_meeting_link($event, [$resolved_event]));
    }

    public function testMissingConferenceIsNotFetchedAgain()
    {
        $this->assertNull($this->get_meeting_link($this->event(null)));
    }

    public function testAddToGoogleUrlHasSameDetailsAndNoGuests()
    {
        require_once APPPATH . 'libraries/Google_sync.php';

        if (!function_exists('lang')) {
            eval('function lang(string $line, string $for = "", array $attributes = []): string { return $line; }');
        }

        $model = fn(array $record) => new class ($record) {
            public function __construct(private array $record) {}

            public function find(int $id): array
            {
                return $this->record;
            }
        };

        $CI = new class extends \CI_Controller {
            public object $appointments_model;
            public object $services_model;
            public object $providers_model;
        };

        $CI->appointments_model = $model([
            'id_services' => 1,
            'id_users_provider' => 2,
            'id_users_customer' => 3,
            'start_datetime' => '2026-12-30 13:00:00',
            'end_datetime' => '2026-12-30 13:30:00',
            'hash' => 'abc',
            'location' => 'Office',
            'meeting_link' => 'https://meet.jit.si/abc',
        ]);
        $CI->services_model = $model(['name' => 'Chat', 'is_private' => 1]);
        $CI->providers_model = $model(['email' => 'pat@example.org', 'timezone' => 'UTC']);

        $reflection = new ReflectionClass(Google_sync::class);
        $google_sync = $reflection->newInstanceWithoutConstructor();
        $reflection->getProperty('CI')->setValue($google_sync, $CI);

        parse_str(parse_url($google_sync->get_add_to_google_url(1), PHP_URL_QUERY), $params);

        $this->assertArrayNotHasKey('add', $params);
        $this->assertSame('Office, https://meet.jit.si/abc', $params['location']);
        $this->assertSame('20261230T130000Z/20261230T133000Z', $params['dates']);
        $this->assertStringContainsString('https://meet.jit.si/abc', $params['details']);
    }

    public function testGoogleMeetDoesNotReplaceAnotherMeetingLink()
    {
        require_once APPPATH . 'libraries/Google_sync.php';

        $reflection = new ReflectionClass(Google_sync::class);
        $google_sync = $reflection->newInstanceWithoutConstructor();
        $is_needed = fn(?string $link) => $reflection
            ->getMethod('is_google_meet_needed')
            ->invoke($google_sync, ['meeting_link' => $link]);

        setting(['google_meet_link_generation' => '1']);

        $this->assertTrue($is_needed(null));
        $this->assertTrue($is_needed('https://meet.google.com/abc-defg-hij'));
        $this->assertFalse($is_needed('https://meet.jit.si/abc'));

        setting(['google_meet_link_generation' => '0']);

        $this->assertFalse($is_needed(null));
    }
}
