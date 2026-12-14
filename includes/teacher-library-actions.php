<?php
// Row actions and shared dialogs for the teacher's content library.
function teacherTrailDeleteForm(string $url, array $trail, string $title, string $buttonClass, bool $fromList = false): void {
    $e = 'teacherShellEscape';
    $confirm = 'Radera ”'.$title.'” permanent? Sparade versioner försvinner och elevlänken slutar fungera.';
    ?>
    <form method="post" action="<?= $e($url) ?>" data-trail-delete-form
          data-confirm="<?= $e($confirm) ?>" onsubmit="
              if (!confirm(this.dataset.confirm)) return false;
              this.elements.confirmed.value = '1';
          ">
        <?= csrfField() ?>
        <input type="hidden" name="revision" value="<?= $e($trail['draft_revision']) ?>">
        <input type="hidden" name="confirmed" value="">
        <?php if ($fromList): ?><input type="hidden" name="from_list" value="1"><?php endif; ?>
        <button type="submit" class="<?= $e($buttonClass) ?>" name="action" value="delete">Radera lärstigen</button>
    </form>
    <?php
}

function libraryAssign(string $teacher, array $post): array {
    // En rad, eller flera av samma slag efter en massmarkerad publicering.
    $entries=array_values(array_filter(explode(',',is_string($post['content'] ?? null) ? $post['content'] : '')));
    $kind=null;
    $contentIds=[];
    foreach ($entries as $entry) {
        $pair=explode(':',$entry,2);
        if (count($pair)!==2 || ($kind!==null && $pair[0]!==$kind)) { $contentIds=[]; break; }
        $kind=$pair[0];
        $contentIds[]=$pair[1];
    }
    $contentIds=array_values(array_unique($contentIds));
    $targets=$post['targets'] ?? (isset($post['target']) ? [$post['target']] : []);
    // De utdelningar som var igång när rutan öppnades. En mottagare som fanns
    // där men inte bland kryssen ska avslutas, så samma ruta både delar ut och
    // tar tillbaka.
    $wasActive=array_filter(explode(',',is_string($post['active'] ?? null) ? $post['active'] : ''));
    if (!$contentIds || count($contentIds)>250 || !in_array($kind,['quiz','trail'],true) ||
        !is_array($targets) || count($targets)>250 || count($wasActive)>250 ||
        array_filter($targets,static fn($value)=>!is_string($value))) {
        throw new DomainException('Välj innehåll och minst en mottagare.');
    }
    $fromDialog=isset($post['targets']) || isset($post['active']);
    $ending=array_values(array_unique(array_diff($wasActive,$targets)));
    if (!$targets && !$ending) throw new DomainException('Välj innehåll och minst en mottagare.');
    $picked=array_values(array_unique($targets));
    return classroomUpdate(static function (&$data) use ($picked,$ending,$kind,$contentIds,$teacher,$fromDialog) {
        $names=[];
        $split=static function (string $selection): array {
            $recipient=explode(':',$selection,2);
            if (count($recipient)!==2) throw new DomainException('Välj en giltig mottagare.');
            return $recipient;
        };
        foreach ($contentIds as $contentId) {
            foreach ($picked as $selection) {
                [$type,$id]=$split($selection);
                if ($fromDialog && $kind==='quiz' && in_array($type,['classes','groups','students'],true)) {
                    $existing=array_filter($data['assignments'] ?? [],static fn($assignment)=>
                        $assignment['teacher_id']===$teacher && $assignment['kind']===$kind &&
                        $assignment['content_id']===$contentId && $assignment['target_type']===$type && $assignment['target_id']===$id);
                    if ($existing) {
                        if (!classroomContent(reset($existing))) throw new DomainException('Innehållet måste vara publicerat.');
                        $target=classroomOwned($data,$type,$id,$teacher);
                        if ($type==='students' && empty($target['active'])) throw new DomainException('Välj en aktiv elev.');
                        // Samma mottagare igen: återuppta en avslutad utdelning.
                        unset($data['assignments'][array_key_first($existing)]['ended']);
                        $names[]=['name'=>$target['name'],'id'=>reset($existing)['id'],'ended'=>false];
                        continue;
                    }
                }
                $receipt=classroomAssign($data,$teacher,$type,$id,$kind,$contentId,'teacher');
                $names[]=['name'=>$receipt['target_name'],'id'=>$receipt['assignment']['id'],'ended'=>false];
            }
            foreach ($ending as $selection) {
                [$type,$id]=$split($selection);
                foreach ($data['assignments'] ?? [] as $aid=>$assignment) {
                    if ($assignment['teacher_id']!==$teacher || $assignment['kind']!==$kind ||
                        $assignment['content_id']!==$contentId || $assignment['target_type']!==$type ||
                        $assignment['target_id']!==$id || !empty($assignment['ended'])) continue;
                    // Avslutad, inte raderad: resultat och historik ligger kvar
                    // och eleven hittar uppgiften under Tidigare.
                    $data['assignments'][$aid]['ended']=gmdate('c');
                    $names[]=['name'=>$data[$type][$id]['name'] ?? '','id'=>$aid,'ended'=>true];
                    break;
                }
            }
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
    $stage=$name==='Publicera' ? 'draft' : '';
    $toolClass='row-tool icon-only'.($icon==='share' ? ' share-action' : '');
    $attributes+=['class'=>$toolClass,'aria-label'=>$name,'data-stage'=>$stage];
    echo '<span class="row-action"><'.$tag;
    foreach ($attributes as $key=>$value) echo ' '.$key.'="'.teacherShellEscape($value).'"';
    echo '><svg class="studio-icon w-3.5 h-3.5" viewBox="0 0 24 24" aria-hidden="true">'.$symbols[$icon].'</svg></'.$tag.'><span class="action-tooltip" aria-hidden="true">'.teacherShellEscape($name).'</span></span>';
}

function libraryStatusBadge(string $state,string $label): void {
    $styles=[
        'published'=>['bg-sky-50 text-sky-900 border-sky-200','bg-sky-600'],
        'draft'=>['bg-amber-50 text-amber-900 border-amber-200','bg-amber-500'],
        'changed'=>['bg-violet-50 text-violet-900 border-violet-200','bg-violet-600'],
        'archived'=>['bg-stone-100 text-stone-700 border-stone-200','bg-stone-400'],
    ];
    [$badge,$dot]=$styles[$state] ?? $styles['draft'];
    echo '<span data-state="'.teacherShellEscape($state).'" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold border '.$badge.'"><span class="w-1.5 h-1.5 rounded-full '.$dot.'" aria-hidden="true"></span>'.teacherShellEscape($label).'</span>';
}

function libraryShareDialog(array $targets): void {
    $e='teacherShellEscape';
?>
<dialog id="share-dialog" class="studio-library-dialog library-dialog" aria-labelledby="share-title" data-assign-panel>
    <div class="px-4 py-3 border-b border-sand-200 bg-sand-50/70 rounded-t-xl flex items-center justify-between gap-2.5"><h2 id="share-title"></h2><button type="button" data-close-dialog aria-label="Stäng">×</button></div>
    <form method="post" class="p-4 space-y-3 text-xs sm:text-[13px] text-stone-700 max-h-[70vh] overflow-y-auto">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="assign">
        <input type="hidden" name="content" id="share-content">
        <!-- Vilka som var igång när rutan öppnades. Servern avslutar de som kryssats ur. -->
        <input type="hidden" name="active" id="share-active">
        <label for="share-query">Sök mottagare</label>
        <input type="search" id="share-query" class="w-full px-2.5 py-1.5 rounded-lg border border-sand-300" placeholder="Sök på namn" autocomplete="off">
        <div class="share-tabs" role="group" aria-label="Mottagartyp">
            <button type="button" class="share-tab" data-target-filter="">Alla</button>
            <button type="button" class="share-tab" data-target-filter="classes">Klasser</button>
            <button type="button" class="share-tab" data-target-filter="groups">Grupper</button>
            <button type="button" class="share-tab" data-target-filter="students">Enskilda elever</button>
        </div>
        <div class="library-targets share-list">
            <?php foreach ($targets as $id=>$target): ?>
                <label class="share-recipient" data-target-type="<?= $e($target['type']) ?>" data-target-search="<?= $e($target['name'].' '.$target['detail']) ?>">
                    <input type="checkbox" name="targets[]" value="<?= $e($id) ?>">
                    <span><?= $e($target['name']) ?> <small><?= $e($target['detail']) ?></small></span>
                    <small class="library-already repeat-label" hidden></small>
                </label>
            <?php endforeach; ?>
        </div>
        <p id="share-empty" hidden>Inga mottagare matchar sökningen.</p>
        <div class="flex flex-wrap items-center justify-end gap-2 border-t border-sand-200 pt-2.5">
            <output id="share-count" aria-live="polite"></output>
            <button type="button" data-close-dialog>Avbryt</button>
            <button type="submit" class="px-3.5 py-1.5 rounded-lg text-xs font-semibold text-white bg-pine-600 hover:bg-pine-700 disabled:opacity-40" id="share-submit">Dela</button>
        </div>
    </form>
</dialog>
<?php
}

function libraryDialogs(array $targets): void {
    $e='teacherShellEscape';
    libraryShareDialog($targets);
?>
<dialog id="trail-stats-dialog" class="studio-library-dialog library-dialog" aria-labelledby="trail-stats-title">
    <div class="px-4 py-3 border-b border-sand-200 bg-sand-50/70 rounded-t-xl flex items-center justify-between gap-2.5"><h2 id="trail-stats-title"></h2><button type="button" data-close-dialog aria-label="Stäng">×</button></div>
    <div class="p-4 space-y-3 text-xs sm:text-[13px] text-stone-700 max-h-[70vh] overflow-y-auto" id="trail-stats-recipients"></div>
</dialog>
<dialog id="qr-modal" class="studio-library-dialog library-dialog library-qr" aria-labelledby="qr-modal-title">
    <div class="px-4 py-3 border-b border-sand-200 bg-sand-50/70 rounded-t-xl flex items-center justify-between gap-2.5"><div><span class="block text-[10.5px] font-bold uppercase tracking-wider text-pine-700" id="qr-caption">QR-kod med elevinloggning</span><h2 id="qr-modal-title" class="text-base font-bold text-stone-900"></h2></div>
        <div class="library-dialog-controls flex items-center gap-1 text-stone-500"><details class="library-qr-options menu relative"><summary class="w-6 h-7 grid place-items-center cursor-pointer" aria-label="Fler QR-åtgärder">⋯</summary><div class="qr-modal-actions absolute right-0 mt-1 w-32 p-2 rounded-xl bg-white border border-sand-200 shadow-lg"><a id="qr-modal-download" download="qr-kod.png">Spara bild</a><button type="button" id="qr-print">Skriv ut</button></div></details><button type="button" data-close-dialog aria-label="Stäng">×</button></div>
    </div>
    <div class="p-4 space-y-3 text-xs sm:text-[13px] text-stone-700 max-h-[70vh] overflow-y-auto">
        <button type="button" class="qr-preview" id="qr-copy-image" aria-label="Kopiera QR-koden som bild"><img id="qr-modal-image" alt="QR-kod"></button>
        <div class="qr-link-row"><a id="qr-modal-url" class="student-route text-xs" aria-label="Elevlänk"></a><button type="button" id="qr-copy-link" class="w-7 h-7 grid place-items-center rounded-lg border border-sand-300 bg-white" aria-label="Kopiera länk" title="Kopiera länk"><?= studioIcon('copy') ?></button></div>
        <p id="qr-feedback" class="qr-feedback text-xs text-pine-700 text-center" role="status"></p>
    </div>
</dialog>
<?php
}
