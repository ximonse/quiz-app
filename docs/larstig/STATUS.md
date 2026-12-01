# Lärstig · status

**2026-12-01 · Etapp 2 och 3 genomförda lokalt.** En lärare kan importera ett JSON-utkast, prova det i elevvyn och publicera granskad revision. Inloggade elever hos läraren kan öppna länken och återuppta samma version efter ny inloggning.

- Elevvyn följer den grafiska profilen i arbetskopians docs/ui-forslag/larstig-design. Den stöder introduktion, text, fact-flerval, materialchecklista, bild, extern film, praktiskt arbete och tydligt avslut. Tidigare steg kan återbesökas med en väg tillbaka till sparad position. Material sparas vid ändring, film och praktik kvitteras av eleven.
- Felsvar kan repeteras direkt två till tre gånger, både under arbetet och i slutrepetitionen. Därefter kan eleven fortsätta med frågan olöst. Två omförsök är standard. Försök lagras med ordningsnummer per fråga, fas och om eleven öppnade undervisningsstödet i den aktuella vyn före svaret. Slutrepetition och praktiska markeringar har egna tillstånd.
- SQLite kräver PDO_SQLITE och en redan skapad beständig katalog utanför webbrot, konfigurerad med LARSTIG_DATA_DIR. Lokal CLI laddade den medföljande Windows-drivern i testprocessen. Produktionens stöd är ännu okänt.
- Dedikerat Chromium-prov verifierade två elevsessioner, återupptagning efter ny inloggning, idempotens, konflikt, ägarskap, förhandsgranskning och återläsning av en SQLite-kopia. Samma prov täcker material, bild, film i ny flik, praktiska markeringar och begränsade omförsök. Lokal mobilbild granskad. Fysiska enheter och produktion provades inte.
- [Utvecklingsplan](IMPLEMENTATION_PLAN.md), [testplan](TEST_PLAN.md) och [författarguide](AUTHORING_GUIDE.md). Det fullständiga hävarmsexemplet har en sorteringsfråga och innehåller resursplatshållare. Syntetiska prov använder fact-frågor och kontrollerade testresurser.
