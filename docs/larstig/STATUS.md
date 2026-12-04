# Lärstig · status

**2026-12-04 · Uppläsning vid långtryck.** Lärstig skickar texten till talsyntesen efter 800 ms medan fingret är kvar. Ett vanligt tryck eller klick aktiverar talsyntesen i webbläsaren. På iPad kan ett sådant tryck behövas innan första uppläsningen på en ny sida. Verifierat i Chromium med simulerad talsyntes. Hörbart ljud på fysisk iPad återstår att verifiera.

**2026-12-04 · Arbetsytorna utgår från de godkända HTML-utkasten.** Innehållslistans kolumnmått, radknappar, hovertexter och dialogregler kommer från den godkända HTML-filen. Momentvyn och quizredigerarna använder utkastens Tailwind-klasser för arbetsyta, redigeringsfält och sidolista. Inter och Plus Jakarta Sans laddas lokalt. Appens ägarskap, granskning och sparande styr fortfarande handlingarna.

Verifierat lokalt med npm test och Chromium för innehållslistan, QR och delning, quizskapande och quizredigering samt lärstigens arbetsflöde. Skärmbilder tagna vid iPad-bredd. Produktion och fysisk iPad återstår.


**2026-12-04 · Samlad visuell release lokalt.** Mina uppgifter, innehållslistan och momentvyn är samlade på samma gren. Moment kan ordnas och få egna beskurna ikoner. Publicering behåller granskningssteget. Delningsdialogen kan tilldela lärstigar till klasser eller enskilda elever. QR-kod med elevinloggning kan kopieras som PNG.

Verifierat lokalt i Chromium med syntetiska mottagare, inklusive avvisad mottagare från annan lärare, samlad delning, bevarad text vid byte av momenttyp, kvadratisk beskärning, QR-inloggning och deduplicering i Mina uppgifter. Webbläsarens bildmeny vid långtryck och visning på fysisk iPad återstår att prova.

**2026-12-04 · Frågelista i Quiz.** Skapa och redigera faktaquiz och glosquiz med samma tvådelade arbetsyta som i lärstigens momentvy. Verifierat i Chromium med syntetiska data, inklusive mus, tangentbord, simulerad surfplattetouch, CSV och bildkopplingar vid sparad omordning. Produktionsverifiering återstår.

**2026-12-03 · Lärstigslistan lokalt.** Listan visar datum, tema, målgrupp, antal moment och mottagarklasser. Den har fritextsökning, statusfilter, sortering samt länkar till redigering, förhandsgranskning, utdelning och klassuppföljning. Elevlänken kan kopieras från listan. Skapandedatum saknas för äldre poster.

Verifierat med syntetiska data i Chromium på dator- och mobilbredd, inklusive filter som bevaras vid återgång till listan, äldre poster, datum efter innehållsändring och kopiering av elevlänk. Hela lärstigsprovet samt rättnings- och AI-tjänstproven passerade. Driftverifiering återstår.

**2026-12-03 · Videolager och tydligare huvudmeny.** Filmknappen öppnar spelaren över det aktuella momentet, med en mörk och lätt suddig bakgrund. Google Drive-länkar är fortsatt filmens källa. På stående telefonskärmar får Drive-spelaren en bredare och högre visningsyta som skalas in i lagret. Huvudmenyn har större tryckytor och en tydligare aktiv flik i Lärstigs färger. Uppspelning i drift på fysisk Android-telefon och iPad återstår före produktionskontroll.

**2026-12-03 · Fri bläddring i lärarens förhandsgranskning.** Läraren kan öppna ett moment från stegraden, gå vidare utan att svara eller bocka av och registrera granskningen av aktuellt utkast med Slutför vid avslutet. Syntetiska Chromium-prov verifierar bläddring, fortsatt möjlighet att prova frågor och arbetssteg, granskning av rätt version, publicering och elevens ordinarie progression.

**2026-12-03 · Google Drive i filmblock.** Vanliga Drive-delningslänkar visar den inbäddade spelaren. Eventuell resursnyckel följer med och originalets delningslänk finns kvar för öppning i ny flik. Det syntetiska Chromium-provet verifierade inbäddningen i förhandsgranskning och elevläge, länken i ny flik och att filmen finns kvar vid nästa arbetssteg. Uppspelning från Drive i drift på fysisk elev-iPad återstår.

