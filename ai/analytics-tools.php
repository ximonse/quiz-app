<?php
require_once __DIR__.'/teacher-tools.php';

// Only fixed, teacher-owned cohorts; no pupil filters or raw records.
function analyticsTools(): array {
    $id=['type'=>'string'];
    $defs=[
        'analytics_quizzes'=>['List owned quiz IDs and titles.',[],[]],
        'analytics_quiz_results'=>['Aggregate recorded classroom attempts for one owned quiz. Counts are not first-attempt accuracy.', ['id'=>$id],['id']],
        'analytics_assignment_progress'=>['Aggregate recorded progress for one owned assignment, including Lärstig where supported.', ['assignment_id'=>$id],['assignment_id']],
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
