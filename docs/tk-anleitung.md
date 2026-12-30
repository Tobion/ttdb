# Anleitung für die Technische Kommission (TK)

Diese Anleitung führt durch eine Saison im Resultatdienst: von der Vorbereitung über Meisterschaft, Cup
und Ranglistenturnier bis zu Korrekturen. Die Begriffe in «Anführungszeichen» sind die Beschriftungen in
der Administration.

## Anmelden und Administration

![Übersicht der Administration](../assets/guide/admin-dashboard.png)

- Anmelden unter **«Anmelden»** (oben rechts) mit deiner E-Mail-Adresse: Du erhältst einen Link, der 15
  Minuten gültig ist und einmal verwendet werden kann. Danach bleibst du 60 Tage angemeldet.
- Als TK-Mitglied findest du im Kontomenü (oben rechts dein Vorname) **«Administration»**. Die **«Übersicht»** zeigt die aktuelle
  Saison, offene Spieleranmeldungen und die Kosten der Fotoerkennung.
- Jede Änderung wird mit Name und Zeitpunkt protokolliert. Was die Vereine selbst erfassen (Spieler,
  Mannschaften, Spiellokale), erledigen sie in der **Vereinsverwaltung** – als TK hast du dort Zugriff auf
  alle Vereine.

## Ablauf einer Saison im Überblick

| Wann (ungefähr) | Was | Abschnitt |
|---|---|---|
| Frühling | Neue Saison mit Fristen und Sperrdaten erfassen, Konten für neue Club-Admins | 1, 2 |
| bis Meldeschluss | Vereine melden Spieler und Mannschaften; TK bestätigt Anmeldungen und Klassierungen | 3 |
| Sommer | Meisterschaft: Kategorien, Gruppen, Mannschaften zuteilen, Spielplan generieren und veröffentlichen | 4 |
| Saisonbeginn | Neue Saison als aktuelle Saison setzen | 1 |
| während der Saison | Resultate kontrollieren, Verschiebungen, Forfaits, Korrekturen | 5 |
| Herbst | Cup auslosen und veröffentlichen; Ranglistenturnier: Anmeldungen, Runden auslosen | 6, 7 |
| bis 31. Januar | Nachmeldungen von Spielern | 3 |
| Saisonende | Nach dem Erfassen der neuen Saison **«Elo-Wertung abschliessen»** (berechnet die Klassierungen der neuen Saison) | 3 |

## 1. Saison vorbereiten

![Saisons mit Fristen und «Als aktuelle Saison setzen»](../assets/guide/admin-seasons.png)

**«Saisons» → «Saison erfassen»**

- **Startjahr**: z. B. 2027 für die Saison 2027/28; Beginn und Ende der Saison.
- **Meldeschluss**: Bis und mit diesem Tag melden die Vereine Spieler und Mannschaften an. Danach
  erfasst und ändert nur noch die TK Mannschaften.
- **Nachmeldeschluss**: Bis dahin können die Vereine noch Spieler nachmelden (WR Art. 27 Abs. 3: bis 31.
  Januar), Mannschaften nicht.
- **Ersatzeinsätze**: wie oft ein Spieler als Ersatz in einer Mannschaft spielen darf (WR Art. 12
  Abs. 5). Der Wert wird gespeichert, aber von der App nicht geprüft.

Die neue Saison wird **nicht automatisch aktuell**. Zu Saisonbeginn in der Saisonliste **«Als aktuelle
Saison setzen»** wählen – die öffentliche Website zeigt dann diese Saison an. Vorher können die Vereine
die neue Saison bereits in der Vereinsverwaltung auswählen und Spieler anmelden.

**«Sperrdaten»**: Tage ohne Meisterschaftsspiele (Feiertage, Ferien) mit Von, Bis und Grund. Der
Spielplangenerator berücksichtigt sie.

## 2. Vereine, Spiellokale und Konten

![Konten mit Rollen](../assets/guide/admin-accounts.png)

- **«Vereine»**: Name und **Kurzname** – der Kurzname bildet die Mannschaftsnamen («Swiss Life» →
  «Swiss Life 1»).
