<?php defined('BASEPATH') or exit('No direct script access allowed');

/* ----------------------------------------------------------------------------
 * Easy!Appointments - Open Source Web Scheduler
 *
 * @package     EasyAppointments
 * @author      A.Tselegidis <alextselegidis@gmail.com>
 * @copyright   Copyright (c) 2013 - 2020, Alex Tselegidis
 * @license     http://opensource.org/licenses/GPL-3.0 - GPLv3
 * @link        http://easyappointments.org
 * @since       v1.4.0
 * ---------------------------------------------------------------------------- */

if (!function_exists('get_appointment_location')) {
    /**
     * Get the location of an appointment, falling back to the one of its service.
     *
     * @param array $appointment Appointment data.
     * @param array $service Service data.
     *
     * @return string
     */
    function get_appointment_location(array $appointment, array $service): string
    {
        return trim((string) (($appointment['location'] ?? '') ?: $service['location'] ?? ''));
    }
}

if (!function_exists('get_appointment_calendar_location')) {
    /**
     * Get the value for the location field of a calendar event, including the meeting link of the appointment.
     *
     * Use this for every outgoing calendar event, so that all of them point to the same place.
     *
     * @param array $appointment Appointment data.
     * @param array $service Service data.
     *
     * @return string
     */
    function get_appointment_calendar_location(array $appointment, array $service): string
    {
        $places = [get_appointment_location($appointment, $service), trim((string) ($appointment['meeting_link'] ?? ''))];

        return implode(', ', array_unique(array_filter($places)));
    }
}

if (!function_exists('get_customer_appointment_link')) {
    /**
     * Get the absolute URL that customers use for rescheduling or cancelling an appointment.
     *
     * Private services are not shown on the public booking page, so the link would lead to an error for them.
     *
     * @param array $appointment Appointment data.
     * @param array $service Service data.
     *
     * @return string Returns an empty string if there is no usable link.
     */
    function get_customer_appointment_link(array $appointment, array $service): string
    {
        return empty($service['is_private']) ? trusted_site_url('booking/reschedule/' . $appointment['hash']) : '';
    }
}
