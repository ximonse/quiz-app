<?php
// Lärarens aktivitetsvy: vem har övat, när, hur mycket och hur bra.
// Rena funktioner — ingenting här skriver, och ingenting här rör HTTP.
//
// Volymen räknas ur elevernas övning på utdelat innehåll (classroom.json
// attempts) och ur lärstigssvaren (SQLite). quizzes.json['results'] används
// med flit INTE: en inloggad elevs quizpass skrivs i BÅDA — se
// api/classroom-activity.php och api/save-result.php — så den som summerar
// båda källorna får dubbla siffror. Oinloggade spelare finns bara i
// quizzes.json och har ingen identitet över tid; de kan inte summeras per
// person och har kvar sin vy i browser-ids.php och quizstatistiken.
//
// Repetitionen (repetition.json) har bara ett last_review per kort, som
// skrivs över vid varje repetition. Det finns ingen passlogg, så vecko- och
// månadsvolym går inte att återskapa; repetitionen visas som förfallna kort
// i Uppföljning och håller sig utanför siffrorna här.
//
// Ett försök (attempt) samlar right/wrong kumulativt och har bara en updated,
// så övningen krediteras den dag försöket senast rördes. Lärstigen har en
// stämpel per svar och är exakt.
require_once __DIR__.'/classroom-practice.php';

const ACTIVITY_ZONE='Europe/Stockholm';
const ACTIVITY_MIN_ANSWERS=20;   // golv för Bäst: utan det toppar den som svarat en fråga rätt
const ACTIVITY_LATEST_LIMIT=25;  // antal elever i Senast övat
// PDF-utdelningar (kind material) är hämtningar, inte övning, och räknas inte.
// 'deck' och 'cards' är samma sak för eleven: flashcards, utdelade på två vägar.
const ACTIVITY_KINDS=['quiz','cards','deck','trail'];
// Vad som räknas ur classroom.json. En lärstigsutdelning har kind 'trail' men
// lagrar ingen övning där — classroomRecord() avvisar den och hänvisar eleven
// till Mina uppgifter, och svaren hamnar i SQLite. Räknade vi den här skulle
// samma övning summeras två gånger, och som 'kort' dessutom.
const ACTIVITY_ATTEMPT_KINDS=['quiz','cards','deck'];

// Innehållsfilter. Quiz och lärstig kan ses var för sig, eftersom de inte är
// samma sorts övning: ett quiz är ett pass med frågor, en lärstig är ett helt
// arbetspass. Flashcards räknas i kort och bär ingen andel rätt alls.
// "Alla" med samma ord som huvudmenyns innehållsväljare, inte "Allt".
function activityKinds(): array {
    return ['all'=>'Alla','quiz'=>'Quiz','trail'=>'Lärstig','cards'=>'Flashcards'];
}
function activityKindFilter(string $filter): array {
    return match ($filter) {
        'quiz'=>['quiz'],
        'trail'=>['trail'],
        'cards'=>['cards','deck'],
        default=>ACTIVITY_KINDS,
    };
}

function activityZone(): DateTimeZone { return new DateTimeZone(ACTIVITY_ZONE); }

function activityPeriods(): array {
    return ['today'=>'I dag','week'=>'Veckan','month'=>'Månaden','all'=>'Totalt'];
}

// Periodens början som unix-sekund; null betyder "totalt", alltså ingen gräns.
// Dygn, vecka och månad räknas i svensk tid med vecka från måndag (ISO) — inte
// med repetitionToday(), som räknar dygn i UTC för att matcha FSRS.
function activityPeriodStart(string $period, ?DateTimeImmutable $now=null): ?int {
    $now=($now ?? new DateTimeImmutable('now'))->setTimezone(activityZone());
    return match ($period) {
        'today'=>$now->setTime(0,0)->getTimestamp(),
        'week'=>$now->setISODate((int)$now->format('o'),(int)$now->format('W'),1)->setTime(0,0)->getTimestamp(),
        'month'=>$now->setDate((int)$now->format('Y'),(int)$now->format('n'),1)->setTime(0,0)->getTimestamp(),
        default=>null,
    };
}
function activityPeriodLabel(string $period): string {
    return activityPeriods()[$period] ?? activityPeriods()['all'];
}

// Lärstigssvar blir pass: ett pass per elev, lärstig och dag. Ett enskilt svar
// säger ingenting om hur mycket eleven gjorde, och utan den grupperingen vore
// en lärstig med 30 frågor 30 pass medan ett quiz är ett.
function activityTrailSessions(array $answers): array {
    $sessions=[];
    foreach ($answers as $answer) {
        $created=(int)($answer['created'] ?? 0);
        if ($created<=0) continue;
        $date=(new DateTimeImmutable('@'.$created))->setTimezone(activityZone())->format('Y-m-d');
        $key=($answer['student'] ?? '').'|'.($answer['trail'] ?? '').'|'.$date;
        $session=$sessions[$key] ?? [
            'student'=>(string)($answer['student'] ?? ''),'trail'=>(string)($answer['trail'] ?? ''),
            'title'=>(string)($answer['title'] ?? 'Lärstig'),'created'=>0,'right'=>0,'total'=>0,
        ];
        $session['created']=max($session['created'],$created);
        $session['total']++;
        if (!empty($answer['correct'])) $session['right']++;
        $sessions[$key]=$session;
    }
    return array_values($sessions);
}

