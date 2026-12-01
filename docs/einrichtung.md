---
title: Aktion einrichten
order: 3
---

# Aktion einrichten

Eine neue Aktion legst du unter **Verwaltung → Aktionen** über **Neue Aktion** an: Name, erster (und ggf. letzter) Tag, Bestellschluss. Sie startet als **Entwurf** und ist für Kunden unsichtbar. Danach öffnet sich die **Einrichtung** – dorthin kommst du später mit einem Klick auf die Aktion in derselben Liste. Die eingegangenen Bestellungen stehen getrennt davon unter **Bestellungen**.

Vorher sollten die **Artikel** angelegt sein (siehe unten) und unter **Einstellungen** alles für Bezahlung, Mails und Beleg eingetragen sein.

---

## Status

| Status | Für Kunden |
|---|---|
| Entwurf | unsichtbar |
| Angekündigt | sichtbar, aber noch nicht bestellbar |
| Veröffentlicht | bestellbar bis zum Bestellschluss |
| Geschlossen | sichtbar, nimmt nichts mehr an |
| Archiviert | unsichtbar, nur noch zum Nachsehen |

**Veröffentlichen** geht erst, wenn es mindestens eine aktive Lieferzeit und ein aktives Produkt im Sortiment gibt. Was noch fehlt, steht unter dem Status. Löschen lässt sich nur ein Entwurf ohne Bestellungen.

## Stammdaten

Name, Tage, Bestellschluss und einige Regeln:

- **Bestellschluss** entweder als fester Zeitpunkt oder als „X Tage vor dem ersten Aktionstag um Uhrzeit“. Er gilt bis einschließlich der angegebenen Minute: 23:59 nimmt eine Bestellung um 23:59:40 noch an.
- **Stand bei der Bestellung**: nur aus der Standliste, nur als Freitext, oder aus der Liste mit Freitext als Ausweg.
- **Storno durch Kunden**: aus oder bis zum Bestellschluss.
- **Hinweis oben im Shop** erscheint auch in der Bestätigungsmail.

## Lieferzeiten

Uhrzeiten durch Komma getrennt eintragen, z. B. `12:00, 13:00, 14:00`. Bei mehrtägigen Aktionen lassen sich die Tage auswählen; ohne Auswahl entsteht jede Zeit an jedem Tag. Doppelte werden übersprungen. Optional eine Höchstzahl an Lieferungen je Zeit.

Eine Lieferzeit lässt sich **abschalten** (dann nicht mehr wählbar) oder löschen. Bestehende Bestellungen behalten ihre Lieferzeit in beiden Fällen.

## Sortiment

Alle Artikel stehen in der Liste. Den Haken bei **Im Shop** setzen, was die Aktion anbieten soll. Je Artikel optional:

- **Abweichender Preis** nur in dieser Aktion (leer = Preis des Artikels)
- **Höchstmenge** je Bestellung, über alle Lieferzeiten zusammen
- **Aktiv**: abgehakt = steht im Sortiment, ist aber gerade nicht bestellbar

Am Ende **Sortiment speichern**. Die Reihenfolge im Shop ist die Reihenfolge der Liste.

## Zugangscodes

- **Sammelcode**: ein fester Code für alle, beliebig oft nutzbar, z. B. `HERA2027`. Groß-/Kleinschreibung und Leerzeichen sind egal.
- **Einzelcodes**: eine Anzahl zufälliger Codes, die je einmal gelten.

Codes lassen sich **sperren**. Löschen geht nur bei Codes, die noch niemand benutzt hat.

## Stände

Stände in das Feld einfügen, eine Zeile je Stand: `Nummer; Firma; Bereich`. Direkt aus Excel kopierte Spalten gehen auch. Vorhandene Nummern werden aktualisiert, neue angelegt.

Mit **Liste ersetzen** werden Stände, die nicht mehr in der Liste stehen, abgeschaltet (nicht gelöscht, damit Bestellungen ihren Stand behalten).

---

## Artikel

Unter **Artikel** stehen alle Artikel des Teams, unabhängig von einer Aktion. Ein Klick öffnet den Artikel.

- **Preis** brutto, inklusive Pfand.
- **Kategorie**: eine neue wird beim Speichern angelegt.
- **Sorten**: eine je Zeile, mit `; 7,50` wenn der Preis abweicht, mit `; aus` zum Abschalten. Eine Sorte behält beim Ändern ihre Zuordnung zu bisherigen Bestellungen, solange der Name gleich bleibt.
- **Allergene und Zusatzstoffe** zum Anhaken.

Preisänderungen wirken nicht auf Bestellungen, die schon bezahlt sind.

## Einstellungen

Links stehen die Bereiche, ein roter Punkt zeigt, wo noch etwas fehlt. Gespeichert wird oben rechts, für alle Bereiche zusammen.

- **Shop**
  - **Adresse des Shops**: dorthin kommen Kunden nach dem Bezahlen zurück.
  - **Bestellseite mit diesem Team verbinden**: Erst dann zeigt die Bestellseite die Aktionen dieses Teams. Es kann immer nur ein Team verbunden sein.
- **Zahlung**
  - **Mollie**: einschalten, Test- oder Echtbetrieb, Schlüssel. Gespeicherte Schlüssel werden nie angezeigt; ein leeres Feld behält sie.
  - **Ohne Bezahlung testen**: Bestellungen gelten sofort als bezahlt. Nur zum Ausprobieren – sobald Mollie eingeschaltet ist und ein Schlüssel passt, wird wieder normal bezahlt.
- **Belege & Nummern**: Angaben auf dem Kaufbeleg (Name und Anschrift sind Pflicht), Kürzel der Bestellnummer, Rechnungsgrenze (Vorgabe 250 €).
- **Benachrichtigungen**: der E-Mail-Absender (Postmark-Kanal aus dem CRM). Ohne ihn gehen keine Mails raus.
- **Allergene & Zusatzstoffe** (unter „Speisen“): die Kürzel, die du an den Artikeln auswählen kannst. Beim ersten Öffnen wird die Standard-Legende übernommen; „Standard-Legende ergänzen“ holt fehlende Einträge nach, ohne deine zu ändern. Ein umbenanntes Kürzel bleibt an den Artikeln; ein gelöschtes verschwindet dort.