**2026-12-02 · Klassutdelning byggd lokalt.** Lärstigar finns i huvudmenyn. Läraren delar ut en publicerad lärstig från dess lärarvy. Klassvalet visar elevantal för att skilja klasser med samma namn. Eleverna öppnar den under Mina uppgifter och uppföljningen visar påbörjat eller klart. Syntetiska webbläsarprov omfattar utdelning, dubblettskydd, åtkomst för mottagare, nekad öppning utanför klassen via uppgiftslänken och fortsatt användning av befintliga elevlänkar. Driftsättning och lektionstest återstår.

**2026-12-01 · Lärstig fungerar lokalt från utkast till avslutat elevarbete.** Etapp 1–4 är genomförda. Pilotgrinden i etapp 5 kräver kontroll i en separat driftmiljö.

- Läraren kan importera, lista, öppna och granska ett utkast i elevvyn, publicera granskad revision, hämta elevlänk, avpublicera, arkivera och återställa som utkast. Avpublicering och arkivering stoppar nya starter och bevarar redan startade sessioner.
- Inloggade elever hos läraren kan öppna länken, återuppta samma innehållsversion, markera material, återbesöka undervisning, titta på film ovanför tillhörande frågor eller öppna externa filmlänkar som saknar stöd i spelaren, utföra praktiskt arbete och repetera. Två eller tre direkta omförsök gäller både under arbetet och i slutrepetitionen. Två är standard. Efter gränsen kan eleven fortsätta med frågan olöst.
- Alla fem befintliga frågetyper valideras med Quiz-formatet. Lärstig använder gemensamma flervals-, bild- och dragkontroller och serverbaserad bedömning. Glosfrågan visas i framåtriktat flervalsläge. Källfrågor hämtas från en lärarägd quizrevision och lagras som en kopia.
- En avgränsad Lärstig-nyckel i befintligt MCP kan läsa schema, validera, lista, läsa, skapa och uppdatera utkast. Läraren ansvarar för granskning och publicering i appen.
- Verifierat lokalt med npm test, alla tio Chromium-körningar och 50 jämförelser mellan Quiz JavaScript och Lärstigs PHP-rättning. De syntetiska proven omfattar två elevsessioner, återupptagning, konflikter, dubbletter, ägarskap, förhandsgranskning och återläsning av en SQLite-kopia. Ett separat lokalt prov med 32 syntetiska elever i åtta PHP-processer gav 32 registrerade svar trots 32 identiska omskick. I den senaste körningen var p95 2,10 sekunder för en hel sekvens med sessionsstart och sex skrivbegäranden per elev. Det är ett mått från den lokala processen, inklusive konkurrens om skrivlås, och ska inte användas som prognos för webbhotellet.
- Produktionen, fysiska enheter och lärarens genomgång av verkligt undervisningsmaterial återstår. SQLite kräver PDO_SQLITE, beständig lagringskatalog utanför webbrot och verifierad backup och återställning. Hävarmsexemplets bilder och film är platshållare som måste ersättas inför publicering.
- [Utvecklingsplan](IMPLEMENTATION_PLAN.md) · [Testplan](TEST_PLAN.md) · [Författarguide](AUTHORING_GUIDE.md) · [Driftinstruktion](../development.md)

## MCP-bilduppladdning

Lärstig-nycklar med skrivrättighet kan ladda upp lärarägda bilder via `larstig_upload_image`. Verktyget återanvänder Quiz bildvalidering och lagring. Båda innehållstypernas nycklar och nya verktyg har verifierats över MCP i en lokal syntetisk miljö. Produktionsverifiering återstår efter driftsättning.

## Läraråtkomst via MCP

Läraråtkomst kan publicera, avpublicera, arkivera och återställa lärstigar och dela ut en publicerad lärstig till en klass. Publicering använder en registrerad, genomförd elevförhandsgranskning för aktuell revision. Kvittot sparas utan elevdata i en tilläggstabell till SQLite-schema 3. Följ upp publiceringen och nycklarnas åtkomst i drift efter en godkänd driftsättning.

## Skyddad testmiljö hos one.com

Testmiljön är verifierad på https://ximon.se/quiz-larstig-test-261201/access.php. Den använder separata syntetiska lärar- och elevkonton, egen sessionskaka och egen SQLite-fil. Databasen ligger i en särskild katalog under testinstallationens webbrot. Endast testpaketet tillåter det exakta katalogläget. Apache spärrar hela katalogen både utan och med testmiljöns sessionskaka.

GitHub Actions 46718981382 verifierade arkitekturen hos webbhotellet. Utkast, förhandsgranskning, publicering, två elevkonton och återupptagning efter ny inloggning fungerade. En SQLite-kopia skapades med VACUUM INTO, hämtades via SFTP och öppnades separat. Integritetskontrollen, publicerad lärstig och sparade syntetiska elevsvar stämde. Den verifierade lagringen gäller test. Leverantörens backup för den långsiktiga miljön och åtkomst för en elevpilot återstår.

