<?php
// Review warnings (stage 6.5). Pure function on synthetic documents: no storage involved.
require dirname(__DIR__).'/includes/larstig-warnings.php';
$passed=0;
function check($condition,string $message): void { global $passed; if (!$condition) throw new RuntimeException($message); $passed++; }
$fact=fn(string $id,string $q,string $right,array $wrong)=>['id'=>$id,'type'=>'question','source'=>['kind'=>'inline','quizType'=>'fact',
    'item'=>['concept'=>$q,'description'=>$right,'wrong_options'=>$wrong]]];
$codes=fn(array $document)=>array_map(fn($w)=>$w['code'].(isset($w['block']) ? ':'.$w['block'] : ''),trailWarnings($document));

// A sound trail, written like the reviewed heat trail A: no warnings.
$clean=['title'=>'Varje ämne har en smältpunkt','draftNotes'=>['Lärandekontrakt: det avgörande är att jämföra temperaturen med smältpunkten.'],
    'settings'=>['repeatWrongAtEnd'=>false],'moments'=>[
    ['title'=>'Tänk på','blocks'=>[['id'=>'intro','type'=>'introduction','body'=>'Läs en del i taget. Sedan väljer du svar.']]],
    ['title'=>'Läs','blocks'=>[['id'=>'text','type'=>'text','body'=>'Ett ämne smälter när det går från fast till flytande. Temperaturen där det händer kallas ämnets smältpunkt. Är det varmare än smältpunkten smälter ämnet.'],
        $fact('q1','En bit is och en bit järn ligger i ett rum som är 100 °C. Vilken bit smälter?','Bara isbiten',['Bara järnbiten','Båda bitarna','Ingen av bitarna'])]],
    ['title'=>'Klar','blocks'=>[['id'=>'end','type'=>'conclusion','summary'=>'Du avgör om något smälter genom att jämföra temperaturen med smältpunkten.','nextAction'=>'Leta efter något hemma som smälter i solen.']]],
]];
check($codes($clean)===[],'A sound trail gave warnings: '.implode(', ',$codes($clean)));

// Each planted pattern, as found in the coach review (sashiko) and heat trail B.
$text='Ett ämne smälter när det går från fast till flytande. Temperaturen där det händer kallas ämnets smältpunkt. Är det kallare förblir det fast. Tyg kan rivas upp till fibrer som används för att göra nytt garn.';
$planted=['title'=>'Smältpunkt','settings'=>['repeatWrongAtEnd'=>false],'moments'=>[
    ['title'=>'Lektionsmål','blocks'=>[['id'=>'intro','type'=>'introduction','body'=>'Smältpunkt']]],
    ['title'=>'Tänk på','blocks'=>[['id'=>'intro2','type'=>'introduction','body'=>'Du kommer att lägga saker i rätt ordning.']]],
    ['title'=>'Läs','blocks'=>[['id'=>'text','type'=>'text','body'=>$text],
        $fact('long','Bly smälter vid 330 °C. Ugnen är 250 °C. Vad händer?','Det är kallare än smältpunkten, så den förblir fast',['Den smälter','Den kokar']),
        $fact('copy','Jeanstyget rivs upp till fibrer som används för att göra nytt garn. Vad är det?','Materialåtervinning',['Återbruk','Lagning']),
        $fact('term','En isbit ligger i frysen, under vattnets fryspunkt. Vad händer?','Den förblir fast',['Den smälter','Den försvinner']),
        $fact('alike','Vad gör värmen med smöret i pannan?','Värmen gör att smöret i pannan smälter',['Värmen gör att smöret i pannan stelnar','Inget händer'])]],
    ['title'=>'Träna','blocks'=>[$fact('s1','Is i frysen?','Förblir fast',['Smälter','Kokar']),$fact('s2','Järn i ugnen?','Förblir fast',['Smälter','Kokar']),
        $fact('s3','Bly i rummet?','Förblir fast',['Smälter','Kokar'])]],
    ['title'=>'Klar','blocks'=>[['id'=>'end','type'=>'conclusion','summary'=>'Bra jobbat med repetitionen.','nextAction'=>'När du har svarat på sista frågan, välj Slutför.']]],
]];
$found=$codes($planted);
foreach (['contract_missing','intro_repeats_title:intro','intro_missing_task:intro2','correct_longest:long','prompt_copies_text:copy',
    'untaught_term:term','options_alike:alike','same_answer','next_action_app:end','conclusion_repetition:end'] as $code) {
    check(in_array($code,$found,true),"Missing warning $code. Found: ".implode(', ',$found));
}
check(count($found)===10,'Unexpected extra warnings: '.implode(', ',$found));
$quote=$planted; $quote['moments'][2]['blocks']=[['id'=>'text','type'=>'text','body'=>$text],
    $fact('quote','Bly i en ugn som är 250 °C?','Kallare förblir det fast',['Det smälter','Det kokar'])];
check(in_array('correct_quotes_text:quote',$codes($quote),true),'A correct answer echoing the text should be flagged.');
$repeating=$planted; $repeating['settings']['repeatWrongAtEnd']=true;
check(!in_array('conclusion_repetition:end',$codes($repeating),true),'Talk of repetition is fine when repetition is on.');
check(trailWarnWordEdits(['a','b','c'],['a','x','c'])===1 && trailWarnWordEdits(['a','b'],['b','a'])===2,'Word edit distance is wrong.');
echo "PASS: $passed trail review warning checks\n";
