<?php defined('BASEPATH') or exit('No direct script access allowed');

/* ----------------------------------------------------------------------------
 * Easy!Appointments - Online Appointment Scheduler
 *
 * @package     EasyAppointments
 * @author      A.Tselegidis <alextselegidis@gmail.com>
 * @copyright   Copyright (c) Alex Tselegidis
 * @license     https://opensource.org/licenses/GPL-3.0 - GPLv3
 * @link        https://easyappointments.org
 * @since       v1.4.0
 * ---------------------------------------------------------------------------- */

/**
 * Notifications library.
 *
 * Handles the notifications related functionality.
 *
 * @package Libraries
 */
class Notifications
{
    /**
     * @var EA_Controller|CI_Controller
     */
    protected EA_Controller|CI_Controller $CI;

    /**
     * Notifications constructor.
     */
    public function __construct()
    {
        $this->CI = &get_instance();

        $this->CI->load->model('admins_model');
        $this->CI->load->model('appointments_model');
        $this->CI->load->model('providers_model');
        $this->CI->load->model('secretaries_model');
        $this->CI->load->model('settings_model');

        $this->CI->load->library('email_messages');
        $this->CI->load->library('ics_file');
        $this->CI->load->library('timezones');
    }

    /**
     * Send the required notifications, related to an appointment creation/modification.
     *
     * @param array $appointment Appointment data.
     * @param array $service Service data.
     * @param array $provider Provider data.
     * @param array $customer Customer data.
     * @param array $settings Required settings.
     * @param bool|false $manage_mode Manage mode.
     */
    public function notify_appointment_saved(
        array $appointment,
        array $service,
        array $provider,
        array $customer,
        array $settings,
        bool $manage_mode = false,
    ): void {
        try {
            $current_language = config('language');

            // Every message below is built from this one record, so that they all share the same details.
            $appointment['location'] = get_appointment_location($appointment, $service);

            $notified_emails = [];

            // Emailed links: root at operator base URL, not the client Host header.
            $customer_link = get_customer_appointment_link($appointment, $service);

            $provider_link = trusted_site_url('calendar/reschedule/' . $appointment['hash']);

            $ics_stream = $this->CI->ics_file->get_stream(
                $appointment,
                $service,
                $provider,
                $customer,
                'REQUEST',
                $customer_link,
            );

            // Provider, admins and secretaries get a PUBLISH stream (no RSVP): the provider is the organizer.
            $publish_ics_stream = $this->CI->ics_file->get_stream(
                $appointment,
                $service,
                $provider,
                $customer,
                'PUBLISH',
                $provider_link,
            );

            // The event already lives in the provider's own calendar when it is synced, a file would duplicate it.
            $provider_ics_stream = $this->is_in_provider_calendar($appointment, $provider) ? null : $publish_ics_stream;

            // Notify customer.
            $send_customer =
                !empty($customer['email']) && filter_var(setting('customer_notifications'), FILTER_VALIDATE_BOOLEAN);

            if ($send_customer === true) {
                config(['language' => $customer['language']]);
                $this->CI->lang->load('translations');
                $subject = $manage_mode ? lang('appointment_details_changed') : lang('appointment_booked');
                $message = $manage_mode ? '' : lang('thank_you_for_appointment');

                $this->notify_once(
                    $notified_emails,
                    $customer['email'],
                    'appointment-saved to customer',
                    $appointment['id'] ?? null,
                    fn() => $this->CI->email_messages->send_appointment_saved(
                        $appointment,
                        $provider,
                        $service,
                        $customer,
                        $settings,
                        $subject,
                        $message,
                        $customer_link,
                        $customer['email'],
                        $ics_stream,
                        $customer['timezone'],
                    ),
                );
            }

            // Notify provider.
            $send_provider = filter_var(
                $this->CI->providers_model->get_setting($provider['id'], 'notifications'),
                FILTER_VALIDATE_BOOLEAN,
            );

            if ($send_provider === true) {
                config(['language' => $provider['language']]);
                $this->CI->lang->load('translations');
                $subject = $manage_mode ? lang('appointment_details_changed') : lang('appointment_added_to_your_plan');
                $message = $manage_mode ? '' : lang('appointment_link_description');

                $this->notify_once(
                    $notified_emails,
                    $provider['email'],
                    'appointment-saved to provider',
                    $appointment['id'] ?? null,
                    fn() => $this->CI->email_messages->send_appointment_saved(
                        $appointment,
                        $provider,
                        $service,
                        $customer,
                        $settings,
                        $subject,
                        $message,
                        $provider_link,
                        $provider['email'],
                        $provider_ics_stream,
                        $provider['timezone'],
                        'PUBLISH',
                    ),
                );
            }

            // Notify admins.
            $admins = $this->CI->admins_model->get();

            foreach ($admins as $admin) {
                if ($admin['settings']['notifications'] === '0') {
                    continue;
                }

                config(['language' => $admin['language']]);
                $this->CI->lang->load('translations');
                $subject = $manage_mode ? lang('appointment_details_changed') : lang('appointment_added_to_your_plan');
                $message = $manage_mode ? '' : lang('appointment_link_description');

                $this->notify_once(
                    $notified_emails,
                    $admin['email'],
                    'appointment-saved to admin',
                    $appointment['id'] ?? null,
                    fn() => $this->CI->email_messages->send_appointment_saved(
                        $appointment,
                        $provider,
                        $service,
                        $customer,
                        $settings,
                        $subject,
                        $message,
                        $provider_link,
                        $admin['email'],
                        $publish_ics_stream,
                        $this->get_staff_timezone($admin, $provider),
                        'PUBLISH',
                    ),
                );
            }

            // Notify secretaries.
            $secretaries = $this->CI->secretaries_model->get();

            foreach ($secretaries as $secretary) {
                if ($secretary['settings']['notifications'] === '0') {
                    continue;
                }

                if (!in_array($provider['id'], $secretary['providers'])) {
                    continue;
                }

                config(['language' => $secretary['language']]);
                $this->CI->lang->load('translations');
                $subject = $manage_mode ? lang('appointment_details_changed') : lang('appointment_added_to_your_plan');
                $message = $manage_mode ? '' : lang('appointment_link_description');

                $this->notify_once(
                    $notified_emails,
                    $secretary['email'],
                    'appointment-saved to secretary',
                    $appointment['id'] ?? null,
                    fn() => $this->CI->email_messages->send_appointment_saved(
                        $appointment,
                        $provider,
                        $service,
                        $customer,
                        $settings,
                        $subject,
                        $message,
                        $provider_link,
                        $secretary['email'],
                        $publish_ics_stream,
                        $this->get_staff_timezone($secretary, $provider),
                        'PUBLISH',
                    ),
                );
            }
        } catch (Throwable $e) {
            $this->log_exception($e, 'appointment-saved (general exception)', $appointment['id'] ?? null);
        } finally {
            config(['language' => $current_language ?? 'english']);
            $this->CI->lang->load('translations');
        }
    }