function activityEmptyRow(array $student): array {
    return [
        'name'=>(string)($student['name'] ?? ''),'class_id'=>(string)($student['class_id'] ?? ''),
        'answers'=>0,'right'=>0,'cards'=>0,'passes'=>0,
        'latest'=>null,'latest_label'=>'','latest_kind'=>'','latest_result'=>'',
    ];
}
// Senast övat gäller alltid hela historiken, oavsett period: annars kan inte
// "Inte övat" säga hur länge sedan det var.
function activityNoteLatest(array &$row, int $when, string $label, string $kind, string $result): void {
    if ($row['latest']!==null && $when<=$row['latest']) return;
    $row['latest']=$when; $row['latest_label']=$label; $row['latest_kind']=$kind; $row['latest_result']=$result;
}

// En rad per elev i $students. Volymen räknas inom $since (null = allt),
// 'latest*' alltid över hela historiken. $kinds avgör vilka sorters övning som
// räknas med — också för senast övat, så ett filter på Lärstig inte visar ett
// quizpass som elevens senaste aktivitet.
function activitySummary(array $data, array $students, array $trailSessions, ?int $since, array $kinds=ACTIVITY_KINDS): array {
    $rows=[];
    foreach ($students as $id=>$student) $rows[$id]=activityEmptyRow($student);
    foreach ($data['attempts'] ?? [] as $attempt) {
        if (!is_array($attempt)) continue;
        $id=(string)($attempt['student_id'] ?? '');
        $kind=(string)($attempt['kind'] ?? '');
        if (!isset($rows[$id]) || !in_array($kind,ACTIVITY_ATTEMPT_KINDS,true) || !in_array($kind,$kinds,true)) continue;
        $when=strtotime((string)($attempt['updated'] ?? ''));
        if ($when===false) continue;
        $right=(int)($attempt['right'] ?? 0); $wrong=(int)($attempt['wrong'] ?? 0); $cards=(int)($attempt['cards'] ?? 0);
        // Titeln tas från utdelningens egen ögonblicksbild, aldrig från quizet:
        // övningen ska synas kvar även när quizet ändrats eller tagits bort.
        $assignment=$data['assignments'][$attempt['assignment_id'] ?? ''] ?? null;
        $label=is_array($assignment) ? (string)($assignment['title'] ?? '') : 'Borttagen utdelning';
        $result=$kind==='quiz' ? $right.' rätt · '.$wrong.' fel' : $cards.' kort';
        activityNoteLatest($rows[$id],$when,$label,$kind,$result);
        if ($since!==null && $when<$since) continue;
        $rows[$id]['passes']++;
        if ($kind==='quiz') { $rows[$id]['answers']+=$right+$wrong; $rows[$id]['right']+=$right; }
        else $rows[$id]['cards']+=$cards;
    }
    if (!in_array('trail',$kinds,true)) return $rows;
    foreach ($trailSessions as $session) {
        $id=(string)($session['student'] ?? '');
        if (!isset($rows[$id])) continue;
        $when=(int)$session['created'];
        activityNoteLatest($rows[$id],$when,(string)$session['title'],'trail',
            (int)$session['right'].' av '.(int)$session['total'].' rätt');
        if ($since!==null && $when<$since) continue;
        $rows[$id]['passes']++;
        $rows[$id]['answers']+=(int)$session['total'];
        $rows[$id]['right']+=(int)$session['right'];
    }
    return $rows;
}

// Andel rätt i procent, eller null när eleven inte svarat något i perioden.
// Noll svar är inte noll procent, och får aldrig visas som det.
function activityShare(array $row): ?int {
    $answers=(int)$row['answers'];
    return $answers>0 ? (int)round((int)$row['right']/$answers*100) : null;
}
function activityTrained(array $row): bool {
    return (int)$row['answers']>0 || (int)$row['cards']>0;
}
function activityMedian(array $values): int {
    if (!$values) return 0;
    sort($values);
    $middle=intdiv(count($values),2);
    return count($values)%2 ? (int)$values[$middle] : (int)round(($values[$middle-1]+$values[$middle])/2);
}
// Sammanfattning för en vald klass eller grupp. Andelen som övat och medianen
// gör jämförelsen läsbar även när mottagarna är olika stora: ett rått totaltal
// säger mest hur många elever gruppen har.
function activityTotals(array $rows, array $memberIds): array {
    $answers=0; $right=0; $cards=0; $trained=0; $volumes=[]; $active=0;
    foreach ($memberIds as $id) {
        if (!isset($rows[$id])) continue;
        $row=$rows[$id];
        $active++;
        $answers+=(int)$row['answers']; $right+=(int)$row['right']; $cards+=(int)$row['cards'];
        $volumes[]=(int)$row['answers'];
        if (activityTrained($row)) $trained++;
    }
    return ['active'=>$active,'trained'=>$trained,'answers'=>$answers,'right'=>$right,'cards'=>$cards,
        'share'=>$answers>0?(int)round($right/$answers*100):null,'median'=>activityMedian($volumes)];
}

