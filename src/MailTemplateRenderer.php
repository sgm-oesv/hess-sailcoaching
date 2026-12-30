<?php

declare(strict_types=1);

namespace HessSailcoaching;

use InvalidArgumentException;

final class MailTemplateRenderer
{
    private const DEFAULTS = [
        'notification' => [
            'de' => "Neue Anmeldung Nr. ###REGISTRATION_ID###\n\nVeranstaltung: ###EVENT_TITLE###\nName: ###NAME###\nE-Mail-Adresse: ###EMAIL###\nAdresse: ###ADDRESS###\nGeburtsdatum / Birth Day: ###BIRTH_DATE###\nBootsklasse / Boats-Class: ###BOAT_CLASS###\nCharterboot: ###CHARTER_BOAT###\nGewünschter Kurstermin: ###PREFERRED_DATE###\n\nEingegangen: ###CREATED_AT###",
            'en' => "New registration no. ###REGISTRATION_ID###\n\nEvent: ###EVENT_TITLE###\nName: ###NAME###\nEmail address: ###EMAIL###\nAddress: ###ADDRESS###\nDate of birth: ###BIRTH_DATE###\nBoat class: ###BOAT_CLASS###\nCharter boat: ###CHARTER_BOAT###\nPreferred course date: ###PREFERRED_DATE###\n\nSubmitted: ###CREATED_AT###",
        ],
        'confirmation' => [
            'de' => "Sehr geehrte/r ###NAME###,\n\nvielen Dank für Ihre Anmeldung zu ###EVENT_TITLE###.\nWir haben Ihre Daten erhalten und melden uns, falls noch Details abzustimmen sind.\n\nGewünschter Kurstermin: ###PREFERRED_DATE###\n\nFreundliche Grüße\n###SITE_NAME###",
            'en' => "Dear ###NAME###,\n\nthank you for your registration for ###EVENT_TITLE###.\nWe have received your data and will contact you if any details still need to be clarified.\n\nPreferred course date: ###PREFERRED_DATE###\n\nKind regards\n###SITE_NAME###",
        ],
    ];

    private const MARKERS = [
        '###REGISTRATION_ID###' => 'Eindeutige Nummer der Anmeldung.',
        '###EVENT_TITLE###' => 'Titel der Veranstaltung in der Sprache der Anmeldung.',
        '###NAME###' => 'Name der anmeldenden Person.',
        '###EMAIL###' => 'E-Mail-Adresse der anmeldenden Person.',
        '###ADDRESS###' => 'Postalische Adresse der anmeldenden Person.',
        '###BIRTH_DATE###' => 'Geburtsdatum, passend zur Sprache formatiert.',
        '###BOAT_CLASS###' => 'Angegebene Bootsklasse.',
        '###CHARTER_BOAT###' => 'Charterboot-Interesse als Ja/Nein beziehungsweise Yes/No.',
        '###PREFERRED_DATE###' => 'Gewünschter Kurstermin als Freitext.',
        '###CREATED_AT###' => 'Datum und Uhrzeit des Anmeldeeingangs.',
        '###CONSENT_TEXT###' => 'Protokollierter Einwilligungstext der Anmeldung.',
        '###SITE_NAME###' => 'Website-Name aus den Open-Graph-Einstellungen.',
    ];

    public static function default(string $type, string $language): string
    {
        $language = $language === 'en' ? 'en' : 'de';
        if (!isset(self::DEFAULTS[$type][$language])) {
            throw new InvalidArgumentException('Unbekannter E-Mail-Vorlagentyp.');
        }

        return self::DEFAULTS[$type][$language];
    }

    public static function markers(): array
    {
        $markers = [];
        foreach (self::MARKERS as $marker => $description) {
            $markers[] = ['marker' => $marker, 'description' => $description];
        }

        return $markers;
    }

    public static function render(
        string $type,
        string $template,
        array $registration,
        string $language,
        SettingsRepository $settings
    ): string {
        $language = $language === 'en' ? 'en' : 'de';
        if (trim($template) === '') {
            $template = self::default($type, $language);
        }

        $siteName = trim((string) $settings->get('og_site_name', '')) ?: 'Hess Sailcoaching';
        $replacements = [
            '###REGISTRATION_ID###' => (string) ($registration['id'] ?? ''),
            '###EVENT_TITLE###' => (string) ($registration['event_title'] ?? ''),
            '###NAME###' => (string) ($registration['name'] ?? ''),
            '###EMAIL###' => (string) ($registration['email'] ?? ''),
            '###ADDRESS###' => (string) ($registration['address'] ?? ''),
            '###BIRTH_DATE###' => format_date($registration['birth_date'] ?? null, $language),
            '###BOAT_CLASS###' => (string) ($registration['boat_class'] ?? ''),
            '###CHARTER_BOAT###' => self::charterBoat($registration, $language),
            '###PREFERRED_DATE###' => (string) ($registration['preferred_date'] ?? ''),
            '###CREATED_AT###' => (string) ($registration['created_at'] ?? ''),
            '###CONSENT_TEXT###' => (string) ($registration['consent_text'] ?? ''),
            '###SITE_NAME###' => $siteName,
        ];

        return strtr($template, $replacements);
    }

    private static function charterBoat(array $registration, string $language): string
    {
        if (!empty($registration['charter_boat'])) {
            return $language === 'en' ? 'Yes' : 'Ja';
        }

        return $language === 'en' ? 'No' : 'Nein';
    }
}
