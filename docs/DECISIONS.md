# Beslutsregister

Datum för v0.0 · 2026-12-01.

| Beslut | Status | Bakgrund och konsekvens |
|---|---|---|
| D1 · JSON som innehållsformat och MCP som primär författaringång | Produktkrav från Simon | AI-agenter gör utkast. En full visuell editor skjuts upp. Förhandsgranskning och avsiktlig publicering krävs. |
| D2 · Håll första försök, senare försök och genomförande isär | Produktkrav från Simon | Formativ tolkning bygger på vilka villkor svaret gavs under. Självrapport och avslut visar genomförande. |
| D3 · Behåll PHP och befintlig frontend, extrahera frågekomponenter stegvis | Etapp 1 godkänd av Simon | En ramverksmigrering skulle öka regressionsytan. Första snittet är fact-flerval. |
| D4 · Oföränderliga publicerade snapshots och transaktionell elevprogression | Rekommendation för godkännande, databas villkorad | Levande referenser kan byta betydelse under arbete. Centrala JSON-filer är breda skrivgränser. PDO SQLite är förstaval under angivna driftvillkor, annars befintlig SQL. |
| D5 · Endast inloggade elever i piloten | Beslutat av Simon | Befintlig elevidentitet ger återupptagning och åtkomstkontroll. Anonym delning kräver separat beslut om historik och integritet. |
| D6 · Direkta omförsök och möjlighet att fortsätta olöst | Beslutat av Simon | Frågan kan upprepas direkt två till tre gånger, både i arbetet och i slutrepetitionen. Därefter kan eleven fortsätta med frågan olöst. Föreslagen standard i v1-kraven. |
| D7 · Tillåt den dedikerade webbspärrade SQLite-katalogen | Beslutat av Simon | På Apache får Lärstig använda appens data/larstig-private med en spärr för hela katalogen. Verifiera webbspärr och återläsning i avsedd driftmiljö före aktivering. |
| D8 · Dela ut publicerade lärstigar från lärarvyn till en klass | Beställt av Simon 2026-12-02 | Återanvänd klassens tilldelningar för mottagare och Mina uppgifter. Lärstigens SQLite-session fortsätter vara källan för progression. Samma klass och lärstig ger en utdelning. Befintliga elevlänkar fungerar som tidigare för lärarens elever. |
| D9 · Separat lärarbehörighet för MCP | Byggd lokalt | Behåll Quiz- och Lärstig-nycklarnas behörigheter. En särskild lärarnyckel ger tillgång till klasshantering, uppföljning och Lärstigs publicering. Publicering kräver registrerad elevförhandsgranskning. Nya PIN-koder visas i den godkännande lärarens webbsession. |
| D10 · Peka ut på bilden i Lärstig | Beställt av Simon 2026-12-02 | En ägd bild, ett stabilt områdes-ID per svar och koordinater relativt hela bilden. Servern rättar mot frågans sparade version. En stöttad avstämning kan visas tillsammans med undervisningstexten. |
| D11 · Rita fria former | Beställt av Simon 2026-12-02 | Läraren ritar en kontur direkt på bilden. En sluten polygon lagras i områdets omslutande rektangel, så att flytt, storlek och befintligt rätt svar kan bevaras vid redigering. |
| D12 · Sätt ut punkter på pekskärm | Beställt av Simon 2026-12-02 | Korta tryck markerar hörnen och svep scrollar även över bilden. Läraren stänger konturen med Spara område. Båda sätten att rita sparar samma typ av polygon. |
| D13 · Använd Google Drive för filmer i Lärstigar | Beställt av Simon 2026-12-03 | En vanlig Drive-delningslänk bäddas in i elevspelaren. Originalets delningslänk finns kvar om uppspelning i ny flik behövs. |
| D14 · Fri bläddring i lärarens förhandsgranskning | Beställt av Simon 2026-12-03 | Läraren kan hoppa direkt till ett moment eller fortsätta förbi obesvarade frågor och uppgifter. Slutför vid avslutet registrerar granskning av aktuell version före publicering. |
| D15 · Visa film i ett stort videolager | Beställt av Simon 2026-12-03 | Drive är filmkälla. Inbäddade filmer öppnas över momentet med en nedtonad bakgrund. Drive-spelaren får extra höjd på smala skärmar för sina reglage. När eleven stänger filmen kommer eleven tillbaka till momentet. |
| D16 · Datum i lärstigslistan | Byggd lokalt 2026-12-03 | Skapandedatum sparas när utkastet skapas. Ändringsdatum avser ändringar i utkastets innehåll. Äldre poster kan sakna datum. De nya SQLite-kolumnerna är valfria och behåller kompatibiliteten med tidigare kod på schemaversion 3. |

