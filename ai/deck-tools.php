<?php
require_once __DIR__.'/images.php';

function teacherAiDeck(array $decks, string $id, string $teacher): array {
    $deck = $decks[$id] ?? null;
    if (!$deck || ($deck['teacher_id'] ?? null) !== $teacher) throw new QuizAiError('Deck not found in your account.',404);
    return $deck;
}

function teacherAiDeckView(array $deck): array {
    $id = $deck['id'];
    $active = ($deck['active'] ?? true) !== false;
    $document = array_intersect_key($deck,array_flip(['title','subject','grade','tags','language','cards']));
    return ['id'=>$id,'active'=>$active,'revision'=>hash('sha256',serialize([$document,$active])),
        'edit_url'=>aiBaseUrl().'/edit-flashcard.php?deck_id='.rawurlencode($id),
        'student_url'=>$active ? aiBaseUrl().'/q/flashcards.php?deck_id='.rawurlencode($id) : null,'deck'=>$document];
}

function teacherAiDeckDocument($input, string $teacher, array $original): array {
    if (!is_array($input) || array_diff(array_keys($input),['title','subject','grade','tags','language','cards']))
        throw new QuizAiError('Invalid deck document.');
    $base = array_replace($original,$input);
    $base['title'] = aiText($base['title'] ?? null,'title',200);
    foreach (['subject'=>100,'grade'=>100,'tags'=>500] as $field=>$limit)
        $base[$field] = aiText($base[$field] ?? '',$field,$limit,false);
    $base['language'] = aiText($base['language'] ?? 'sv','language',30);
    if (!preg_match('/^[a-zA-Z]{2,12}(?:-[a-zA-Z0-9]{2,8})*$/D',$base['language'])) throw new QuizAiError('Invalid language.');
    if ($original && !array_key_exists('cards',$input)) return $base;
    $cards = $base['cards'] ?? null;
    if (!is_array($cards) || !array_is_list($cards) || !$cards || count($cards)>500) throw new QuizAiError('Provide 1–500 cards.');
    $existingImages = array_column($original['cards'] ?? [],'image');
    foreach ($cards as &$card) {
        if (!is_array($card) || array_diff(array_keys($card),['front','back','image','image_side']))
            throw new QuizAiError('Invalid card fields.');
        foreach (['front','back'] as $side) $card[$side] = aiText($card[$side] ?? null,$side,3000);
        if (!empty($card['image'])) {
            $file = aiText($card['image'],'image',100);
            if (!in_array($file,$existingImages,true)) aiValidateImage(['file'=>$file,'alt'=>'Flashcard'],$teacher);
            if (!preg_match('/^(?:ai_|img_)[a-f0-9]+\.(?:png|jpe?g|gif|webp)$/Di',$file)) throw new QuizAiError('Invalid card image.');
            $card['image_side'] ??= 'front';
            if (!in_array($card['image_side'],['front','back'],true)) throw new QuizAiError('Invalid image side.');
        } else {
            unset($card['image'],$card['image_side']);
        }
    }
    unset($card);
    $base['cards'] = $cards;
    return $base;
}

