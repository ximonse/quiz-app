# Lärstig v1.0

Produktkrav nedan gäller målversionen. Produktbeslut och föreslagna standarder framgår av [beslutsregistret](../DECISIONS.md).

## Elevflöde och innehåll

Elev öppnar via länk och befintlig elevinloggning. Piloten är för inloggade elever. Fokusläget visar stegrad med genomfört, aktuellt och återstående, arbetsmängd, eventuell frågeposition och nästa handling. Introduktion visar mål, arbetets omfattning, material, eventuell tid och vad som händer sist. Moment kan blanda block med text, bild, frågor, checklistor, film och praktiska instruktioner. Avslutet sammanfattar arbetet och ger en konkret nästa handling.

Tillbaka kan visa tidigare genomförda steg. Nästa visas i elevvyn och aktiveras när kraven för att gå vidare är uppfyllda. Återbesök ändrar inte redan genomförda steg och kan återgå till den sparade arbetspositionen. Text och bild kvitteras med Nästa. Obligatoriska material ska markeras före nästa moment. Filmknappen finns ovanför frågor och arbetssteg som hör till filmen. Spelaren öppnas i ett videolager över momentet. Filmlänkar som spelaren saknar stöd för öppnas i en ny flik. Eleven kvitterar visningen för att öppna nästa block. Praktiskt arbete markeras uttryckligen som genomfört av eleven. Frågor använder Quiz fem frågetyper eller Lärstigs egen typ Peka ut på bilden. Svar rättas på servern. Undervisningstexten kan öppnas intill relevanta frågor med bibehållen position och svarsinmatning. Högtalarikonen slår uppläsningen av eller på. När uppläsningen är på läser ett långt tryck (800 ms) upp den text eleven håller på. Uppspelningen begärs medan eleven fortfarande håller på texten.

## Föreslagna standarder och regler

| Inställning | Standard | Beteende |
|---|---|---|
| requireCorrect | false | När true får eleven försöka igen direkt med återkoppling före vidaregång. |
| repeatWrongAtEnd | true | Fel som fortfarande är olösta när eleven går vidare läggs en gång i slutkön. En fråga som rättats före vidaregång tas bort. |
| maxImmediateRetries | 2, tillåtet 2–3 | Antalet direkta omförsök efter första felsvaret i respektive fas. Vid gränsen visas hjälp och en väg vidare med olöst status. |
| Repetitionsregel | FIFO | Genererad fas mellan ordinarie arbete och avslut. Upprepa den aktuella frågan direkt efter felsvar upp till gränsen. Gå sedan vidare i kön vid rätt svar eller när eleven väljer att fortsätta med frågan olöst. Tom kö hoppar över fasen. |

Fortsatt arbete efter fel kräver en avsiktlig elevhandling. Efter ett felsvar kan eleven göra direkta omförsök på samma fråga, både i arbetet och i slutrepetitionen. Vid gränsen får eleven fortsätta även om frågan är olöst. När krav på rätt är avstängt får eleven i ordinarie arbete också välja att gå vidare före gränsen. Undantaget kan följas av repetition om den är på. Utan slutrepetition kan ordinarie arbete avslutas med olösta frågor. Genomfört arbete ligger kvar när repetition börjar. Registrera alla svar med första försöket separat, fas och stöd som visats före svaret. Om en typ visar facit, skilj det från stödtext och spara exponeringen på servern innan nästa svar. Visa aldrig ett assisterat svar som oberoende behärskning.

Hämta kvitterad position, uppfyllda kriterier, tidigare svar och kö efter omladdning, stängd flik, filmlänk och ny inloggning. Visa begriplig status vid sparfel och undvik dubbla handlingar. UI och server får endast markera lyckad sparning efter kvitto.

## Lärare och leverans

Validera JSON från import och MCP genom samma regler. Lista utkast och publicerade, förhandsgranska hela elevflödet, publicera aktuell revision, avpublicera, arkivera och kopiera delningslänk. Genomgången som elev är ett råd och ingen spärr: en oprövad version går att publicera efter en bekräftelse, och läraren får veta att den inte är genomgången (D30). Webbgränssnittet erbjuder utdelning till klass och enskild elev. Läraråtkomst via MCP erbjuder utdelning till klass. Förhandsgranskning ska ha alla interaktioner inklusive rätt/fel, uppläsning, repetition och avslut, utan elevskrivningar. Läraren kan också hoppa mellan moment och slutföra granskningen vid avslutet utan att besvara frågor eller göra uppgifter. Behåll tidigare innehållsversion för startade sessioner efter normal uppdatering. Kontrollera ägarskap och elevbehörighet, och exponera enbart elevens egen progression. UI ska stödja mobil, surfplatta, dator, tangentbord, synligt fokus, status utan färg, alternativ till drag och reducerad rörelse.

V1 är accepterad när samtliga relevanta automatiska och manuella prov i [testplanen](TEST_PLAN.md) passerar, med befintliga quiz och data bevarade. [Roadmapen](ROADMAP.md) anger uppskjuten omfattning.