- **«Spiellokale»** pflegen die Vereine selbst (Adresse, Spieltag, Spielbeginn, Hallenzeiten,
  **Gleichzeitige Spiele**). Die Anzahl gleichzeitiger Spiele pro Abend nutzt der Spielplangenerator, damit
  ein Lokal nicht überbucht wird.
- **«Konten»** – für Spieler und Captains musst du keine erfassen: Ihr Konto entsteht, wenn sie sich das erste Mal mit
  ihrer Kontakt-E-Mail anmelden. Das können Spieler mit bestätigter Anmeldung und Captains einer Saison, die noch nicht zu
  Ende ist. Löschst du ein solches Konto, entsteht es bei der nächsten Anmeldung wieder, ohne Rollen. Erfassen musst du
  Konten für Club-Admins, TK-Mitglieder und andere Personen:
  - Person wählen (z. B. ein Spieler) oder neue Person mit Vor- und Nachname erfassen.
  - **E-Mail (Login)**: An diese Adresse gehen die Anmeldelinks. Jede E-Mail-Adresse kann nur bei einer Person
    erfasst sein; gehört sie schon jemandem, wähle diese Person. Sie ist unabhängig von der Kontakt-E-Mail der Person,
    an die Benachrichtigungen gehen: Änderst du die eine, bleibt die andere gleich. Weichen sie voneinander ab, zeigt
    die Liste der Konten auch die Kontakt-E-Mail.
  - **Club-Admin von**: Die Person verwaltet Spieler, Mannschaften und Spiellokale dieser Vereine.
  - **TK-Mitglied**: volle Administration.
  - Mit **«Anmeldelink senden»** erhält die Person sofort einen Link (praktisch für neue Club-Admins).

Spielberichte erfassen können die für die Saison gemeldeten **Spieler, die Captains und die Club-Admins der beiden
Vereine** – eine Rolle braucht es dafür nicht. Wer keine E-Mail-Adresse erfasst hat, kann sich nicht anmelden; die
Club-Admins können sie bei ihren Spielern eintragen.

## 3. Spieler, Anmeldungen und Klassierungen

![Spieleranmeldungen der Saison](../assets/guide/admin-registrations.png)

Die Club-Admins melden ihre Spieler pro Saison an (neue Spieler oder aus früheren Saisons übernommen).

- **«Anmeldungen»**: Neue Anmeldungen sind **offen**, bis die TK sie bestätigt. Einzeln mit
  **«Bestätigen»** oder mehrere auswählen und **«Ausgewählte bestätigen»**. Ein neuer Spieler ohne
  Lizenznummer erhält beim Bestätigen automatisch die nächste freie Nummer.
- **«Spieler»** → **«Klassierung ändern»**: Klassierung (höher = stärker), Saison und **Gültig ab**.
  Klassierungen, die ein Verein beim Anmelden eines neuen Spielers vorschlägt, sind **provisorisch**.
  Zum Bestätigen die Klassierung mit «Klassierung ändern» ohne Häkchen **«Provisorisch»** erfassen.
  Der **Klassierungsverlauf** ist beim Spieler sichtbar. Öffentlich wird bei jedem Spiel die
  Klassierung am Spieltag angezeigt. Mit dem Häkchen **«Elo-Wert zurücksetzen»** beginnt der Elo-Wert
  ab «Gültig ab» beim Startwert der neuen Klassierung – sonst läuft er weiter, und die nächste
  Saisonauswertung kann die Änderung wieder aufheben.

### Elo-Wert und Klassierungen

Jeder Spieler hat einen **Elo-Wert** wie bei Swiss Table Tennis. Er ändert sich nach jedem Spieltag mit
den Einzeln aller Wettbewerbe (Doppel, w.o. und annullierte Spiele zählen nicht) und wird bei jedem
gespeicherten Resultat automatisch nachgerechnet. Öffentlich ist er auf der Spielerseite mit Verlauf.

- **«Saisons»** → **«Elo-Bereiche»**: pro Klassierung (1 = D1 … 22 = A22) der tiefste Elo-Wert und
  der Startwert. Vorlage ist die STT-Tabelle der Herren; eine Saison ohne eigene Tabelle übernimmt die
  der letzten Saison mit Tabelle. Nur anpassen, wenn STT die Tabelle ändert.
