# Förslag: fliken Aktivitet — vem har övat, när, hur mycket och hur bra

Status: **byggt** 2026-12-10 i `admin/activity.php` + `includes/activity.php`,
efter Simons val av vad som räknas, golvet för Bäst och en rad per elev. Skissen
som låg till grund: [aktivitet-skiss.html](aktivitet-skiss.html) — öppna lokalt
i webbläsaren. Skissen visar inte innehållsfiltret, som lades till efteråt
(avsnitt 2.6).

Beställningen (2026-12-10): fler vyer över övandet — vilka som tränat senast,
vilka som tränat mest idag/veckan/månaden/totalt, vilka som tränat mest *och*
bäst. Sorterbart, filtrerbart per klass, och med möjlighet att välja flera
klasser att jämföra. Plus en knapp i huvudmenyn som visar de ~25 som tränat
senast.

## 1. Fynd — vad som går att räkna ärligt

Allt här är läst i koden, inte antaget.

### Fakta: fyra källor, olika tidsupplösning

| Källa | Fil | Tidsstämpel | Går att tidsfönstra? |
|---|---|---|---|
| Elevens övning på utdelat innehåll | `data/classroom.json` → `attempts` | `started` + `updated` (ISO, UTC) | Ja, per försök |
| Lärstigssvar | SQLite `trail_attempts` | `created` (unix, per svar) | Ja, per svar |
| Quizresultat | `data/quizzes.json` → `results[]` | `timestamp` | Ja, men dubbelräknar — se nedan |
| Repetitionskort | `data/repetition.json` | bara `last_review`, skrivs över | **Nej** — bara "senast" |

### Fakta: inloggad elev skrivs på två ställen

När en inloggad elev kör ett utdelat quiz skriver `api/classroom-activity.php`
ett försök i `classroom.json`, och `api/save-result.php` lägger *samtidigt* ett
resultat i `quizzes.json` med `student_id` satt. Vyn måste alltså räkna från
**en** källa, annars blir volymen dubbel. Förslaget räknar från
`classroom.json` + lärstigen, och lämnar `quizzes.json['results']` till
`admin/stats.php` (där den också bär de oinloggade spelarna).

### Fakta: ett försök kan bara krediteras en dag

Ett `attempt` samlar `right`/`wrong` kumulativt och har bara en `updated`.
Övningen hamnar därför på den dag försöket senast rördes. I praktiken är det
samma dag; sitter en elev över midnatt landar allt på det senare datumet.
Lärstigen har per-svar-stämpel och är exakt.

### Fakta: repetitionen går inte att summera bakåt

`fsrsReview()` skriver över `last_review` varje gång. Det finns ingen logg över
repetitionspass. "Repetition i dag" går att räkna; vecka, månad och totalt gör
det inte. Förslaget visar därför repetitionen som den redan visas i
Uppföljning — förfallna kort just nu — och håller den utanför volymsiffrorna.

### Fakta: tidszon

`repetitionToday()` räknar dygn i UTC, för att matcha FSRS. En lärarvy ska
räkna dygn, veckor och månader i **Europe/Stockholm**, vecka från måndag
(ISO). De två får inte blandas; vyn får sin egen gräns-funktion.

## 2. Vad vyn visar

Ny fjärde flik i huvudmenyn: **Aktivitet** (`admin/activity.php`), bredvid
Innehåll, Klasser, Uppföljning. Läsvy; ingenting skrivs.

### 2.1 Senast övat — det huvudmenyn landar på

De 25 senaste **eleverna** (inte de 25 senaste händelserna): en rad per elev
med vad hon gjorde sist, när, och hur det gick. Det svarar på "vad händer just
nu" utan att fem rader går till samma flitiga elev.

```
Elev            Klass   Senast            Vad                      Resultat
Astrid N.       6A      i dag 10:42       Lärstig: Vikingatiden    12 av 14
Nils P.         6A      i dag 10:40       Quiz: Glosor v.50        18 rätt · 2 fel
Vera L.         6B      i går 14:05       Flashcards: Tyska        40 kort
```

### 2.2 Mest övat — period som flik

Samma tabell, fyra perioder: **i dag · veckan · månaden · totalt**. Perioden är
ett val i adressen (`?period=week`), så en uppdatering eller bakåtknapp ger
samma vy.

