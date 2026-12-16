# Lärstig · status

**2026-12-05.** Etapp 1–4 är implementerade. [Nästa steg](NEXT_SESSION.md) utgår från Simons erfarenhet av elevprovet och AI-författandet. Huvudgrenens kod vid `d837017` är granskad. Jobben `verify` och `deploy` slutfördes för den versionen i [GitHub Actions 47485748526](https://github.com/ximonse/quiz-app/actions/runs/47485748526).

## Funktioner i den granskade koden

- **Lärarflöde.** När Lärstig är aktiverat samlar **Innehåll** quiz och lärstigar, med sökning och filter. Läraren kan importera JSON eller skapa och redigera ett utkast, ordna moment, välja ikoner, ändra frågor och förhandsgranska den sparade revisionen. I förhandsgranskningen kan läraren bläddra fritt, prova interaktionerna och registrera granskningen med **Slutför** vid avslutet. Därefter kan läraren publicera revisionen och dela ut den till klass eller enskild elev. Delningsdialogen erbjuder även elevlänk och QR.
- **Elevflöde.** Inloggade mottagare öppnar lärstigen från **Mina uppgifter**. En startad session fortsätter på samma innehållsversion. Avpublicering stoppar nya starter och bevarar redan startade sessioner. Arkivering är numera bara lärarens hylla: lärstigen lämnar Innehåll men eleven når den under **Tidigare uppgifter**. En avslutad utdelning hamnar på samma ställe (D22). Uppföljningen visar elevens status per lärstig. Samma elevs progress är gemensam för flera utdelningar av samma lärstig.
- **Innehåll och frågor.** Inledningen visar **Lektionsmål** och vid behov **Tänk på**. Text och bild intill varandra i samma moment visas tillsammans. En direkt efterföljande fråga som hänvisar till texten visas under dem, även när det inte finns någon bild (D28). Filmknappen öppnar ett videolager för stödda källor, bland annat vanliga Google Drive-delningslänkar. En länk öppnar också filmen i ny flik. Arbetssteg öppnas i ordning. Normalt visas tre punkter samtidigt, med en konfigurerbar gräns mellan en och fem.
- **Rättning och uppläsning.** Elever kan svara på Quiz fem frågetyper och Lärstigs **Peka ut på bilden**. Servern rättar svaren. Direkta omförsök och slutrepetition använder samma sparade session. Högtalaren växlar uppläsningen av eller på. När uppläsningen är på begär Lärstig uppläsning efter 800 ms medan fingret är kvar. En vanlig tryckgest kan behövas för att aktivera webbläsarens talsyntes. Fingersläpp kan aktivera talsyntesen inför ett senare långtryck.
- **MCP.** En avgränsad Lärstig-nyckel kan läsa schema och innehåll samt, med skrivrättighet, spara utkast och ladda upp lärarägda bilder. En separat nyckel med **Läraråtkomst** och skrivrättighet kan publicera en granskad revision, avpublicera, arkivera, återställa och dela ut en publicerad lärstig till en klass. Granskningen hör till aktuell revision och lagras utan elevdata. [Författarguide](AUTHORING_GUIDE.md) · [AI-guide](../ai-connection.md)

## Erfarenhet från användning

Simon har provat en lärstig med en elev vid ett tillfälle. Enligt Simon gick det bra. När han skapar lärstigar ligger problemet han möter i hur AI:n utformar dem. Det är utgångspunkten för nästa arbete med författandet.

**2026-12-12.** En genomgång som lärarcoach av tre AI-författade lärstigar (sashiko, värme s. 71 och blockmodellen) bekräftade att problemet ligger i utformningen: mål som inte prövas, frågor som går att lösa utan det avgörande, felsvar som är sanna och standardtexter som inte stämmer med stigen. Fynden i elev- och lärarvyn ligger i [roadmapen](ROADMAP.md#från-lärarcoachens-genomgång-2026-12-12). För författandet finns nu ett lärandekontrakt och en kall läsare (D27). Den är provad i ett blindtest på syntetiska versioner av värmestigen, men ännu inte på en ny lärstig från början till slut.

## Verifiering

- **Svaret syns direkt, rätt och fel per föremål, egen Dela ut-knapp (2026-12-14, D32–D33).**
  - Bräde, bild och utpekningsbild lägger svarsrutan längs nederkanten; vanligt flerval
    behåller höger spalt, men frågan står nu över båda spalterna så rutan börjar i höjd
    med det översta alternativet.
  - Tre eller fler alternativ kräver **Svara**; två alternativ svarar på klicket.
  - Sortering och ordning färgar varje föremål grönt eller rött utan att flytta något.
    Rätt svar läggs fram först när inget försök återstår; `larstig.js` kontrollerar att
    `rightPlacements` och `answer-correct-glow` saknas i sidan så länge ett omtag finns kvar.
  - **Dela ut** i markeringslisten öppnar delningsrutan utan att publicera om något.
    `library-bulk.js` provar att en klass med bara en av raderna varken förkryssas,
    märks som avslutad eller får en dubblerad utdelning.
  - Verifierat: `larstig.js`, `library-bulk.js`, `choice-question.js`, `larstig-hotspots.js`,
    `sort-player.js`, `order-player.js` och hela `node scripts/check.cjs`.

- **En ruta för att dela ut och ta tillbaka, på stigens egen sida (2026-12-14, D31).**
  - Lärstigen delas nu ut i samma ruta som quizet, också från redigeraren: klass, grupp eller
    enskild elev. Grupper var spärrade serversidan (`classroomAssign`) och är öppnade för lärstig.
  - Rutan öppnar med de utdelningar som är igång förkryssade. Ett urkryssat kryss avslutar
    utdelningen, inte raderar den. Bara mottagare som syns i listan kan avslutas.
  - **Publicera och välj mottagare** och **Dela** i redigeraren lämnar inte längre sidan.
    Massmarkerad publicering frågar om mottagare en gång, quiz och lärstigar var för sig.
  - Verifierat: hela `node scripts/check.cjs` (grön), och med `-d extension=pdo_sqlite` även
    de delar som annars hoppas över lokalt (`library-bulk`, `larstig-report`, `assignment-end`,
    `ai-service`). Webbläsarproven `larstig.js`, `library-bulk.js`, `visual-library.js`,
    `assignment-end.js`, `choice-question.js` och `order-player.js` uppdaterade till det nya
    flödet och gröna. Nya kontroller: grupp och enskild elev i rutan för lärstig, förkryssad
    mottagare, urkryssning avslutar, kryss igen återupptar utan dubblett, och att en
    massmarkerad publicering frågar om mottagare.
  - Återstår att kontrollera: utseendet på en fysisk iPad, och `larstig_assign` i MCP tar
    fortfarande bara klass.

- **Avpublicera en lärstig från Innehåll (2026-12-14).**
  - Quizraden hade **Avpublicera** i sin ⋯-meny, lärstigsraden inte: den fick man ta i redigeraren
    under Avancerat. Nu finns den på lärstigsraden också, med samma bekräftelsetext som quizet och
    med tillägget att en elev som har börjat behåller sin påbörjade version.
  - Handlingen går till samma `unpublish` i `dashboard.php`, men på `trail_id` i stället för
    `quiz_id`, och vidare till `trailHide()`. Arkivering och återställning för lärstig ligger kvar i
    bulkraden och i redigeraren; bara avpubliceringen var beställd.

  Verifierat lokalt: `node tests/browser/library-bulk.js`, utökad med en klickning genom radens
  ⋯-meny och kontroll av att raden byter till Utkast, samt `npm test` och `visual-library.js`.
  Återstår: ingen visuell granskning av menyn, och ingen granskning i riktig drift.

- **Publicering utan genomgång som elev (2026-12-14).**
  - Publicera spärrades tills läraren gått igenom just den revisionen som elev, på varje
    publiceringsväg. Nu är genomgången ett råd: varje väg publicerar efter en uttrycklig
    bekräftelse (D30). Redigeraren säger att versionen inte är genomgången och byter knappen till
    **Publicera utan genomgång** med en ruta; bibliotekets bulkruta räknar de oprövade lärstigarna;
    `larstig_change_status` använder sitt `approved` som bekräftelse och ska nämna `review_completed`.
  - Kvittot efter publicering säger att versionen gick ut oprövad och länkar till förhandsgranskningen,
    så det syns i efterhand vad som hoppades över. Granskningsstödets varningar är oförändrade.

  - Publicering från **Innehåll** går via radens Publicera och redigerarens **Publicera och välj
    mottagare**, som leder tillbaka till biblioteket. Det meddelandet säger nu också när versionen
    inte var genomgången, annars hade den vanligaste vägen tigit om det.

  Verifierat lokalt: `node tests/browser/larstig.js`, vars två påståenden om spärren är utbytta mot
  knappens nya text och mot att MCP publicerar en oprövad revision med `approved`;
  `node tests/browser/library-bulk.js`, utökad med båda publiceringsvägarna för en oprövad lärstig —
  radens Publicera via redigeraren och en bulkåtgärd på en andra lärstig — med kontroll av bådas kvitton;
  `visual-library.js`, `larstig-hotspots.js`, `npm test`, samt med `pdo_sqlite` påslaget
  `tests/library-bulk.test.php` (44), `tests/ai-service.test.php` (315) och
  `tests/larstig-report.test.php` (53). Återstår: ingen visuell granskning av knappen, rutan och
  kvittot, och ingen granskning i riktig drift.

- **Taggar för lärstig (2026-12-14).**
  - Taggarna låg tidigare bara på quiz: bulkåtgärden svarade "lärstigar har inga taggar" och varje
    lärstigsrad i biblioteket hade tom `data-tags`. Nu bär `trails` en egen kolumn `tags`, lagd till
    additivt som `created_at`, utan höjd `user_version`, så en äldre version av koden kan läsa
    databasen vidare efter en rollback.
  - Valet att lägga taggen på hyllan i stället för i dokumentet är Simons (D29): en tagg ändrar
    varken den publicerade versionen, utkastets revision eller den genomförda förhandsgranskningen.
    Läraren sätter taggarna i planeringspanelen eller i biblioteket. Att AI ska kunna föreslå taggar
    vid författandet ligger i [roadmapen](ROADMAP.md) etapp 4.
  - Biblioteket räknar lärstigarnas taggar i samma taggfilter som quizens, visar samma `#tagg`-chip
    på raden och söker på dem. Bulkknappen Taggar gäller nu båda typerna; kvittots mening om utkast
    läggs bara till när ett quiz faktiskt taggades. Lärstigslistans egen sökning hittar taggen med.

  Verifierat lokalt: `node tests/browser/library-bulk.js` utökat med en lärstig som skapas i
  redigeraren, taggas i planeringspanelen, filtreras fram på taggen och taggas om i en bulkåtgärd;
  `node tests/browser/visual-library.js`, `larstig.js` och `larstig-hotspots.js`; `npm test`; samt med
  `pdo_sqlite` påslaget `tests/library-bulk.test.php` (43), med nya påståenden om att utkast, publicerad
  version och granskning står kvar efter en taggändring, `tests/ai-service.test.php` (315) och
  `tests/larstig-report.test.php` (53). Återstår: ingen visuell granskning av fältet och chipsen, och
  ingen granskning i riktig drift.

- **Stegraden bär momentets titel (2026-12-13).**
  - Elevens stegrad visade momentets typord, så målsidan hette **Material** och ett moment med frågor
    **Läs**. Den visar nu momentets egen titel. Syftessidan behåller **Syfte**, eftersom dess titel är
    rubriken eleven läser. Titlar klipps vid två rader och stegen är 88 px breda i stället för 76.
  - Länkens `aria-label` är borttagen: den upprepade titeln som nu står synlig i steget.
  - Vid genomgången visade det sig att D, F, G och H samt fyra av E:s fem punkter redan var klara i
    etapperna 6.1–6.4. Roadmapen är avbockad med commit-referens för varje. Kvar i E är bara att
    repetitionen visar samma fråga med samma alternativ, vilket hör till 2.0.

  Verifierat lokalt: `node tests/browser/larstig.js` med ett nytt påstående om stegradens namn,
  `larstig-hotspots.js`, `visual-library.js`, `npm test`, `npm run build` utan skillnad i `assets/vendor`
  samt `tests/ai-service.test.php` (315), `tests/larstig-report.test.php` (53),
  `tests/larstig-warnings.test.php` (15) och `tests/library-bulk.test.php` (36). Elevvyn granskades på
  skärmbild i 1024 px liggande.

- **Redigeraren klädd som den färdiga sidan (2026-12-13).**
  - Fälten som bär elevens egen text är märkta med `data-prose` och får spelarens typografi och färger:
    momentets rubrik och frågans text i Georgia, brödtext i elevens storlek och radavstånd, **Tänk på** gul
    och målen på målkortets ton. Etiketter, knappar och mellanrum är oförändrade.
  - Syftesmomentets rubrikfält är nu en textruta över hela bredden, eftersom rubriken är en hel mening och
    inte fick plats på en rad i elevens typsnittsstorlek. Radbrytningar normaliseras till mellanslag.
  - Reglerna ligger i `assets/studio-moment-layout.css` och är scopade på `#trail-editor-form`. Studiots egen
    fältregel väger tyngre än en klasselektor, så id:t behövs för att de ska slå igenom.

  Verifierat lokalt: `node tests/browser/larstig.js`, `node tests/browser/larstig-hotspots.js`,
  `node tests/browser/visual-library.js`, `npm test`, `npm run build` utan skillnad i `assets/vendor` samt
  `tests/ai-service.test.php` (315), `tests/larstig-report.test.php` (53), `tests/larstig-warnings.test.php` (15)
  och `tests/library-bulk.test.php` (36). Tre skärmbilder av redigeraren granskades: syftesmomentet,
  introduktionen och en undervisningssida med fråga.

  Återstår: Simons omdöme om ytan.

- **Alla moment i ett svep (2026-12-13).**
  - Redigeraren visar varje moment samtidigt. Momentet är ett eget kort i sin typfärg, med en rubrikremsa
    som bär nummer, ikon, sortens namn och **Moment n av m**, och korten åtskiljs av den sidbrytning eleven
    möter. Syftesmomentets gröna ton är `#cbd9b4` mot `#303e24`; gult är kvar åt **Tänk på**.
  - Momentlistan är en hoppmeny: den flyttar markeringen och rullar till kortet i stället för att byta ut
    arbetsytan. Draghandtagen och ordningen fungerar som förut.
  - Varje moment har en egen **+ Lägg till** sist i kortet, så blocket hamnar i det moment man tittar på.
    Sidbrytningen är själv en knapp med ett plus: den lägger in en ny sida just där. Sidofältets meny
    finns kvar och gäller det moment man senast skrev i eller valde.
  - Textrutorna får sin höjd av innehållet, så all text syns utan att man rullar inuti rutan. Ett fält som
    är dolt när ytan ritas, till exempel i Inställningar, mäts när det blir synligt. Rå-JSON:n ligger
    utanför `#trail-fields` och behåller sin egen rullning.
  - Sidofältet är klistrat på skärmar från 768 px, så hoppmenyn finns kvar hela vägen ned i ett långt svep.
  - Browsertesterna valde tidigare fält utan att ange moment, vilket fungerade när bara ett moment syntes.
    De är nu skalade till `.trail-module.is-active` eller till ett namngivet moment.

  Verifierat lokalt: `node tests/browser/larstig.js`, `node tests/browser/larstig-hotspots.js`,
  `node tests/browser/visual-library.js`, `npm test`, `npm run build` (det byggda Tailwind-arket ändrades
  och är incheckat) samt `tests/ai-service.test.php` (315), `tests/larstig-report.test.php` (53),
  `tests/larstig-warnings.test.php` (15) och `tests/library-bulk.test.php` (36). Redigeraren granskades på
  skärmbild i 1280 och 1024 px bredd. Ett eget kontrollskript bekräftade att sidofältet är kvar i bild efter
  1800 px rullning, att ett hopp landar med rubrikremsan synlig, att ingen textruta kollapsar när
  Inställningar öppnas, att rå-JSON:n fortfarande går att rulla, att plus i en sidbrytning lägger momentet
  på just den platsen och att ett moments egen **Lägg till** lägger blocket i just det momentet.

  Återstår: Simons omdöme på riktig skärm.

- **Steg 3, lärstigens användning (2026-12-13).**
  - `settings.use` anger hur stigen används: `lesson`, `homework`, `extra`, `challenge` eller `explore`.
  - Den första stora rutan får användningens färg och bär ordet i liten text högst upp: blå lektion, lila läxa,
    grön extrauppgift, orange utmaning och turkos Lär dig mer. Ordet står alltid utskrivet, så färgen är en andra
    signal. Rutorna på sidorna efter är oförändrade, och varje par av färg och text ligger på minst 8:1 i kontrast.
  - I liggande läge från 900 px ligger **Tänk på** till höger om målen. Stående och smala skärmar behåller
    ordningen under varandra, och läsordningen i koden är målen före **Tänk på** i båda fallen.
  - Målen heter **Lektionsmål** för en lektion och **Lärmål** för de övriga uppgiftstyperna, både i elevvyn och
    i redigerarens fält. En stig utan angiven användning ser ut och läser som förut.
  - Fältet finns i schemat, valideras i importen och i `larstig_validate`, och beskrivs i författarguiden och
    JSON-prompten.

  - Modulen heter **Varför lära sig det här?** i redigeraren, i modullistan och i Lägg till-menyn. Namnet är
    frågan till den som bygger stigen.
  - Syftessidans rubrik kommer nu från momentets `title` och ska svara på frågan varför innehållet är värt att
    lära sig. **Varför lära sig det här?** är modulens namn i redigeraren, inte elevens rubrik. Redigeraren har
    fältet **Rubrik eleven ser** för syftesmomentet, och ett tomt fält eller det gamla värdet `Syfte` låter frågan
    stå kvar som rubrik, så äldre stigar är oförändrade.
  - `docs/larstig/examples/anvandning-*.json` är fem korta exempelstigar, en per användning, med syftessida,
    mål och **Tänk på**, en undervisningssida med fråga och ett avslut. Alla fem går genom `trailImport` utan
    varningar. De finns bara lokalt; de kan läggas in i appen när `settings.use` är driftsatt.

  Verifierat lokalt med syntetiska data: `node tests/browser/larstig.js` med nya kontroller för ordet inuti
  första kortet, kortets faktiska bakgrundsfärg, att de fem användningarna ger fem olika färger, att ordet
  försvinner på nästa sida, att en stig utan användning är oförändrad, rubriken i båda lägena, redigerarens val,
  ett avvisat värde och **Tänk på**-rutans läge vid 1180×820 respektive 820×1180.
  `node tests/browser/larstig-hotspots.js`, `npm test`, `npm run build` utan skillnad i `assets/vendor` samt
  `tests/ai-service.test.php` (315), `tests/larstig-report.test.php` (50), `tests/larstig-warnings.test.php` (15)
  och `tests/library-bulk.test.php` (36). Skärmbilderna `larstig-start-laxa.png` och `larstig-start-lektion.png`
  granskades.

  Inget inlämningsdatum byggs: Simon skriver datumet som text i rubriken eller i **Tänk på** (2026-12-13).
  Resten av luftminskningen i steg 3 väntar på Simons bedömning i den riktiga elevvyn.

- **Stödtext vid rätt förstaförsök (2026-12-12).** Under Uppföljning → Frågor visas hur många av de rätta förstaförsöken som gjordes med registrerat textstöd, inklusive text på samma sida. Elevmatrisen markerar dessa förstaförsök med ✓S. Stapel, sortering och befintliga Data-utfall använder fortsatt alla rätta förstaförsök. Uppgiften bygger på redan sparade försök. Verifierat med 53 rapportkontroller i PHP och med en syntetisk elev som svarade rätt med lärtext synlig i Chromium. Frågevyn och matrisen kontrollerades i webbläsaren. Fysisk iPad och driftdata återstår.
- **Steg 2 i den prioriterade planen: stödval, återkopplingsyta och avslut (2026-12-12).**
  - Frågans stöd har ett eget val i redigeraren, **Undervisningsstöd**: **På begäran** ger frågan en egen sida
    med **Visa stödtext** även när den följer direkt efter lärtexten, **Synlig vid frågan** visar texten intill
    frågan, och **Utan stödtext** tar bort kopplingen. En stig som länkade stödtext före valet behåller sin
    placering under **Befintlig placering**, så inget publicerat innehåll ändrar beteende.
  - `supportMode` (`on_request` eller `inline`) finns i schemat, kräver `supportTextBlockId`, valideras i importen
    och beskrivs i författarguiden, JSON-prompten och AI-guiden. `larstig_list` söker på titel, tema och ID,
    filtrerar på status och returnerar `next_offset`.
  - Spelaren lägger återkopplingen i en egen yta. Från 720 px står den till höger om svarsalternativen, och
    svarsknappen ligger i navigeringsraden i stället för före återkopplingen, så knapparna håller sin plats.
  - En fråga vars direkta omförsök är slut säger att den kommer tillbaka i slutrepetitionen när repetitionen är på.
  - Avslutets `afterCompletion` bär en praktisk påminnelse som bara visas efter **Slutför**, medan `nextAction`
    gäller före. Rubriken **Färdig** är kvittot.

  Verifierat lokalt med syntetiska data: `node tests/browser/larstig.js`, `node tests/browser/larstig-hotspots.js`,
  `node tests/browser/assignment-end.js` (24), `node tests/browser/visual-library.js`, `npm test` samt
  `tests/ai-service.test.php` (315), `tests/larstig-report.test.php` (50), `tests/larstig-warnings.test.php` (15)
  och `tests/library-bulk.test.php` (36) med pdo_sqlite.

  Två kontroller i webbläsarsviten var skrivna mot det gamla fältnamnet och rättades: `Undervisningsstöd` är nu
  visningsvalet och `Stödtext` pekar ut texten, och etiketten matchas från början av namnet eftersom en `select`
  tar med sitt valda alternativ i sitt tillgängliga namn.

  En kontroll tillkom för en fråga vars direkta omförsök är slut medan slutrepetitionen är på, eftersom inget
  befintligt prov nådde det läget: där finns ett omförsök kvar när eleven erbjuds att fortsätta med frågan olöst,
  och i slutrepetitionen visas beskedet inte.
  Skärmbilderna `larstig-feedback-tablet.png` (1024×768) och `larstig-feedback-phone.png` (390×844) granskades:
  återkopplingen står till höger om svaren i bred vy och under knapparna i smal, och knapparna behåller sin plats.

  Luften i elevvyn minskades samtidigt ovanför sidan, under lärstigens namn och mellan stycken. Det hör till steg 3
  i den prioriterade planen och är noterat där. Modulens egen innerkant och designgrundens referensvärden för
  moduler är oförändrade.

  Återstår: felsvarsläget med **Försök igen** i bred vy, och fysisk iPad i liggande läge. En varning som fanns före
  ändringen, `Undefined array key "label"` i `includes/larstig.php`, syns i tjänsteprovets data för moment utan
  `label`. Den nya koden undviker den, men de två äldre ställena är kvar och ligger utanför den här ändringen.

- **Författande och kvalitetskontroll.** Författarguiden och JSON-prompten beskriver syfte före lärmål, lärtext på begäran och fristående kontrollfrågor. En syntetisk stig om styckpris importerades och provades i Chromium. Syftet visades först, stödtexten öppnades på en separat frågesida, två kontrollfrågor visades utan stödknapp, en felaktig ordningsföljd gick att göra om och den avsedda följden godkändes. Slutförandet gav granskningskvitto och tog bort den tidigare instruktionen. Provet gjordes i lärarens förhandsgranskning. Första rutans nya användningslägen och ett eget stödval i redigeraren återstår.

- **Etapp 6.5 och 6.6, granskningsvarningar och vägen från kontrakt till uppföljning (2026-12-12).**
  - `trailWarnings()` i `includes/larstig-warnings.php` hittar mönster som schemat godtar men som eleven snubblar på:
    - kontrakt saknas
    - inledningen upprepar titeln
    - inledningen nämner en uppgiftstyp som saknas
    - rätt svar är tydligt längst
    - rätt svar upprepar en textfras som felsvaren saknar
    - frågan återger lärtexten ordagrant
    - ett begrepp är byggt som ett i texten men lärs aldrig ut
    - långa alternativ skiljer sig på ett ord
    - alla frågor i ett moment har samma rätta svar
    - nästa handling hänvisar till appens knappar
    - avslutningen talar om repetition när den är avstängd
  - `larstig_validate`, `larstig_create` och `larstig_update` returnerar varningarna i `warnings`. Redigeraren visar dem under Granskningsstöd. De spärrar aldrig.
  - Kontraktet läses ur `draftNotes`. Inget eget dolt fält behövdes för 6.5 (D28).
  - Skillen beskriver hur AI efter lektionen läser utfallet per fråga och föreslår om hypotesen ska märkas belagd eller förkastad.

  Mätt på riktiga och syntetiska lärstigar:
  - Värmestig B ger varningar för de två inplanterade fel som går att se mekaniskt, P2 (rätt svar längst) och P5 (fryspunkt och kokpunkt). P1, P3 och P4 kräver innehållslig läsning.
  - Värmestig A ger inga falska varningar, bara saknat kontrakt och "Tryck på Slutför".
  - Den publicerade sashikostigen ger de fynd coachen gjorde: inledningen som upprepar titeln, exemplet som står ordagrant i lärtexten och "välj Slutför".
  - Två regler skärptes efter mätningen. Liknande alternativ måste ha minst sex ord, eftersom ombytta par och korta alternativ som "Bara isbiten" är avsiktliga. Ord som inte lärs ut gäller bara begrepp som är byggda som ett i texten.

  Verifierat:
  - Nya `tests/larstig-warnings.test.php` passerade, 15 kontroller.
  - `node tests/browser/larstig.js` passerade. Det kontrollerar `warnings` i `larstig_validate` och panelen i redigeraren.
  - Övriga sviter passerade.

  Återstår (6.6): ett verkligt elevprov där hypotesen märks som belagd eller förkastad.

- **Etapp 6.3, repetition, stegrad och sidindelning (2026-12-12).**
  - Repetitionen inleds på varje sida med vad som repeteras och varför, och anger hur många frågor som är kvar.
  - Ett moment som eleven passerat med en olöst fråga får en neutral markering (○, "Genomfört, med olöst fråga") i stället för ✓. Det blir ✓ när frågan löses i repetitionen.
  - En fråga med `supportTextBlockId` direkt efter sin text delar sida med texten även utan bild (D28).
  - Följd i 6.4: "efter stödtext" räknas bara när eleven öppnade stödtexten efter ett första försök utan den. En text på samma sida ger alltså "efter omförsök".

  Verifierat:
  - `node tests/browser/larstig.js` passerade. Text och fråga på samma sida, ingen Visa stödtext, inledningen och den neutrala markeringen kontrolleras.
  - Belastningsprovet passerade med ett skrivsteg mindre per elev.
  - Hotspot-, biblioteks- och `npm test`-proven passerade.
  - `tests/larstig-report.test.php` passerade, 50 kontroller.

  Återstår: att text och fråga ryms i liggande läge på fysisk iPad.

- **Etapp 6.4, uppföljning per fråga (2026-12-12).** En lärstigsutdelning i Uppföljning har nu flikarna **Elever**, **Frågor** och **Elev × fråga**.
  - **Elever** är fortfarande förvalt.
  - **Frågor** visar per fråga:
    - rätt direkt av dem som nått frågan, med stapel
    - löst senare
    - olöst
    - vanligaste felsvaret

    Frågorna sorteras med lägst andel rätt direkt först. Utfällt syns hur det rätta svaret nåddes, varje felsvar med antal svar och elever, samt namnen på dem som är olösta eller löste frågan efter stödtext.
  - **Elev × fråga** visar ett tecken per elev och fråga: rätt direkt, efter omförsök, i repetitionen, efter stödtext, olöst, pågår eller inte nådd. Under matrisen står frågorna i klartext, eftersom en surfplatta inte visar verktygstips.
  - Hur utfallet avgörs:
    - Elevens första rätta svar avgör utfallet. Repetition väger tyngre än stödtext, och stödtext väger tyngre än omförsök.
    - En fråga utan rätt svar räknas som olöst först när eleven har gått vidare. Annars visas den som pågående.
    - Felsvaren märks enligt den version eleven arbetade i.
  - Data-nyckelns `analytics_assignment_progress` ger samma tal per fråga för lärstigar, utan elev-ID och namn.

  Verifierat:
  - Nya `tests/larstig-report.test.php` passerade med pdo_sqlite, 48 kontroller. Fem syntetiska elever har kända svarsmönster, och provet kontrollerar exakta tal per fråga och utfall, felsvarsgrupper, sortering, att en icke-mottagare inte räknas, att en annan lärare får 404, vyernas text och att analysdelen inte innehåller elevuppgifter.
  - `node tests/browser/larstig.js` passerade. Det kontrollerar flikarna, cellerna i Frågor och olöst-markeringen i matrisen. Skärmbilder av båda vyerna granskades.
  - Hotspot-, biblioteks-, tjänste- (315), biblioteksåtgärds-, aktivitets- och `npm test`-proven passerade.

  Återstår: granskning med riktiga klassdata och på surfplatta.

- **Etapp 6.2, lärarens kolumner och vägen till delning (2026-12-12).**
  - I utdelningsvyn, och därmed på elevsidan och i lärarens MCP-svar, visar en lärstig nu följande i stället för "—":
    - "X av N lösta", med antal olösta när eleven är klar, eller "X av N nådda" när eleven har påbörjat
    - antal svar
    - senaste svarets tid
  - Klassöversiktens Senast övat räknar med lärstigssvar.
  - Efter Slutför i förhandsgranskningen finns **Publicera och dela**. Den publicerar den granskade revisionen och öppnar den befintliga delningsdialogen med kvittot "Publicerad: version N".
  - Publicering från redigeraren ger ett kvitto med version, **Dela nu** och Elevlänk. Versionsnumret är antalet publicerade versioner av lärstigen.

  Avvikelser från skissen:
  - Förhandsgranskningens slutsida anger inget versionsnummer, eftersom utkastet inte har något förrän det publiceras.
  - Kvittot länkar till Elevlänk. QR-koden finns i delningsdialogen.

  Verifierat:
  - `node tests/browser/larstig.js` passerade. Det kontrollerar en klar elevs celler ("0 av 1 lösta · 1 olösta", "3 svar", tid), Senast övat i klassöversikten och kvittot för version 1 och 2.
  - `node tests/browser/larstig-hotspots.js` passerade. Det går från Slutför via Publicera och dela till delningsdialogen för rätt lärstig.
  - `node tests/browser/visual-library.js` passerade.
  - `npm test` passerade.
  - Lärstigs PHP-prov passerade med pdo_sqlite: 315 tjänstekontroller, 36 bibliotekskontroller och 53 aktivitetskontroller.

  Återstår: visuell granskning.

- **Etapp 6.1, snabba rättningar i elevvyn (2026-12-12).** Följande gäller nu:
  - Radbrytningar i frågetexten syns.
  - "fält. Du" har fått sitt mellanslag.
  - Avslutets nästa handling döljs när lärstigen är slutförd.
  - Efter ett felsvar är **Försök igen** huvudknapp.
  - **Fortsätt med frågan olöst** visas efter tre felsvar, eller tidigare om omförsöken tar slut (D28). Den gäller både i stigen och i slutrepetitionen.
  - När varje föremål i en sortering hör till ett fält säger spelaren hur många som ligger kvar, i stället för att rätta en halvfärdig tavla. Frågeprojektionen får flaggan `placeAll` för detta.

  Verifierat:
  - `npm test` passerade. Lärstigs SQLite-delar hoppas över där utan pdo_sqlite.
  - `node tests/browser/larstig.js` passerade, med `maxImmediateRetries` 2 och 3 och med `requireCorrect`. Provet kontrollerar:
    - att nästa handling syns före Slutför men inte efter
    - en ny sortering där alla föremål hör till fält: meddelandet för två och för ett kvarvarande föremål, att ingen rättning sker och att den färdiga tavlan sedan rättas
    - att en sortering med ett föremål utanför fälten fortfarande rättas direkt
  - `node tests/browser/larstig-hotspots.js` passerade.

  Återstår: visuell granskning och fysisk iPad.

- **Avsluta en utdelning och elevens Tidigare uppgifter.** Läraren kan markera flera utdelningar i klassvyn och i Utdelat och resultat och avsluta eller återuppta dem i en handling. Ägarskapet kontrolleras före första skrivningen, och klassvyn tar bara emot just dessa två åtgärder. Avslutat och arkiverat innehåll lämnar elevens lista och hamnar i en hopfällbar **Tidigare uppgifter** under den, med oförändrad åtkomst och bevarade resultat. Att dela ut samma innehåll till samma mottagare igen återupptar utdelningen i stället för att dubblera den. Verifierat med `php tests/assignment-end.test.php` (20 kontroller), `python tests/classroom-http.test.py` (230 kontroller, varav åtta nya för avslutat och arkiverat hos eleven) och `node tests/browser/assignment-end.js` (15 kontroller: markera alla, tomt urval, kvitto, elevens hopfällda avsnitt och återupptagning). Visuell granskning på fysisk enhet återstår.

- **Bildsteg, stödtext och granskning.** Fristående bildsteg reserverar samma höjd för bild och bildtext. Stödtext öppnas i en dialog och registreras som visat stöd för den aktuella frågan. Ett oförändrat utkast behåller revisionsnumret och granskningskvittot. Syntetiska PHP-, HTTP- och Chromium-prover passerade, inklusive sparning, omladdning, omförsök och förhandsgranskning. Fysisk iPad återstår.

- **Felsvar på elevens resultatsida.** Läraren kan fälla ut sparade felsvar per lärstig. Visningen använder frågan och facit från elevens sparade version och märker försök från slutrepetitionen. Syntetiska prov täcker tangentbord, omförsök, slutrepetition, arkiverad historik och avgränsning till rätt elev.

- **Sorterbara lärstigsresultat.** Rubrikerna Lärstig, Status och Felsvar växlar sorteringsriktning. Felsvar sorteras efter antalet olika frågor med sparade felsvar. Ett syntetiskt Chromium-prov kontrollerar att sorteringen håller rätt rader och deras utfällda felsvar samman.

- **Radton i lärarens listor.** Lärstigslistan och resultattabellerna använder samma diskreta ton på varannan rad som övriga lärarvyer. Första synliga raden får den mörkare tonen även efter sortering och filtrering.

- **Filmdialog och lärstigslista.** Elevvyn har en tätare filmdialog med mörkare bakgrund och ett stängkryss med 44 × 44 px träffyta. Titlar i lärstigslistan har vikt 500. PHP-syntax och det syntetiska Chromium-provet för Lärstig passerade. Filmöppning, stängning och återställt fokus kontrollerades med simulerad Drive-film. Fysisk iPad och driftsättning av dessa två ändringar återstår.

- **Valfri syftessida.** Under **Lägg till → Sida: Syfte** kan läraren kombinera text, bild och film före Lektionsmål. Eleven ser innehållet på samma sida under **Varför lära sig det här?**. PHP-provet gick igenom alla sju kombinationer. Det syntetiska Chromium-provet verifierade sparning, återöppning, filmruta med simulerad Drive-resurs, navigering fram och tillbaka samt en syftessida med bara film. Elevvyn granskades visuellt i bred och smal vy. `npm test` passerade. GitHub Actions slutförde verifiering och SFTP-leverans av `3043720` den 6 december i [körning 47654333372](https://github.com/ximonse/quiz-app/actions/runs/47654333372). Fysisk iPad återstår.

- **Radering från lärarvyn.** Lokalt verifierad från menyn i Innehåll, den separata lärstigslistan och längst ner i redigeraren. Ett osparat utkast kan kastas. Radering kräver bekräftelse och aktuell revision. Appen hänvisar till arkivering om någon elev har startat lärstigen. `npm test` och Chromium-provet för Lärstig passerade med syntetiska data.

- **Rättning av bildtexter.** När ett moment med en bildtext öppnades kunde bildrenderingen avbrytas med HTTP 503 och visa sidans HTML som text. Bildrenderingen formaterar nu bildtexten på samma sätt som övrig undervisningstext. Det lokala Chromium-provet återskapade felet före rättningen och passerade efteråt, med kontroll av HTTP-svar i lärargranskningen och av formaterad bildtext i lärar- och elevflödet.

- **Avsluta utdelningen från Uppföljning.** Den öppnade utdelningen, lärstig som quiz, kan avslutas och återupptas direkt i uppföljningsvyn med bekräftelse och kvitto, och vyn märker en avslutad utdelning både i rubriken och i listan Utdelningar. Vyn skriver bara de två åtgärderna; en främmande åtgärd eller en POST utan token avvisas utan att något ändras. Verifierat med HTTP-sviten och det syntetiska Chromium-provet för utdelningar. Visuell granskning av vyn återstår.

- **Klart arbete som en smal grön ribba hos eleven.** Reglerna från 14 december låg i `assets/classroom.css` under `body.classroom`, men elevens lista renderas i `student/index.php` med `body.larstig.pupil-home-page` och laddar bara `assets/larstig.css`, så ribban syntes aldrig. Reglerna ligger nu i `larstig.css` under `.pupil-home` och använder lärstigstemats `--ls-success-bg`: typ, ämne och etiketter döljs, titeln och kvittot står på samma rad och knappen behåller sina 44 px. En genomförd lärstig får alltid `done` och därmed ribban; ett quiz med mer än 20 % fel är `shaky` och behåller hela kortet med uppmaningen att köra igen. Verifierat med `node tests/browser/pupil-robots.js` (137 kontroller) och granskade skärmbilder av elevens hem i bred vy (`robot-home-dator-RobotDator.png`) och av ribban i smal vy med lång titel. Fysisk iPad återstår.

- **Automatiska prover för kodleveransen.** CI-körningen ovan omfattar verifieringsjobbet med PHP-, JavaScript-, HTTP- och Chromium-sviter. Lärstigs Chromium-prov täcker bland annat förhandsgranskning och publicering, utdelning, sparad progress, filmgränssnitt, bildfrågor och långtryck med simulerad talsyntes. Se [testplanen](TEST_PLAN.md) för de manuella proven.
- **Tidigare lokala prover.** Grundflödet verifierades med två syntetiska elevsessioner, 50 jämförelser av rättning i JavaScript och PHP, återupptagning, konflikter, dubbletter, ägarskap och återläsning av en SQLite-kopia. En tidigare parallell körning med 32 syntetiska elever i åtta PHP-processer registrerade 32 svar trots 32 identiska omskick. p95 var 2,10 sekunder för sekvensen med sessionsstart och sex skrivbegäranden per elev på den lokala maskinen.
- **Tidigare skyddad miljö hos one.com.** [GitHub Actions 46718981382](https://github.com/ximonse/quiz-app/actions/runs/46718981382) använde en separat testinstallation, syntetiska konton, egen sessionskaka och egen SQLite-fil. Provet omfattade utkast, publicering, två elevkonton, återupptagning efter ny inloggning och HTTP-spärr av testkatalogen. En konsekvent SQLite-kopia togs med `VACUUM INTO`, hämtades och öppnades separat. Integritetskontrollen samt kontrollen av publicerat innehåll och syntetiska elevsvar lyckades.
- **Tekniska kontroller för bredare användning.** Bekräfta i avsedd driftmiljö att Lärstig är aktiverat, att PHP har beständig SQLite-lagring och att en backup kan återställas. Kontrollera HTTP-spärren om lagringen ligger under webbroten. Kör ett sammanhängande lärar- och elevprov med ett granskat material, kontrollera hörbar uppläsning och riktig film på fysisk elev-iPad med Safari och mät sparutfall för en samtidig klass på webbhotellet. SFTP-jobbet verifierar att koden levererades. Se [nästa steg](NEXT_SESSION.md) för de tekniska kontrollerna och hur de förhåller sig till arbetet med AI-författandet. [Driftguide](../development.md#lärstig-lokalt)

## Uppläsningsspråk

En lärstig kan vara svensk, engelsk eller ukrainsk via `settings.language`; utan fältet gäller svenska. Elevens titel och innehållskort märks med språket, sidan förblir svensk, och uppläsningen ärver språket. Saknar enheten rösten får eleven ett besked. Verifierat med `npm test` lokalt och med webbläsarsvitens kontroller av validering, redigerarens val och elevvyns attribut, som bara körs där PDO SQLite finns. Återstår: lyssna på en engelsk och en ukrainsk lärstig på en fysisk iPad med Safari och bedöma uttalet.
