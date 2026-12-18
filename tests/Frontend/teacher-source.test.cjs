const test = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const view = require('node:fs').readFileSync('resources/views/ai/teacher.blade.php', 'utf8');
function panel() {
    const methods = ['setBlueprintFile', 'clearBlueprintSource', 'stageQuizForBlueprint', 'onSelectQuizHistoryForBlueprint', 'canSubmitBlueprint', 'deleteHistory', 'onSelectTpAtpSource'].map(name => {
        const body = view.match(new RegExp(`^            (?:async )?${name}\\([^]*?^            },`, 'm'));
        assert.ok(body, name);
        return body[0];
    });
    return Object.assign(vm.runInNewContext(`({${methods.join('\n')}})`, {
        confirm: () => true, fetch: async () => ({ok:true}), document:{querySelector:()=>({getAttribute:()=>''})},
    }), {tab:'blueprint', blueprintSeq:0, blueprint:{selected_quiz_uuid:'B', source_text:'A', topik:'IPA', jumlah:5, bentuk_penilaian:'Tes'},
        histories:[{uuid:'B',type:'quiz'}], $refs:{}, $nextTick(){}, quiz:{}, ocr:{}, previewIdentityValue:()=>'', urls:{},
        activeTpAtpUuid:'T', activeTpAtpResult:'Dokumen', tpatpDocuments:[{uuid:'T'}], prosemprota:{source_uuid:'T'}});
}
test('A late history cannot replace a newer file or submit previous text', async () => {
    const p = panel();
    let finish;
    p.loadHistoryDetail = () => new Promise(resolve => { finish = resolve; });
    const pending = p.onSelectQuizHistoryForBlueprint();
    assert.equal(p.canSubmitBlueprint(), false);
    assert.equal(p.blueprint.source_text, '');
    const file = {name:'baru.pdf'};
    p.setBlueprintFile({target:{files:[file]}});
    finish({answer:'B'});
    await pending;
    assert.equal(p.blueprint.file, file);
    assert.equal(p.blueprint.source_text, '');
    assert.equal(p.canSubmitBlueprint(), true);
});
test('Deleting an active TP/ATP clears Prosem fallback, not another document', async () => {
    const p = panel();
    await p.deleteHistory({uuid:'other'});
    assert.equal(p.activeTpAtpResult, 'Dokumen');
    await p.deleteHistory({uuid:'T'});
    assert.equal(p.activeTpAtpResult, '');
    assert.equal(p.prosemprota.source_uuid, '');
});
