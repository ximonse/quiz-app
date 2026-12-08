<?php
// Classroom data is separate from public quizzes. All writes use one locked transaction.
require_once __DIR__.'/repetition.php';
if (!defined('CLASSROOM_FILE')) define('CLASSROOM_FILE', DATA_DIR . 'classroom.json');
function classroomRead(): array {
    return readJSON(CLASSROOM_FILE);
}
function classroomUpdate(callable $change) {
    return updateJSONLocked(CLASSROOM_FILE, $change);
}
function classroomOwned(array $data, string $kind, string $id, string $teacher): array {
    $row = $data[$kind][$id] ?? null;
    if (!$row || ($row['teacher_id'] ?? '') !== $teacher) throw new DomainException('Objektet hittades inte.');
    return $row;
}
function classroomText($value, int $max = 100): string {
    if (!is_string($value) || trim($value) === '' || strlen(trim($value)) > $max) throw new DomainException('Fyll i ett giltigt namn.');
    return trim($value);
}
function classroomCode(string $code): string {
    return preg_replace('/[\s-]+/u', ' ', trim(strtr(strtolower($code), ['Å'=>'å','Ä'=>'ä','Ö'=>'ö'])));
}
function classroomCredentials(array $students): array {
    $colors = ['Blå','Grön','Röd','Gul','Vit','Lila','Rosa','Brun','Grå','Svart','Turkos','Orange'];
    $trees = ['Björk','Ek','Tall','Gran','Alm','Asp','Bok','Lönn','Al','Pil','Rönn','Lind','En','Hassel','Sälg','Ceder'];
    $last = ['Hagel','Sol','Vind','Regn','Snö','Moln','Dimma','Hav','Berg','Sjö','Äng','Dal','Ö','Strand','Skog','Frost','Stjärna','Måne','Gryning','Skymning','Bäck','Fors','Våg','Sand','Sten','Is','Ljus','Glöd','Källa','Dagg','Åska','Bris'];
    $tries=0;
    do {
        if (++$tries>1000) throw new DomainException('Kunde inte skapa fler unika ordkoder.');
        $code = $colors[random_int(0,count($colors)-1)].' '.$trees[random_int(0,count($trees)-1)].' '.$last[random_int(0,count($last)-1)];
        $exists = false;
        foreach ($students as $student) if (classroomCode($student['code']) === classroomCode($code)) $exists = true;
    } while ($exists);
    return ['code'=>$code] + classroomNewPin();
}
// Ny PIN och QR utan att röra befintlig data. password_hash kostar ett par hundra
// millisekunder per elev, så den som byter PIN för många elever ska kunna hasha
// FÖRE skrivlåset tas — annars väntar varje elevs quizsparning på det låset.
function classroomNewPin(): array {
    $pin = str_pad((string)random_int(0,9999),4,'0',STR_PAD_LEFT);
    return ['pin'=>$pin,'pin_hash'=>password_hash($pin,PASSWORD_DEFAULT),'qr'=>bin2hex(random_bytes(24))];
}
function classroomStudent(?array $data = null): ?array {
    $session = $_SESSION['pupil'] ?? null;
    if (!$session || ($session['expires'] ?? 0) < time()) return null;
    $data = $data ?? classroomRead();
    $student = $data['students'][$session['id']] ?? null;
    if (!$student || empty($student['active']) || ($student['version'] ?? 1) !== $session['version']) return null;
    return $student;
}
function classroomLogin(string $code, string $qr, string $pin): bool {
    $id = classroomUpdate(function (&$data) use ($code,$qr,$pin) {
        $now = time();
        $data['login_limits'] = array_filter($data['login_limits'] ?? [], fn($r)=>$r['until']>$now);
        $studentId = null;
        foreach ($data['students'] ?? [] as $sid=>$s) {
            if (($qr !== '' && hash_equals($s['qr'],$qr)) || ($qr === '' && classroomCode($s['code']) === classroomCode($code))) { $studentId=$sid; break; }
        }
        // Both login routes share a per-account limit. The IP limit applies ONLY when
        // the code or QR matched no pupil, because its job is to throttle someone
        // enumerating unknown codes. A whole class sits behind one school IP, so
        // counting their PIN typos there locked out everyone in the room — including
        // pupils typing correctly — once 60 mistakes landed within the window.
        // Guessing the PIN of a known account stays capped at 8 attempts.
        $account = hash('sha256','account:'.($studentId ?? classroomCode($code)));
        $ip = hash('sha256','ip:'.($_SERVER['REMOTE_ADDR'] ?? 'local'));
        $limits = [$account=>8];
        if ($studentId === null) $limits[$ip] = 60;
        foreach ($limits as $key=>$limit) {
            if (($data['login_limits'][$key]['count'] ?? 0)>=$limit) return null;
        }
        $student = $data['students'][$studentId] ?? null;
        if (!$student || empty($student['active']) || !preg_match('/^[0-9]{4}$/D',$pin) || !password_verify($pin,$student['pin_hash'])) {
            foreach (array_keys($limits) as $key) {
                $row = $data['login_limits'][$key] ?? ['count'=>0,'until'=>$now+900];
                $row['count']++; $data['login_limits'][$key]=$row;
            }
            return null;
        }
        unset($data['login_limits'][$account]);
        return $studentId;
    });
    if (!$id) return false;
    $student=classroomRead()['students'][$id];
    session_regenerate_id(true);
    unset($_SESSION['teacher_id'],$_SESSION['teacher_name'],$_SESSION['super_admin']);
    $_SESSION['pupil']=['id'=>$id,'version'=>$student['version'] ?? 1,'expires'=>time()+8*3600];
    return true;
}
function classroomRecipients(array $data, array $assignment): array {
    $target=classroomOwned($data,$assignment['target_type'],$assignment['target_id'],$assignment['teacher_id']);
    if ($assignment['target_type']==='students') {
        return in_array($assignment['kind'],['quiz','trail'],true) && !empty($target['active']) ? [$assignment['target_id']=>$target] : [];
    }
    $students=[];
    foreach ($data['students'] ?? [] as $id=>$s) {
        if (empty($s['active']) || $s['teacher_id']!==$assignment['teacher_id']) continue;
        if ($assignment['target_type']==='classes' ? $s['class_id']===$assignment['target_id'] : in_array($id,$target['students'],true)) $students[$id]=$s;
    }
    return $students;
}
function classroomAllowed(array $data, array $student, array $assignment): bool {
    if ($student['teacher_id']!==$assignment['teacher_id']) return false;
    try { return isset(classroomRecipients($data,$assignment)[$student['id']]); }
    catch (DomainException $e) { return false; }
}
function classroomContent(array $assignment, ?string $studentId=null): ?array {
    if ($assignment['kind']==='trail') {
        require_once __DIR__.'/larstig.php';
        static $trailDatabase;
        try {
            $trailDatabase ??= trailDb();
            return trailAssignmentContent($trailDatabase, $assignment['content_id'], $assignment['teacher_id'], $studentId);
        } catch (QuizAiError | PDOException $e) {
            return null;
        }
    }
    if ($assignment['kind']==='material') return ['title'=>$assignment['title']];
    $file=$assignment['kind']==='deck' ? DATA_DIR.'flashcards.json' : QUIZZES_FILE;
    $items=is_file($file) ? json_decode(file_get_contents($file),true) : [];
    $item=$items[$assignment['content_id']] ?? null;
    if (!$item || ($item['teacher_id'] ?? '')!==$assignment['teacher_id'] || ($item['active'] ?? true)===false) return null;
    if ($assignment['kind']!=='deck') {
        require_once __DIR__.'/../ai/quiz-service.php';
        try { $item=aiStudentQuiz($item); } catch (QuizAiError $e) { return null; }
        if ($assignment['kind']==='cards' && empty($item['settings']['generate_flashcards'])) return null;
    }
    return $item;
}
function classroomTrailPupilState(?array $content): array {
    return match ($content['progress'] ?? 'new') {
        'started' => ['state'=>'started','label'=>'Påbörjat','action'=>'Fortsätt','todo'=>true],
        'done' => ['state'=>'done','label'=>'Klart','action'=>'Öppna igen','todo'=>false],
        default => ['state'=>'new','label'=>'Inte påbörjat','action'=>'Börja','todo'=>true],
    };
}
function classroomAttempts(array $data, string $assignment, string $student): array {
    $rows=array_values(array_filter($data['attempts'] ?? [],fn($a)=>$a['assignment_id']===$assignment && $a['student_id']===$student));
    usort($rows,fn($a,$b)=>strcmp($b['updated'],$a['updated']));
    return $rows;
}
function classroomStatus(array $rows, string $kind): string {
    if (!$rows) return $kind==='material'?'Inte hämtad':'Inte påbörjat';
    if ($kind==='material') return 'Hämtad';
    if ($kind==='cards' || $kind==='deck') return 'Övat';
    foreach ($rows as $a) if ($a['completed']) return 'Klart';
    return 'Påbörjat';
}
// The pupil's own list: a colour state from the best visit, never numbers.
// flawless = finished without a mistake, done = finished with at most 20 % wrong answers,
// shaky = finished with more, started = opened but not finished, new = never opened.
// Flashcards are optional practice and get no judgement.
function classroomPupilState(array $rows, string $kind): array {
    if ($kind==='cards' || $kind==='deck') return ['state'=>'optional','label'=>$rows?'Övat':'Frivillig övning','action'=>$rows?'Öva igen':'Öva','todo'=>false];
    if ($kind==='material') return $rows ? ['state'=>'done','label'=>'Hämtad','action'=>'Hämta igen','todo'=>false] : ['state'=>'new','label'=>'Inte hämtad','action'=>'Hämta PDF','todo'=>true];
    if (!$rows) return ['state'=>'new','label'=>'Inte påbörjat','action'=>'Kör mig!','todo'=>true];
    $finished=array_filter($rows,fn($a)=>!empty($a['completed']));
    if (!$finished) return ['state'=>'started','label'=>'Påbörjat – fortsätt där du var','action'=>'Fortsätt','todo'=>true];
    $share=fn($a)=>($a['wrong'] ?? 0)/max(1,($a['right'] ?? 0)+($a['wrong'] ?? 0));
    $best=min(array_map($share,$finished));
    if ($best==0) return ['state'=>'flawless','label'=>'Klart utan ett enda fel!','action'=>'Kör igen','todo'=>false];
    if ($best<=0.2) return ['state'=>'done','label'=>'Klart','action'=>'Kör igen','todo'=>false];
    return ['state'=>'shaky','label'=>'Klart – kör gärna en gång till','action'=>'Kör igen','todo'=>false];
}
function classroomRecord(array $student, array $input): void {
    classroomUpdate(function (&$data) use ($student,$input) {
        $current=classroomStudent($data);
        if (!$current || $current['id']!==$student['id'] || ($input['student_id'] ?? '')!==$current['id']) throw new DomainException('Logga in igen.');
        $assignment=classroomOwned($data,'assignments',(string)($input['assignment_id'] ?? ''),$student['teacher_id']);
        $content=classroomContent($assignment);
        if (!classroomAllowed($data,$current,$assignment) || !$content) throw new DomainException('Uppgiften är inte tillgänglig.');
        if ($assignment['kind']==='material') throw new DomainException('Använd materiallänken.');
        if ($assignment['kind']==='trail') throw new DomainException('Öppna lärstigen från Mina uppgifter.');
        $id=$input['attempt_id'] ?? '';
        if (!is_string($id) || !preg_match('/^[a-f0-9]{32}$/D',$id)) throw new DomainException('Ogiltigt försök.');
        $old=$data['attempts'][$id] ?? null;
        if ($old && ($old['student_id']!==$student['id'] || $old['assignment_id']!==$assignment['id'])) throw new DomainException('Ogiltigt försök.');
        foreach (['seq','right','wrong','cards'] as $key) if (!isset($input[$key]) || !is_int($input[$key]) || $input[$key]<0 || $input[$key]>100000) throw new DomainException('Ogiltig aktivitet.');
        $answers=$input['answers'] ?? [];
        if (!is_array($answers) || count($answers)>300) throw new DomainException('Ogiltig aktivitet.');
        foreach ($answers as $a) {
            if (!is_array($a) || !isset($a['q'],$a['w']) || !is_string($a['q']) || !preg_match('/^[0-9]{1,6}$/D',$a['q']) || !is_int($a['w']) || $a['w']<0 || $a['w']>1000)
                throw new DomainException('Ogiltig aktivitet.');
        }
        if ($old && $input['seq'] <= $old['seq']) return;
        // Repetitionskort uppdateras utanför detta lås (egen fil); fånga upp
        // bara de NYA svaren sedan sist, och bara för quiz läraren markerat.
        $alreadyApplied=(int)($old['answers_applied'] ?? 0);
        // v1 av repetitionsspelaren kan bara visa enkla fakta/glos-frågor.
        if (count($answers)>$alreadyApplied && $assignment['kind']==='quiz' && in_array($content['type'] ?? '',['fact','glossary'],true) && !empty($content['settings']['spaced_repetition'])) {
            // Längden måste vara null: array_slice tar $length som tredje argument,
            // och preserve_keys som fjärde. Med bara "true" där blev längden 1, så
            // allt utom det första nya svaret tappades medan answers_applied ändå
            // räknade upp till alla — tysta förluster som aldrig retriades.
            // Nycklarna bevaras för att outbox-nyckeln ska bli stabil per svar.
            foreach (array_slice($answers,$alreadyApplied,null,true) as $offset=>$answer) {
                // Persist delivery intent before releasing the classroom lock.
                $data['repetition_outbox'][$id.':'.$offset]=[
                    'student_id'=>$student['id'], 'quiz_id'=>$assignment['content_id'], 'answer'=>$answer
                ];
            }
        }
        $data['attempts'][$id]=[
            'student_id'=>$student['id'],'assignment_id'=>$assignment['id'],'teacher_id'=>$student['teacher_id'],
            // Innehållet sparas på försöket, så övning kan summeras per quiz över
            // flera utdelningar senare, även om uppgiften eller quizet ändras.
            'content_id'=>$assignment['content_id'],'kind'=>$assignment['kind'],
            'seq'=>$input['seq'],'right'=>max($old['right'] ?? 0,$input['right']),'wrong'=>max($old['wrong'] ?? 0,$input['wrong']),
            'cards'=>max($old['cards'] ?? 0,$input['cards']),'completed'=>!empty($old['completed']) || ($input['completed'] ?? false)===true,
            'answers_applied'=>max($alreadyApplied,count($answers)),
            'started'=>$old['started'] ?? gmdate('c'),'updated'=>gmdate('c')
        ];
    });
    // A duplicate sequence must still resume a previously failed delivery.
    foreach (classroomRead()['repetition_outbox'] ?? [] as $requestId=>$entry) {
        if ($entry['student_id']!==$student['id']) continue;
        repetitionRecordAnswers($entry['student_id'],$entry['quiz_id'],[$entry['answer']],$requestId);
        classroomUpdate(function (&$data) use ($requestId) { unset($data['repetition_outbox'][$requestId]); });
    }
}
function classroomResultIdentity(array $input): void {
    $student=classroomStudent();
    if (($input['student_id'] ?? null)!==($student['id'] ?? null)) {
        http_response_code(401); header('Content-Type: application/json'); exit(json_encode(['error'=>'Eleven har bytts. Ladda om sidan och logga in igen.']));
    }
}
function classroomEscape($value): string { return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8'); }
function classroomPlayer(string $contentId, string $kind): void {
    $student=classroomStudent();
    $loginUrl='../student/';
    if ($kind==='quiz' && $contentId!=='' && ($_GET['from'] ?? null)==='qr') $loginUrl.='?quiz='.rawurlencode($contentId);
    if (!$student) {
        if (isset($_GET['assignment']) || $loginUrl!=='../student/') { header('Location: '.$loginUrl); exit; }
        return;
    }
    header('Cache-Control: no-store');
    $data=classroomRead(); $assignment=null;
    if (isset($_GET['assignment'])) {
        $candidate=$data['assignments'][$_GET['assignment']] ?? null;
        if ($candidate && $candidate['content_id']===$contentId && $candidate['kind']===$kind && classroomAllowed($data,$student,$candidate)) $assignment=$candidate;
    } else {
        foreach ($data['assignments'] ?? [] as $candidate) if ($candidate['content_id']===$contentId && $candidate['kind']===$kind && classroomAllowed($data,$student,$candidate)) { $assignment=$candidate; break; }
    }
    if (isset($_GET['assignment']) && (!$assignment || !classroomContent($assignment))) { http_response_code(403); exit('Uppgiften är inte tillgänglig.'); }
    $GLOBALS['classroom_player']=['student'=>$student,'assignment'=>$assignment,'loginUrl'=>$loginUrl];
}
// $back: the quiz's start page. Players pass it so a pupil without an account gets
// "← Start" here instead of a login link; pages without it keep the login link.
function classroomPlayerBar(?string $back = null): void {
    $context=$GLOBALS['classroom_player'] ?? null;
    $link='color:var(--accent,#1f4f99);text-decoration:none;font-weight:600';
    echo '<div class="classroom-bar" style="box-sizing:border-box;max-width:var(--bar-width,none);margin:0 auto;padding:8px 16px 0;display:flex;align-items:center;gap:6px 18px;flex-wrap:wrap;color:var(--text-primary,#111c2b);font:15px/1.4 system-ui,sans-serif">';
    if (!$context) {
        echo $back !== null ? '<a href="'.classroomEscape($back).'" style="'.$link.'">&larr; Start</a></div>' : '<a href="../student/">Elevinloggning</a></div>';
        return;
    }
    echo '<a href="../student/" style="'.$link.'">&larr; Mina uppgifter</a><span>'.classroomEscape($context['student']['name']).'</span><form action="'.classroomEscape($context['loginUrl']).'" method="post" style="margin:0 0 0 auto">'.csrfField().'<button name="action" value="logout" style="background:none;border:0;padding:0;margin:0;border-radius:4px;cursor:pointer;color:var(--accent,#1f4f99);font:inherit;font-weight:400;text-decoration:underline">Logga ut / byt elev</button></form></div>';
    if (!isset($_GET['preview'])) {
        $settings=['assignment_id'=>$context['assignment']['id'] ?? null,'student_id'=>$context['student']['id'],'kind'=>$context['assignment']['kind'] ?? null,'csrf'=>getCsrfToken()];
        echo '<script>window.classroomContext='.json_encode($settings,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).';</script><script src="../engine/classroom.js?v='.filemtime(__DIR__.'/../engine/classroom.js').'"></script>';
    }
}
