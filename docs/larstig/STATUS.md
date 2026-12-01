# Lärstig · status

**2026-12-01 · Etapp 2 genomförd lokalt.** En lärare kan importera ett JSON-utkast med introduktion, text, fact-flerval och avslut, granska i elevvyn och publicera granskad revision. Inloggade elever hos läraren kan öppna länken, svara och återuppta samma version. Quiz använder den gemensamma flervalskomponenten från etapp 1.

- [V1-kraven](V1_SPEC.md) dokumenterar inloggning och två till tre direkta omförsök både under arbetet och i slutrepetitionen. Två är föreslaget standardvärde. I etapp 2 finns omförsök under arbetet. Utkast med fler blocktyper eller slutrepetition hör till etapp 3.
- SQLite kräver PDO_SQLITE och en redan skapad katalog utanför webbrot, konfigurerad med LARSTIG_DATA_DIR. Lokal CLI laddade den medföljande Windows-drivern i testprocessen. Produktionens stöd är ännu okänt.
- Dedikerat Chromium-prov verifierade två elevsessioner, återupptagning efter ny inloggning, nya och påbörjade versioner, idempotens, konflikt, ägarskap och isolerad förhandsgranskning. En konsistent SQLite-kopia kunde öppnas och valideras. Lokal mobilbild granskad mot den grafiska profilen i docs/ui-forslag/larstig-design. Fysiska enheter och produktion provades inte.
- [Arkitekturgranskning](../ARCHITECTURE_REVIEW.md), [vision](VISION.md), [schema](schema/larstig.schema.json) och [hävarmsexempel](examples/havarmen.json) hör till förberedelsen. [Utvecklingsplan](IMPLEMENTATION_PLAN.md) och [testplan](TEST_PLAN.md) styr vidare arbete.
