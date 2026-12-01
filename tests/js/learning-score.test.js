const fs = require('fs');
const vm = require('vm');
const assert = require('assert');
const source = fs.readFileSync('resources/views/learning/driving-theory.blade.php', 'utf8').match(/<script>\s*([\s\S]*?)\s*<\/script>/)[1];
function question(answer, value) {
    const labels = [{ hidden: true }, { hidden: true }];
    const unanswered = { hidden: true };
    const classes = new Set();
    const q = {
        dataset: { answer }, value, labels, unanswered, classes,
        classList: { add: (...names) => names.forEach(n => classes.add(n)), remove: (...names) => names.forEach(n => classes.delete(n)) },
        querySelector(selector) {
            if (selector === '.theory-unanswered') return unanswered;
            if (selector === 'input:checked') return this.value === null ? null : { value: this.value, closest: () => ({ querySelector: () => labels[Number(this.value)] }) };
        },
        querySelectorAll: () => labels,
    };
    return q;
}
const questions = [question('0', '1'), question('1', null), question('0', '0')];
const button = { addEventListener: (_, callback) => { button.click = callback; } };
const score = {};
const answers = {};
const errors = { children: [], replaceChildren() { this.children = []; }, append(child) { this.children.push(child); } };
const document = { querySelectorAll: () => questions, getElementById: id => ({ 'theory-score-button': button, 'theory-score': score, 'theory-answers': answers, 'theory-errors': errors })[id], createElement: () => ({ setAttribute() {} }) };
vm.runInNewContext(source, { document });
button.click();
assert.strictEqual(score.textContent, '1 av 3 riktige. 1 ubesvart.');
assert(questions[0].classes.has('theory-question--wrong'));
assert.strictEqual(questions[0].labels[1].hidden, false);
assert.strictEqual(questions[1].unanswered.hidden, false);
assert.strictEqual(errors.children[1].href, '#oppgave-1');
questions[0].value = '0'; questions[1].value = '1';
button.click();
assert.strictEqual(score.textContent, '3 av 3 riktige.');
assert.strictEqual(questions[0].classes.size, 0);
assert.strictEqual(questions[0].labels[1].hidden, true);
assert.strictEqual(questions[1].unanswered.hidden, true);
assert.strictEqual(errors.children.length, 0);
assert.strictEqual(answers.open, true);
console.log('Rettekontroll bestått: feil, ubesvart, lenke, retting og bare riktige svar.');
