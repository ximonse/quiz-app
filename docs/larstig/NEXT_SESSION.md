# Nästa steg för Lärstig

Simon har provat Lärstig en gång med en elev och det gick bra. Problemet han möter när han skapar lärstigar är hur AI:n utformar dem. [Status](STATUS.md) beskriver elevprovet och den tekniska verifieringen.

## Börja med AI:ns utkast

Proceduren med lärandekontrakt och kall läsare finns (D27). Nästa steg är att använda den skarpt: låt AI:n bygga nästa lärstig Simon behöver enligt lärstigsrutinen, med kontrakt före elevtext, egenkontroll och erbjuden kall läsning. Jämför sedan kontraktet, läsarens rekonstruktion och Simons egen granskning. Det som fortfarande slinker igenom blir nya mönster i skillens egenkontroll, och det som går att upptäcka mekaniskt blir underlag för varningarna i [roadmapens punkt I](ROADMAP.md#från-lärarcoachens-genomgång-2026-12-12). När elevsvar finns: pröva om kontraktets hypotes om det avgörande höll.

## Appförbättringar från genomgången

[Etapp 6 i utvecklingsplanen](IMPLEMENTATION_PLAN.md#etapp-6--från-lärarcoachens-genomgång) ordnar roadmapens punkter D–J i sex delsteg. 6.1, 6.2 och 6.4 är byggda och provade. 6.3 och 6.5 är byggda. Av 6.6 är verktygen klara: varning för saknat kontrakt, utfall per fråga via Data-nyckeln och skillens steg för att pröva hypotesen. Kvar är ett verkligt elevprov där hypotesen märks som belagd eller förkastad.

## Tekniska prov för bredare användning

### Sammanhängande lärar- och elevflöde

Använd **Från känsel till rörelse** som förslag på lektionsinnehåll i ett separat syntetiskt provutkast. Öppna det från **Innehåll**, ändra ett lektionsmål och en fråga, byt moment och spara. Förhandsgranska den sparade revisionen. Hoppa mellan moment, välj **Slutför** vid avslutet, publicera provutkastet och dela ut det till en syntetisk mottagare. Öppna lärstigen från **Mina uppgifter** och kontrollera att rätt mottagare och status visas i klassuppföljningen.

Kör elevflödet på en fysisk iPad med Safari i liggande läge. Prova att hitta målet och nästa handling, läsa texten intill frågan, besvara bildvals- och ordningsfrågor, prova en Peka ut på bilden-fråga, göra omförsök och återuppta efter ny inloggning. Kontrollera hörbart ljud med uppläsning på, både vid första långtrycket och efter ett vanligt tryck. Prova ett tillgängligt filmklipp och använd **Ritning i två vyer** för kompletterande prov av arbetslistor. Dokumentera version, enhet, utfall och eventuella hinder per moment enligt [testplanen](TEST_PLAN.md).

### Driftförutsättningar

För `d837017` slutfördes verifiering och SFTP-leverans i [GitHub Actions 47485748526](https://github.com/ximonse/quiz-app/actions/runs/47485748526). Bekräfta vilken version och lagringskonfiguration den avsedda miljön använder. Kontrollera att Lärstig är aktiverat där och verifiera det inloggade flödet. Verifiera beständig läsning och skrivning från PHP, HTTP-spärr för databasen och sidofilerna om katalogen ligger under webbroten, samt återläsning av en konsekvent SQLite-kopia i separat miljö. Bekräfta backupansvar och mät svarstid och sparutfall vid planerad klassbelastning med syntetiska konton på webbhotellet. Följ [driftguiden](../development.md) för lagringsalternativ och återställning.

Ett eventuellt klassprov bestäms separat.