| Quizredigerarnas frågelista | Beställt av Simon 2026-12-04 | Faktaquiz och glosquiz visar en fråga i taget med en numrerad lista till vänster. Frågor kan ordnas innan de sparas för granskning. Vid omordning följer bild och övriga frågefält med utan att publicerad version ändras. Äldre frågestatistik bygger på dåvarande placering. |

| Visuellt lärarflöde för Lärstig och innehåll | Beställt av Simon 2026-12-04 | Momentets etikett styr radfärgen. Egna ikoner sparas i det versionerade dokumentet. Publicering behåller granskningskravet, därefter kan läraren dela till klass eller enskilda elever. QR-länkar går via elevinloggningen. |

| AI-inställningar per lärarkonto | Beställt av Simon 2026-12-04 | Superadmin ger uttrycklig behörighet per lärare. Samma behörighet styr länken i lärarstudion samt alla anrop till inställningssidan. Befintliga API-nycklar behåller sin vanliga giltighet och återkallas separat. |

| Gemensam huvudmeny för lärare | Beställt av Simon 2026-12-04 | Alla, Quiz och Lärstig är tre lägen i innehållsbiblioteket. Admin leder till klasshantering, Uppföljning till lägesvyn och Skapa till quiz- eller lärstigsutkast. Sortering sker via kolumnrubriker. Innehåll har större text för surfplatta. |

| Ett sidhuvud och en rubrikskala för lärarvyerna | Simon valde 15px meny och 26px sidrubrik 2026-12-04 och bad om enhetliga sidhuvuden; övriga nivåer härleddes ur vyer han redan godkänt | teacher-shell.css äger menyns och rubrikernas utseende för varje vy med huvudmenyn: 15px meny och 26px sidrubrik enligt Simons val, samt 20px h2 (från Uppföljnings panelrubrik), 16px h3 (från Innehålls listrubrik) och 13px underrubrik, och en bredd oavsett vilket omslag vyn använder. @font-face för Inter och Plus Jakarta Sans ligger där, inte i studiostilmallarna, så alla vyer får samma typsnitt. Vyspecifika stilmallar ska inte sätta egna storlekar på dessa. Undantagna är sidlistornas versala 14px-etiketter i quiz- och lärstigsredigeraren samt frågetexten i granskningsvyn, som är elevens egen text. Den aktiva menyposten reserverar plats för sin fetstil så att raden inte flyttar sig. Stilmallen laddas via teacherShellStylesheet() med ?v=filemtime. Elevvyer saknar huvudmenyn och berörs inte. |

| Superadmin i den sandfärgade profilen | Beställt av Simon 2026-12-04 (färger, former och typsnitt, inte struktur) | Endast färger, former och typsnitt ändrades; struktur, ordning och innehåll är oförändrade. Reglerna ligger i assets/super-admin.css och är scopade till super-admin-view, eftersom body-klassen admin-profile delas med fem äldre rotvyer som inte skulle ändras. Rött är reserverat för Radera. |

[Granskning](ARCHITECTURE_REVIEW.md) · [Tekniska konsekvenser](ARCHITECTURE.md) · [Krav](larstig/V1_SPEC.md)
