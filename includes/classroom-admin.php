<?php
require_once __DIR__.'/classroom.php';
// New PIN and QR for one pupil, from credentials prepared OUTSIDE the lock by
// classroomNewPin(). A reset keeps the word code, so nothing here depends on the
// rest of the data and no hashing has to happen while the write lock is held.
// The caller has already checked ownership and that the pupil is active.
// Returns the plain PIN so it can be shown on a login card.
function classroomResetLogin(array &$data, string $id, array $credentials): string {
    $data['students'][$id]['version']++;
    unset($data['login_limits'][hash('sha256','account:'.$id)]);
    $data['students'][$id]['pin_hash']=$credentials['pin_hash'];
    $data['students'][$id]['qr']=$credentials['qr'];
    return $credentials['pin'];
}
// Vilka elev-id som en PIN-återställning gäller, validerat till form och antal
// innan något hashas — en riggad POST ska inte kunna bränna CPU på 100 hashar.
function classroomResetTargets(string $action, array $post): array {
    if ($action==='reset') {
        $id=(string)($post['student_id'] ?? '');
        return $id===''?[]:[$id];
    }
    $ids=$post['student_ids'] ?? [];
    if (!is_array($ids)) throw new DomainException('Välj minst en elev.');
    foreach ($ids as $sid) if (!is_string($sid)) throw new DomainException('Välj minst en elev.');
    $ids=array_values(array_unique($ids));
    if (!$ids || count($ids)>100) throw new DomainException('Välj 1–100 elever.');
    return $ids;
}
// Take a pupil out of use: login revoked, group memberships pruned. The row and the
// pupil's attempts are kept, so the teacher keeps the practice history.
// The caller has already checked ownership and that the pupil is active.
function classroomRemovePupil(array &$data, string $id): void {
    $data['students'][$id]['version']++;
    unset($data['login_limits'][hash('sha256','account:'.$id)]);
    $data['students'][$id]['active']=false;
    foreach ($data['groups'] ?? [] as $gid=>$group) $data['groups'][$gid]['students']=array_values(array_diff($group['students'],[$id]));
}
// The teacher library also supports individual recipients for quizzes and trails.
// Samma regler för läraren i appen och för AI över MCP: ägarskap kontrolleras,
// innehållet måste vara publicerat och tillgängligt för elever, och $source
// skrivs på uppgiften så läraren ser vad en AI delat ut. Material (PDF) går
// inte via den här vägen — uppladdningen hanteras bara i appen.
function classroomAssign(array &$data, string $teacher, string $targetType, string $targetId, string $kind, string $contentId, string $source): array {
    // Class, group or a single pupil for both kinds; a quiz reaches a single
    // pupil only from the teacher's own hand.
    $targetTypes=['classes','groups'];
    if ($kind==='trail' || ($kind==='quiz' && $source==='teacher')) $targetTypes[]='students';
    if (!in_array($targetType,$targetTypes,true)) throw new DomainException('Välj en giltig mottagare.');
    if (!in_array($kind,['quiz','cards','deck','trail'],true)) {
        throw new DomainException('Välj innehåll.');
    }
    $target=classroomOwned($data,$targetType,$targetId,$teacher);
    if ($targetType==='students' && empty($target['active'])) throw new DomainException('Välj en aktiv elev.');
    $id='a_'.bin2hex(random_bytes(12));
    $assignment=['id'=>$id,'teacher_id'=>$teacher,'target_type'=>$targetType,'target_id'=>$targetId,
        'created'=>gmdate('c'),'kind'=>$kind,'content_id'=>$contentId];
    $item=classroomContent($assignment);
    if (!$item) throw new DomainException('Innehållet måste vara publicerat och tillgängligt för elever.');
    $assignment['title']=$item['title'];
    // Att dela ut samma innehåll till samma mottagare igen återupptar en avslutad
    // utdelning i stället för att lägga en dubblett intill den. Lärstigar
    // återanvänder utdelningen även när den är igång, så elevens pågående
    // session inte tappar sin version.
    foreach ($data['assignments'] ?? [] as $aid=>$existing) {
        if ($existing['kind']!==$kind || $existing['teacher_id']!==$teacher || $existing['content_id']!==$contentId ||
            $existing['target_type']!==$targetType || $existing['target_id']!==$targetId) continue;
        if ($kind!=='trail' && empty($existing['ended'])) continue;
        unset($data['assignments'][$aid]['ended']);
        $existing=$data['assignments'][$aid];
        return ['assignment'=>$existing,'target_name'=>$target['name'],'recipients'=>count(classroomRecipients($data,$existing))];
    }
    if ($source!=='teacher') $assignment['source']=$source;
    $data['assignments'][$id]=$assignment;
    $recipients=count(classroomRecipients($data,$assignment));
    if ($kind==='trail' && !$recipients) throw new DomainException('Välj en aktiv elev eller en klass med elever.');
    return ['assignment'=>$assignment,'target_name'=>$target['name'],'recipients'=>$recipients];
}
function classroomGroupRemovalImpact(array $data, array $group): array {
    $assignments=array_filter($data['assignments'] ?? [],fn($assignment)=>
        $assignment['teacher_id']===$group['teacher_id'] &&
        $assignment['target_type']==='groups' && $assignment['target_id']===$group['id']);
    return [
        'assignments'=>$assignments,
        'version'=>hash('sha256',serialize([$group['name'],array_keys($assignments)])),
    ];
}
function classroomDeleteGroup(array &$data, array $group, $version): string {
    $impact=classroomGroupRemovalImpact($data,$group);
    if (!is_string($version) || !hash_equals($impact['version'],$version)) {
        throw new DomainException('Gruppen eller utdelningarna har ändrats. Kontrollera uppgifterna nedan och bekräfta igen.');
    }
    // Keep assignments and their history when removing the target.
    unset($data['groups'][$group['id']]);
    return 'Gruppen '.$group['name'].' har tagits bort.';
}
function classroomMaterialDirectory(): string {
    $dir=DATA_DIR.'materials/';
    if (!is_dir($dir) && !mkdir($dir,0755,true) && !is_dir($dir)) throw new RuntimeException('Materialmappen kunde inte skapas.');
    return $dir;
}
function classroomValidatePdf(string $path): void {
    $signature=file_get_contents($path,false,null,0,5);
    if ($signature!=='%PDF-' || (class_exists('finfo') && (new finfo(FILEINFO_MIME_TYPE))->file($path)!=='application/pdf')) {
        throw new DomainException('Filen måste vara en PDF.');
    }
}
function classroomAssignMaterial(array &$data, string $teacher, string $targetType, string $targetId, string $title,
    string $file, string $source='teacher'): array {
    if (!in_array($targetType,['classes','groups'],true)) throw new DomainException('Välj klass eller grupp.');
    $target=classroomOwned($data,$targetType,$targetId,$teacher);
    $id='a_'.bin2hex(random_bytes(12));
    $assignment=['id'=>$id,'teacher_id'=>$teacher,'target_type'=>$targetType,'target_id'=>$targetId,
        'created'=>gmdate('c'),'kind'=>'material','content_id'=>$id,'title'=>classroomText($title),'file'=>$file];
    if ($source!=='teacher') $assignment['source']=$source;
    $data['assignments'][$id]=$assignment;
    return ['assignment'=>$assignment,'target_name'=>$target['name'],'recipients'=>count(classroomRecipients($data,$assignment))];
}
function classroomAdminAction(string $teacher, array $post, array $files, ?array &$assignmentReceipt=null,
    ?callable $update=null, ?array &$managementReceipt=null): string {
    $action=(string)($post['action'] ?? '');
    $uploaded=null;
    // Hasha nya PIN-koder innan transaktionen öppnas. 30 elever tog annars flera
    // sekunder med klassdatafilen låst, och varje elevs quizsparning väntade.
    $prepared=[];
    if (in_array($action,['reset','reset_many'],true))
        foreach (classroomResetTargets($action,$post) as $sid) $prepared[$sid]=classroomNewPin();
    if ($action==='assign' && ($post['content'] ?? '')==='material') {
        $file=$files['pdf'] ?? [];
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || ($file['size'] ?? 0)>20*1024*1024 || !is_uploaded_file($file['tmp_name'])) throw new DomainException('Välj en PDF på högst 20 MB.');
        if (strtolower(pathinfo($file['name'],PATHINFO_EXTENSION))!=='pdf') throw new DomainException('Filen måste vara en PDF.');
        classroomValidatePdf($file['tmp_name']);
        $dir=classroomMaterialDirectory();
        $uploaded=bin2hex(random_bytes(16)).'.pdf';
        if (!move_uploaded_file($file['tmp_name'],$dir.$uploaded)) throw new RuntimeException('PDF-filen kunde inte sparas.');
    }
    try {
        $result=($update ?? 'classroomUpdate')(function (&$data) use ($teacher,$post,$action,$uploaded,$prepared) {
            if ($action==='class') {
                $id='c_'.bin2hex(random_bytes(8));
                $data['classes'][$id]=['id'=>$id,'teacher_id'=>$teacher,'name'=>classroomText($post['name'] ?? '')];
                return ['message'=>'Klassen är skapad.','class_id'=>$id];
            }
            if ($action==='class_rename') {
                $id=(string)($post['class_id'] ?? ''); classroomOwned($data,'classes',$id,$teacher);
                $data['classes'][$id]['name']=classroomText($post['name'] ?? '');
                return 'Klassens namn är ändrat.';
            }
            // Klassen tas bort och dess elever tas ur bruk, som vid borttagning av en
            // enskild elev: raderna och övningshistoriken finns kvar för läraren.
            // Utdelade uppgifter behålls också, och visas då som "Borttagen klass".
            if ($action==='class_delete') {
                $id=(string)($post['class_id'] ?? ''); $class=classroomOwned($data,'classes',$id,$teacher);
                $pupils=0;
                foreach ($data['students'] ?? [] as $sid=>$s) {
                    if ($s['teacher_id']!==$teacher || $s['class_id']!==$id || empty($s['active'])) continue;
                    classroomRemovePupil($data,$sid); $pupils++;
                }
                unset($data['classes'][$id]);
                return 'Klassen '.$class['name'].' är borttagen'.($pupils?' tillsammans med '.$pupils.($pupils===1?' elev':' elever'):'').'. Tidigare övningsresultat är kvar.';
            }
            if ($action==='students') {
                $class=(string)($post['class_id'] ?? ''); classroomOwned($data,'classes',$class,$teacher);
                $names=preg_split('/\R/u',trim((string)($post['names'] ?? '')));
                $names=array_values(array_filter(array_map('trim',$names),fn($n)=>$n!==''));
                if (!$names || count($names)>100) throw new DomainException('Skriv 1–100 elevnamn, ett per rad.');
                foreach ($names as $name) classroomText($name);
                $cards=[];
                foreach ($names as $name) {
                    $id='s_'.bin2hex(random_bytes(12)); $credentials=classroomCredentials($data['students'] ?? []);
                    $data['students'][$id]=['id'=>$id,'teacher_id'=>$teacher,'class_id'=>$class,'name'=>$name,'active'=>true,'version'=>1,'code'=>$credentials['code'],'pin_hash'=>$credentials['pin_hash'],'qr'=>$credentials['qr']];
                    $cards[]=['id'=>$id,'pin'=>$credentials['pin']];
                }
                return ['message'=>count($names).' elever tillagda.','cards'=>$cards];
            }
            if (in_array($action,['move','remove','reset'],true)) {
                $id=(string)($post['student_id'] ?? ''); $student=classroomOwned($data,'students',$id,$teacher);
                if (empty($student['active'])) throw new DomainException('Eleven har tagits bort.');
                if ($action==='move') {
                    $class=(string)($post['class_id'] ?? ''); classroomOwned($data,'classes',$class,$teacher);
                    $data['students'][$id]['class_id']=$class; return 'Eleven är flyttad. Gruppmedlemskapen är kvar.';
                }
                if ($action==='remove') {
                    classroomRemovePupil($data,$id);
                    return 'Eleven är borttagen och kan inte längre logga in.';
                }
                return ['message'=>'Ny PIN och QR-kod skapade. Tidigare inloggningar är avslutade.','cards'=>[['id'=>$id,'pin'=>classroomResetLogin($data,$id,$prepared[$id])]]];
            }
            // Ny PIN för flera valda elever, eller en hel klass via klassfiltret.
            // Allt valideras före första skrivningen: en främmande eller borttagen
            // elev i listan avbryter hela omgången utan att något ändras.
            if ($action==='reset_many') {
                $ids=array_keys($prepared);
                foreach ($ids as $sid) {
                    $s=classroomOwned($data,'students',$sid,$teacher);
                    if (empty($s['active'])) throw new DomainException('Eleven har tagits bort.');
                }
                $cards=[];
                foreach ($ids as $sid) $cards[]=['id'=>$sid,'pin'=>classroomResetLogin($data,$sid,$prepared[$sid])];
                $count=count($cards);
                return ['message'=>$count.($count===1?' elev har':' elever har').' fått ny PIN och QR-kod. Tidigare inloggningar är avslutade.','cards'=>$cards];
            }
            // Avsluta en utdelning: eleven behåller den under Tidigare och kan
            // öppna den, men den ligger inte kvar bland dagens uppgifter.
            // Historik och resultat rörs inte, och repetitionsfrågor från ett
            // avslutat quiz fortsätter som vanligt. Att dela ut igen återupptar.
            if ($action==='assignments_end' || $action==='assignments_resume') {
                $ids=$post['assignment_ids'] ?? [];
                if (!is_array($ids) || !$ids || count($ids)>250) throw new DomainException('Markera minst en utdelning.');
                $ending=$action==='assignments_end';
                // Allt kontrolleras före första skrivningen, som i reset_many.
                foreach ($ids as $aid) {
                    if (!is_string($aid) || ($data['assignments'][$aid]['teacher_id'] ?? null)!==$teacher)
                        throw new DomainException('Utdelningen hittades inte.');
                }
                $touched=0;
                foreach (array_unique($ids) as $aid) {
                    if ($ending===!empty($data['assignments'][$aid]['ended'])) continue;
                    if ($ending) $data['assignments'][$aid]['ended']=gmdate('c');
                    else unset($data['assignments'][$aid]['ended']);
                    $touched++;
                }
                if (!$touched) return $ending ? 'Utdelningarna var redan avslutade.' : 'Utdelningarna var redan igång.';
                return $touched.($touched===1?' utdelning är ':' utdelningar är ').($ending
                    ? 'avslutad. Eleverna hittar dem under Tidigare.'
                    : 'igång igen och ligger bland elevernas uppgifter.');
            }
            if ($action==='group_delete') {
                $id=(string)($post['group_id'] ?? '');
                $group=classroomOwned($data,'groups',$id,$teacher);
                return classroomDeleteGroup($data,$group,$post['impact_version'] ?? null);
            }
            if ($action==='group') {
                $id=(string)($post['group_id'] ?? '');
                if ($id!=='') classroomOwned($data,'groups',$id,$teacher); else $id='g_'.bin2hex(random_bytes(8));
                $members=$post['members'] ?? [];
                if (!is_array($members)) throw new DomainException('Välj elever.');
                $members=array_values(array_unique($members));
                foreach ($members as $sid) { $s=classroomOwned($data,'students',(string)$sid,$teacher); if (empty($s['active'])) throw new DomainException('Eleven har tagits bort.'); }
                $data['groups'][$id]=['id'=>$id,'teacher_id'=>$teacher,'name'=>classroomText($post['name'] ?? ''),'students'=>$members];
                return ['message'=>'Gruppen är sparad.','group_id'=>$id];
            }
            if ($action==='assign') {
                $target=explode(':',(string)($post['target'] ?? ''),2);
                if (count($target)!==2 || !in_array($target[0],['classes','groups'],true)) throw new DomainException('Välj klass eller grupp.');
                if ($uploaded) {
                    classroomAssignMaterial($data,$teacher,$target[0],$target[1],classroomText($post['title'] ?? ''),$uploaded);
                    return 'Uppgiften är utdelad.';
                }
                $content=explode(':',(string)($post['content'] ?? ''),2);
                if (count($content)!==2 || !in_array($content[0],['quiz','cards','deck'],true)) throw new DomainException('Välj innehåll.');
                $created=classroomAssign($data,$teacher,$target[0],$target[1],$content[0],$content[1],'teacher');
                $assignment=$created['assignment'];
                return ['message'=>'Uppgiften är utdelad.', 'assignment'=>[
                    'id'=>$assignment['id'], 'recipient'=>$created['target_name'],
                    'target_type'=>$assignment['target_type'], 'content_id'=>$assignment['content_id'],
                ]];
            }
            throw new DomainException('Okänd åtgärd.');
        });
    } catch (Throwable $e) { if ($uploaded) unlink(DATA_DIR.'materials/'.$uploaded); throw $e; }
    if (is_array($result)) {
        if (isset($result['cards'])) $_SESSION['classroom_cards']=['expires'=>time()+900,'cards'=>$result['cards']];
        $assignmentReceipt=$result['assignment'] ?? null;
        $managementReceipt=array_intersect_key($result,array_flip(['class_id','group_id']));
        return $result['message'];
    }
    return $result;
}