- **«Saisons»** → **«Elo-Wertung abschliessen»** (nur bei der ältesten offenen Saison, die nächste
  Saison muss erfasst sein): friert die Elo-Werte ein und berechnet für jeden Spieler der Saison die
  Klassierung der nächsten Saison aus seinem Elo-Wert. Danach einzelne Klassierungen bei Bedarf von
  Hand ändern. Resultatkorrekturen einer abgeschlossenen Saison ändern die Elo-Werte nicht mehr.

## 4. Meisterschaft

1. **«Wettbewerbe» → «Wettbewerb erfassen»**: Art **Meisterschaft**, Saison, Name sowie die Daten von
   **Vorrunde** und **Rückrunde** (der Spielplangenerator verteilt die Spiele in diese Zeiträume).
2. **«Kategorien»**: z. B. «Kategorie A», «Kategorie B» mit **Reihenfolge** (stärkste zuerst).
3. **«Gruppen»**: pro Kategorie eine oder mehrere Gruppen (z. B. «Gruppe A1») mit dem **Regelwerk**
   (Firmensport oder STT) für die Tabelle.
4. **«Mannschaften»**: Die Vereine erfassen ihre Mannschaften mit Stammspielern, Spiellokal und Captain
   bis zum Meldeschluss. Captain kann dabei nur ein gemeldeter Spieler des Vereins sein; mit **«Bearbeiten»** kannst
   du auch eine andere Person einsetzen. Die TK teilt jede Mannschaft mit **«Bearbeiten»** einer **Kategorie** und **Gruppe**
   zu (Auf- und Abstieg nach der Schlusstabelle der Vorsaison, die öffentlich bei der Meisterschaft der
   Vorsaison steht). Ab der Zuteilung kann der Verein die Mannschaft nicht mehr ändern. Der Filter
   **«Verein»** hilft beim Kontrollieren (höchstens 2 Mannschaften eines Vereins pro Kategorie ausser in der
   untersten, WR Art. 11 Abs. 4).

   ![Mannschaften mit Kategorie und Gruppe](../assets/guide/admin-teams.png)
5. **Spielplan** – bei der Gruppe die Aktion **«Spielplan»**:
   - **Setzliste**: **«Nach Klassierung setzen»** (Summe der Klassierungen der Stammspieler) oder von Hand
     ändern und **«Setzliste speichern»**.
   - **«Spielplan generieren»**: Mannschaften desselben Vereins spielen zuerst gegeneinander, die
     Gesetzten (1–2, 3–4, …) am Schluss der Vorrunde; die Rückrunde folgt in derselben Reihenfolge mit
     getauschtem Heimrecht. Termine werden gleichmässig verteilt, unter Berücksichtigung von Spieltag
     und Kapazität der Spiellokale sowie der Sperrdaten.
   - Der **Entwurf** ist nur für die TK sichtbar. Probleme sind markiert (kein Datum, ausserhalb der
     Vor-/Rückrunde, Sperrdatum, Spiellokal voll, zweimal in 7 Tagen). Pro Spiel lassen sich Datum,
     Zeit und Spiellokal ändern oder **«Heim/Gast tauschen»**; erneutes Generieren ersetzt den Entwurf.
   - **«Veröffentlichen»**: Der Spielplan wird öffentlich (Website, Kalender der Vereine). Danach sind
     Änderungen nur noch pro Spiel möglich und werden als Verschiebung angezeigt.

   ![Spielplan-Entwurf einer Gruppe mit Setzliste und Runden](../assets/guide/admin-schedule.png)

## 5. Während der Saison: Resultate und Korrekturen

- **Spielberichte** erfasst ein Spieler, Captain oder Club-Admin der beiden Vereine auf der Spielseite
  (**«Resultat erfassen»**), auf Wunsch mit einem **Foto des Matchblatts**, aus dem die Angaben
  vorgeschlagen werden. Ist ein Resultat erfasst, kann **nur noch die TK** es ändern.
- **Korrigieren**: Auf der Spielseite **«Bearbeiten»** – den Spielbericht ändern und **«Spielbericht
  speichern»**.
