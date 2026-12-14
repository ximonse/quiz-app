# Lärstigs roadmap

- **0.0 · Förberedelse.** Arkitekturgranskning, vision, testplan, schema, exempel och överlämning. Se [status](STATUS.md).
- **1.0 · Fungerande lärstig.** Beställt mål enligt [v1-kraven](V1_SPEC.md). Samma frågeinteraktion som Quiz, fokusläge, grundblock, sparad position, repetition, MCP-utkast och lärarpublicering.
- **1.1 · Anpassningsbar lärstig.** Framtida mål: stödprofiler, fler visnings- och navigationslägen, en fråga i taget där det passar, informationsmängd, hjälp och ledtrådar, språk, typografi, textstorlek och radavstånd, pauser, talsyntesinställningar, varierad tillgång till undervisningsmaterial, tidpunkt för feedback, poängvisning och individuella progressions- och repetitionskrav.
- **1.2 · Lärarens lärstig.** Framtida mål: formativ översikt över läsning, praktik, repetition, återkommande fel och genomförande. Återanvändbara moment, mallar, reflektion, metakognitiva frågor, exit tickets, kontrollpunkter och lärarverifiering. Överväg visuell editor först vid belagt behov. Bild- och textinlämning samt realtidsöversikt kräver egna beslut om pedagogik och data.
- **2.0 · Adaptiv lärstig.** Möjliga mål: kunskapsaspekter, kunskapskartor, alternativa frågevarianter, variationsteoretiska mönster, fördröjd och tvärgående repetition, adaptiva lärvägar och villkorade förgreningar. Utred integration med externa simuleringar och egna appar, interaktiva undersökningar och alternativa lärandespår.

## Gemensamt hyllplan för Quiz och Lärstig

Beställt av Simon 2026-12-09, se [D20 och D21](../DECISIONS.md). Går på tvären genom etapperna ovan: livscykel, etiketter, mottagare och uppföljning ska vara desamma oavsett innehållstyp, och byggas en gång. Lärstig kräver elevinloggning; gästlänken stannar hos Quiz.

- **A · Livscykel och mottagare.** Avpublicera, arkivera och återställ även för quiz, med inaktivt innehåll samlat under "Tidigare quiz" hos eleven. Taggar och filtrering för lärstig. Tvärgrupper som mottagare för lärstig. Ta tillbaka en utdelning, kallad Avsluta, som gör innehållet inaktivt utan att radera historiken; repetitionsfrågor från ett avslutat quiz fortsätter fungera. Massmarkering för radera, publicera, arkivera och tagga på båda typerna. Genomfört: massmarkering i biblioteket (D19), quizets livscykel med avpublicera, arkivera och återställ (D19), Avsluta och Återuppta en utdelning med massmarkering i klassvyn och i Utdelat och resultat (D22), elevens Tidigare uppgifter för avslutat och arkiverat (D22), och repetitionsräkningen som nu använder samma filtrering som `play/review.php`, taggar med filtrering för lärstig som lärarens egen sortering på hyllan (D29), och tvärgrupper som mottagare för lärstig tillsammans med utdelningsrutan som också tar tillbaka en utdelning (D31). Etapp A är därmed genomförd.
- **B · Tidsspärr och statistik.** Tidsspärr för lärstig, byggd på quizets `time_lock`. Statistik med snitt och svåraste frågor för alla, per klass, per grupp och per elev, lika för båda typerna.
- **C · Bryggan.** Flashcards ur en lärstigs frågor. Skapa en lärstig från ett befintligt quiz. En quizbetonad lärstigsmall med ett enda frågemoment.

## Prioriterad plan efter jämförelsen av fyra lärstigar

Jämförelsen om skymning och gryning ger exempel att prova det gemensamma arbetssättet mot. Claude kallstart fungerade bäst i Simons genomgång. Den tog en fas i taget och kopplade gradtalet till vad eleven kunde se och vem som hade nytta av det. Bilderna gjorde horisonten, vinkeln och skillnaden mellan faserna synliga. Översikten kom efter de konkreta exemplen. Återanvänd de greppen där de hjälper eleven i ett nytt ämne.

