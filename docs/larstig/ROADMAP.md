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

## Lärstigens start efter användning

Godkänd riktning för den första rutan och sidan som följer. Visa användningen i liten text högst upp och låt en ämnesrubrik, vardagsfråga eller ett konkret problem fånga elevens uppmärksamhet. Om eleven behöver komma in i ämnet först kan målet stå på nästa sida. En stig som används som text och arbetsbok under lektionen kan ha **Lektionsmål** redan på första sidan när det hjälper eleven att sätta igång.

| Användning | Färg på första rutan | Första rutan | Mål och nästa steg |
|---|---|---|---|
| Lektion | Blå | En kort ingång till ämnet och vad eleven ska börja med. | **Lektionsmål** på samma sida eller direkt efter. |
| Läxa | Lila | **Läxa** och, om det finns, **Lämnas in [datum]** i liten text. Sedan en ämnesrubrik eller vardagsfråga. | **Lärmål** på nästa sida. Ange vad som ska lämnas in och hur när uppgiften kräver inlämning. |
| Extrauppgift | Grön | En tydlig uppgift, ungefärlig tid och vad som räknas som klart. | Ge ett kort lärandemål när det hjälper eleven förstå uppgiften. |
| Utmaning | Orange | Ett problem som eleven vill försöka lösa. | Ge eleven en tydlig startpunkt och säg vad eleven ska kunna visa. |
| Lär dig mer | Turkos | En titel eller nyfikenhetsfråga och ungefärlig tid. Passar en stig eleven väljer själv i biblioteket. | **Det här får du lära dig** på nästa sida, eller gå direkt in i innehållet om stigen är kort. |

Skriv alltid ut användningen med ord. Färgen är en extra signal i den första rutan. Behåll **Tänk på** för en praktisk påminnelse eller instruktion. Låt intresseväckaren stå som rubrik när den öppnar ämnet. Syftet berättar varför innehållet är värt att lära sig. Lärandemålet anger vad eleven ska förstå eller kunna göra.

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

- **D · Snabba rättningar i elevvyn.**
  - Radbrytningar i frågetext renderas inte. Numrerade exempel flyter ihop till ett stycke.
  - Avslutningens nästa handling står kvar efter Slutför och talar om frågor som inte finns. Visa den bara när den gäller, eller låt avslutet peka på något utanför skärmen.
  - Saknat mellanslag i sorteringens instruktion ("fält.Du"). Sortering kan rättas med oplacerade föremål, som då räknas som fel; säg i stället hur många som återstår.
- **E · Elevens väg vid fel och repetition.**
  - Efter ett felsvar är "Fortsätt med frågan olöst" den framhävda knappen och "Försök igen" sekundär. Vänd betoningen.
  - Repetitionen saknar förklaring. Inled med vad som repeteras och varför. Under stigen erbjuds "Fortsätt olöst" direkt, i repetitionen först efter alla försök; välj ett beteende.
  - Repetitionen visar samma fråga med samma alternativ, så eleven kan välja det som återstår. På sikt: en annan fråga om samma aspekt (jämför 2.0).
  - Stegraden bockar av moment med olösta frågor på samma sätt som lösta. Pröva en neutral markering för genomfört men olöst.
  - Stegradens etiketter: "Läs" för moment med frågor och "Material" för Lektionsmål.
- **F · Text och fråga på samma sida.** Rutinen förutsätter att lärtext och stöttad fråga visas tillsammans vid nytt innehåll. Appen gör det bara när en bild ingår; annars hamnar texten bakom "Visa stödtext" på nästa sida.
- **G · Lärarens uppföljning per lärstig.** (Konkretiserar 1.2 och B.)
  - Översikt per fråga för klassen: andel rätt på första försöket, olösta, vanligaste felsvar.
  - Per elev och fråga: rätt direkt, rätt efter omförsök, rätt i repetitionen, rätt efter stödtext eller aldrig löst. Dagens lista visar felförsöken men inte utfallet.
  - Kompakt visning av sorterings- och ordningssvar i stället för upprepad löptext.
  - I utdelningsvyn är Senaste försöket, Försök och Senast övat tomma för lärstigar. I klassöversikten räknar Senast övat bara quizövning, så en elev som slutfört en lärstig samma dag står som "aldrig". Visa lärstigsaktivitet eller byt etikett.
- **H · Från granskning till utdelning.** Efter Slutför i förhandsgranskningen saknas en direkt väg till publicering; vägen tillbaka är den lilla länken "Till utkastet". Publicering ger inget kvitto utöver bytt statusetikett.
- **I · Granskningsstöd för innehåll.** Varningar i redigeraren och i `larstig_validate` för mönster som syns i elevflödet men inte fångas av schemat: "Tänk på" som upprepar titeln, rätt svar längst, exempel i en fråga som står ordagrant i lärtexten, begrepp som införs men aldrig används, lektionsmål utan fråga, nästa handling som hänvisar till appens egna knappar. Från läsartesten 2026-12-12 även: avslutning som talar om "sista frågan" när repetition är avstängd, "Tänk på" som nämner en uppgiftstyp som saknas i stigen (till exempel ordning), rätt svar som citerar lärtextens mening ordagrant, två svarsalternativ med nästan samma ord, och att alla frågor i ett moment har samma rätta svar.
- **J · Från kontrakt till uppföljning.** Tre delar av förslaget om fem lager som inte fanns i roadmapen:
  - Var lärandekontraktet lagras. Tills vidare i `draftNotes`; ett eget dolt fält när granskningsvarningarna ska kunna läsa det (D28).
  - Varning, inte spärr, när en lärstig sparas utan kontrakt (D27, D28).
  - AI läser elevdata efter lektionen, via uppföljningen per fråga och Data-nyckeln, och märker kontraktets hypotes om det avgörande som belagd eller förkastad.

Inbyggd AI-chatt, automatiserad pedagogisk bedömning, drag-och-släpp-editor och direkt AI-generering genom ett nytt komplext gränssnitt ligger utanför v1 och saknar beslutad etapp. Framtida funktioner kräver ett eget uppdrag.