## Arbetssteg med visningsgräns

Ett arbetsblock kan visa högst tre punkter samtidigt som standard, med ett val på en till fem per block. Aktuell obligatorisk punkt framhävs och senare obligatoriska punkter öppnas i ordning. Avklarade punkter markeras med bock och lugnare ton. Materiallistor behåller sitt vanliga beteende. Syntetiskt Chromium-prov verifierade gräns, fokus efter avbockning, avvisad för tidig avbockning, valfri punkt och sparad status vid omladdning. Den här ändringen är verifierad lokalt. Ritningsutkastet finns på den skyddade testadressen.

## Elevvyn efter lärarens genomgång

Stegraden använder typikoner och färg för aktuellt moment. Högtalarikonen slår uppläsningen av eller på med samma ljudinställning som Quiz. När uppläsningen är på läser ett långt tryck upp den valda texten. Arbetslistors fördjupning öppnas med plus. Checklistor, svar och omförsök sparas på plats med fortsatt servervalidering. Film visas ovanför tillhörande frågor och arbetssteg. Ritningsexemplets filmklipp är platshållare.

Det syntetiska Chromium-provet gick igenom och verifierade bland annat att en filmspelare finns kvar vid svar på sorteringsfrågan, att arbetsstegen öppnas i ordning och att en valfri punkt kan sparas från plusmenyn.

Uppläsningens av/på-läge och långa tryck kontrolleras i det lokala Chromium-provet med syntetisk talsyntes. Ljudet på en fysisk iPad återstår att prova.

Nästa-knappen visas även när ett svar eller arbetssteg återstår. Elevvyn har större instruktionstext, tydligare nedtoning och vänsterställd tillbaka-knapp. Gör-moment kan välja bland fem ikoner via utkastets JSON.

Elevvyns rubriker har mellanvikt och skiljs från brödtexten främst genom större textstorlek. Det aktuella momentet har den stora rubriken i Georgia. Lärstigens titel visas mindre ovanför stegraden. Frågetexten använder också Georgia.

Stegraden länkar till öppnade moment. Nästa vid återbesök bläddrar till följande sida.

Lärarvyn har ett formulär för att justera innehåll och frågor i befintliga utkast. Formuläret använder samma sparning, validering och förhandsgranskning som JSON-redigeringen.

I befintliga utkast kan läraren också lägga till och ta bort moment och frågor. Introduktion och avslut ligger kvar. Nya bildfrågor använder lärarens redan uppladdade bilder.

Lärarvyn använder Lärstigs grafiska profil med en momentlista och en arbetsyta för valt moment. Sparning och förhandsgranskning ligger i sidhuvudet.

Elevvyns första sida har Lektionsmål som huvudrubrik och placerar startinstruktionen under Tänk på.

När text, bild och en fråga med hänvisning till texten följer på varandra i samma moment visas text och bild ovanför frågan. Stödet står kvar vid svar och omförsök.

Lektionsmålen framhävs på startsidan i en blågrå ruta. Tänk på visas som en separat gul anteckning.

Lärarvyn visar titel, målgrupp och lektionsmål direkt ovanför momentlistan.

Lärstigar och Dina quiz delar nu en ljus blå–lila bakgrund, rundade paneler och kompakta kortrader i lärargränssnittet. Lärstigars lista visar målgrupp och färgad status. JSON-importen visas när läraren väljer Nytt utkast. Lokalt Chromium-prov omfattar listan, import, redigering, klassutdelning och förhandsgranskning. Fysisk iPad och drift återstår för designändringen.

## Gemensam innehållslista

Quiz och lärstigar visas i Innehåll med gemensam sökning, status, mottagare och datum. Lärstigens tidigare list-URL fungerar fortfarande. Utdelning, granskning och redigering använder befintliga flöden. Det syntetiska webbläsarprovet kontrollerar bland annat typfilter, klassuppföljning och återgång från redigeraren med samma sökning och typfilter. Driftverifiering återstår.

## Hem och Mina uppgifter

**2026-12-04.** Elevvyn har en diskret Hem-länk uppe till höger. Mina uppgifter använder Lärstigens grafiska profil för uppgiftskort, knappar och filter. Uppgiftskorten har något mindre lodrätt mellanrum runt textraderna. Knapparnas synliga yta är kompakt och träffytan går utanför kanten. Pågående uppgifter har blå ton, klara grönt och repetition varmt beige. Ett syntetiskt Chromium-prov kontrollerar tangentbordsnavigation till Mina uppgifter, återupptagning från sparad position och filtrering. Layouten har granskats i mobil- och datorstorlek. Fysisk enhet och drift återstår att verifiera.

