# Webshop – Plan und Entscheidungen

Stand: 26.11.2026. `docs/` ist die Kundenhilfe (vom Core als Hilfe angezeigt) –
Planung gehört hierher nach `docs-intern/`.

## Worum es geht

Geschlossene Vorbestell-Shops ("Aktionen") mit Lieferzeiten. Erster Kunde ist die
CULINARIA: Aussteller der HERA Hochzeitsmesse bestellen Essen und Getränke an
ihren Stand. Das Modul ist nicht HERA-spezifisch; weitere Shops (z. B. Venture
OLIVIA) sollen es ebenso nutzen.

## Entscheidungen

| Thema | Entscheidung | Wann / wer |
|---|---|---|
| Verhältnis zu PausePlus | Völlig losgelöst – keine Composer- oder Code-Abhängigkeit in irgendeine Richtung. PausePlus-Code dient nur als Vorlage. Daten (z. B. Allergen-Legende) werden bei Bedarf per MCP kopiert. | 24.11.2026, Christian |
| Rechnungen | Nicht selbst erzeugen, sondern über platforms-integrations: **Lexware und Easybill**. Für die HERA vorerst Kaufbeleg (Kleinbetragsrechnung bis 250 €), Bestellungen darüber markiert die Buchhaltung von Hand ab. Anbindung nach der HERA. | 24./26.11.2026 |
| Zugangscodes | Ein Modell für Sammel- und Einzelcodes. HERA: **ein Sammelcode** (z. B. HERA2027) – der Veranstalter darf keine E-Mails weitergeben. | 26.11.2026, CULINARIA |
| Stände | Liste mit Firma + Standnummer (ohne Kontaktdaten) vom Veranstalter; Aussteller wählen ihren Stand, Freitext als Ausweg. | 26.11.2026 |
| Lieferzeiten | Mehrere je Bestellung; Aktionen ein- oder mehrtägig (Slot trägt das Datum). HERA: 12/13/14 Uhr, keine Obergrenze. | 24./26.11.2026 |
| Bestellschluss | Fest oder relativ zum ersten Aktionstag, minutengenau einschließlich. Ohne Angabe: Beginn des ersten Aktionstags. HERA: 25.01.2027 23:59. | 26.11.2026 |
| Storno durch Kunden | Schalter je Aktion (aus / bis Bestellschluss). HERA: **aus** (Anna will keinen; Hanna fände bis Bestellschluss gut). Backoffice kann immer stornieren. | 26.11.2026 |
| Pfand | Im Preis enthalten, kein eigenes Feld. | 26.11.2026, CULINARIA |
| Rabattcodes | Nicht für die HERA. | 26.11.2026, CULINARIA |
| Frontend | Eigenes Repo nach Muster `pauseplus-culinaria`, Domain **webshop.culinaria-wuppertal.de**. | 24.11.2026 |
| Geld | In Cent gespeichert; Eingaben in Euro ("3,50"). | Plan |

## HERA 2027 – Termine

- Einladungen an Aussteller ab **11.01.2027** → Shop live spätestens Fr 08.01.
- Bestellschluss **Mo 25.01.2027, 23:59**
- Messe **So 31.01.2027**
- Artikelliste von Anna: bis 18.12.2026, spätestens 04.01.2027 (Vorlage verschickt)

## Etappen

1. **Datenmodell, Pflege, MCP-Werkzeuge** – Aktionen, Lieferzeiten, Kategorien,
   Produkte (Sorten, Kennzeichnung), Sortiment je Aktion, Zugangscodes, Stände.
   *Stand 26.11.: Modelle, Dienste, 31 Werkzeuge, 22 Tests fertig.*
   *Stand 27.11.: Pflegeoberfläche gebaut – Neue Aktion, Einrichtung (Status, Stammdaten,
   Lieferzeiten, Sortiment, Codes, Stände), Artikel, Einstellungen. Schreibt über die
   Werkzeuge (`NutztWerkzeuge`), damit dieselben Regeln gelten wie per MCP. Nicht
   gebaut: Kategorien umsortieren/umbenennen und Allergen-/Zusatzstoff-Liste pflegen
   (beides per MCP). Noch nicht im Browser gesehen.*
