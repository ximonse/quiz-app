# Lärstigs roadmap

- **0.0 · Förberedelse.** Arkitekturgranskning, vision, testplan, schema, exempel och överlämning. Se [status](STATUS.md).
- **1.0 · Fungerande lärstig.** Beställt mål enligt [v1-kraven](V1_SPEC.md). Samma frågeinteraktion som Quiz, fokusläge, grundblock, sparad position, repetition, MCP-utkast och lärarpublicering.
- **1.1 · Anpassningsbar lärstig.** Framtida mål: stödprofiler, fler visnings- och navigationslägen, en fråga i taget där det passar, informationsmängd, hjälp och ledtrådar, språk, typografi, textstorlek och radavstånd, pauser, talsyntesinställningar, varierad tillgång till undervisningsmaterial, tidpunkt för feedback, poängvisning och individuella progressions- och repetitionskrav.
- **1.2 · Lärarens lärstig.** Framtida mål: formativ översikt över läsning, praktik, repetition, återkommande fel och genomförande. Återanvändbara moment, mallar, reflektion, metakognitiva frågor, exit tickets, kontrollpunkter och lärarverifiering. Överväg visuell editor först vid belagt behov. Bild- och textinlämning samt realtidsöversikt kräver egna beslut om pedagogik och data.
- **2.0 · Adaptiv lärstig.** Möjliga mål: kunskapsaspekter, kunskapskartor, alternativa frågevarianter, variationsteoretiska mönster, fördröjd och tvärgående repetition, adaptiva lärvägar och villkorade förgreningar. Utred integration med externa simuleringar och egna appar, interaktiva undersökningar och alternativa lärandespår.

## Gemensamt hyllplan för Quiz och Lärstig

Beställt av Simon 2026-12-09, se [D20 och D21](../DECISIONS.md). Går på tvären genom etapperna ovan: livscykel, etiketter, mottagare och uppföljning ska vara desamma oavsett innehållstyp, och byggas en gång. Lärstig kräver elevinloggning; gästlänken stannar hos Quiz.

- **A · Livscykel och mottagare.** Avpublicera, arkivera och återställ även för quiz, med inaktivt innehåll samlat under "Tidigare quiz" hos eleven. Taggar och filtrering för lärstig. Tvärgrupper som mottagare för lärstig. Ta tillbaka en utdelning, kallad Avsluta, som gör innehållet inaktivt utan att radera historiken; repetitionsfrågor från ett avslutat quiz fortsätter fungera. Massmarkering för radera, publicera, arkivera och tagga på båda typerna. Genomfört: massmarkering i biblioteket (D19), quizets livscykel med avpublicera, arkivera och återställ (D19), Avsluta och Återuppta en utdelning med massmarkering i klassvyn och i Utdelat och resultat (D22), elevens Tidigare uppgifter för avslutat och arkiverat (D22), och repetitionsräkningen som nu använder samma filtrering som `play/review.php`. Återstår i A: taggar och filtrering för lärstig, och tvärgrupper som mottagare för lärstig.
- **B · Tidsspärr och statistik.** Tidsspärr för lärstig, byggd på quizets `time_lock`. Statistik med snitt och svåraste frågor för alla, per klass, per grupp och per elev, lika för båda typerna.
- **C · Bryggan.** Flashcards ur en lärstigs frågor. Skapa en lärstig från ett befintligt quiz. En quizbetonad lärstigsmall med ett enda frågemoment.

Inbyggd AI-chatt, automatiserad pedagogisk bedömning, drag-och-släpp-editor och direkt AI-generering genom ett nytt komplext gränssnitt ligger utanför v1 och saknar beslutad etapp. Framtida funktioner kräver ett eget uppdrag.
