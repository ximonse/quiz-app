<?php
require_once __DIR__.'/teacher-tools.php';

// Only fixed, teacher-owned cohorts; no pupil filters or raw records.
function analyticsTools(): array {
    $id=['type'=>'string'];
    $defs=[
        'analytics_quizzes'=>['List owned quiz IDs and titles.',[],[]],
        'analytics_quiz_results'=>['Aggregate recorded classroom attempts for one owned quiz. Counts are not first-attempt accuracy.', ['id'=>$id],['id']],
        'analytics_question_stats'=>['Recorded errors by historical zero-based question index; not error rates.', ['id'=>$id],['id']],
        'analytics_assignment_progress'=>['Aggregate recorded completion for one owned assignment; coverage depends on classroom records.', ['assignment_id'=>$id],['assignment_id']],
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
            if (($quiz['teacher_id']??null)!==$teacher) continue;
            $rows[]=['id'=>(string)$id,'title'=>$quiz['title']??''];
        }
        return ['quizzes'=>$rows];
    }
    $data=aiClassroomRead();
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
            if(count($byPupil)<5 || count($cohort)-count($byPupil)<5) continue;
            $rows[]=['question_index'=>$index,'recorded_errors'=>array_sum($byPupil),'pupils_with_recorded_errors'=>count($byPupil)];
        }
        usort($rows,fn($a,$b)=>$b['recorded_errors']<=>$a['recorded_errors']);
        return ['source'=>$modern?'saved_results':'legacy_statistics','questions'=>$rows,
            'limitations'=>['Only verified pupil IDs and records with error data. Small cells suppressed. Historical indices may not match current questions. No exposure denominator or first-attempt accuracy. Empty output does not imply no errors.']];
    }
    $assignmentId=null;
    if ($name==='analytics_quiz_results') {
        $id=aiText($args['id'],'id',100);
        aiOwn(aiRead(QUIZZES_FILE),$id,$teacher);
    } else {
        $assignmentId=aiText($args['assignment_id'],'assignment_id',100);
        teacherAiOwned($data,'assignments',$assignmentId,$teacher);
    }
    $pupils=[]; $attempts=0; $complete=0; $incomplete=0; $unknown=0;
    foreach($data['attempts']??[] as $row) {
        $aid=$row['assignment_id']??'';
        $assignment=$data['assignments'][$aid]??null;
        $sid=$row['student_id']??'';
        if (!$assignment || ($assignment['teacher_id']??null)!==$teacher || ($row['teacher_id']??null)!==$teacher ||
            ($data['students'][$sid]['teacher_id']??null)!==$teacher) continue;
        if ($assignmentId!==null ? $aid!==$assignmentId : (($assignment['kind']??'')!=='quiz' || ($assignment['content_id']??'')!==$id)) continue;
        $pupils[$sid]=true; $attempts++;
        if (($row['completed']??null)===true) $complete++;
        elseif (($row['completed']??null)===false) $incomplete++;
        else $unknown++;
    }
    // Suppress small cohorts and small nonzero completion cells.
    if(count($pupils)<5 || array_filter([$complete,$incomplete,$unknown],fn($n)=>$n>0 && $n<5))
        return ['suppressed'=>true,'reason'=>'Small cohort or completion cell.'];
    return ['suppressed'=>false,'source'=>'classroom','distinct_recorded_pupils'=>count($pupils),'recorded_attempts'=>$attempts,
        'completed_records'=>$complete,'incomplete_records'=>$incomplete,'unknown_completion_records'=>$unknown,
        'limitations'=>['Cumulative classroom records, not per-answer logs. Missing activity is not failure. Completion is not mastery.']];
}
