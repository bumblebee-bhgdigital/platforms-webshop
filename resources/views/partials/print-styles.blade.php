{{-- Druckbild für Listen, die im Programm stehen und auf Papier sollen
     (Produktion, Lieferliste). Übernommen aus PausePlus, dort steht die
     ausführliche Begründung – kurz:

     - "visibility" statt "display: none": Der Druckbereich hängt tief im
       Gerüst; unsichtbare Vorfahren behalten sichtbaren Inhalt.
     - Feste Höhen und "overflow: hidden" aufheben, sonst endet der Ausdruck
       nach der ersten Seite.

     Verwendung: Druckbares in <div id="ws-print">, Nicht-Druckbares darin mit
     class="ws-no-print", Kopf nur für Papier mit class="ws-print-only". --}}
@once
    <style>
        @media print {
            html, body { height: auto !important; min-height: 0 !important; max-height: none !important; overflow: visible !important; background: #fff !important; }
            .h-full, .h-screen, .min-h-screen { height: auto !important; min-height: 0 !important; max-height: none !important; }
            body * { overflow: visible !important; visibility: hidden !important; }
            #ws-print, #ws-print * { visibility: visible !important; }
            .fixed, [style*="position:fixed"], [style*="position: fixed"] { display: none !important; }
            #ws-print { position: absolute !important; top: 0 !important; left: 0 !important; width: 100% !important; max-width: none !important; margin: 0 !important; padding: 12mm !important; }
            #ws-print > *:last-child { margin-bottom: 0 !important; }
            .ws-no-print, .ws-no-print * { display: none !important; }
            .ws-print-only { display: block !important; }
            /* Jede Lieferzeit auf ein eigenes Blatt – der Fahrer nimmt seins mit. */
            .ws-page-break { break-before: page; page-break-before: always; }
            .ws-page-break:first-of-type { break-before: auto; page-break-before: auto; }
            section, tr, li { break-inside: avoid; page-break-inside: avoid; }
            thead { display: table-header-group; }
            * { box-shadow: none !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
        .ws-print-only { display: none; }
        @page { margin: 0; }
    </style>
@endonce