// Valda mottagare ur adressen: 'classes:<id>' och 'groups:<id>', flera samtidigt.
// Okända och andras mottagare faller tyst bort, så en gammal länk inte kraschar.
// Bara aktiva elever räknas; en borttagen elevs historik finns kvar i pupil.php.
function activityTargets(array $data, string $teacher, array $selected): array {
    $targets=[];
    foreach ($selected as $value) {
        if (!is_string($value)) continue;
        [$kind,$id]=array_pad(explode(':',$value,2),2,'');
        if (!in_array($kind,['classes','groups'],true)) continue;
        $target=$data[$kind][$id] ?? null;
        if (!is_array($target) || ($target['teacher_id'] ?? '')!==$teacher) continue;
        $ids=[];
        foreach ($data['students'] ?? [] as $sid=>$student) {
            if (($student['teacher_id'] ?? '')!==$teacher || empty($student['active'])) continue;
            $member=$kind==='classes'
                ? ($student['class_id'] ?? '')===$id
                : in_array($sid,$target['students'] ?? [],true);
            if ($member) $ids[]=$sid;
        }
        $targets[$value]=['kind'=>$kind,'name'=>(string)($target['name'] ?? ''),'ids'=>$ids];
    }
    return $targets;
}
// Eleverna i urvalet, en gång var även när hon finns i både en klass och en grupp.
function activityMembers(array $data, array $targets): array {
    $members=[];
    foreach ($targets as $target) foreach ($target['ids'] as $id) {
        $student=$data['students'][$id] ?? null;
        if (is_array($student)) $members[$id]=$student;
    }
    uasort($members,fn($a,$b)=>strnatcmp(classroomFold($a['name']),classroomFold($b['name'])));
    return $members;
}

// Lärstigssvaren för en lärares elever. Två frågor i stället för en join:
// dokumenten är stora, och en join hade släpat med hela dokumentet per svar.
//
// Titeln hämtas ur den version eleven faktiskt arbetade i (trail_sessions.version),
// inte ur t.published: en version skrivs bara vid publicering, så ett opublicerat
// utkasts draft_revision har ingen rad i trail_versions, och en lärstig som
// avpublicerats har published=NULL medan elevernas svar står kvar.
function activityTrailAnswers(PDO $db, string $teacher): array {
    require_once __DIR__.'/larstig.php';
    $titles=[];
    foreach (trailQuery($db,'SELECT DISTINCT s.trail AS trail, v.document FROM trail_sessions s
        JOIN trails t ON t.id=s.trail
        JOIN trail_versions v ON v.id=s.version
        WHERE t.teacher=?',[$teacher]) as $row) {
        $document=json_decode((string)$row['document'],true);
        $titles[$row['trail']]=is_array($document) && ($document['title'] ?? '')!=='' ? (string)$document['title'] : 'Lärstig';
    }
    $answers=[];
    foreach (trailQuery($db,'SELECT a.student, a.correct, a.created, a.trail FROM trail_attempts a
        JOIN trails t ON t.id=a.trail WHERE t.teacher=?',[$teacher]) as $row) {
        $answers[]=['student'=>(string)$row['student'],'correct'=>(int)$row['correct'],
            'created'=>(int)$row['created'],'trail'=>(string)$row['trail'],
            'title'=>$titles[$row['trail']] ?? 'Lärstig'];
    }
    return $answers;
}

// Svensk tid i vyn. Attempts och lärstigssvar lagras i UTC respektive unix.
function activityWhen(?int $when): string {
    if ($when===null) return 'aldrig';
    $stamp=(new DateTimeImmutable('@'.$when))->setTimezone(activityZone());
    $today=(new DateTimeImmutable('now',activityZone()))->setTime(0,0);
    $days=(int)$today->diff($stamp->setTime(0,0))->format('%r%a');
    if ($days===0) return 'i dag '.$stamp->format('H:i');
    if ($days===-1) return 'i går '.$stamp->format('H:i');
    return $stamp->format('Y-m-d H:i');
}
function activityDaysSince(?int $when): ?int {
    if ($when===null) return null;
    $today=(new DateTimeImmutable('now',activityZone()))->setTime(0,0);
    $then=(new DateTimeImmutable('@'.$when))->setTimezone(activityZone())->setTime(0,0);
    return max(0,(int)$then->diff($today)->format('%r%a'));
}
function activityKindLabel(string $kind): string {
    return ['quiz'=>'Quiz','cards'=>'Flashcards','deck'=>'Flashcards','trail'=>'Lärstig'][$kind] ?? '';
}