## Uppläsning vid långtryck

**2026-12-04.** Synlig brödtext går att markera med mus även när uppläsningen är på. På pekskärm går texten att markera när uppläsningen är av. Om första pekgesten är ett långt tryck på en text skickas själva texten till talsyntesen när fingret lyfts. Syntetisk lärarförhandsgranskning verifierade markering med mus och rätt text vid emulerad touch. Chrome och Edge bekräftade talstart med webbläsarnas egen talsyntes i ett separat prov på syntetisk text. Fysisk iPad/Safari återstår.

**2026-12-03.** Om det första fingertrycket är ett långtryck spelas den berörda texten upp när eleven lyfter fingret. Efter den första pekgesten startar uppläsningen medan fingret hålls kvar. Högtalaren växlar uppläsningen av och på. Lokala Chromium-prov med syntetisk talsyntes verifierade exakt text för långtryck på lektionsmål och startinstruktion, ljudreglaget samt långtryck utan valt svar i Lärstig och Quiz. Faktiskt ljud på fysisk iPad/Safari återstår att verifiera.

## Lärtext med bild

Intilliggande lärtext och bild i samma moment visas tillsammans. En direkt efterföljande fråga som hänvisar till lärtexten visas under dem. Sparade positioner och block-ID:n behålls.

Textens bild följer också med när undervisningsstödet öppnas igen. Samvisningen kontrolleras i den syntetiska webbläsarsviten vid förhandsgranskning och i elevflödet, med omladdning, återbesök och repetition. Driftverifiering återstår.

## Peka ut på bilden

**2026-12-02 · Punktläge i lärarredigeraren.** Läraren kan sätta ut punkter för ett nytt eller befintligt område, ångra sista punkten och sluta konturen med **Spara område**. Ett svep över bilden scrollar sidan och sätter ingen punkt. Befintliga områdes-ID:n och rätt svar bevaras vid omritning. Det syntetiska Chromium-provet i mobilstorlek verifierade tryck, scrollning, ångra, sparning och efterföljande rättning. Fysisk Android och driftsättning återstår.

Läraren kan välja en uppladdad bild, rita och justera två till sex områden, välja ett rätt område och förhandsgranska elevfrågan. **Rita område** registrerar en fri kontur med finger eller mus och sluter den när läraren släpper. **Rita om valt område** behåller kopplingen till rätt svar. Rektanglar och ovaler finns också i redigeraren. Eleven kan ändra sitt val före Svara. Rättning, återkoppling, omförsök och slutrepetition använder lärstigens befintliga sparning.

Lokalt Chromium-prov med syntetisk hävstång och karta omfattar frihandsritning med mus och emulerad touch, validering av korsande konturer, överlapp och delad gräns, förhandsgranskning, tangentbord samt sparat svar efter omladdning. Elevprovet kontrollerar att den ritade konturen styr träffen även för en form med en inbuktning. Fysisk iPad/Safari, skärmläsare och elevobservation återstår inför användning i undervisningen.

## Markdown, JSON-import och lärarkonton

**2026-12-04.** Lärstigs elevvy och förhandsgranskning visar fetstil, kursiv och radbrytningar i den författade brödtexten. Innehållsbibliotekets ljusa listtexter har fått en mörkare färg. [Prompten för AI utan MCP](JSON_PROMPT.md) beskriver granskning i chatten och importformatet med ett komplett exempel. Superadmin skapar lärarkonton och tilldelar vid behov behörighet till AI-inställningarna. Den syntetiska Chromium-sviten kontrollerar formatering, textmarkering, uppläsning och åtkomst som vanlig respektive behörig lärare. JSON-exemplet har validerats med appens importfunktion. Ändringarna är lokala.

## Gemensam lärarmiljö

**2026-12-04.** Innehåll har större text och rubriker i mellanvikt. Huvudmenyn öppnar samma bibliotek i lägena Alla, Quiz och Lärstig, samt Admin och Uppföljning. Skapa erbjuder quiz och lärstig. Lärarvyer och äldre administrationssidor använder sandprofilen. Tabellrubriker sorterar efter kolumnens innehåll och behåller detaljrader intill respektive huvudrad. Ändringarna är lokala.

Verifierat med npm test och 13 Chromium-körningar. Menyn, sorteringsordningen för namn, antal och datum samt större text kontrollerades med syntetiska data. Innehåll granskades i emulerad stående och liggande iPad. Driftverifiering återstår.
