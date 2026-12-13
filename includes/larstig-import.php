<?php
require_once __DIR__.'/larstig.php';
require_once __DIR__.'/larstig-hotspot-geometry.php';
require_once __DIR__.'/larstig-icons.php';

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

function trailImportMomentIcon($value): array {
    $icon = trailObject($value,['name','png'],'Momentikonen');
    if (array_keys($icon) === ['name'] && is_string($icon['name']) && isset(trailIconLibrary()[$icon['name']])) return $icon;
    $prefix = 'data:image/png;base64,';
    if (array_keys($icon) === ['png'] && is_string($icon['png']) && strlen($icon['png'])<=6400 && str_starts_with($icon['png'],$prefix)) {
        $bytes = base64_decode(substr($icon['png'],strlen($prefix)),true);
        $size = $bytes === false ? false : @getimagesizefromstring($bytes);
        if ($size && $size[0]===32 && $size[1]===32 && $size[2]===IMAGETYPE_PNG) return $icon;
    }
    throw new QuizAiError('Välj en ikon från biblioteket eller en kvadratisk PNG-ikon.');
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
    $settings = trailObject($doc['settings'] ?? [],['requireCorrect','repeatWrongAtEnd','maxImmediateRetries','language','use'],'Inställningarna');
    $settings += ['requireCorrect'=>false,'repeatWrongAtEnd'=>true,'maxImmediateRetries'=>2,'language'=>'sv'];
    if (!is_bool($settings['requireCorrect']) || !in_array($settings['maxImmediateRetries'],[2,3],true) || !is_bool($settings['repeatWrongAtEnd'])) {
        throw new QuizAiError('Ange true eller false för requireCorrect och repeatWrongAtEnd samt två eller tre direkta omförsök.');
    }
    if (!in_array($settings['language'],TRAIL_LANGUAGES,true)) {
        throw new QuizAiError('Ange language som '.implode(', ',TRAIL_LANGUAGES).'.');
    }
    if (array_key_exists('use',$settings) && !isset(TRAIL_USES[$settings['use']])) {
        throw new QuizAiError('Ange use som '.implode(', ',array_keys(TRAIL_USES)).'.');
    }
    $doc['settings'] = $settings;
    $moments = trailList($doc['moments'] ?? null,2,20,'moments');
    $momentIds = $blockIds = $texts = [];
    foreach ($moments as $index => &$moment) {
        $moment = trailObject($moment,['id','label','title','blocks','workIcon','icon'],'Momentet');
        trailUniqueId($moment['id'] ?? null,$momentIds);
        $moment['title'] = aiText($moment['title'] ?? null,'moment.title',160);
        if (!in_array($moment['label'] ?? null,['purpose','prepare','read','watch','do','practice','finish'],true)) {
            throw new QuizAiError('Momentet behöver en giltig etikett.');
        }
        if (array_key_exists('workIcon',$moment) && ($moment['label'] !== 'do' ||
            !in_array($moment['workIcon'],['pencil','tools','run','binoculars','hands'],true))) {
            throw new QuizAiError('Välj en giltig arbetsikon för ett Gör-moment.');
        }
        if (array_key_exists('icon',$moment)) $moment['icon'] = trailImportMomentIcon($moment['icon']);
        $moment['blocks'] = trailList($moment['blocks'] ?? null,1,20,'blocks');
        if ($moment['label'] === 'purpose') {
            $types = array_column($moment['blocks'],'type');
            if ($index !== 0 || count($types) !== count($moment['blocks']) ||
                count($types) !== count(array_unique($types,SORT_REGULAR)) ||
                array_filter($types,static fn($type)=>!in_array($type,['text','image','video'],true))) {
                throw new QuizAiError('Syfte måste ligga först och får innehålla högst en text, en bild och en film.');
            }
        }
        foreach ($moment['blocks'] as &$block) {
            $type = is_array($block) ? ($block['type'] ?? null) : null;
            $allowed = match ($type) {
                'introduction','text' => ['body'],
                'conclusion' => ['summary','nextAction','afterCompletion'],
                'checklist' => ['items','mode','maxVisible'],
                'image' => ['resource','alt','caption'],
                'video' => ['resource','title','description','instruction','minutes'],
                'practical' => ['instruction','criteria'],
                'question' => ['source','supportTextBlockId','supportMode','correctFeedback','incorrectFeedback'],
                default => throw new QuizAiError('Blocktypen stöds inte.'),
            };
            $block = trailObject($block,['id','type',...$allowed],'Blocket');
            trailUniqueId($block['id'] ?? null,$blockIds);
            if ($type === 'question') {
                $block = trailImportQuestion($block,$texts,$teacher);
            } elseif ($type === 'conclusion') {
                $block['summary'] = aiText($block['summary'] ?? null,'summary',1500);
                $block['nextAction'] = aiText($block['nextAction'] ?? null,'nextAction',400);
                if (array_key_exists('afterCompletion',$block)) {
                    $block['afterCompletion'] = aiText($block['afterCompletion'],'afterCompletion',400);
                }
            } elseif (in_array($type,['checklist','image','video','practical'],true)) {
                $block = trailImportActivity($block,$teacher);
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
    $openingIndex = $moments[0]['label'] === 'purpose' ? 1 : 0;
    if ($moments[$openingIndex]['blocks'][0]['type'] !== 'introduction' || end($types) !== 'conclusion' ||
        ($counts['introduction'] ?? 0) !== 1 || ($counts['conclusion'] ?? 0) !== 1) {
        throw new QuizAiError('Använd en introduktion först eller direkt efter Syfte, och ett avslut sist.');
    }
    return $doc;
}

function trailImportQuestion(array $block, array $texts, string $teacher): array {
    $source = trailImportQuestionSource($block['source'] ?? null,$teacher);
    $type = $source['quizType'] ?? null;
    if (($source['kind'] ?? null) !== 'inline' || !in_array($type,['fact','glossary','sort','order','image_choice','image_hotspot'],true)) {
        throw new QuizAiError('Använd en frågetyp som stöds i Lärstig.');
    }
    $item = $type === 'image_hotspot' ? trailImportHotspot($source['item'] ?? null,$teacher) :
        aiValidateDocument(['title'=>'Lärstig','type'=>$type,'items'=>[$source['item'] ?? null]],$teacher)['items'][0];
    if (in_array($type,['fact','glossary'],true) && !$item['wrong_options']) {
        throw new QuizAiError('Ange minst ett felsvar i flervalsfrågan.');
    }
    if (isset($source['origin'])) $block['sourceOrigin'] = $source['origin'];
    $block['source'] = ['kind'=>'inline','quizType'=>$type,'item'=>$item];
    $block['choiceSalt'] = trailId();
    if (array_key_exists('supportTextBlockId',$block) &&
        (!is_string($block['supportTextBlockId']) || !isset($texts[$block['supportTextBlockId']]))) {
        throw new QuizAiError('Undervisningsstödet behöver peka på ett tidigare textblock.');
    }
    if (array_key_exists('supportMode',$block) &&
        (!isset($block['supportTextBlockId']) || !in_array($block['supportMode'],['on_request','inline'],true))) {
        throw new QuizAiError('Välj en giltig visning och en tidigare text för undervisningsstödet.');
    }
    foreach (['correctFeedback','incorrectFeedback'] as $field) {
        if (array_key_exists($field,$block)) $block[$field] = aiText($block[$field],$field,500);
    }
    return $block;
}

function trailImportHotspot($value, string $teacher): array {
    $item = trailObject($value,['question','image','areas','correctAreaId'],'Bildfrågan');
    $item['question'] = aiText($item['question'] ?? null,'question',500);
    $image = trailObject($item['image'] ?? null,['file','alt'],'Bilden');
    $item['image'] = aiValidateImage($image,$teacher);
    $ids = [];
    $validated = [];
    foreach (trailList($item['areas'] ?? null,2,6,'Områdena') as $area) {
        $area = trailObject($area,['id','shape','x','y','width','height','points'],'Området');
        trailUniqueId($area['id'] ?? null,$ids);
        if (!in_array($area['shape'] ?? null,['rectangle','ellipse','polygon'],true)) {
            throw new QuizAiError('Välj rektangel, oval eller fri form för området.');
        }
        foreach (['x','y','width','height'] as $key) {
            if (!is_int($area[$key] ?? null) || $area[$key] < 0 || $area[$key] > 1000) {
                throw new QuizAiError('Ange områdets läge och storlek inom bilden.');
            }
        }
        $right = $area['x'] + $area['width'];
        $bottom = $area['y'] + $area['height'];
        if (!$area['width'] || !$area['height'] || $right > 1000 || $bottom > 1000) {
            throw new QuizAiError('Hela området måste ligga inom bilden och ha en storlek.');
        }
        if ($area['shape'] === 'polygon') $area['points'] = trailHotspotValidatePoints($area['points'] ?? null);
        elseif (array_key_exists('points',$area)) throw new QuizAiError('Konturpunkter används för fri form.');
        foreach ($validated as $other) {
            if (trailHotspotOverlap($area,$other)) {
                throw new QuizAiError('Flytta eller minska områdena så att deras ytterkanter får plats bredvid varandra.');
            }
        }
        $validated[] = $area;
    }
    if (!is_string($item['correctAreaId'] ?? null) || !isset($ids[$item['correctAreaId']])) {
        throw new QuizAiError('Välj vilket område som är rätt svar.');
    }
    $item['areas'] = $validated;
    return $item;
}

function trailImportQuestionSource($value, string $teacher): array {
    if (!is_array($value) || ($value['kind'] ?? null) !== 'quiz_item') {
        return trailObject($value,['kind','quizType','item'],'Frågekällan');
    }
    require_once __DIR__.'/../ai/quiz-service.php';
    $source = trailObject($value,['kind','quizId','revision','itemIndex'],'Quizkällan');
    $quiz = aiOwn(aiRead(QUIZZES_FILE),aiText($source['quizId'] ?? null,'quizId',100),$teacher);
    $revision = $source['revision'] ?? null;
    $index = $source['itemIndex'] ?? null;
    if (!is_string($revision) || !hash_equals(aiRevision($quiz),$revision) || !is_int($index) || $index<0 || $index>199) {
        throw new QuizAiError('Quizets revision eller frågeindex matchar inte.',409);
    }
    $document = aiDocument(aiEffectiveQuiz($quiz));
    $item = $document['items'][$index] ?? null;
    if (!$item) throw new QuizAiError('Frågan finns inte i quizets aktuella revision.');
    return ['kind'=>'inline','quizType'=>$document['type'],'item'=>$item,'origin'=>$source];
}

function trailDraftJson(string $stored): string {
    $document = json_decode($stored,true,flags:JSON_THROW_ON_ERROR);
    foreach ($document['moments'] as &$moment) {
        foreach ($moment['blocks'] as &$block) unset($block['choiceSalt'],$block['sourceOrigin']);
        unset($block);
    }
    return json_encode($document,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
}

function trailImportActivity(array $block, string $teacher): array {
    $type = $block['type'];
    if ($type === 'checklist') {
        if (array_key_exists('mode',$block) && $block['mode'] !== 'steps') {
            throw new QuizAiError('Använd steps för en arbetschecklista.');
        }
        if (($block['mode'] ?? null) === 'steps' && !array_key_exists('maxVisible',$block)) {
            $block['maxVisible'] = 3;
        }
        if (array_key_exists('maxVisible',$block) &&
            (!is_int($block['maxVisible']) || $block['maxVisible']<1 || $block['maxVisible']>5)) {
            throw new QuizAiError('Antalet synliga arbetspunkter måste vara mellan 1 och 5.');
        }
        $ids = [];
        $items = trailList($block['items'] ?? null,1,20,'items');
        foreach ($items as &$item) {
            $item = trailObject($item,['id','label','required'],'Materialraden');
            trailUniqueId($item['id'] ?? null,$ids);
            if (!is_bool($item['required'] ?? null)) throw new QuizAiError('Ange true eller false för required.');
            $item['label'] = aiText($item['label'] ?? null,'label',160);
        }
        $block['items'] = $items;
        return $block;
    }
    if ($type === 'practical') {
        $block['instruction'] = aiText($block['instruction'] ?? null,'instruction',1500);
        $block['criteria'] = array_map(fn($value)=>aiText($value,'criteria',300),
            trailList($block['criteria'] ?? null,1,10,'criteria'));
        return $block;
    }
    $resource = $block['resource'] ?? null;
    $kind = is_array($resource) ? ($resource['kind'] ?? null) : null;
    if ($kind === 'placeholder') {
        $resource = trailObject($resource,['kind','note'],'Platshållaren');
        $resource['note'] = aiText($resource['note'] ?? null,'note',500);
    } elseif ($type === 'image' && $kind === 'asset') {
        $resource = trailObject($resource,['kind','image'],'Bilden');
        $resource['image'] = aiValidateImage($resource['image'] ?? null,$teacher);
        if (!$resource['image']) throw new QuizAiError('Ange en uppladdad bild.');
    } elseif ($type === 'video' && $kind === 'link') {
        $resource = trailObject($resource,['kind','url'],'Filmlänken');
        $url = aiText($resource['url'] ?? null,'url',2048);
        $parts = parse_url($url);
        if (!filter_var($url,FILTER_VALIDATE_URL) || ($parts['scheme'] ?? null) !== 'https' ||
            !isset($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new QuizAiError('Ange en HTTPS-filmlänk utan inloggningsuppgifter.');
        }
        $resource['url'] = $url;
    } else {
        throw new QuizAiError('Välj en resurs av rätt typ eller en platshållare.');
    }
    $block['resource'] = $resource;
    if ($type === 'image') {
        $block['alt'] = aiText($block['alt'] ?? null,'alt',500);
        if (array_key_exists('caption',$block)) $block['caption'] = aiText($block['caption'],'caption',500);
    } else {
        $block['title'] = aiText($block['title'] ?? null,'title',300);
        $block['instruction'] = aiText($block['instruction'] ?? null,'instruction',1000);
        if (array_key_exists('description',$block)) $block['description'] = aiText($block['description'],'description',600);
        if (array_key_exists('minutes',$block) &&
            (!is_int($block['minutes']) || $block['minutes']<1 || $block['minutes']>180)) {
            throw new QuizAiError('Filmlängden behöver vara 1–180 minuter.');
        }
    }
    return $block;
}