```
Elev        Klass  Svar   Rätt   Andel rätt  Pass   Senast
Nils P.     6A     214    193    90 %        9      i dag 10:40
Astrid N.   6A     186    151    81 %        7      i dag 10:42
```

"Svar" = besvarade frågor (`right + wrong` i quiz, antal `trail_attempts` i
lärstigen). Det är den enda enhet de två delar. Flashcards räknas i *kort* och
visas i en egen kolumn, inte inräknat i svar.

### 2.3 Mest och bäst — samma tabell, annan sortering

Varje kolumnrubrik är sorterbar. "Bäst" = högst andel rätt, men **bara bland
elever med minst 20 svar i perioden**, annars toppar den som svarat en fråga
rätt. Tröskeln står synligt i vyn och går att ändra i adressen.

### 2.4 Jämför klasser

Kryssrutor för klasser och grupper, flera samtidigt, valet kvar i adressen
(`?target[]=classes:abc&target[]=groups:xyz`) precis som `followup.php` håller
sitt val. Ovanför tabellen en sammanfattningsrad per vald klass:

```
Klass   Aktiva elever  Övat i perioden  Svar   Andel rätt  Median svar/elev
6A      24             21 (88 %)        3 410  84 %        142
6B      23             12 (52 %)        1 180  79 %        64
```

Det gör jämförelsen läsbar även när klasserna är olika stora — ett rått
totalvärde säger annars mest hur många elever klassen har.

### 2.5 Mitt eget tillägg: **Inte övat**

Den vy jag tror blir mest använd, och som ingen av de beställda ger: eleverna
*utan* aktivitet i perioden, sorterade på hur länge sedan det var. Topplistan
visar dem som redan gör jobbet; den här visar dem som behöver en knuff.

```
Elev          Klass  Senast övat     Dagar sedan  Oläst repetition
Jonas H.      6B     24 nov          16           31 kort
Elsa M.       6A     aldrig          —            —
```

### 2.6 Innehållsfilter: quiz för sig, lärstig för sig

Tillagt på Simons fråga 2026-12-10. **Allt · Quiz · Lärstig · Flashcards**
högst upp, och det gäller alla fem vyerna — också senast övat, så ett filter på
Lärstig inte visar ett quizpass som elevens senaste aktivitet.

- **Quiz** och **Lärstig** är inte samma sorts övning: ett quiz är ett pass med
  frågor, en lärstig ett helt arbetspass. Därför ska de kunna ses var för sig.
- **Flashcards** har ingen andel rätt alls. Med det filtret försvinner
  kolumnerna Svar, Rätt och Andel rätt, och vyn Bäst finns inte — ett kort kan
  inte vara rätt eller fel.
- **Lärstig** visas bara när `LARSTIG_DATA_DIR` är konfigurerad, som i resten
  av appen.

## 3. Avgränsningar

- **Bara inloggade, aktiva elever hos den inloggade läraren.** Oinloggade
  spelare har ingen identitet över tid och kan inte topplistas; de har kvar
  sin vy i `browser-ids.php` och i quizstatistiken.
- **Elevvyn ändras inte.** Elevens egen lista visar med flit färgtillstånd och
  inga siffror (`classroomPupilState()`). Inga topplistor syns för eleverna.
- **Ingen omdesign av befintliga vyer.** Aktivitet använder
  `assets/classroom.css` + `teacher-shell.css`, som Uppföljning.
- **Ingen ny datalagring.** Allt räknas ur det som redan sparas. Vill vi
  senare ha ärlig vecko-/månadsvolym för repetitionen krävs en passlogg; det
  hör till roadmapen, inte hit.

## 4. Bygget, om förslaget går igenom

1. `includes/activity.php` — rena funktioner: periodgränser i Europe/Stockholm,
   aggregering per elev från `attempts` + `trail_attempts`, klassammanfattning.
   Testbart utan HTTP.
2. `admin/activity.php` — vyn: periodflikar, klassurval, sorterbara kolumner.
3. `includes/teacher-shell.php` — fjärde fliken, plus `perTab`-poster så
   sidraden inte blir bara "Logga ut".
4. `tests/` — periodgränser (midnatt, måndag, månadsskifte), att ingen volym
   dubbelräknas, och att en annan lärares elever aldrig syns.

Två filer under ~250 rader, ingen ny beroende.