- **«Spiel verwalten»** (Spielseite oder Liste **«Spiele»** in der Administration):
  - **Datum und Zeit** bzw. **Spiellokal** ändern – eine Datumsänderung erscheint öffentlich als
    Verschiebung («Verschoben vom …»). Zur Auswahl stehen alle aktiven Spiellokale, jene der beiden Vereine zuerst.
  - **Verschiebungen** vereinbaren die Mannschaften selbst (**«Verschiebung anfragen»** beim Spiel); alle Personen mit
    TK-Berechtigung erhalten danach eine E-Mail mit altem und neuem Termin. Die Frist von 14 Tagen (WR Art. 10) prüft
    die Website nicht. Änderst du den Termin selbst, endet eine offene Anfrage; eine E-Mail an die Mannschaften gibt es nicht.
  - **Status**: offen, verschoben, abgesagt (entfernen ein erfasstes Resultat) oder **Forfait** Heim,
    Gast oder beide (0:10, im Cup 0:5 gegen die fehlbare Mannschaft).
  - **Öffentliche Notiz**: wird beim Spiel angezeigt.

![Spiel verwalten: Datum, Spiellokal, Status und Notiz](../assets/guide/match-tk.png)
- **«Spiele»** in der Administration listet alle Begegnungen von Meisterschaft und Cup. Nützliche Filter:
  **«Resultat ausstehend»** (Spiele in der Vergangenheit ohne Resultat), **«Unbekannte Spieler»**
  (im Spielbericht als «Unbekannter Spieler» erfasst – den richtigen Spieler nachtragen),
  **«Foto des Spielberichts»** und **«Mannschaft (Heim oder Gast)»**. **«Verlauf»** zeigt, wer ein Spiel
  wann geändert hat (siehe «Häufige Fragen»).

![Liste der Spiele mit Filtern](../assets/guide/admin-matches.png)
- **Rückzug einer Mannschaft**: bei der Mannschaft **«Zurückgezogen am»** setzen. Alle ihre Spiele werden
  0:10 gegen sie gewertet und die Mannschaft am Schluss der Tabelle aufgeführt (WR Art. 13 Abs. 3).
- **Nachmeldungen** nach dem Nachmeldeschluss erfasst die TK in der Vereinsverwaltung des Vereins.

## 6. Cup

![Cup-Auslosung mit Setzliste und Tableau](../assets/guide/admin-cup-draw.png)

1. **«Wettbewerbe»**: Art **Cup** für die Saison; unter **Hinweise** z. B. das Datum des Finalabends
   (öffentlich auf der Cup-Seite).
2. **«Kategorien»**: z. B. Cup A und Cup B. Die Vereine melden ihre Cup-Mannschaften (2 Spieler, ohne
   Captain); die TK teilt sie unter **«Mannschaften»** einer Kategorie zu.
3. Bei der Kategorie die Aktion **«Auslosung»**:
   - **Setzliste**: **«Nach Klassierung setzen»** oder von Hand, dann **«Setzliste speichern»**.
   - **«Tableau erstellen»**: Der Entwurf ist nur für die TK sichtbar und kann neu erstellt werden;
     **«Heim/Gast tauschen»** pro Spiel.
   - **«Veröffentlichen»**: Der Cup wird öffentlich. Setzliste und Tableau sind dann fest; die Sieger
     rücken mit dem Spielbericht automatisch in die nächste Runde vor. Sobald eine Begegnung feststeht, erhalten
     die Spieler beider Mannschaften eine **E-Mail** (nicht für Halbfinal und Final, die du organisierst).
   - **«Runden spielen bis»** (freiwillig): ein Datum pro Runde, auch nach dem Veröffentlichen änderbar; am besten
     vorher setzen, damit es in der E-Mail steht. Es erscheint im Tableau und beim Spiel; spätere Termine sind möglich,
     die Mannschaften sehen einen Hinweis.