    /**
     * Send the required notifications, related to an appointment removal.
     *
     * @param array $appointment Appointment data.
     * @param array $service Service data.
     * @param array $provider Provider data.
     * @param array $customer Customer data.
     * @param array $settings Required settings.
     */
    public function notify_appointment_deleted(
        array $appointment,
        array $service,
        array $provider,
        array $customer,
        array $settings,
        string $cancellation_reason = '',
    ): void {
        try {
            $current_language = config('language');

            $appointment['location'] = get_appointment_location($appointment, $service);

            $notified_emails = [];

            // Notify provider.
            $send_provider = filter_var(
                $this->CI->providers_model->get_setting($provider['id'], 'notifications'),
                FILTER_VALIDATE_BOOLEAN,
            );

            if ($send_provider === true) {
                config(['language' => $provider['language']]);
                $this->CI->lang->load('translations');

                $this->notify_once(
                    $notified_emails,
                    $provider['email'],
                    'appointment-deleted to provider',
                    $appointment['id'] ?? null,
                    fn() => $this->CI->email_messages->send_appointment_deleted(
                        $appointment,
                        $provider,
                        $service,
                        $customer,
                        $settings,
                        $provider['email'],
                        $cancellation_reason,
                        $provider['timezone'],
                    ),
                );
            }

            // Notify customer.
            $send_customer =
                !empty($customer['email']) && filter_var(setting('customer_notifications'), FILTER_VALIDATE_BOOLEAN);

            if ($send_customer === true) {
                config(['language' => $customer['language']]);
                $this->CI->lang->load('translations');

                $this->notify_once(
                    $notified_emails,
                    $customer['email'],
                    'appointment-deleted to customer',
                    $appointment['id'] ?? null,
                    fn() => $this->CI->email_messages->send_appointment_deleted(
                        $appointment,
                        $provider,
                        $service,
                        $customer,
                        $settings,
                        $customer['email'],
                        $cancellation_reason,
                        $customer['timezone'],
                    ),
                );
            }

            // Notify admins.
            $admins = $this->CI->admins_model->get();

            foreach ($admins as $admin) {
                if ($admin['settings']['notifications'] === '0') {
                    continue;
                }

                config(['language' => $admin['language']]);
                $this->CI->lang->load('translations');

                $this->notify_once(
                    $notified_emails,
                    $admin['email'],
                    'appointment-deleted to admin',
                    $appointment['id'] ?? null,
                    fn() => $this->CI->email_messages->send_appointment_deleted(
                        $appointment,
                        $provider,
                        $service,
                        $customer,
                        $settings,
                        $admin['email'],
                        $cancellation_reason,
                        $this->get_staff_timezone($admin, $provider),
                    ),
                );
            }

            // Notify secretaries.
            $secretaries = $this->CI->secretaries_model->get();

            foreach ($secretaries as $secretary) {
                if ($secretary['settings']['notifications'] === '0') {
                    continue;
                }

                if (!in_array($provider['id'], $secretary['providers'])) {
                    continue;
                }

                config(['language' => $secretary['language']]);
                $this->CI->lang->load('translations');

                $this->notify_once(
                    $notified_emails,
                    $secretary['email'],
                    'appointment-deleted to secretary',
                    $appointment['id'] ?? null,
                    fn() => $this->CI->email_messages->send_appointment_deleted(
                        $appointment,
                        $provider,
                        $service,
                        $customer,
                        $settings,
                        $secretary['email'],
                        $cancellation_reason,
                        $this->get_staff_timezone($secretary, $provider),
                    ),
                );
            }
        } catch (Throwable $e) {
            log_message(
                'error',
                'Notifications - Could not email cancellation details of appointment (' .
                    ($appointment['id'] ?? '-') .
                    ') : ' .
                    $e->getMessage(),
            );
            log_message('error', $e->getTraceAsString());
        } finally {
            config(['language' => $current_language ?? 'english']);
            $this->CI->lang->load('translations');
        }
    }

