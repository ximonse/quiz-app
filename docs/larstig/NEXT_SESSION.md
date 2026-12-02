# Uppdraget för kodsessionen · etapp 1

Simon godkände att vi genomför **etapp 1 i utvecklingsplanen**. Läs [STATUS](STATUS.md), [v1-krav](V1_SPEC.md), [vision](VISION.md) och [arkitekturens frågegräns](../ARCHITECTURE.md#frågekomponenten).

- Kartlägg den enskilda fact-flervalsinteraktionen i play/quiz.php och dokumentera det befintliga renderings- och svarskontraktet kort.
- Extrahera minsta monterbara frågekomponent och använd den från den befintliga Quiz-vyn. Låt QuizEngine behålla egen kö, faser och resultaträkning. Samma interaktion ska gå att montera i en isolerad syntetisk testvärd där värden styr feedback.
- Verifiera rätt, fel, fokus, uppläsning, befintliga svarsalternativ och återkoppling. Kör befintliga relevanta Quiz-, lagrings- och webbläsarregressioner. Lägg vid behov till ett riktat prov som visar samma komponent i två värdar.
- Avsluta med STATUS, verifierat utfall och en kort rekommendation om nästa typgräns. Etappen omfattar komponentgränsen och Quiz-regression. Lärstig-lagring, MCP, publicering och ny elevroute hör till senare etapper.