4. **Termine**: Die Mannschaften vereinbaren sie selbst und tragen sie beim Spiel ein. Dafür muss sich mindestens ein
   Spieler pro Mannschaft (oder der Club-Admin) anmelden können, also eine **E-Mail-Adresse** erfasst haben. Die Übersicht der Administration zeigt die **«Cupspiele
   ohne Termin»** und welche davon **überfällig** sind. Auch einen Termin, den du unter **«Spiel verwalten»** setzt (z. B. Finalabend), können die
   Mannschaften verschieben, wenn beide einverstanden sind.

## 7. Ranglistenturnier (RLT)

1. **«Wettbewerbe»**: Art **Turnier**, Wertung **SFFS Ranglistenturnier** und **Anmeldeschluss**.
2. **«Kategorien»** des Turniers mit **Klassierungsbereich** (z. B. Kategorie 1 ab 9, Kategorie 2
   von 5 bis 8, Kategorie 3 von 1 bis 4). Die Bereiche dürfen sich nicht überschneiden.
3. **«Turnierrunden»**: z. B. «1. Runde» bis «3. Runde» und «Finalrunde» mit Nummer und Woche. Die
   **letzte Runde ist der Final**.
4. **Anmeldungen**: Die Club-Admins melden ihre Spieler in der Vereinsverwaltung unter «Turniere» an.
   In **«Wettbewerbe»** beim Turnier die Aktion **«Anmeldungen»**:
   - Die Spieler werden nach ihrer Klassierung einer Kategorie zugeteilt. Die Seite zeigt die Verteilung
     der Klassierungen; Bereiche lassen sich anpassen und mit **«Kategorien nach Klassierung zuteilen»**
     neu verteilen.
   - Einzelne Spieler **«Zuteilen»** (von Hand, bleibt so) oder wieder **«nach Klassierung»**.
   - **Abmelden**: Solange ein Spieler in keiner veröffentlichten Runde spielt. Danach bleiben seine
     Resultate und Punkte; fehlt er in einer Runde, in der Gruppe **«entschuldigt»** setzen und ihn aus dem
     Entwurf der nächsten Runde entfernen.
   - Mit der ersten Auslosung werden die Kategorien fest.

   ![Anmeldungen zum Ranglistenturnier mit Verteilung der Klassierungen](../assets/guide/admin-tournament-entries.png)
5. **Auslosung** pro Runde und Kategorie: bei der Turnierrunde die Aktion **«Auslosung»**:
   - **«Gruppen vorschlagen»**: ausgewogene Gruppen von höchstens 6 Spielern nach Klassierung (1. Runde)
     bzw. Punkten bisher; Spieler desselben Vereins und frühere Gegner werden wenn möglich getrennt.
     Im **Final** sind es die 6 Besten der Rangliste – bei Gleichstand an der Grenze entscheidet das Los
     (die Spieler sind markiert und können der Finalgruppe zugeteilt werden).
   - Spieler **verschieben** oder **entfernen**, pro Gruppe **Name**, **Datum und Zeit**, **Spiellokal** und
     **Gruppenchef** setzen.
   - Sind weniger Spieler verfügbar als vorgeschlagen, eine Gruppe mit **«Gruppe löschen»** entfernen: Ihre
     Spieler stehen danach unter «Ohne Gruppe in dieser Runde» und können den anderen Gruppen zugeteilt werden;
     die übrigen Gruppen werden lückenlos neu nummeriert (1, 2, …), selbst gewählte Namen bleiben.
   - Die **Reihenfolge der Spiele** ergibt sich von selbst, in **Durchgängen**: In jedem Durchgang spielt
     jeder einmal (bei ungerader Zahl setzt einer aus), die Spiele eines Durchgangs können also gleichzeitig
     gespielt werden. Spiele zwischen Spielern desselben Vereins kommen in die ersten Durchgänge (bei drei
     Spielern eines Vereins eines pro Durchgang, die anderen spielen gleichzeitig), am Schluss die zwischen etwa
     gleich starken (…, 3. gegen 4., zuletzt 1. gegen 2.).
   - **«Veröffentlichen»**: Die Gruppen dieser Kategorie werden öffentlich und die Resultate können
     erfasst werden.

   ![Auslosung einer Turnierrunde mit Gruppen und Gruppenchef](../assets/guide/admin-tournament-draw.png)

   Solange noch Spiele fehlen, gibt es auf der Gruppenseite das **Matchblatt** als PDF zum Ausdrucken
   (**«Matchblatt drucken (PDF)»**) – mit allen Spielen in der richtigen Reihenfolge und einem QR-Code, der
   die Gruppenseite zum Erfassen der Resultate öffnet.
