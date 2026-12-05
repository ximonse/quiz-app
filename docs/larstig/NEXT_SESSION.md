# Nästa etapp · verifiera och förbereda pilot

Den aktiva etappen är **etapp 5 – acceptans och pilotgrind** i [utvecklingsplanen](IMPLEMENTATION_PLAN.md). Etapp 1–4 är genomförda. [Status](STATUS.md) visar vilken kod som har driftsatts och vilka kontroller som återstår.

## 1. Kör ett sammanhängande lärar- och elevprov

Använd **Från känsel till rörelse** som förslag på lektionsinnehåll i ett separat syntetiskt provutkast. Öppna det från **Innehåll**, ändra ett lektionsmål och en fråga, byt moment och spara. Förhandsgranska den sparade revisionen. Hoppa mellan moment, välj **Slutför** vid avslutet, publicera provutkastet och dela ut det till en syntetisk mottagare. Öppna lärstigen från **Mina uppgifter** och kontrollera att rätt mottagare och status visas i klassuppföljningen.

Kör elevflödet på en fysisk iPad med Safari i liggande läge. Prova att hitta målet och nästa handling, läsa texten intill frågan, besvara bildvals- och ordningsfrågor, prova en Peka ut på bilden-fråga, göra omförsök och återuppta efter ny inloggning. Kontrollera hörbart ljud med uppläsning på, både vid första långtrycket och efter ett vanligt tryck. Prova ett tillgängligt filmklipp och använd **Ritning i två vyer** för kompletterande prov av arbetslistor. Dokumentera version, enhet, utfall och eventuella hinder per moment enligt [testplanen](TEST_PLAN.md).

## 2. Bekräfta driftförutsättningarna

För `d837017` slutfördes verifiering och SFTP-leverans i [GitHub Actions 47485748526](https://github.com/ximonse/quiz-app/actions/runs/47485748526). Bekräfta vilken version och lagringskonfiguration den avsedda miljön använder. Kontrollera att Lärstig är aktiverat där och verifiera det inloggade flödet. Verifiera beständig läsning och skrivning från PHP, HTTP-spärr för databasen och sidofilerna om katalogen ligger under webbroten, samt återläsning av en konsekvent SQLite-kopia i separat miljö. Bekräfta backupansvar och mät svarstid och sparutfall för minst pilotens samtidiga klass med syntetiska konton på webbhotellet. Följ [driftguiden](../development.md) för lagringsalternativ och återställning.

## 3. Fatta ett separat beslut om elevpilot

Välj ett avgränsat pass och en lektion med granskade resurser. Bestäm klass, vilken iPad-miljö som används och vad läraren ska observera. Följ upp om eleverna hittar nästa handling, använder stödet och kan visa förståelse i slutuppgiften. Använd pilotutfallet för att prioritera [roadmapen](ROADMAP.md).
