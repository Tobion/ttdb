<?php

declare(strict_types=1);

namespace App\Domain\Content;

/**
 * Texts the site needs before the TK writes their own: shown while the content block is empty and
 * prefilled in the admin form, so the TK adapts it instead of starting from scratch.
 */
final class DefaultText
{
    /**
     * The privacy statement as it fits this application (data, recipients, cookies, retention); to be
     * checked and completed by the association.
     */
    public const string PRIVACY = <<<'MARKDOWN'
        Diese Website ist der Resultatdienst des SFFS-Firmensport-Tischtennis (Meisterschaft, Cup und
        Ranglistenturnier). Hier steht, welche Personendaten wir dabei bearbeiten,
        wozu und wer sie erhält. Massgebend ist das schweizerische Datenschutzgesetz (DSG).

        ## Verantwortlich

        Verantwortlich für die Datenbearbeitung ist der Veranstalter der Meisterschaft – Name, Adresse und
        Ansprechpersonen siehe [Kontakt & Impressum](/contact). An diese Adresse richtest du auch Fragen und
        Anliegen zum Datenschutz.

        ## Welche Daten wir bearbeiten

        **Spielerinnen und Spieler** – für den Spielbetrieb (Spielberechtigung, Mannschaften, Resultate,
        Ranglisten):

        - Name und Vorname, Lizenznummer, Verein, Klassierung, Mannschaften, Turnieranmeldungen und alle
          Spiel- und Turnierresultate. **Diese Angaben sind öffentlich** auf der Website sichtbar
          (Spielberichte, Tabellen, Ranglisten, Spieler- und Vereinsseiten) – das ist der Zweck des
          Resultatdienstes.
        - Kontaktangaben (E-Mail-Adresse, Telefonnummern, Adresse, Firma) sowie Geschlecht und Jahrgang, soweit
          sie der Verein erfasst. Kontaktangaben sind **nur für angemeldete Benutzer** sichtbar (z. B. damit
          Captains Spiele verschieben können), Geschlecht und Jahrgang nur für die Vereins- und
          Wettspieladministration.

        **Benutzerkonten** (Spieler, Captains, Club-Admins, Technische Kommission; für Spieler und Captains
        entsteht das Konto bei der ersten Anmeldung): E-Mail-Adresse, Name, Rolle und der
        Zeitpunkt der letzten Anmeldung. Die Anmeldung erfolgt ohne Passwort über einen Link, den wir per
        E-Mail senden.

        **Fotos von Matchblättern**: Wer einen Spielbericht oder die Resultate einer Turniergruppe erfasst, kann ein Foto des ausgefüllten
        Matchblatts hochladen. Es enthält Namen und Handschrift der Spielerinnen und Spieler. Das Foto wird
        beim Spiel oder bei der Gruppe gespeichert und ist nur für angemeldete Benutzer sichtbar.

        **Änderungsprotokoll**: Damit Resultate und Korrekturen nachvollziehbar bleiben, speichern wir bei
        jeder Änderung, wer was wann geändert hat. Das Protokoll wird nicht gelöscht.

        **Technische Daten**: Wir führen keine Zugriffsprotokolle mit IP-Adressen und verwenden keine
        Analyse- oder Werbedienste. Zum Schutz vor Missbrauch der Anmeldung wird die IP-Adresse beim
        Anfordern eines Anmeldelinks für 15 Minuten gespeichert. Fehler der Anwendung werden technisch
        protokolliert.

        ## Cookies

        Wir verwenden nur technisch notwendige Cookies: ein Sitzungs-Cookie und ein Cookie, das dich nach
        der Anmeldung für 60 Tage angemeldet hält. Ohne Anmeldung setzen wir keine Cookies für das Lesen der
        Website. Es werden keine Inhalte oder Schriften von Drittanbietern geladen.

        ## Wer die Daten erhält

        - **Hosting**: Infomaniak Network AG, Genf. Die Website, die Datenbank und die verschlüsselten
          Sicherungskopien liegen in Rechenzentren in der Schweiz.
        - **E-Mail-Versand** (Anmeldelinks): über den E-Mail-Dienst unseres Hosting-Anbieters in der Schweiz.
        - **Erkennung von Matchblatt-Fotos**: Lädt jemand ein Foto hoch, wird es zur automatischen Erkennung
          an Anthropic PBC (USA, KI-Modell Claude) übermittelt, zusammen mit Namen, Lizenznummern und
          Klassierungen der gemeldeten Spielerinnen und Spieler der beiden Vereine, bei Turnieren nur mit den
          Namen der Spielerinnen und Spieler der Gruppe. Anthropic verarbeitet die Daten nur, um die Erkennung
          zu liefern; über die Programmierschnittstelle übermittelte Daten werden gemäss den Bedingungen von
          Anthropic nicht zum Training von KI-Modellen verwendet. Die USA bieten keinen mit der Schweiz
          gleichwertigen Datenschutz; die Übermittlung erfolgt gestützt auf die vertraglichen Garantien von
          Anthropic. Wer das nicht möchte, erfasst die Resultate von Hand – das Foto ist freiwillig.
        - Die **Technische Kommission** und die **Club-Admins** der Vereine sehen die Daten, die sie für ihre
          Aufgabe brauchen.

        Wir verkaufen keine Daten und geben sie nicht für Werbung weiter.

        ## Wie lange wir Daten aufbewahren

        - Resultate, Tabellen und Ranglisten bleiben als Archiv der Meisterschaft dauerhaft erhalten.
        - Kontaktangaben bewahren wir auf, solange die Person in einem Verein gemeldet ist oder eine Funktion
          hat; danach löschen wir sie auf Anfrage.
        - Benutzerkonten bestehen, bis sie aufgehoben werden.
        - Matchblatt-Fotos bleiben beim Spiel oder bei der Turniergruppe gespeichert.
        - Sicherungskopien werden nach höchstens 24 Monaten gelöscht; gelöschte Daten können bis dahin noch
          in einer Sicherungskopie enthalten sein.

        ## Deine Rechte

        Du kannst Auskunft über deine Daten verlangen und unrichtige Daten berichtigen lassen. Du kannst
        verlangen, dass wir Daten löschen, soweit wir sie nicht für den Spielbetrieb und die
        Nachvollziehbarkeit der Resultate brauchen. Wende dich dafür an die Adresse unter
        [Kontakt & Impressum](/contact). Du hast zudem das Recht, dich beim Eidgenössischen Datenschutz- und
        Öffentlichkeitsbeauftragten (EDÖB) zu beschweren.

        ## Änderungen

        Wir passen diese Datenschutzerklärung an, wenn sich die Website oder die Bearbeitung ändert. Es gilt
        die hier veröffentlichte Fassung.
        MARKDOWN;

    public static function for(ContentKey $key): ?string
    {
        return match ($key) {
            ContentKey::Privacy => self::PRIVACY,
            ContentKey::Home, ContentKey::Contact => null,
        };
    }
}
