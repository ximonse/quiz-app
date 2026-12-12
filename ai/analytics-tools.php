<?php
require_once __DIR__.'/classroom-service.php';
require_once __DIR__.'/quiz-service.php';


// Only fixed, teacher-owned cohorts; no pupil filters or raw records.
function analyticsTools(): array {
    $id=['type'=>'string'];
    $defs=[
        'analytics_quizzes'=>['List owned quiz IDs and titles.',[],[]],
        'analytics_quiz_results'=>['Aggregate recorded classroom attempts for one owned quiz. Counts are not first-attempt accuracy.', ['id'=>$id],['id']],
        'analytics_question_stats'=>['Recorded errors by historical zero-based question index; not error rates.', ['id'=>$id],['id']],
        'analytics_assignments'=>['List owned assignment IDs, kinds, content IDs and titles.',[],[]],
        'analytics_assignment_progress'=>['Aggregate progress for one owned assignment. Learning trails use saved sessions for current recipients and add outcomes per question.', ['assignment_id'=>$id],['assignment_id']],
    ];
    $out=[];
    foreach($defs as $name=>[$description,$properties,$required]) {
        $out[]=['name'=>$name,'description'=>$description,'inputSchema'=>['type'=>'object','properties'=>(object)$properties,'required'=>$required,'additionalProperties'=>false],
            'annotations'=>['readOnlyHint'=>true,'destructiveHint'=>false,'idempotentHint'=>true,'openWorldHint'=>false]];
    }
    return $out;
}
function analyticsCall(array $actor,string $name,array $args): array {
    if (($actor['scope']??'')!=='analytics' || !empty($actor['write'])) throw new QuizAiError('Analytics read-only key required.',403);
    $tool=array_column(analyticsTools(),null,'name')[$name]??null;
    if (!$tool) throw new QuizAiError('Unknown analytics tool.',404);
    $schema=$tool['inputSchema'];
    if (array_diff(array_keys($args),array_keys((array)$schema['properties'])) || array_diff($schema['required'],array_keys($args))) throw new QuizAiError('Unexpected or missing arguments.');
    $teacher=$actor['teacher_id'];
    if ($name==='analytics_quizzes') {
        $rows=[];
        foreach(aiRead(QUIZZES_FILE) as $id=>$quiz) {
            if (!is_array($quiz) || ($quiz['teacher_id']??null)!==$teacher) continue;
            $rows[]=['id'=>(string)$id,'title'=>$quiz['title']??''];
        }
        return ['quizzes'=>$rows];
    }
    $data=aiClassroomRead();
    if ($name==='analytics_assignments') {
        $rows=[];
        foreach ($data['assignments'] ?? [] as $id=>$assignment) {
            if (!is_array($assignment) || ($assignment['teacher_id'] ?? null)!==$teacher) continue;
            $rows[]=['id'=>(string)$id,'kind'=>$assignment['kind'],'content_id'=>$assignment['content_id'],'title'=>$assignment['title']];
        }
        return ['assignments'=>$rows];
    }
    if ($name==='analytics_question_stats') {
        $id=aiText($args['id'],'id',100);
        $quiz=aiOwn(aiRead(QUIZZES_FILE),$id,$teacher);
        $modern=isset($quiz['items']);
        $stats=$modern ? [] : aiRead(STATS_FILE);
        $records=$modern ? ($quiz['results']??[]) : ($stats[$id]['attempts']??[]);
        $cohort=[]; $counts=[];
        foreach($records as $row) {
            if (!is_array($row)) continue;
            $sid=$row['student_id']??null;
            if (!is_string($sid) || ($data['students'][$sid]['teacher_id']??null)!==$teacher) continue;
            $errors=$modern ? ($row['errors']??null) : ($row['question_errors']??null);
            if (!is_array($errors)) continue;
            $cohort[$sid]=true;
            foreach($errors as $key=>$error) {
                $index=$modern ? (is_array($error)?($error['item_index']??null):null) : $key;
                $n=$modern ? 1 : $error;
                if ((!is_int($index) && !(is_string($index)&&ctype_digit($index))) || (int)$index<0 || (int)$index>10000 || !is_int($n) || $n<=0) continue;
                $counts[(int)$index][$sid]=($counts[(int)$index][$sid]??0)+$n;
            }
        }
        $rows=[];
        foreach($counts as $index=>$byPupil) {
            $rows[]=['question_index'=>$index,'recorded_errors'=>array_sum($byPupil),'pupils_with_recorded_errors'=>count($byPupil)];
        }
        usort($rows,fn($a,$b)=>$b['recorded_errors']<=>$a['recorded_errors'] ?: $a['question_index']<=>$b['question_index']);
        return ['source'=>$modern?'saved_results':'legacy_statistics','questions'=>$rows,
            'limitations'=>['Only verified pupil IDs and records with error data. Historical indices may not match current questions. An error count is the number of saved error entries (or legacy error counts), including retries and, for sort quizzes, misplaced objects. No exposure denominator or first-attempt accuracy. Empty output does not imply no errors.']];
    }
    $assignmentId=null;
    if ($name==='analytics_quiz_results') {
        $id=aiText($args['id'],'id',100);
        aiOwn(aiRead(QUIZZES_FILE),$id,$teacher);
    } else {
        $assignmentId=aiText($args['assignment_id'],'assignment_id',100);
        try {
            $assignment=classroomOwned($data,'assignments',$assignmentId,$teacher);
        } catch (DomainException $e) {
            throw new QuizAiError('Assignment not found.',404);
        }
        if ($assignment['kind']==='trail') return analyticsTrailProgress($data,$assignment);
    }
    $pupils=[]; $attempts=0;
    $counts=['completed_records'=>0,'incomplete_records'=>0,'unknown_completion_records'=>0];
    $contributors=array_fill_keys(array_keys($counts),[]);
    foreach($data['attempts']??[] as $row) {
        if (!is_array($row)) continue;
        $aid=$row['assignment_id']??null;
        $sid=$row['student_id']??null;
        if (!is_string($aid) || !is_string($sid)) continue;
        $assignment=$data['assignments'][$aid]??null;
        if (!$assignment || ($assignment['teacher_id']??null)!==$teacher || ($row['teacher_id']??null)!==$teacher ||
            ($data['students'][$sid]['teacher_id']??null)!==$teacher) continue;
        if ($assignmentId!==null ? $aid!==$assignmentId : (($assignment['kind']??'')!=='quiz' || ($assignment['content_id']??'')!==$id)) continue;
        $pupils[$sid]=true; $attempts++;
        $cell=match ($row['completed'] ?? null) {
            true=>'completed_records',
            false=>'incomplete_records',
            default=>'unknown_completion_records',
        };
        $counts[$cell]++;
        $contributors[$cell][$sid]=true;
    }
    return ['suppressed'=>false,'source'=>'classroom','distinct_recorded_pupils'=>count($pupils),'recorded_attempts'=>$attempts,
        'limitations'=>['Cumulative classroom records, not per-answer logs. A pupil can contribute to multiple completion cells. Missing activity is not failure. Completion is not mastery.']]+$counts;
}

