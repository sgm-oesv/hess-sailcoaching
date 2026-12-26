<?php

declare(strict_types=1);

namespace HessSailcoaching;

use DateTimeImmutable;
use InvalidArgumentException;
use Throwable;

final class RegistrationService
{
    public function __construct(
        private PageRepository $pages,
        private RegistrationRepository $registrations,
        private SettingsRepository $settings,
        private Mailer $mailer
    ) {
    }

    public function submit(int $pageId, string $language, array $input): array
    {
        $language = $language === 'en' ? 'en' : 'de';
        $page = $this->pages->findById($pageId);
        if (!$page || !(bool) $page['is_published'] || $page['page_type'] !== 'event' || !(bool) $page['show_registration']) {
            throw new InvalidArgumentException('Für diese Veranstaltung ist keine Anmeldung möglich.');
        }
        $translation = $page['translations'][$language] ?? $page['translations']['de'] ?? null;
        if (!$translation) {
            throw new InvalidArgumentException('Die Veranstaltung wurde nicht gefunden.');
        }

        [$data, $errors] = $this->validate($input, $language);
        if ($errors) {
            return ['success' => false, 'errors' => $errors];
        }

        $consentText = $this->settings->get('consent_text_' . $language)
            ?: $this->settings->get('consent_text_de')
            ?: t('consent', $language);
        $data += [
            'page_id' => $pageId,
            'event_title' => $translation['title'],
            'language' => $language,
            'consent_text' => $consentText,
        ];
        $id = $this->registrations->create($data);
        $mailResult = $this->sendEmails($id);

        return [
            'success' => true,
            'id' => $id,
            'mail_error' => $mailResult['notification'] === 'failed' || $mailResult['confirmation'] === 'failed',
        ];
    }

    public function sendEmails(int $id): array
    {
        $registration = $this->registrations->find($id);
        if (!$registration) {
            throw new InvalidArgumentException('Anmeldung nicht gefunden.');
        }

        $language = $registration['language'] === 'en' ? 'en' : 'de';
        $errors = [];
        $notificationStatus = 'sent';
        $confirmationStatus = 'sent';

        $recipient = trim((string) $this->settings->get('registration_recipient', ''));
        try {
            if ($recipient === '') {
                throw new \RuntimeException('Im Admin-Bereich ist keine Empfängeradresse hinterlegt.');
            }
            $subject = ($language === 'en' ? 'New registration: ' : 'Neue Anmeldung: ') . $registration['event_title'];
            $this->mailer->send($recipient, $subject, $this->notificationText($registration));
        } catch (Throwable $exception) {
            $notificationStatus = 'failed';
            $errors[] = 'Benachrichtigung: ' . $exception->getMessage();
        }

        try {
            $subject = $language === 'en'
                ? 'Your registration: ' . $registration['event_title']
                : 'Ihre Anmeldung: ' . $registration['event_title'];
            $this->mailer->send($registration['email'], $subject, $this->confirmationText($registration));
        } catch (Throwable $exception) {
            $confirmationStatus = 'failed';
            $errors[] = 'Bestätigung: ' . $exception->getMessage();
        }

        $error = $errors ? implode("\n", $errors) : null;
        $this->registrations->updateMailStatus($id, $notificationStatus, $confirmationStatus, $error);

        return [
            'notification' => $notificationStatus,
            'confirmation' => $confirmationStatus,
            'error' => $error,
        ];
    }

    private function validate(array $input, string $language): array
    {
        $fields = ['name', 'address', 'email', 'birth_date', 'boat_class', 'preferred_date'];
        $data = [];
        foreach ($fields as $field) {
            $data[$field] = trim((string) ($input[$field] ?? ''));
        }
        $data['email'] = mb_strtolower($data['email']);
        $data['charter_boat'] = !empty($input['charter_boat']) ? 1 : 0;
        $errors = [];

        foreach ($fields as $field) {
            if ($data[$field] === '') {
                $errors['required'] = t('error_required', $language);
                break;
            }
        }
        if ($data['email'] !== '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = t('error_email', $language);
        }
        $birthDate = DateTimeImmutable::createFromFormat('!Y-m-d', $data['birth_date']);
        $dateErrors = DateTimeImmutable::getLastErrors();
        if ($data['birth_date'] !== '' && ($birthDate === false || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0)) || $birthDate->format('Y-m-d') !== $data['birth_date'])) {
            $errors['birth_date'] = t('error_birth_date', $language);
        }
        if (empty($input['consent'])) {
            $errors['consent'] = t('error_consent', $language);
        }
        if (trim((string) ($input['website'] ?? '')) !== '') {
            $errors['spam'] = t('error_spam', $language);
        }
        if (mb_strlen($data['name']) > 190 || mb_strlen($data['email']) > 190 || mb_strlen($data['boat_class']) > 190 || mb_strlen($data['preferred_date']) > 255) {
            $errors['required'] = t('error', $language);
        }

        return [$data, $errors];
    }

    private function notificationText(array $registration): string
    {
        $language = $registration['language'];
        $lines = [
            ($language === 'en' ? 'New registration #' : 'Neue Anmeldung #') . $registration['id'],
            '',
            ($language === 'en' ? 'Event:' : 'Veranstaltung:') . ' ' . $registration['event_title'],
            t('name', $language) . ': ' . $registration['name'],
            t('email', $language) . ': ' . $registration['email'],
            t('address', $language) . ': ' . $registration['address'],
            t('birth_date', $language) . ': ' . format_date($registration['birth_date'], $language),
            t('boat_class', $language) . ': ' . $registration['boat_class'],
            ($language === 'en' ? 'Charter boat:' : 'Charterboot:') . ' ' . ($registration['charter_boat'] ? ($language === 'en' ? 'Yes' : 'Ja') : ($language === 'en' ? 'No' : 'Nein')),
            t('preferred_date', $language) . ': ' . $registration['preferred_date'],
            '',
            ($language === 'en' ? 'Submitted:' : 'Eingegangen:') . ' ' . $registration['created_at'],
        ];

        return implode("\n", $lines);
    }

    private function confirmationText(array $registration): string
    {
        $language = $registration['language'];
        if ($language === 'en') {
            return "Dear {$registration['name']},\n\n"
                . "thank you for your registration for {$registration['event_title']}.\n"
                . "We have received your data and will contact you if any details still need to be clarified.\n\n"
                . "Preferred course date: {$registration['preferred_date']}\n\n"
                . "Kind regards\nHess Sailcoaching";
        }

        return "Sehr geehrte/r {$registration['name']},\n\n"
            . "vielen Dank für Ihre Anmeldung zu {$registration['event_title']}.\n"
            . "Wir haben Ihre Daten erhalten und melden uns, falls noch Details abzustimmen sind.\n\n"
            . "Gewünschter Kurstermin: {$registration['preferred_date']}\n\n"
            . "Freundliche Grüße\nHess Sailcoaching";
    }
}
