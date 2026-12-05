# Quiz App

## Författa innehåll

När Simon ber om en lärstig eller ett quiz, börja i motsvarande rutin i
`C:/Users/ximon/Hermes Vault/Skola och lektioner/Rutiner/` när den är åtkomlig.
Lärstigrutinen styr gemensam planering, godkännande av elevutkast och
granskning. [Författarguiden](docs/larstig/AUTHORING_GUIDE.md) och
[AI-guiden](docs/ai-connection.md) beskriver innehåll, frågor och behörigheter.
Använd [JSON-prompten](docs/larstig/JSON_PROMPT.md) för ett författarflöde utan MCP.

## Utveckla appen

Börja i [PROJECT.md](PROJECT.md) för befintligt Quiz. För Lärstig, läs [STATUS](docs/larstig/STATUS.md) först, sedan [v1-kraven](docs/larstig/V1_SPEC.md), [visionen](docs/larstig/VISION.md) och den aktuella etappen i [utvecklingsplanen](docs/larstig/IMPLEMENTATION_PLAN.md).

- Arbeta inom beställd etapp. Lägg större förbättringsförslag och framtida funktioner i [roadmapen](docs/larstig/ROADMAP.md).
- Återanvänd kod där kontraktet håller. Bevara Quiz, äldre data, URL:er och tillgänglighet. Motivera nya beroenden.
- Skydda elevdata. Verifiera i syntetisk testmiljö enligt [utvecklingsguiden](docs/development.md) och [Lärstigs testplan](docs/larstig/TEST_PLAN.md).
- Dokumentera betydelsefulla beslut i [beslutsregistret](docs/DECISIONS.md). Uppdatera STATUS efter varje Lärstig-session och ange vad som verifierades och vad som återstår.
- Destruktiva ändringar och produktionsdrift kräver godkännande.
