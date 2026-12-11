# Föreslagen arkitektur

Detta är förslaget från Lärstigs projektstart. [Status](larstig/STATUS.md) beskriver genomförandet. Se [driftguiden](development.md#lärstig-lokalt) för nuvarande lagringskontrakt och [AI-guiden](ai-connection.md#teacher-mcp-access) för den senare tillkomna Läraråtkomsten.

[Granskningen](ARCHITECTURE_REVIEW.md) beskriver nuläget. Hela Lärstig-arkitekturen nedan väntar på godkännande. Behåll PHP/Apache och dra modulgränser i samma app. Quiz fortsätter äga sina köer, lägen och legacy-resultat.

## Frågekomponenten

Börja i fact-flödet i play/quiz.php. Extrahera dess enskilda flervalsinteraktion (fråga, alternativ, fokus, uppläsning, låst svar och visad respons) till en komponent som tar en elevsäker frågeprojektion och anropar värdens onAnswer med valt alternativ-ID. Behåll QuizEngine som Quiz-värdens adapter. Översätt val till Quiz befintliga svar och ge komponenten dess respons. Lärstig skickar ett svar till sin server och ger tillbaka kvitterad feedback. Återanvänd samma visuella komponent och TTS. Quiz-värdens övriga faser och vyer stannar i Quiz.

Nästa adapter ska visa att gränsen fungerar även när svarspayloaden är en mängd bild-ID:n, en permutation eller en karta från objekt till sorteringsfält. Glossary behöver stöd för text eller val och de riktningar som ingår i dess innehåll. Dela befintliga rena evaluatorer med quizspelarna där de körs i JS. Quiz kan behålla sin lokala bedömning under övergången. För webbhotell utan JS på servern föreslås små PHP-bedömare för Lärstigs beständiga utfall, med gemensamma typfixturer som kör samma svar i PHP och JS. Håll rättningskontraktet gemensamt och fas ut dubbel bedömning först när en delad exekveringsväg har verklig nytta. Regressionsprov behövs särskilt för stavning, sorts objektutfall, ordningsfeedback och facit efter felsvar.

Värden äger när en fråga visas, om svar krävs, vilka stöd som visas och hur progression registreras. Frågekomponenten registrerar varken resultat eller navigation. Den får renderingsdata, svarar med rå input och visar värdens rättning. Behåll vald ordning av alternativ stabil inom innehållsversionen och sessionen, även vid omladdning. Inget globalt frågebibliotek krävs för v1.

## Innehåll och livscykel

Lärstig → ordnade moment → ordnade block. Externa JSON-dokument har en innehållsschemaversion. Publicering skapar en separat, oföränderlig revision med normaliserade items, mediereferenser och de frågeinställningar som behövs för presentation och bedömning. En redigerbar draft har en egen revision för optimistisk låsning. Import stödjer inbäddade items i befintliga format och, i senare v1-etapp, lärarägda källquiz med revision och frågeindex. Lös referenser vid sparning, kontrollera ägare och revision, spara snapshot och spara källan endast som proveniens. När Quiz ändras påverkas varken utkastets snapshots eller tidigare publiceringar. En lärstig kan återanvända samma fråga som två skilda block med egen progressionsidentitet.

Förhandsgranska i elevskalet och kör samma regler med lärarägd, isolerad temporär state. Utgå från ett revisionslåst utkast. Preview-vägen har ingen åtkomst till elevskrivning. Publicera den granskade revisionen via ägarkontrollerad lärar-POST med CSRF och jämför aktuell draftrevision. Ny publicering styr nya sessioner. Påbörjade sessioner läser ursprunglig version. Avpublicera spärrar nya starter. För säkerhetsrelaterad återkallelse föreslås uttrycklig spärr även för pågående sessioner. Arkivera med bevarad historik och bevara gamla versioner samt media medan någon session behöver dem. V1 kräver ingen fysisk borttagning i administrationen.

## Identitet, lagring och samtidighet

Piloten kräver befintlig elevinloggning. Första vertikala flödet föreslås använda en inloggad elevsession hos läraren vars lärstig länkas. Servern härleder elev-ID ur sessionen. En länk identifierar endast innehållet. Ingen anonym historik eller ny gruppuppdelning i första etappen. V1 kan begränsa åtkomst med befintliga klass-/gruppmottagare om pilotens behov kräver det. Ägande, aktiv session och relevant mottagarbehörighet kontrolleras för alla progressionsanrop. Kontrollera återigen vid hämtning och varje muterande anrop.

Välj SQLite via PDO om hosting har PDO_SQLITE, lokal beständig disk, verifierad låsning och fungerande backup. I annat fall använd befintlig transaktionell SQL-tjänst via PDO om sådan finns. Projektets lokala PHP 8.4 saknade PDO-drivrutiner i CLI. Inför ingen databas i produktionsmiljön före hostingbeslut. Håll Lärstigs databas utanför webbrot och SFTP-mirror, använd en liten tjänst per ansvar och parametriserad SQL. Behåll dagens Quiz-filer. SQLite-pilot verifierar väntetid för skrivlås, korta transaktioner, backup via konsistent databaskopia och en faktisk återläsning före elevanvändning. Ingen extern spårning. Gallring och backupåtkomst fastställs före pilot.

| Samling | Nyckel och innehåll |
|---|---|
| Trail och draft | trail_id, teacher_id, draft_revision, normaliserat dokument, published_version_id, livscykelstatus. |
| Trail version | version_id, trail_id, oföränderligt dokument och mediereferenser, publiceringstid. |
| Session | session_id, trail_id, version_id, student_id, state_revision, aktuell blockposition, genomförda moment och checklistor, fas, praktiska markeringar och kö. Unik elev och lärstig i v1 för återupptagning. Ny genomföranderunda är framtida. |
| Attempt | session_id, block_id, sekvensnummer per block med unik constraint, fas, normaliserat svar, rättningsutfall, hjälpbeskrivning och serverns tid. Första försöket är nummer 1 även efter avbrott. |
| Request receipt | session_id, request_id, strukturell payloadhash och kvitto inklusive ny revision. Unik nyckel gör retry idempotent. |

Vid elevhandling tar servern en kort transaktion, kontrollerar behörighet, återlämnar tidigare kvitto för identisk begäran och avvisar återanvänt ID med ändrad payload. Kontrollera väntad revision efter kvittokontroll och tillåt bara möjliga övergångar från serverns läge. Rätta svar från versionens facit. Skriv försök, state och kvitto tillsammans. Vid gammal state i annan flik svarar servern med konflikt och klienten hämtar kvitterad position. Nätfel visar osparad status och återförsök med samma ID i den öppna vyn. Vid omladdning används senaste kvitterade revision. En oskickad handling kan behöva göras om. Spara före extern filmlänk. Blockets filmkvittens är elevens handling. Praktisk kvittens lagras separat och räknas aldrig som rätt svar.

Repetitionskö är en ordnad mängd block-ID:n, avläst mot sessionens version. Vanliga försök och slutfasförsök använder samma registrering med olika fas. Regler och standarder finns i [v1-kraven](larstig/V1_SPEC.md). Klassrummets dagens FSRS har annan tidsmodell och annat käll-ID, så Lärstig anropar det inte i v1.

## API, MCP och publicering

Import och MCP använder samma applikationstjänst. Begränsa storlek och djup, validera schema, utför semantisk validering och frågetypens faktiska PHP-normalisering. Returnera begripliga fel med JSON-sökväg. Text renderas som text i v1. Hantera externa filmresurser som granskade HTTPS-länkar med ny flik, noopener och noreferrer, utan automatisk hämtning/inbäddning. Begränsa medieformat till appens rasterflöde, kontrollera ägande, filens identitet och alternativtext. Modelltext och externa resurser behandlas som opålitligt innehåll.

Återanvänd api/mcp.php och verktygsregistreringen där åtkomstgränsen håller. Föreslagna verktyg är larstig_schema, larstig_validate, larstig_create, larstig_get, larstig_update och larstig_list. Skapa/uppdatera ger review_url och revision. Uppdatera med förväntad revision och stabilt request_id. Ge en Lärstig-nyckel endast innehållsverktyg och eventuellt ägd media. Ge den varken åtkomst till elevdata, befintliga Quiz-skrivverktyg, publicering eller tilldelning. Läraradministrationen står för publicering, avpublicering och arkivering via sessionsautentiserade, CSRF-skyddade POST-anrop. Elevvyn använder separata routes för visning och handlingar med elevsession, serverägarkontroll och CSRF för skrivning. Använd inga elev-ID:n eller svar i publika URL:er och logga inget rått facit eller elevsvar.
