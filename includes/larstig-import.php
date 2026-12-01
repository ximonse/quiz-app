<?php
require_once __DIR__.'/larstig.php';

function trailObject($value, array $keys, string $where): array {
    if (!is_array($value) || array_diff(array_keys($value),$keys)) {
        throw new QuizAiError("$where innehåller okända fält eller saknar ett objekt.");
    }
    return $value;
}

function trailList($value, int $min, int $max, string $where): array {
    if (!is_array($value) || !array_is_list($value) || count($value)<$min || count($value)>$max) {
        throw new QuizAiError("$where behöver $min–$max poster.");
    }
    return $value;
}

function trailUniqueId($id, array &$seen): string {
    if (!is_string($id) || !preg_match('/^[a-z][a-z0-9_-]{0,59}$/D',$id) || isset($seen[$id])) {
        throw new QuizAiError('Använd unika, giltiga ID:n för moment och block.');
    }
    $seen[$id] = true;
    return $id;
}

function trailImport(string $json, string $teacher): array {
    if (strlen($json)>128*1024) throw new QuizAiError('JSON får vara högst 128 kB.',413);
    try { $data = json_decode($json,true,32,JSON_THROW_ON_ERROR); }
    catch (JsonException $e) { throw new QuizAiError('JSON går inte att läsa.'); }
    $doc = trailObject($data,['schemaVersion','title','theme','audience','learningGoals','estimatedMinutes','draftNotes','settings','moments'],'Lärstigen');
    if (($doc['schemaVersion'] ?? null) !== 1) throw new QuizAiError('Använd schemaVersion 1.');
    $doc['title'] = aiText($doc['title'] ?? null,'title',200);
    $doc['audience'] = aiText($doc['audience'] ?? null,'audience',100);
    $doc['learningGoals'] = array_map(fn($goal)=>aiText($goal,'learningGoals',350),trailList($doc['learningGoals'] ?? null,1,8,'learningGoals'));
    if (array_key_exists('theme',$doc)) $doc['theme'] = aiText($doc['theme'],'theme',100);
    if (array_key_exists('draftNotes',$doc)) {
        $doc['draftNotes'] = array_map(fn($note)=>aiText($note,'draftNotes',600),trailList($doc['draftNotes'],1,20,'draftNotes'));
    }
    if (array_key_exists('estimatedMinutes',$doc) &&
        (!is_int($doc['estimatedMinutes']) || $doc['estimatedMinutes']<1 || $doc['estimatedMinutes']>240)) {
        throw new QuizAiError('estimatedMinutes måste vara ett heltal mellan 1 och 240.');
    }
    $settings = trailObject($doc['settings'] ?? [],['requireCorrect','repeatWrongAtEnd','maxImmediateRetries'],'Inställningarna');
    $settings += ['requireCorrect'=>false,'repeatWrongAtEnd'=>false,'maxImmediateRetries'=>2];
    if (!is_bool($settings['requireCorrect']) || !in_array($settings['maxImmediateRetries'],[2,3],true) || $settings['repeatWrongAtEnd'] !== false) {
        throw new QuizAiError('Använd requireCorrect som boolean, två eller tre direkta omförsök och repeatWrongAtEnd som false i denna etapp.');
    }
    $doc['settings'] = $settings;
    $moments = trailList($doc['moments'] ?? null,2,20,'moments');
    $momentIds = $blockIds = $texts = [];
    foreach ($moments as &$moment) {
        $moment = trailObject($moment,['id','label','title','blocks'],'Momentet');
        trailUniqueId($moment['id'] ?? null,$momentIds);
        $moment['title'] = aiText($moment['title'] ?? null,'moment.title',160);
        if (!in_array($moment['label'] ?? null,['prepare','read','watch','do','practice','finish'],true)) {
            throw new QuizAiError('Momentet behöver en giltig etikett.');
        }
        $moment['blocks'] = trailList($moment['blocks'] ?? null,1,20,'blocks');
        foreach ($moment['blocks'] as &$block) {
            $type = is_array($block) ? ($block['type'] ?? null) : null;
            $allowed = match ($type) {
                'introduction','text' => ['body'],
                'conclusion' => ['summary','nextAction'],
                'question' => ['source','supportTextBlockId','correctFeedback','incorrectFeedback'],
                default => throw new QuizAiError('Den här etappen stöder introduktion, text, flerval och avslut.'),
            };
            $block = trailObject($block,['id','type',...$allowed],'Blocket');
            trailUniqueId($block['id'] ?? null,$blockIds);
            if ($type === 'question') {
                $block = trailImportQuestion($block,$texts,$teacher);
            } elseif ($type === 'conclusion') {
                $block['summary'] = aiText($block['summary'] ?? null,'summary',1500);
                $block['nextAction'] = aiText($block['nextAction'] ?? null,'nextAction',400);
            } else {
                $block['body'] = aiText($block['body'] ?? null,'body',$type === 'text' ? 6000 : 3000);
                if ($type === 'text') $texts[$block['id']] = true;
            }
        }
        unset($block);
    }
    unset($moment);
    $doc['moments'] = $moments;
    $types = array_column(trailBlocks($doc),'type');
    $counts = array_count_values($types);
    if ($types[0] !== 'introduction' || end($types) !== 'conclusion' || $counts['introduction'] !== 1 || $counts['conclusion'] !== 1) {
        throw new QuizAiError('Använd en introduktion först och ett avslut sist.');
    }
    return $doc;
}

function trailImportQuestion(array $block, array $texts, string $teacher): array {
    $source = trailObject($block['source'] ?? null,['kind','quizType','item'],'Frågekällan');
    if (($source['kind'] ?? null) !== 'inline' || ($source['quizType'] ?? null) !== 'fact') {
        throw new QuizAiError('Frågeblocket behöver en inbäddad fact-fråga.');
    }
    $item = aiValidateDocument(['title'=>'Lärstig','type'=>'fact','items'=>[$source['item'] ?? null]],$teacher)['items'][0];
    if (!$item['wrong_options'] || $item['image']) throw new QuizAiError('Ange svarsalternativ och lämna frågebild tom.');
    $block['source']['item'] = $item;
    $block['choiceSalt'] = trailId();
    if (array_key_exists('supportTextBlockId',$block) &&
        (!is_string($block['supportTextBlockId']) || !isset($texts[$block['supportTextBlockId']]))) {
        throw new QuizAiError('Undervisningsstödet behöver peka på ett tidigare textblock.');
    }
    foreach (['correctFeedback','incorrectFeedback'] as $field) {
        if (array_key_exists($field,$block)) $block[$field] = aiText($block[$field],$field,500);
    }
    return $block;
}

function trailDraftJson(string $stored): string {
    $document = json_decode($stored,true,flags:JSON_THROW_ON_ERROR);
    foreach ($document['moments'] as &$moment) {
        foreach ($moment['blocks'] as &$block) unset($block['choiceSalt']);
        unset($block);
    }
    return json_encode($document,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
}