### 1. Författande och kvalitetskontroll

- [x] För in den godkända ordningen i den gemensamma lärstigrutinen. Börja med en konkret ingång som väcker nyfikenhet och tidigt visar vilket fenomen eleven möter. Koppla gärna ihop ingången med **syftet**, varför kunskapen är värd att lära sig. Ge sedan ett precist **lärmål**, vad eleven ska förstå eller kunna göra. Låt **Tänk på** bära praktisk information när den behövs.
- [x] Undervisa före den självständiga frågan. Dela upp nytt innehåll så att eleven kan förstå en del innan den jämför flera. När något behöver beskrivas till utseende, läge, form eller riktning, ge en kompletterande bild som faktiskt visar just det eleven behöver förstå. Låt en fråga som kräver uppgifter om en vinkel ge gradtalet eller en bild att tolka.
- [x] Använd undervisningssida följd av en frågesida som normalmönster. På frågesidan kan eleven vid behov öppna lärtexten. Visa lärtexten intill frågan vid uttryckligt behov av extra stöd. Avsluta stigar där frågor visas med lärtexten framme med flera självständiga kontrollfrågor under **Vad kommer du ihåg?** En bild som eleven behöver för att tolka själva uppgiften kan ingå i en självständig fråga.
- [x] Skriv ut startpunkt, riktning och slutpunkt när de behövs i en ordningsuppgift. Prova det tänkta rätta svaret mot appens facit. Prova också ett felsvar, ett omförsök och vägen fram till avslutet. Kontrollera att den sista avstämningen sker före **Slutför** om den ingår i uppgiften.
- [x] Håll den korta vägen från underlag via elevutkast i chatten och godkännande till spelaren. En fristående lärstig börjar i lärstigrutinen och valt underlag. Använd längre kontrakt och lektionsplaneringsrutin när uppdraget behöver dem. Om Simon väljer kall läsning, ge läsaren de faktiska elevsidorna utan facit eller lärarens avsikt. Författaren provar facit separat.

Författarrutinen är uppdaterad. Ett nytt syntetiskt exempel om styckpris importerades i den lokala appen och provades från syftessidan till granskningskvittot. Stöd på begäran fungerar genom att lägga frågan i nästa moment. Ett eget stödval i redigeraren ingår i steg 2.

### 2. Stöd, återkoppling och avslut i elevspelaren

- [x] Ge författaren ett tydligt val för frågans stöd: **på begäran**, **synligt vid frågan** eller **utan stödtext**. Behåll fungerande beteende för befintliga stigar. Vid stöd på begäran ska eleven kunna öppna rätt text och återgå till frågan med sitt arbete kvar.
- [x] På breda skärmar, prova en reserverad återkopplingsyta till höger om svaren. Använd den plats som frigörs när svarsknapparna blir smalare, med tillräcklig bredd för långa svar och fungerande träffytor. På smala skärmar ska kontrollerna behålla en förutsägbar plats när återkopplingen visas. Kontrollera **Nästa**, **Försök igen** och frågetyper med separat svarsknapp.
- [x] Kontrollera att en elev som svarat fel på en ordningsfråga kan försöka igen så länge omförsök återstår. När gränsen nås, visa vad som då går att göra och om frågan kommer tillbaka i slutrepetitionen.
- [x] Skilj den sista uppgiften och knappen **Slutför** från kvittot **Färdig**. Efter klicket får eleven veta att arbetet är klart och kan vid behov se en praktisk påminnelse om vad som händer härnäst. En självgående stig avslutas i appen. Samtal och visning för lärare eller kamrat ingår när det hör till beställningen.
- [ ] Håll MCP i takt med appen. Skilj två fel åt: ett verktyg som inte syns i klientens lista, och en listning som ger för lite för att välja rätt lärstig. Kontrollera `tools/list` mot nyckelns omfång efter varje ändring av verktygen, och kontrollera att driftmiljön har med rättningen i PR #75, som skickar argumentfria verktyg som ett objekt i stället för en lista. Den mergades den 12 december, efter den senast dokumenterade driftsättningen (`3043720`, 6 december), så en klient mot drift kan fortfarande tappa verktyg. `larstig_list` söker nu på titel, tema och ID, filtrerar på status och sidindelar med `next_offset`.

