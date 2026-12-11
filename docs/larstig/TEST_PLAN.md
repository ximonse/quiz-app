# Verifiering av Lärstig

Kör med syntetiska konton, quiz, media och innehåll. [Utvecklingsguiden](../development.md) anger npm test, webbläsarprov och lokal teststart. Använd CI:s PHP/Node-miljö där det är möjligt. Kör befintliga PHP-, Node-, HTTP- och Chromium-sviter efter delad kod. Verifiera aktuell och äldre Quiz, fact/glossary/image_choice/sort/order, klassrumsuppdrag, uppläsning, preview, befintliga länkar, resultatform, äldre JSON och tidslås.

## Automatiska prov

| Område | Prov och förväntat utfall |
|---|---|
| Schema och semantik | Giltigt versionerat exempel accepteras som utkast. Avvisa okänd version/typ, fel fält och svarsmall, överskriden storlek, dubblett-ID, trasig stödlänk, obehörigt quiz/media och otillåten extern URL. Platshållare blockerar publicering men tillåts i utkast. |
| Frågor i två värdar | Samma fråga och råa val i Quiz och Lärstig. För de fem gemensamma typerna, kontrollera stabil alternativordning, rätt/fel, relevanta partiella utfall och återkoppling. Jämför PHP/JS-bedömare. Prova Lärstigs Peka ut på bilden separat med ritade ytor, tangentbordsval, omförsök och återupptagning. |
| Progressionsregler | Testa båda lägen av kräv rätt och slutrepetition, rätt vid första försöket, fel följt av rätt, avsiktlig vidaregång efter gräns, direkta omförsök i både arbetet och repetitionen, två respektive tre omförsök, deduplicering och tom kö. Första och senare registreras var för sig. Textstöd, facit och olöst status registreras korrekt. |
| Lagring och återupptagning | Omladdning, ny session, nytt fönster, flikstängning och nätavbrott. Dubbelklick och retry med samma ID, återanvänt ID med ändrad payload, två samtidiga flikar, atomisk rollback och konflikthantering. För gammal version eller otillåten övergång blir inget skrivet. |
| Elevflöde | Materialstatus återställs. Filmknappen öppnar videolagret vid rätt moment. Att öppna eller stänga lagret eller reservlänken kvitterar inte filmsteget. Praktik kvitteras utan rättningsutfall. Stegraden bevarar genomförda moment och avslutet visar nästa handling. |
| Livscykel | Preview med rätt/fel och repetition skapar inga elevförsök. Revisionskonflikt vid publicering. Påbörjat arbete fortsätter med version A när B publiceras. Ny elev får B. Normal avpublicering spärrar nya starter. Arkivering bevarar historik. |
| Behörigheter | Lärare A och B, elev A och B, utloggad och MCP-aktör. Ägarskap, åtkomst till egen session, icke-mottagare, CSRF, minimal elevpayload, avgränsad nyckel och inga elevdata i innehållssvar. Testa text som återges ordagrant och semantiskt avvisade länkar. |
| Belastning och backup | Syntetisk hel klass som sparar tätt. Mät svarstid och skrivkonflikter, kontrollera att inga försök gått förlorade. Ta en konsistent kopia och återställ läsbar version, historik och kön i separat miljö. |

## Manuellt inför pilot

Kör ett helt lärar- och elevflöde enligt [nästa etapp](NEXT_SESSION.md). Använd hävarmsexemplet som kompletterande testfixtur och prova film med en verifierad resurs. Kör på mobil, surfplatta och dator samt på de fysiska enheter där pilotklassen arbetar. Kontrollera tangentbord, skärmläsare, fokus efter övergång, status utan färg, tryckytor, kontrast, reducerad rörelse, alternativ till drag, och uppläsning på begäran i relevant språk på iPad/Safari. Låt läraren bedöma instruktioner, återkoppling, arbetsmängd, bild, verifierad film och avslut. Kontrollera lagringen med syntetisk driftkonfiguration. När den avsedda katalogen ligger under webbroten, verifiera att Apache spärrar en läsbar testfil, databasen och sidofilerna via HTTP. Logga testversion, resultat och kvarstående begränsningar i STATUS.