6. **Resultate**: Ein Spieler der Gruppe (in der Regel der Gruppenchef) oder ein Club-Admin erfasst die Spiele auf der
   Gruppenseite unter **«Resultate erfassen»** – oder mit **«Matchblatt fotografieren»**: Die Resultate werden
   aus dem Foto erkannt und eingetragen, müssen geprüft und gespeichert werden; das Foto bleibt bei der
   Gruppe (nur für angemeldete Benutzer sichtbar, die TK kann es löschen). Die TK korrigiert erfasste Spiele und setzt unter **«Gruppe verwalten»** den **Status**
   der Spieler: entschuldigt, disqualifiziert (mehr als 15 Minuten zu spät) oder Forfait – alle Spiele
   dieses Spielers in der Runde werden dann annulliert. Abmeldungen für einen Turnierabend gehen an die
   TK und wenn möglich auch an den Gruppenchef; die TK setzt dann «entschuldigt». Auf derselben Seite ändert sie **Name**, **Datum und Zeit**, **Spiellokal** und **Gruppenchef**.

   ![Resultate einer Turniergruppe erfassen](../assets/guide/tournament-results.png)
7. **Punkte und Rangliste**: Die Punkte einer Gruppe zählen, sobald alle Spiele erfasst sind. Die
   Rangliste pro Kategorie summiert die Punkte der Runden; die 6 Besten sind für den Final markiert,
   sobald alle regulären Runden gespielt sind.

## 8. Texte der Website

![Texte der Website](../assets/guide/admin-texts.png)

**«Texte»** – drei Texte in Markdown (Titel mit `##`, **fett** mit `**…**`, Aufzählungen mit `- `, Links
mit `[Text](https://…)`):

- **Startseite**: Mitteilungen über den Resultaten, z. B. Links zum Wettspielreglement und zu Formularen.
  Leer = nichts anzeigen.
- **Kontakt & Impressum**: wer wofür zuständig ist, sowie das Impressum (Name und Adresse des
  Veranstalters).
- **Datenschutz**: Die Seite zeigt eine Standard-Datenschutzerklärung, bis ein eigener Text gespeichert
  ist. Beim Bearbeiten ist sie vorausgefüllt – prüfen, ergänzen und speichern.

## Häufige Fragen

- **Der Anmeldelink kommt nicht an.** Spam-Ordner prüfen; die Adresse muss genau der Adresse des Kontos
  entsprechen, ohne Konto der Kontakt-E-Mail der Person. Ohne Konto muss zudem die Anmeldung als Spieler bestätigt sein. In **«Konten»** lässt sich der Link mit **«Anmeldelink senden»** erneut verschicken.
- **Ein Verein kann keine Mannschaft mehr ändern.** Nach dem Meldeschluss oder sobald die TK sie einer
  Kategorie oder Gruppe zugeteilt hat, ändert nur noch die TK (Vereinsverwaltung des Vereins).
- **Ein Spieler fehlt in der Auswahl des Spielberichts.** Er ist für diese Saison nicht beim Verein
  angemeldet: in der Vereinsverwaltung nachmelden (nach dem Nachmeldeschluss durch die TK). Im
  Spielbericht kann vorläufig «Unbekannter Spieler» gewählt werden.
- **Wer hat etwas geändert?** Unter dem Spielbericht stehen Erfasser und letzte Änderung durch die TK.
  Alle Änderungen zeigt **«Änderungsprotokoll»** in der Administration (Abschnitt «Vereine und Personen»):
  wann, was, von wem, mit **«Anzeigen»** Feld für Feld vorher und nachher. **«Verlauf»** bei einem Spiel,
  Spieler oder einer Anmeldung zeigt nur deren Änderungen – bei einem Spiel samt Partien, Sätzen und
  Aufstellung, bei einem Spieler samt Klassierungen und Anmeldungen. «System» sind Änderungen ohne
  Anmeldung, z. B. der Import der alten Saisons.