    /**
     * Get the timezone to use in the emails that admins and secretaries receive about a provider's appointment.
     *
     * "UTC" is what the installation and the database assign to users that never selected a timezone, so it is treated
     * as "not set" and the timezone of the provider is used instead.
     *
     * @param array $user Admin or secretary data.
     * @param array $provider Provider data.
     *
     * @return string|null
     */
    protected function get_staff_timezone(array $user, array $provider): ?string
    {
        $timezone = $user['timezone'] ?? null;

        if (empty($timezone) || $timezone === 'UTC') {
            return $provider['timezone'] ?? $timezone;
        }

        return $timezone;
    }

    /**
     * Send a notification, unless the same person was already notified about this change.
     *
     * The same email address may belong to several recipients (e.g. a provider who is also an admin).
     *
     * @param array $notified_emails Normalized email addresses that were already notified.
     * @param string $email Recipient email address.
     * @param string $description Notification description, used in the log message.
     * @param int|null $appointment_id Appointment ID, used in the log message.
     * @param callable $send Callback that sends the notification.
     */
    private function notify_once(
        array &$notified_emails,
        string $email,
        string $description,
        ?int $appointment_id,
        callable $send,
    ): void {
        $normalized_email = strtolower(trim($email));

        if (in_array($normalized_email, $notified_emails, true)) {
            return;
        }

        try {
            $send();

            $notified_emails[] = $normalized_email;
        } catch (Throwable $e) {
            $this->log_exception($e, $description, $appointment_id);
        }
    }

    /**
     * Check whether the appointment is synced with an external calendar of the provider.
     *
     * @param array $appointment Appointment data.
     * @param array $provider Provider data.
     *
     * @return bool
     */
    private function is_in_provider_calendar(array $appointment, array $provider): bool
    {
        return (!empty($provider['settings']['google_sync']) && !empty($appointment['id_google_calendar'])) ||
            (!empty($provider['settings']['caldav_sync']) && !empty($appointment['id_caldav_calendar']));
    }

    private function log_exception(Throwable $e, string $message, ?int $appointment_id): void
    {
        log_message(
            'error',
            'Notifications - Could not email ' . $message . ' (' . ($appointment_id ?? '-') . ') : ' . $e->getMessage(),
        );
        log_message('error', $e->getTraceAsString());
    }
}
