---
title: Bestellungen, Produktion, Lieferliste
order: 2
---

# Bestellungen, Produktion, Lieferliste

Alle drei Ansichten finden sich, wenn man auf der Startseite des Webshops eine Aktion anklickt.

---

## Bestellungen

Oben stehen vier Zahlen: **Bezahlt** (mit Umsatz), **Offen**, **Storniert** und **Rechnung nötig**.

- **Bezahlt** heißt: Mollie hat die Zahlung bestätigt. Nur diese Bestellungen werden geliefert.
- **Offen** heißt: Der Kunde ist gerade beim Bezahlen oder hat abgebrochen. Bricht er ab oder läuft die Zahlung ab, wird die Bestellung von selbst storniert.
- **Rechnung nötig**: Bis 250 € gilt der Kaufbeleg als Rechnung (Kleinbetragsrechnung). Darüber braucht der Kunde eine Rechnung mit seiner Firmenanschrift. Diese Bestellungen sind markiert und lassen sich mit „nur Rechnung nötig" herausfiltern.

Ein Klick auf eine Zeile öffnet die Bestellung mit allen Angaben, Positionen, Zahlung und Erstattungen. Bei bezahlten Bestellungen gibt es dort auch den Beleg als PDF.

### Stornieren

In der geöffneten Bestellung auf **Stornieren …** klicken. Der Grund ist freiwillig. Wer einen angibt, sollte ihn so formulieren, dass er in der Mail an den Kunden steht, und zwar in der Du-Form.

- Bei bezahlten Bestellungen ist **„Über Mollie erstatten"** angehakt. Erstattet wird nur, was noch offen ist. Wurde im Mollie-Dashboard schon ein Teil zurückgezahlt, geht nur der Rest zurück.
- Den Haken abwählen, wenn das Geld auf anderem Weg zurückgeht, zum Beispiel bar.
- Der Kunde bekommt eine Storno-Mail, in der steht, ob und wie viel erstattet wurde.

Klappt die Erstattung nicht (etwa weil Mollie sie ablehnt), bleibt die Bestellung trotzdem storniert. In der Bestellung erscheint dann der Knopf **Rest erstatten**, mit dem man es erneut versuchen kann.

### Erstattung im Mollie-Dashboard

Wird eine Zahlung direkt bei Mollie **vollständig** erstattet oder von der Bank zurückgebucht, storniert der Webshop die Bestellung von selbst und schreibt dem Kunden. Eine **teilweise** Erstattung wird nur festgehalten: Die Bestellung bleibt bezahlt und wird geliefert.

### Kunden stornieren selbst

Das ist je Aktion einstellbar und normalerweise aus. Ist es an, kann der Kunde bis zum Bestellschluss selbst stornieren und bekommt sein Geld automatisch zurück.

---

## Produktion

Eine Tabelle: Zeilen sind die Artikel (mit Sorte), Spalten die Lieferzeiten, ganz rechts die Gesamtmenge. Es zählen nur bezahlte Bestellungen. Die Reihenfolge folgt dem Sortiment der Aktion.

## Lieferliste

Je Lieferzeit ein Block mit allen Ständen, sortiert nach Standnummer (A2 vor A10). Zu jedem Stand stehen Firma, Ansprechpartner, Telefon, eine Anmerkung des Kunden und die Positionen. Über **Lieferzeit** lässt sich auf eine einzelne Lieferzeit beschränken.

Beim **Drucken** kommt jede Lieferzeit auf ein eigenes Blatt, mit einem Kästchen zum Abhaken je Stand.

## CSV

Jede Ansicht lässt sich über **CSV** herunterladen. Die Datei öffnet sich per Doppelklick richtig in Excel.

- **Bestellungen**: eine Zeile je Position, mit allen Bestellungen (auch offene und stornierte) und dem erstatteten Betrag.
- **Produktion** und **Lieferliste**: wie auf dem Bildschirm.