function teacherAiDeckCall(array $actor, string $name, array $args): array {
    $path = DATA_DIR.'flashcards.json';
    $teacher = $actor['teacher_id'];
    if ($name==='teacher_decks') {
        $decks = array_filter(aiRead($path),static fn($deck)=>($deck['teacher_id'] ?? null)===$teacher);
        return teacherAiPage(array_map(static function (array $deck): array {
            $view = teacherAiDeckView($deck);
            $view['title'] = $deck['title'];
            $view['cards'] = count($deck['cards'] ?? []);
            unset($view['deck']);
            return $view;
        },$decks),$args);
    }
    $id = aiText($args['id'] ?? '','id',100,false);
    if ($name==='teacher_deck_get') return teacherAiDeckView(teacherAiDeck(aiRead($path),$id,$teacher));
    if ($name==='teacher_deck_results') {
        $deck = teacherAiDeck(aiRead($path),$id,$teacher);
        $stats = aiRead(STATS_FILE)[$id] ?? [];
        $attempts = array_values(array_filter($stats['attempts'] ?? [],'is_array'));
        $page = teacherAiPage(array_reverse($attempts),$args);
        $page['rows'] = array_map(static fn(array $attempt)=>array_intersect_key($attempt,
            array_flip(['student_name','timestamp','completed','time_seconds','grade_distribution'])),$page['rows']);
        return ['id'=>$id,'title'=>$deck['title'],'statistics_url'=>aiBaseUrl().'/stats.php?flashcard_id='.rawurlencode($id),
            'summary'=>array_intersect_key($stats,array_flip(['total_attempts','completed','avg_time_seconds','avg_grade'])),
            'card_difficulty'=>array_slice($stats['card_difficulty'] ?? [],0,500,true)]+$page;
    }
    aiRequireWrite($actor);
    $action = $args['action'];
    if (!in_array($action,['create','edit','activate','deactivate','delete'],true)) throw new QuizAiError('Invalid deck action.');
    $required = match ($action) {
        'create'=>['deck'],
        'edit'=>['id','revision','deck'],
        default=>['id','revision','approved'],
    };
    if (array_diff($required,array_keys($args)) || array_diff(array_keys($args),['action','request_id','approved',...$required]))
        throw new QuizAiError('Unexpected or missing deck arguments.');
    $request = aiText($args['request_id'],'request_id',100);
    if (!preg_match('/^[A-Za-z0-9_-]{8,100}$/D',$request)) throw new QuizAiError('Invalid request ID.');
    $revision = $action==='create' ? '' : aiText($args['revision'],'revision',64);
    $approved = ($args['approved'] ?? null) === true;
    $fingerprint = hash('sha256',serialize([$action,$id,$revision,$args['deck'] ?? null]));
    if ($action==='delete') {
        if (!$approved) throw new QuizAiError('Explicit user confirmation is required.',403);
        return teacherAiDeleteDeck($path,$teacher,$id,$revision,$request,$fingerprint);
    }
    return aiUpdate($path,static function (&$decks) use ($actor,$teacher,$id,$request,$action,$revision,$fingerprint,$approved,$args) {
        foreach ($decks as $prior) {
            $receipt = $prior['ai_requests'][$request] ?? null;
            if (($prior['teacher_id'] ?? null)!==$teacher || !$receipt) continue;
            if (!hash_equals($receipt,$fingerprint)) throw new QuizAiError('Request ID already used for a different action.',409);
            return teacherAiDeckView($prior);
        }
        if ($action==='create') {
            $deck = ['id'=>generateID('deck_'),'teacher_id'=>$teacher,'teacher_name'=>$actor['name'] ?? 'Lärare',
                'created'=>date('Y-m-d H:i:s'),'type'=>'flashcard','active'=>false];
        } else {
            $deck = teacherAiDeck($decks,$id,$teacher);
            if (!hash_equals(teacherAiDeckView($deck)['revision'],$revision)) throw new QuizAiError('Deck changed. Read the current revision.',409);
            if (($action!=='edit' || ($deck['active'] ?? true)!==false) && !$approved) {
                throw new QuizAiError('Explicit user confirmation is required.',403);
            }
        }
        if (in_array($action,['create','edit'],true)) {
            $deck = array_replace($deck,teacherAiDeckDocument($args['deck'],$teacher,teacherAiDeckView($deck)['deck']));
        } else {
            $deck['active'] = $action==='activate';
        }
        $deck['ai_requests'][$request] = $fingerprint;
        $decks[$deck['id']] = $deck;
        return teacherAiDeckView($deck);
    });
}

function teacherAiDeleteDeck(string $path, string $teacher, string $id, string $revision, string $request, string $fingerprint): array {
    // The deck and its statistics live in separate locked files. Reserve the operation
    // before removing either one so retrying can finish cleanup after a partial failure.
    $journal = DATA_DIR.'ai-deck-deletions.json';
    $key = $teacher.':'.$request;
    $completed = aiUpdate($journal,static function (&$receipts) use ($path,$teacher,$id,$revision,$key,$fingerprint) {
        $receipt = $receipts[$key] ?? null;
        if ($receipt) {
            if (!hash_equals($receipt['hash'],$fingerprint)) throw new QuizAiError('Request ID already used for a different deletion.',409);
            return $receipt['completed'];
        }
        $deck = teacherAiDeck(aiRead($path),$id,$teacher);
        if (!hash_equals(teacherAiDeckView($deck)['revision'],$revision)) throw new QuizAiError('Deck changed. Read the current revision.',409);
        $receipts[$key] = ['hash'=>$fingerprint,'completed'=>false];
        return false;
    });
    if (!$completed) {
        aiUpdate($path,static function (&$decks) use ($teacher,$id,$revision) {
            if (!isset($decks[$id])) return;
            $deck = teacherAiDeck($decks,$id,$teacher);
            if (!hash_equals(teacherAiDeckView($deck)['revision'],$revision)) throw new QuizAiError('Deck changed. Read the current revision.',409);
            unset($decks[$id]);
        });
        aiUpdate(STATS_FILE,static function (&$stats) use ($id) { unset($stats[$id]); });
        aiUpdate($journal,static function (&$receipts) use ($key) { $receipts[$key]['completed'] = true; });
    }
    return ['id'=>$id,'deleted'=>true];
}