// The owning teacher already sees every individual result in the app, so no
// cohort or cell minimum applies. Scope and ownership checks still do.
function analyticsSuppressed(): array {
    return ['suppressed'=>true,'reason'=>'Assignment recipients are unavailable.'];
}

function analyticsTrailProgress(array $data, array $assignment): array {
    require_once __DIR__.'/../includes/larstig.php';
    try {
        $db=trailDb(readOnly:true);
        trailGet($db,$assignment['content_id'],$assignment['teacher_id']);
    } catch (PDOException $e) {
        throw new QuizAiError('Learning trail progress is unavailable.',503);
    }
    try {
        $remaining=classroomRecipients($data,$assignment);
    } catch (DomainException $e) {
        return analyticsSuppressed();
    }
    $total=count($remaining);
    $questions=analyticsTrailQuestions($db,$assignment,$remaining);
    $counts=['not_started_pupils'=>0,'in_progress_pupils'=>0,'completed_pupils'=>0];
    $sessions=trailQuery($db,'SELECT s.student, s.state FROM trail_sessions s
        JOIN trail_versions v ON v.id=s.version AND v.trail=s.trail WHERE s.trail=?',[$assignment['content_id']]);
    while ($session=$sessions->fetch(PDO::FETCH_ASSOC)) {
        $id=$session['student'];
        if (!isset($remaining[$id])) continue;
        $state=json_decode($session['state'],true,flags:JSON_THROW_ON_ERROR);
        $counts[!empty($state['finished'])?'completed_pupils':'in_progress_pupils']++;
        unset($remaining[$id]);
    }
    $counts['not_started_pupils']=count($remaining);
    return ['suppressed'=>false,'source'=>'learning_trail_sessions','current_recipients'=>$total,
        'limitations'=>['Only current active recipients. A saved session belongs to the trail, not the assignment. Completion records reaching the end, not mastery.',
            'Per question: first-attempt outcome per pupil; unresolved means the pupil moved on without a correct answer.']]+$counts+['questions'=>$questions];
}

// The same per-question summary as the teacher's follow-up view (6.4), as counts only.
function analyticsTrailQuestions(PDO $db, array $assignment, array $recipients): array {
    require_once __DIR__.'/../includes/larstig-report.php';
    $report=trailQuestionReport($db,$assignment['content_id'],$assignment['teacher_id'],array_map(static fn()=>'',$recipients));
    return array_map(static function (array $q): array {
        $wrong=[];
        foreach ($q['wrong'] as $label=>$entry) {
            $wrong[]=['answer'=>trim(html_entity_decode(strip_tags((string)$label),ENT_QUOTES)),'answers'=>$entry['answers'],'pupils'=>$entry['pupils']];
        }
        return ['prompt'=>$q['prompt'],'moment'=>$q['moment'],'reached_pupils'=>$q['reached'],'outcomes'=>$q['counts'],'wrong_answers'=>$wrong];
    },$report['questions']);
}
