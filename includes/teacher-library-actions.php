<?php
// Row actions and shared dialogs for the teacher's content library.
function libraryAssign(string $teacher, array $post): array {
    $parts=explode(':',is_string($post['content'] ?? null) ? $post['content'] : '',2);
    $targets=$post['targets'] ?? (isset($post['target']) ? [$post['target']] : []);
    if (count($parts)!==2 || !in_array($parts[0],['quiz','trail'],true) || !is_array($targets) ||
        !$targets || count($targets)>250 || array_filter($targets,static fn($value)=>!is_string($value))) {
        throw new DomainException('Välj innehåll och minst en mottagare.');
    }
    [$kind,$contentId]=$parts;
    $fromDialog=isset($post['targets']);
    return classroomUpdate(static function (&$data) use ($targets,$kind,$contentId,$teacher,$fromDialog) {
        $names=[];
        foreach (array_unique($targets) as $selection) {
            $recipient=explode(':',$selection,2);
            if (count($recipient)!==2) throw new DomainException('Välj en giltig mottagare.');
            [$type,$id]=$recipient;
            if ($fromDialog && $kind==='quiz' && in_array($type,['classes','groups'],true)) {
                $existing=array_filter($data['assignments'] ?? [],static fn($assignment)=>
                    $assignment['teacher_id']===$teacher && $assignment['kind']===$kind &&
                    $assignment['content_id']===$contentId && $assignment['target_type']===$type && $assignment['target_id']===$id);
                if ($existing) {
                    if (!classroomContent(reset($existing))) throw new DomainException('Innehållet måste vara publicerat.');
                    $names[]=['name'=>classroomOwned($data,$type,$id,$teacher)['name'],'id'=>reset($existing)['id']];
                    continue;
                }
            }
            $receipt=classroomAssign($data,$teacher,$type,$id,$kind,$contentId,'teacher');
            $names[]=['name'=>$receipt['target_name'],'id'=>$receipt['assignment']['id']];
        }
        return $names;
    });
}

function libraryTargets(array $classroom,string $teacher): array {
    $targets=[];
    foreach (['classes'=>'Klass','groups'=>'Grupp','students'=>'Elev'] as $type=>$label) {
        foreach ($classroom[$type] ?? [] as $id=>$target) {
            if ($target['teacher_id']!==$teacher || ($type==='students' && empty($target['active']))) continue;
            $detail=$type==='students' ? ($classroom['classes'][$target['class_id']]['name'] ?? '') : $label;
            $targets[$type.':'.$id]=['name'=>$target['name'],'detail'=>$detail,'type'=>$type];
        }
    }
    uasort($targets,static fn($a,$b)=>strnatcasecmp($a['name'],$b['name']));
    return $targets;
}

function libraryRowAction(string $name,string $icon,array $attributes=[]): void {
    $symbols=[
        'edit'=>'<path d="m4 20 4-1L20 7l-4-4L4 15zM13 6l4 4"/>',
        'stats'=>'<path d="M4 20h16M8 16v-4m4 4V8m4 8V5"/>',
        'share'=>'<path d="M12 16V4m-4 4 4-4 4 4M5 13v6a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-6"/>',
        'qr'=>'<path d="M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h3m-3 0v3m6-3v3h-3v3h3"/>',
    ];
    $tag=isset($attributes['href']) ? 'a' : 'button';
    if ($tag==='button') $attributes['type']='button';
    $attributes+=['class'=>'library-action','aria-label'=>$name,'data-tooltip'=>$name];
    echo '<'.$tag;
    foreach ($attributes as $key=>$value) echo ' '.$key.'="'.teacherShellEscape($value).'"';
    echo '><svg viewBox="0 0 24 24" aria-hidden="true">'.$symbols[$icon].'</svg></'.$tag.'>';
}

function libraryDialogs(array $targets): void {
    $e='teacherShellEscape';
?>
<dialog id="share-dialog" class="library-dialog" aria-labelledby="share-title" data-assign-panel>
    <div class="library-dialog-top"><h2 id="share-title"></h2><button type="button" data-close-dialog aria-label="Stäng">×</button></div>
    <form method="post" class="library-dialog-body">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="assign">
        <input type="hidden" name="content" id="share-content">
        <label for="share-query">Sök mottagare</label>
        <input type="search" id="share-query" placeholder="Sök på namn" autocomplete="off">
        <div class="library-share-tabs" role="group" aria-label="Mottagartyp">
            <button type="button" data-target-filter="">Alla</button>
            <button type="button" data-target-filter="classes">Klasser</button>
            <button type="button" data-target-filter="groups">Grupper</button>
            <button type="button" data-target-filter="students">Enskilda elever</button>
        </div>
        <div class="library-targets">
            <?php foreach ($targets as $id=>$target): ?>
                <label data-target-type="<?= $e($target['type']) ?>" data-target-search="<?= $e($target['name'].' '.$target['detail']) ?>">
                    <input type="checkbox" name="targets[]" value="<?= $e($id) ?>">
                    <span><?= $e($target['name']) ?> <small><?= $e($target['detail']) ?></small></span>
                    <small class="library-already" hidden>Redan utdelad</small>
                </label>
            <?php endforeach; ?>
        </div>
        <p id="share-empty" hidden>Inga mottagare matchar sökningen.</p>
        <div class="library-dialog-footer">
            <output id="share-count" aria-live="polite"></output>
            <button type="button" data-close-dialog>Avbryt</button>
            <button type="submit" class="library-primary" id="share-submit">Dela</button>
        </div>
    </form>
</dialog>
<dialog id="trail-stats-dialog" class="library-dialog" aria-labelledby="trail-stats-title">
    <div class="library-dialog-top"><h2 id="trail-stats-title"></h2><button type="button" data-close-dialog aria-label="Stäng">×</button></div>
    <div class="library-dialog-body" id="trail-stats-recipients"></div>
</dialog>
<dialog id="qr-modal" class="library-dialog library-qr" aria-labelledby="qr-modal-title">
    <div class="library-dialog-top"><h2 id="qr-modal-title"></h2><button type="button" data-close-dialog aria-label="Stäng">×</button></div>
    <div class="library-dialog-body">
        <button type="button" id="qr-copy-image" aria-label="Kopiera QR-koden som bild"><img id="qr-modal-image" alt="QR-kod"></button>
        <div class="library-qr-link"><input id="qr-modal-url" readonly aria-label="Elevlänk"><button type="button" id="qr-copy-link">Kopiera länk</button></div>
        <p id="qr-feedback" class="library-qr-feedback" role="status"></p>
        <div class="qr-modal-actions"><a id="qr-modal-download" download="qr-kod.png">Spara bild</a><button type="button" id="qr-print">Skriv ut</button></div>
    </div>
</dialog>
<?php
}
