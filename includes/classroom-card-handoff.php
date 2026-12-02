<?php
require_once __DIR__.'/classroom-admin.php';

function classroomCardRequest(array $data, string $teacher, string $id): array {
    $request = classroomOwned($data,'card_requests',$id,$teacher);
    if ($request['expires'] < time() || !empty($request['completed'])) {
        throw new DomainException('Begäran har gått ut eller redan hanterats.');
    }
    return $request;
}

function classroomCardRequestTargets(array $data, string $teacher, array $post): array {
    if ($post['action']==='students') {
        $class = classroomOwned($data,'classes',$post['class_id'],$teacher);
        $count = count(array_filter($data['students'] ?? [],static fn($pupil) =>
            $pupil['teacher_id']===$teacher && $pupil['class_id']===$post['class_id'] && !empty($pupil['active'])));
        return [$class['name'],$count];
    }
    $targets = [];
    foreach ($post['student_ids'] as $sid) {
        $pupil = classroomOwned($data,'students',$sid,$teacher);
        if (empty($pupil['active'])) throw new DomainException('Eleven har tagits bort.');
        $targets[] = [$pupil['name'],$pupil['class_id'],$pupil['version'] ?? 1,$sid];
    }
    return $targets;
}

function classroomCompleteCardRequest(string $teacher, string $id): string {
    $request = classroomCardRequest(classroomRead(),$teacher,$id);
    $update = static function (callable $change) use ($teacher,$id) {
        return classroomUpdate(static function (&$data) use ($teacher,$id,$change) {
            $current = classroomCardRequest($data,$teacher,$id);
            if (classroomCardRequestTargets($data,$teacher,$current['post']) !== $current['targets']) {
                throw new DomainException('Klassen eller eleverna har ändrats. Be om en ny begäran.');
            }
            $result = $change($data);
            unset($data['card_requests'][$id]['post'],$data['card_requests'][$id]['targets']);
            $data['card_requests'][$id]['completed'] = true;
            return $result;
        });
    };
    $receipt = null;
    return classroomAdminAction($teacher,$request['post'],[],$receipt,$update);
}
