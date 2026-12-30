<?php

declare(strict_types=1);

namespace HessSailcoaching;

final class I18n
{
    private const TRANSLATIONS = [
        'de' => [
            'skip_link' => 'Zum Inhalt springen',
            'menu' => 'Menü',
            'menu_open' => 'Menü öffnen',
            'menu_close' => 'Menü schließen',
            'language_switch' => 'Sprachversion wechseln',
            'upcoming_events' => 'Aktuelle Trainingstermine',
            'no_events' => 'Derzeit sind keine weiteren Termine veröffentlicht.',
            'discover' => 'Mehr erfahren',
            'pdf_prospectus' => 'PDF-Ausschreibung',
            'event' => 'Veranstaltung',
            'date' => 'Termin',
            'location' => 'Ort',
            'registration_title' => 'Anmeldung zur Veranstaltung',
            'registration_intro' => 'Bitte füllen Sie die folgenden Felder aus. Mit * gekennzeichnete Felder sind Pflichtfelder.',
            'boat_class' => 'Bootsklasse / Boats-Class',
            'charter_boat' => 'Ich interessiere mich für ein Charterboot',
            'preferred_date' => 'Gewünschter Kurstermin',
            'preferred_date_help' => 'Welcher Tag? Wie viele Tage? Wie viele Stunden?',
            'name' => 'Name',
            'address' => 'Adresse',
            'email' => 'E-Mail-Adresse',
            'birth_date' => 'Geburtsdatum / Birth Day',
            'consent' => 'Ich bin mit der Verarbeitung meiner Angaben zur Bearbeitung dieser Anmeldung einverstanden. *',
            'submit' => 'Anmeldung senden',
            'required_note' => '* Pflichtfeld',
            'success' => 'Vielen Dank! Ihre Anmeldung wurde übermittelt. Sie erhalten in Kürze eine Bestätigungs-E-Mail.',
            'success_mail_error' => 'Ihre Anmeldung wurde gespeichert. Die E-Mail-Benachrichtigung konnte jedoch nicht versendet werden. Wir melden uns bei Ihnen.',
            'error' => 'Bitte prüfen Sie Ihre Eingaben.',
            'error_required' => 'Bitte füllen Sie alle Pflichtfelder aus.',
            'error_email' => 'Bitte geben Sie eine gültige E-Mail-Adresse ein.',
            'error_birth_date' => 'Bitte geben Sie ein gültiges Geburtsdatum ein.',
            'error_consent' => 'Bitte bestätigen Sie die Datenschutzhinweis-Checkbox.',
            'error_spam' => 'Die Anmeldung konnte nicht verarbeitet werden. Bitte versuchen Sie es erneut.',
            'not_found' => 'Seite nicht gefunden',
            'not_found_text' => 'Die angeforderte Seite ist nicht verfügbar oder wurde verschoben.',
            'back_home' => 'Zur Startseite',
            'admin' => 'Admin',
        ],
        'en' => [
            'skip_link' => 'Skip to content',
            'menu' => 'Menu',
            'menu_open' => 'Open menu',
            'menu_close' => 'Close menu',
            'language_switch' => 'Switch language',
            'upcoming_events' => 'Upcoming training dates',
            'no_events' => 'No further dates are currently published.',
            'discover' => 'Learn more',
            'pdf_prospectus' => 'PDF prospectus',
            'event' => 'Event',
            'date' => 'Date',
            'location' => 'Location',
            'registration_title' => 'Event registration',
            'registration_intro' => 'Please complete the fields below. Fields marked with * are required.',
            'boat_class' => 'Boat class',
            'charter_boat' => 'I am interested in a charter boat',
            'preferred_date' => 'Preferred course date',
            'preferred_date_help' => 'Which day? How many days? How many hours?',
            'name' => 'Name',
            'address' => 'Address',
            'email' => 'Email address',
            'birth_date' => 'Date of birth',
            'consent' => 'I consent to the processing of my data for the purpose of handling this registration. *',
            'submit' => 'Send registration',
            'required_note' => '* Required field',
            'success' => 'Thank you! Your registration has been submitted. You will receive a confirmation email shortly.',
            'success_mail_error' => 'Your registration has been saved, but the email notification could not be sent. We will contact you.',
            'error' => 'Please check your entries.',
            'error_required' => 'Please complete all required fields.',
            'error_email' => 'Please enter a valid email address.',
            'error_birth_date' => 'Please enter a valid date of birth.',
            'error_consent' => 'Please confirm the privacy consent checkbox.',
            'error_spam' => 'The registration could not be processed. Please try again.',
            'not_found' => 'Page not found',
            'not_found_text' => 'The requested page is unavailable or has been moved.',
            'back_home' => 'Back to home page',
            'admin' => 'Admin',
        ],
    ];

    public static function get(string $language, string $key): string
    {
        return self::TRANSLATIONS[$language][$key]
            ?? self::TRANSLATIONS['de'][$key]
            ?? $key;
    }
}
