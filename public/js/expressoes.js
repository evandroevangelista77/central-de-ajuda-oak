/**
 * Tela "Expressões do assistente": prévia ao vivo da árvore, botões de teste, escolha do emoji e confirmação de exclusão.
 */
(() => {
    const run = () => {
        const stage = document.querySelector('[data-aj-xp-stage]');
        if (!stage || !window.ajMascot) return;
        const m = window.ajMascot.create({size: 230});
        stage.append(m);
        m.ajm.play('enter');
        const now = document.querySelector('[data-aj-xp-now]');
        const names = {smile: 'sorrindo', scared: 'assustado', sleepy: 'com sono', sleep: 'cochilando', wink: 'piscando', love: 'apaixonado', sad: 'triste', normal: 'normal', wake: 'despertando'};
        setInterval(() => { if (now) now.textContent = names[m.dataset.mood || 'normal'] || m.dataset.mood; }, 200);
        const test = (x) => {
            if ('builtin' in x) {
                const k = x.builtin;
                if (k === 'wake') { m.ajm.mood('sleep', 0); setTimeout(() => m.ajm.mood(''), 900); return; }
                m.ajm.mood(k, k ? 4000 : 0);
                if (k === 'smile') m.ajm.play('jump');
                return;
            }
            m.ajm.express(x);
        };
        document.querySelectorAll('[data-aj-xp]').forEach((b) => b.addEventListener('click', (e) => {
            e.preventDefault();
            try { test(JSON.parse(b.dataset.ajXp)); } catch (err) { /* nada */ }
        }));

        const form = document.querySelector('[data-aj-xp-form]');
        if (!form) return;
        const f = (k) => form.querySelector(`[data-aj-xp-f="${k}"]`);
        form.querySelectorAll('[data-aj-xp-emoji]').forEach((b) => b.addEventListener('click', () => {
            f('emoji').value = b.dataset.ajXpEmoji;
            form.querySelectorAll('.aj-xp-pick').forEach((x) => x.classList.toggle('on', x === b));
            m.ajm.express({emoji: b.dataset.ajXpEmoji, face: f('face').value, move: f('move').value, secs: 2.5});
        }));
        const words = form.querySelector('[data-aj-xp-words]');
        const sync = () => { words.style.display = f('when').value === 'words' ? '' : 'none'; };
        f('when').addEventListener('change', sync);
        sync();
        form.querySelector('[data-aj-xp-try]').addEventListener('click', () => {
            m.ajm.express({emoji: f('emoji').value, face: f('face').value, move: f('move').value, secs: parseFloat(String(f('secs').value).replace(',', '.')) || 3});
        });
        document.querySelectorAll('form[data-aj-xp-del]').forEach((d) => d.addEventListener('submit', (e) => {
            if (!window.confirm(`Excluir a expressão "${d.dataset.ajXpDel}"?`)) e.preventDefault();
        }));
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
})();
