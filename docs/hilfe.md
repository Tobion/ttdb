# Hilfe

Diese App ist der Resultatdienst des Firmensport-Tischtennis (SFFS): Spielpläne, Resultate und Tabellen der
Meisterschaft, der Cup, das Ranglistenturnier, Spieler mit Elo und Klassierung und die Vereine – auf dem Handy
wie am Computer. Captains und Spieler erfassen hier ihre Resultate, Club-Admins melden Spieler und Mannschaften
an, die Technische Kommission (TK) organisiert die Saison.

Entwickelt wird die App von Tobias Schultze. Der **Quellcode ist öffentlich einsehbar** auf
[GitHub](https://github.com/tobion/ttdb). Dort können alle nachvollziehen, wie sie funktioniert, Fehler melden
und Verbesserungen vorschlagen.

## Anleitungen

- [Resultate erfassen](resultate-anleitung.md) – für Captains und Spieler: Spielberichte der Meisterschaft und
  des Cups, live am Tisch auch ohne Internet, aus einem Foto des Matchblatts und zu mehreren gleichzeitig in den
  Gruppen des Ranglistenturniers.
- [Anleitung für Club-Admins](club-admin-anleitung.md) – Spieler, Mannschaften, Turnieranmeldungen,
  Spiellokale und Vereinsangaben.
- [Anleitung für die TK](tk-anleitung.md) – eine Saison von der Vorbereitung über Spielplan, Cup und
  Ranglistenturnier bis zu Korrekturen.
- [Kalender abonnieren](kalender.md) – die Spiele der eigenen Mannschaft oder des Vereins im Kalender auf dem
  Handy, in Outlook, Google oder Apple Kalender, mit Verschiebungen und Resultaten.
- [So funktioniert der Elo](https://matchblatt.online/help/elo) – wie die Spielstärke berechnet wird und wie sie die
  Klassierung bestimmt.

## Was die App kann

- **Meisterschaft**: Spielplan, Resultate und Tabellen jeder Gruppe, Spielberichte mit allen Sätzen, pro
  Mannschaft die Einsätze der Stamm- und Ersatzspieler.
- **Cup**: das Tableau mit allen Runden und Resultaten – für beliebig viele Mannschaften und damit beliebig viele
  Runden, mit Freilosen für die Gesetzten.
- **Ranglistenturnier**: Runden, Gruppen und Tabellen, die Punkte pro Runde und die Gesamtrangliste; das
  Matchblatt jeder Gruppe zum Drucken mit QR-Code.
- **Spieler**: Bilanz der Saison mit allen Spielen, Elo und Klassierung, die Karriere über alle Saisons und die
  [Elo-Rangliste](https://matchblatt.online/players).
- **Vereine**: Mannschaften, Spiellokale und die Geschichte des Vereins über alle Saisons.
- **Alle Saisons an einem Ort**: Die Wettbewerbe der Region Zürich seit 2006/07 und der Region Bern seit 2013/14
  sind aus dem bisherigen Resultatdienst ([zuerich.ttdb.ch](https://www.zuerich.ttdb.ch/)) übernommen – in einer
  einzigen Datenbank über alle Regionen und Saisons, mit einer Suche nach Spielern und Vereinen.
- **Kalender** zum Abonnieren für Vereine und Mannschaften: Verschiebungen und Resultate erscheinen automatisch.
- **Resultate erfassen** direkt am Tisch, auch ohne Internet, aus einem Foto des Matchblatts oder zu mehreren
  gleichzeitig – mit den Punkten jedes Satzes (z. B. 11:5, 9:11, …) oder nur mit dem Satzresultat (z. B. 3:1).
- **Vereinsverwaltung**: Spieler und Mannschaften online anmelden, Spieler fürs Ranglistenturnier anmelden,
  Spiellokale pflegen.
- **Spielpläne und Auslosungen auf Knopfdruck** – die TK prüft und passt an, bevor sie veröffentlicht:
  - **Meisterschaft**: Hin- und Rückrunde jeder Gruppe mit Terminen am Spieltag und zur Anfangszeit des
    Spiellokals, gleichmässig über die Saison verteilt, ohne Feiertage, Ferien und andere Sperrdaten. Ein
    Spiellokal erhält nicht mehr Spiele pro Abend, als dort gleichzeitig möglich sind. Mannschaften desselben
    Vereins spielen in der ersten Runde gegeneinander, die Spitzenspiele nach Setzliste (1–2, 3–4, …) in der
    letzten. Heim- und Auswärtsspiele sind ausgeglichen.
  - **Cup**: das Tableau nach Setzliste (Summe der Klassierungen) mit Freilosen für die Besten; die schwächere
    Mannschaft hat Heimrecht. Die Sieger rücken mit jedem Resultat automatisch in die nächste Runde vor.
  - **Ranglistenturnier**: ausgeglichene Gruppen pro Runde – in der ersten nach Klassierung, danach nach den
    bisherigen Punkten –, möglichst ohne Spieler desselben Vereins und ohne Gegner aus früheren Runden in
    derselben Gruppe. Die Reihenfolge der Spiele: Spieler desselben Vereins zuerst, die Stärksten gegeneinander
    zum Schluss, möglichst niemand zweimal hintereinander.
- **Administration der TK**: Erinnerungen an fehlende Resultate, Übersicht der überfälligen Spielberichte,
  Protokoll aller Änderungen.
- Anmelden **ohne Passwort** mit einem Link per E-Mail.

## Was sie anders macht als click-tt

- **Gemacht für den Firmensport**: Sie bildet das Wettspielreglement des SFFS ab – Dreier-Mannschaften, Cup mit
  Zweier-Mannschaften, Ranglistenturnier mit Gruppen und Punkten pro Runde, die eigenen Klassierungen – und lässt
  sich einfach an andere Regeln und Abläufe anpassen.
- **Resultat aus dem Foto**: Das fotografierte Matchblatt wird gelesen und der Spielbericht ausgefüllt – kein
  Abtippen mehr.
- **Erfassen am Tisch ohne Datenverlust**: Jede Eingabe bleibt auf dem Gerät gespeichert, auch ohne Empfang in
  der Halle, nach einem Neuladen oder wenn der Browser geschlossen wird.
- **Gemeinsam erfassen**: In den Gruppen des Ranglistenturniers können mehrere Spieler ihre Resultate
  gleichzeitig auf dem eigenen Handy eintragen, ohne sich gegenseitig zu überschreiben – müssen aber nicht: Eine
  Person kann auch alles allein erfassen.
- **Elo für alle Spiele, sofort aktuell**: Der Elo wird **mit jedem gespeicherten Resultat** neu berechnet – nicht
  einmal im Monat wie bei click-tt. Rückwirkend berechnet ist er für alle Spiele seit Beginn der Aufzeichnungen.
- **Statistiken über die ganze Karriere**: der Elo-Verlauf über alle Saisons als Grafik, die Klassierungen jeder
  Saison, Elo-Höchstwert, bester Sieg und bitterste Niederlage, längste Siegesserie, Comebacks,
  Entscheidungssätze, häufigster Partner, Lieblings- und Angstgegner – und für die Vereine ihre Titel und
  Mannschaften über alle Saisons.
- **Einfach**: für das Handy gemacht, ohne Passwort, mit hellem und dunklem Design.
- **Datenschutz**: Telefonnummern, E-Mail-Adressen und Adressen von Captains, Club-Admins und TK sehen nur
  angemeldete Personen – öffentlich sind nur Namen und Funktionen.
- **Offen für Vorschläge**: Der Quellcode ist öffentlich einsehbar. So können alle auf GitHub neue Funktionen
  oder Anpassungen vorschlagen – oder direkt als Änderung einreichen. Gehostet in der Schweiz.

## Dank

Herzlichen Dank an Günter Freudig, der den bisherigen Resultatdienst jahrzehntelang betreut hat.
