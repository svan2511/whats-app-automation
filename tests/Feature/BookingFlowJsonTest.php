<?php

namespace Tests\Feature;

use Tests\TestCase;

class BookingFlowJsonTest extends TestCase
{
    public function test_booking_flow_json_defines_dropdown_calendar_and_complete_payload(): void
    {
        $path = resource_path('flows/booking-flow.json');
        $this->assertFileExists($path);

        $flow = json_decode((string) file_get_contents($path), true);
        $this->assertIsArray($flow);
        $this->assertSame('7.3', $flow['version'] ?? null);

        $screens = $flow['screens'] ?? [];
        $this->assertCount(1, $screens);

        $screen = $screens[0];
        $this->assertSame('BOOKING', $screen['id'] ?? null);
        $this->assertTrue($screen['terminal'] ?? false);
        $this->assertTrue($screen['success'] ?? false);

        $data = $screen['data'] ?? [];
        $this->assertSame('string', $data['min_date']['type'] ?? null);
        $this->assertSame('string', $data['max_date']['type'] ?? null);
        $this->assertSame('array', $data['services']['type'] ?? null);
        $this->assertSame('object', $data['services']['items']['type'] ?? null);
        $this->assertSame(['id', 'title', 'description'], array_keys($data['services']['items']['properties'] ?? []));
        $this->assertNotEmpty($data['services']['__example__'] ?? []);
        $this->assertNotEmpty($data['min_date']['__example__'] ?? null);
        $this->assertNotEmpty($data['max_date']['__example__'] ?? null);
        $this->assertArrayHasKey('__example__', $data['unavailable_dates'] ?? []);

        $this->assertSame('Form', $screen['layout']['children'][0]['type'] ?? null);

        $formChildren = collect($screen['layout']['children'][0]['children'] ?? []);
        $components = $formChildren->keyBy('type');

        $this->assertSame('Dropdown', $components['Dropdown']['type'] ?? null);
        $this->assertSame('service_id', $components['Dropdown']['name'] ?? null);
        $this->assertSame('${data.services}', $components['Dropdown']['data-source'] ?? null);

        $calendar = $components['CalendarPicker'] ?? [];
        $this->assertSame('booking_date', $calendar['name'] ?? null);
        $this->assertSame('single', $calendar['mode'] ?? null);
        $this->assertSame('${data.min_date}', $calendar['min-date'] ?? null);
        $this->assertSame('${data.max_date}', $calendar['max-date'] ?? null);
        $this->assertSame('${data.unavailable_dates}', $calendar['unavailable-dates'] ?? null);

        $footer = $components['Footer'] ?? [];
        $this->assertSame('complete', $footer['on-click-action']['name'] ?? null);
        $this->assertSame([
            'service_id' => '${form.service_id}',
            'booking_date' => '${form.booking_date}',
        ], $footer['on-click-action']['payload'] ?? null);
    }
}