Stödvalet finns i redigeraren som **Undervisningsstöd** med **På begäran**, **Synlig vid frågan** och **Utan stödtext**, plus **Befintlig placering** för en stig som länkade stödtext före valet. Det går via schemat, importen och MCP. Spelaren har en egen yta för återkopplingen, svarsknappen ligger i navigeringsraden och håller därför sin plats, och en fråga vars omförsök är slut säger att den kommer tillbaka i slutrepetitionen. Avslutet kan bära en praktisk påminnelse i `afterCompletion` som visas först efter **Slutför**.

Verifierat: `tests/browser/larstig.js`, `tests/browser/larstig-hotspots.js`, `tests/browser/assignment-end.js`, `tests/browser/visual-library.js`, `npm test` samt PHP-proven för tjänsten (315), uppföljningen (50), granskningsvarningarna (15) och biblioteket (36). Provet mäter att navigeringsraden inte flyttar sig när svaret lämnas, och att återkopplingen hamnar till höger i bred vy och under knapparna i smal. Skärmbilderna `larstig-feedback-tablet.png` (1024×768) och `larstig-feedback-phone.png` (390×844) är granskade. Återstår: felsvarsläget med **Försök igen** i bred vy, och fysisk iPad i liggande läge.

### 3. Start efter användning och mindre vertikala mellanrum