2. **Gast-API, Checkout, Mollie, Bestätigungsmail, Kaufbeleg** (bis 18.12.)
   Bestellung → Lieferungen je Slot → Positionen mit eingefrorenem Preis.
   Nummernkreis für Bestellnummern, gespeicherte Summen, paid_at mit Zeitzone.
   *Stand 26.11.: fertig, 53 Tests. Gast-API `/api/webshop/guest/*` (shops, unlock, orders),
   Webhook `/api/webshop/payment/webhook`, Beleg `/webshop/beleg/{uuid}` (signiert),
   Werkzeuge `webshop.orders.GET`, `webshop.order.GET`, `webshop.settings.GET/PUT`.
   Offen: Kunden-Storno (für die HERA aus) und Erstattung → Etappe 4.*
3. **Gast-Frontend** auf webshop.culinaria-wuppertal.de (bis 23.12.)
4. **Betrieb**: Bestellübersicht (Filter Slot/Stand/Status), Produktionsliste
   (Artikel × Slot), Lieferliste (je Slot nach Stand, Druck/CSV), CSV-Export,
   Storno/Erstattung im Backoffice (bis 25.01.)
   *Stand 27.11.: Dienste, Werkzeuge und Oberfläche gebaut, 68 Tests; Oberfläche noch
   nicht im Browser gesehen (demo-Einbau wartet auf den Repo-Zugriff von Forge).
   Storno/Erstattung (`OrderCanceller`, Tabelle `webshop_refunds`), externe Erstattung
   und Rückbuchung aus Mollie, Zahlung nach Storno → automatische Erstattung,
   Kunden-Storno `POST /guest/orders/{uuid}/cancel` (mit E-Mail), Seite
   `/webshop/aktionen/{id}` mit Bestellungen/Produktion/Lieferliste, Druck, CSV.
   Werkzeuge `webshop.order.cancel.POST`, `webshop.order.refund.POST`,
   `webshop.production.GET`, `webshop.deliveries.GET`. Teilerstattung einzelner
   Positionen bewusst nicht (dann stünde eine bezahlte Bestellung mit fehlendem Geld
   auf der Lieferliste).*
5. **Nach der HERA**: Lexware/Easybill, Einladungsmails für Einzelcodes,
   Rabattcodes, weitere Sprachen, DATEV.

## Einrichtung einer Instanz (Etappe 2)

- `.env` der Office-App: `WEBSHOP_GUEST_TEAM_ID` (Team der CULINARIA), optional
  `WEBSHOP_MOLLIE_KEY` (nur Demo), `WEBSHOP_WITHOUT_PAYMENT=true` (nur Demo).
- `webshop.settings.PUT`: Mollie-Schlüssel + `mollie_enabled`, `frontend_url`
  (https://webshop.culinaria-wuppertal.de), `mail_channel_id` (CRM-Kanal Postmark),
  `issuer` (Name + Anschrift sind Pflicht für den Kaufbeleg), ggf. `order_number_prefix`.
- Frontend: Passport-Token wie bei PausePlus; Rücksprung nach Mollie auf
  `{frontend_url}/bestellung/{uuid}` (oder eigene `return_url` auf derselben Domain).

## Fallen aus PausePlus, die hier von Anfang an vermieden werden

- Team immer aus dem Kontext/der Config, nie "alle Teams ohne Parameter".
- Keine Aktion ohne Bestellschluss (siehe oben).
- Summen speichern statt zur Laufzeit rechnen; Erstattungen als eigene Bewegung
  (Teilerstattung im DATEV-Export war in PausePlus falsch).
- Mail- und Belegtexte übersetzbar anlegen.

## Rechnungsanbindung (Etappe 5) – technische Notiz

Die Integrations-Dienste (`LexwareApiService::createInvoice`, `EasybillApiService::createDocument`
…) erwarten einen `User`, weil Verbindungen Personen gehören und mit Teams
geteilt werden. Der Mollie-Webhook hat keinen User → in den Webshop-Settings die
Verbindung wählen und über ihren Besitzer aufrufen. Modul `integrations` ist bei
der CULINARIA installiert, für Team 2 aber gesperrt (Stand 24.11.2026).
