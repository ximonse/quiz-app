const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const path = require('node:path');
const {evaluateSort} = require('../engine/sort-engine');
const {evaluateOrder} = require('../engine/order-engine');
const {evaluateImageChoices} = require('../engine/image-choice-engine');

const root = path.resolve(__dirname, '..');
const cases = [];
function add(type, item, answer, expected) {
    cases.push({
        block:{source:{quizType:type,item}},
        answer:JSON.stringify(answer),
        expected
    });
}

const fields = [null, 'support', 'force'];
const sort = {fields:[{id:'support'},{id:'force'}],objects:[
    {id:'a',field:'support'},{id:'b',field:'force'},{id:'c',field:null}
]};
const ids = sort.objects.map(item => item.id);
for (const a of fields) for (const b of fields) for (const c of fields) {
    const moves = ids.map((id,index) => [id, [a,b,c][index]]);
    const result = evaluateSort(sort, ids, Object.fromEntries(moves));
    add('sort', sort, moves, {correct:result.correct,right:result.right,total:3,placements:moves,
        statuses:result.statuses});
}

const order = {objects:ids.map(id=>({id}))};
function sequences(remaining, prefix = []) {
    const result = evaluateOrder(order, prefix);
    add('order', order, prefix, {correct:result.correct,right:ids.length-result.wrong,total:ids.length,order:prefix,
        statuses:result.statuses});
    for (const id of remaining) sequences(remaining.filter(value=>value!==id), [...prefix,id]);
}
sequences(ids);

const image = {choices:[{id:'a',correct:true},{id:'b',correct:false},{id:'c',correct:true}]};
for (let mask=1; mask<8; mask++) {
    const selected = ids.filter((id,index)=>mask & (1<<index));
    const {correct,right,wrong,missed} = evaluateImageChoices(image,selected);
    add('image_choice',image,selected,{correct,right,wrong,missed,selected});
}

const grader = `
require "includes/larstig.php";
$cases=json_decode(stream_get_contents(STDIN),true,flags:JSON_THROW_ON_ERROR);
echo json_encode(array_map(fn($case)=>trailGrade($case["block"],$case["answer"]),$cases),JSON_THROW_ON_ERROR);
`;
const actual = JSON.parse(execFileSync('php',['-r',grader],{
    cwd:root, input:JSON.stringify(cases), encoding:'utf-8'
}));
assert.deepEqual(actual,cases.map(item=>item.expected));
console.log('PASS: PHP and Quiz JS agree across '+cases.length+' sort, order and image-choice answers.');