- [x] Konkretisera [Lärstigens start efter användning](#lärstigens-start-efter-användning) för Lektion, Läxa, Extrauppgift, Utmaning och Lär dig mer. Låt typetikett och färg i första rutan samverka. Visa läxans datum när det finns i utdelningen. Placera lärmålet efter ingången, på första sidan i lektionsläget när det hjälper eleven att börja och annars på nästa sida.
- [ ] Minska utrymmet ovanför och under lärstigens namn och mellan de olika textdelarna. Behåll läsbar text, radavstånd i stycken och fungerande tryckytor. Granska den faktiska breda och smala elevvyn med både korta och långa texter.

Användningen finns som `settings.use`: Lektion, Läxa, Extrauppgift, Utmaning och Lär dig mer. Den första stora rutan får användningens färg och bär ordet i liten text högst upp. Rutorna därefter är oförändrade. I liggande läge ligger **Tänk på** till höger om målen; stående behåller ordningen under varandra. Syftessidans rubrik kommer från momentets `title` och svarar på frågan varför innehållet är värt att lära sig; **Varför lära sig det här?** är modulens namn i redigeraren och står kvar som rubrik när läraren inte skriver någon egen. Fem korta exempelstigar, en per användning, ligger i `docs/larstig/examples/anvandning-*.json`. Målen heter **Lektionsmål** för en lektion och **Lärmål** för de övriga, i både elevvyn och redigeraren. En stig utan angiven användning ser ut precis som förut. Intresseväckaren har redan sin plats: syftessidan visas före målen.

Inlämningsdatumet blir ingen egen funktion. En utdelning har inget datumfält, och Simon valde 2026-12-13 att skriva datumet som text i syftessidans rubrik eller i **Tänk på**. Det kräver ingen kod och håller datumet där läraren faktiskt bestämmer det.

De första minskningarna följde med steg 2: mindre luft ovanför sidan, under lärstigens namn och mellan stycken i elevvyn. Modulens egen innerkant är oförändrad. Resten av punkten, och den visuella granskningen av både korta och långa texter, återstår.

### 3b. Redigeraren klädd som den färdiga sidan

- [x] Ge fälten som bär elevens egen text spelarens typografi och färger, så att läraren slipper gå mellan
  granskning och redigering för att hitta rätt fält. Etiketter, knappar och mellanrum stannar i arbetsvyns
  kompakta form.
- [x] Alla moment ligger under varandra i ett svep. Varje moment är ett eget kort i sin typfärg med en
  rubrikremsa som namnger sorten, åtskilda av sidbrytningen eleven möter. Modullistan är en hoppmeny som
  flyttar markeringen i stället för att byta ut arbetsytan, draghandtagen är kvar, och textrutorna växer
  efter sitt innehåll så att all text syns utan att man rullar inuti rutan. Varje moment har en egen
  **+ Lägg till**, och sidbrytningen bär ett plus som lägger in en ny sida just där.

Beställt av Simon 2026-12-13. Värdet är att slippa växla mellan förhandsgranskning och redigerare för att
hitta rätt fält. Fälten förblir vanliga textfält med råtexten, asterisker och allt, så ingen formatering
behöver översättas fram och tillbaka. Förhandsgranskningen behövs fortfarande för interaktionen: svar,
omförsök, repetition, film, uppläsning och kvittot vid **Slutför**.

### 4. Ämne, elevtaggar och bibliotek

- [ ] Visa ämnet i **Mina uppgifter** och ge läraren möjlighet att välja vilka taggar eleven ska se och kunna söka på. Håll lärarens egna sorteringstaggar privata.
- [ ] Låt AI föreslå taggar när den författar en lärstig. Simons riktning 2026-12-14 är ett dokumentfält senare, sedan hyllkolumnen nu (D29). Öppet: hur fältet ska slippa dra med sig utkastets revision och den genomförda förhandsgranskningen. Ett eget skrivverktyg för taggarna, vid sidan av dokumentet, är ett förslag från Claude och inget Simon har tagit ställning till.
- [ ] Bygg [Elevbibliotek för Lärstig](#elevbibliotek-för-lärstig) med en liten samling som första prov. Eleven ska kunna hitta en stig efter ämne eller tagg, se ungefärlig tidsåtgång, fortsätta en påbörjad stig och hitta sina klara stigar. Läraren ska kunna tipsa om eller dela ut samma material.

### 5. Uppföljning och nästa jämförelse

- [x] Visa hur många som svarade rätt på första försöket med stödtext och markera det i elevmatrisen. Genomfört och verifierat lokalt med elevsvar i spelaren och visning i rapporten på grenen `codex/trail-first-answer-support` (`98c2730` och `3273d8d`). Återstår att föra in på huvudgrenen och verifiera efter publicering.
- [ ] Pröva arbetssättet på ett nytt ämne. Ge båda försöken samma underlag, målgrupp och användning. Jämför först vad eleven faktiskt möter, sedan om frågorna prövar målet och om spelaren fungerar. Kallstart gäller författarens startläge. Kall läsning gäller den färdiga elevvyn. Håll metoderna isär så att skillnaden går att bedöma.

## Lärstigens start efter användning

Godkänd riktning för den första rutan och sidan som följer. Visa användningen i liten text högst upp. Låt en ämnesrubrik, vardagsfråga eller ett konkret problem fånga elevens uppmärksamhet och gärna visa varför det är värt att lära sig ämnet. Följ med ett precist lärmål. Om eleven behöver komma in i ämnet först kan målet stå på nästa sida. En stig som används som text och arbetsbok under lektionen kan ha **Lektionsmål** redan på första sidan när det hjälper eleven att sätta igång.

| Användning | Färg på första rutan | Första rutan | Mål och nästa steg |
|---|---|---|---|
| Lektion | Blå | En kort ingång till ämnet och vad eleven ska börja med. | **Lektionsmål** på samma sida eller direkt efter. |
| Läxa | Lila | **Läxa** och, om det finns, **Lämnas in [datum]** i liten text. Sedan en ämnesrubrik eller vardagsfråga. | **Lärmål** på nästa sida. Ange vad som ska lämnas in och hur när uppgiften kräver inlämning. |
| Extrauppgift | Grön | En tydlig uppgift, ungefärlig tid och vad som räknas som klart. | Ge ett kort lärandemål när det hjälper eleven förstå uppgiften. |
| Utmaning | Orange | Ett problem som eleven vill försöka lösa. | Ge eleven en tydlig startpunkt och säg vad eleven ska kunna visa. |
| Lär dig mer | Turkos | En titel eller nyfikenhetsfråga och ungefärlig tid. Passar en stig eleven väljer själv i biblioteket. | **Det här får du lära dig** på nästa sida, eller gå direkt in i innehållet om stigen är kort. |

Skriv alltid ut användningen med ord. Färgen är en extra signal i den första rutan. Behåll **Tänk på** för praktisk information som material, förberedelser, arbetsordning eller inlämning. Lägg gärna en kort påminnelse i slutet om den gäller vad eleven ska göra härnäst. Låt intresseväckaren stå som rubrik när den öppnar ämnet. Syftet berättar varför innehållet är värt att lära sig. Lärandemålet anger vad eleven ska förstå eller kunna göra.

### Exempel på start för en läxa

> Läxa · Lämnas in 18 december<br>
> **Varför ser du fortfarande vägen när solen har gått ner?**<br>
> Du är på väg hem. Solen syns inte längre, men himlen lyser fortfarande över sjön. Varifrån kommer ljuset?

Nästa sida kan börja med **Lärmål** och ett mål om att förklara varför det finns ljus kvar efter solnedgången.

## Elevbibliotek för Lärstig

Produktidé från Simon 2026-12-12. En inloggad elev ska kunna öppna **Bibliotek** för att lära sig mer på eget initiativ. Läraren ska också kunna hitta en färdig lärstig att erbjuda som extraarbete när en elev behöver något mer att göra.

- **Innehåll.** Bygg samlingar per ämne, lärobok, kapitel eller område. Ett uppslag eller några begrepp som hör ihop kan bli en egen stig. Samlingarna kan växa till hela avsnitt i en lärobok. Erbjud både ungefär fem minuter långa stigar och längre pass. Visa ungefärlig tid före start.
- **Hitta något att göra.** Återanvänd sökning och sortering från elevens uppgiftsvy där det passar. Eleven ska kunna söka på titel, ämne och taggar, filtrera på taggar och sortera så att exempelvis ogjorda kommer först. Visa elevens egen status och låt eleven filtrera på Ej påbörjade, Påbörjade och Klara samt återuppta en påbörjad stig.
- **Frivilligt innehåll och utdelningar.** Biblioteket visar det innehåll som gjorts tillgängligt för eleven. Obligatoriska uppgifter ligger under **Mina uppgifter**. En och samma lärstig kan användas både i biblioteket och som utdelad uppgift. Eventuellt inlämningsdatum hör till den aktuella utdelningen.
- **Lärarens väg.** Läraren ska kunna hitta samma material från **Innehåll**, tipsa en elev om en stig eller ge den som uppgift. Ett första genomgående prov kan vara en liten ämnessamling där en elev hittar en kort stig via en tagg, slutför den och sedan kan hitta den bland sina klara stigar.

## Från lärarcoachens genomgång 2026-12-12

Underlag: lärstigen "Stygn, sömmar, sashiko och återbruk", genomgången som lärare och som två syntetiska elever i lokal testmiljö (Chromium, liggande iPad-format). Fysisk iPad och uppläsning är inte kontrollerade.

- [x] **D · Snabba rättningar i elevvyn.** Klart i `95bd610` (etapp 6.1): radbrytningar i frågetext bevaras,
  avslutningens nästa handling döljs när stigen är slutförd, mellanslaget i sorteringens instruktion är
  tillbaka och en sortering där alla föremål hör hemma i ett fält säger hur många som återstår i stället
  för att rätta ett ofullständigt bräde.
- **E · Elevens väg vid fel och repetition.**
  - [x] Betoningen är vänd: **Försök igen** är den framhävda knappen efter ett felsvar och **Fortsätt med
    frågan olöst** är sekundär (`95bd610`).
  - [x] Repetitionen inleds med vad som repeteras, varför och hur många frågor som är kvar (`6eded06`,
    `.ls-review-intro`, täckt av `tests/browser/larstig.js`).
  - [x] Beteendet är valt: **Fortsätt med frågan olöst** erbjuds efter tre felsvar, eller tidigare när
    omförsöken tar slut. Samma regel gäller i stigen och i repetitionen (`95bd610`,
    `TRAIL_UNSOLVED_AFTER`, D28).
  - [x] Ett moment som passerats med en olöst fråga får en neutral markering i stegraden i stället för en
    bock (`6eded06`, `data-state="open"`).
  - [x] Stegraden bär momentets egen titel i stället för typordet, så eleven ser **Så börjar du** och
    **Fast, flytande och gas** i stället för **Material** och **Läs**. Syftessidan har ingen vanlig titel
    — dess titel är rubriken eleven läser — och behåller därför typordet **Syfte**. Långa titlar klipps
    vid två rader. Redigerarens rubrikremsa behåller typordet; där står titeln redan i fältet intill.
  - Repetitionen visar samma fråga med samma alternativ, så eleven kan välja det som återstår. Den riktiga
    lösningen är en annan fråga om samma aspekt och ligger i 2.0; den kräver ett eget uppdrag.
- [x] **F · Text och fråga på samma sida.** En fråga vars `supportTextBlockId` pekar på texten strax före
  delar nu sida med den även utan bild (`6eded06`, D28).
- **G · Lärarens uppföljning per lärstig.** (Konkretiserar 1.2 och B.)
  - [x] Översikt per fråga för klassen: andel rätt på första försöket, olösta, vanligaste felsvar
    (`94404f4`, vyn **Frågor**).
  - [x] Per elev och fråga: rätt direkt, efter omförsök, i repetitionen, efter stödtext, olöst, öppen
    eller ej nådd (`94404f4`, vyn **Elev x fråga**).
  - [ ] Kompakt visning av sorterings- och ordningssvar i stället för upprepad löptext. Inte kontrollerad.
  - [x] Utdelningsvyn visar lösta och nådda frågor, svar och senaste svarstid för en lärstig, och
    klassöversiktens **Senast övat** räknar lärstigssvar (`38bd801`).
- [x] **H · Från granskning till utdelning.** Den slutförda förhandsgranskningen erbjuder **Publicera och
  dela**, och publicering från redigeraren ger ett kvitto med versionsnummer och **Dela nu** (`38bd801`).
- **I · Granskningsstöd för innehåll.** Varningar i redigeraren och i `larstig_validate` för mönster som syns i elevflödet men inte fångas av schemat: "Tänk på" som upprepar titeln, rätt svar längst, exempel i en fråga som står ordagrant i lärtexten, begrepp som införs men aldrig används, lektionsmål utan fråga, nästa handling som hänvisar till appens egna knappar. Från läsartesten 2026-12-12 även: avslutning som talar om "sista frågan" när repetition är avstängd, "Tänk på" som nämner en uppgiftstyp som saknas i stigen (till exempel ordning), rätt svar som citerar lärtextens mening ordagrant, två svarsalternativ med nästan samma ord, och att alla frågor i ett moment har samma rätta svar.
- **J · Från kontrakt till uppföljning.** Tre delar av förslaget om fem lager som inte fanns i roadmapen:
  - Var lärandekontraktet lagras. Tills vidare i `draftNotes`; ett eget dolt fält när granskningsvarningarna ska kunna läsa det (D28).
  - Varning, inte spärr, när en lärstig sparas utan kontrakt (D27, D28).
  - AI läser elevdata efter lektionen, via uppföljningen per fråga och Data-nyckeln, och märker kontraktets hypotes om det avgörande som belagd eller förkastad.

Inbyggd AI-chatt, automatiserad pedagogisk bedömning, drag-och-släpp-editor och direkt AI-generering genom ett nytt komplext gränssnitt ligger utanför v1 och saknar beslutad etapp. Framtida funktioner kräver ett eget uppdrag.
