/**
 * Mascote do assistente da OAK (Central de Ajuda): a árvore do logo com olhos, sobrancelhas e boca.
 * Surge pulando, balança de leve, pisca, segue o mouse com o olhar e "fala" num balão.
 *
 *   const m = window.ajMascot.create({size: 150});   // elemento .ajm
 *   m.ajm.play('enter' | 'wiggle' | 'jump');  m.ajm.talk(2000);
 *
 *   m.ajm.mood('smile' | 'scared' | 'sleep' | '', ms);   window.ajMascot.mood('scared') = todos da página
 * Sorri sozinho de vez em quando, leva susto quando o assistente não acha nada e cochila quando a pessoa fica parada
 * (acorda espreguiçando ao mexer o mouse ou o teclado).
 *
 * Também monta sozinho em qualquer <div data-aj-mascot data-say="texto"> (ex.: tela do Assistente).
 * Carregado em todas as páginas.
 */
(() => {
    if (window.ajMascot) return;
    // configuração das expressões (Configuração → Expressões do assistente), lida de ajax/moods.php
    const SRC = document.currentScript?.src || '';
    const CFG = {builtin: {smile: 1, scared: 1, sleepy: 1, sleep: 1, wake: 1}, smile: [20, 45], sleep: window.ajMascotSleepSecs || 60, doze: 5, custom: []};
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const reduced = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

    const create = (opt = {}) => {
        const el = document.createElement('div');
        el.className = 'ajm';
        el.style.setProperty('--ajm-w', (opt.size || 150) + 'px');
        el.title = opt.title || 'Assistente OAK';
        el.setAttribute('role', 'img');
        el.setAttribute('aria-label', 'Assistente OAK');
        // folhas que se soltam da copa e balançam no ar (posição, tamanho, cor e tempo variam)
        const leaf = (i) => {
            const pos = [[18, 30], [72, 22], [40, 12], [86, 44], [28, 50]][i];
            const hue = ['#3f8a35', '#56a246', '#2f7330', '#66b04f', '#357d33'][i];
            return `<span class="ajm-leaf" style="left:${pos[0]}%;top:${pos[1]}%;--d:${(i * 1.7).toFixed(1)}s;--t:${(5.5 + i * 0.9).toFixed(1)}s;--s:${(0.8 + (i % 3) * 0.2).toFixed(1)}">`
                + `<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="${hue}" d="M12 2C5 6 3 13 6 21c8-1 13-8 6-19z"/><path d="M12 4C10 9 8 15 6.5 20" stroke="rgba(0,0,0,.25)" stroke-width="1" fill="none"/></svg></span>`;
        };
        el.innerHTML = '<span class="ajm-glow"></span><div class="ajm-sway"><div class="ajm-tree"></div><div class="ajm-face">'
            + '<span class="ajm-brow l"></span><span class="ajm-brow r"></span>'
            + '<span class="ajm-eye l"><span class="ajm-pupil"></span></span><span class="ajm-eye r"><span class="ajm-pupil"></span></span>'
            + '<span class="ajm-mouth"></span></div><span class="ajm-drop"></span></div>' + [0, 1, 2, 3, 4].map(leaf).join('')
            + '<span class="ajm-emoji" aria-hidden="true"></span><span class="ajm-z" style="--zd:0s">z</span><span class="ajm-z" style="--zd:.85s">z</span><span class="ajm-z" style="--zd:1.7s">Z</span><span class="ajm-z" style="--zd:2.55s">Z</span>';
        const play = (cls) => {
            if (reduced || !cls || cls === 'none') return;
            const ms = {enter: 900, wiggle: 800, jump: 600, shake: 900, spin: 900, nod: 1000}[cls] || 800;
            el.classList.remove('enter', 'idle', 'wiggle', 'jump', 'shake', 'spin', 'nod');
            void el.offsetWidth;
            el.classList.add(cls);
            clearTimeout(el._t);
            el._t = setTimeout(() => { el.classList.remove(cls); el.classList.add('idle'); }, ms);
        };
        const talk = (ms = 2200) => {
            el.classList.add('talk');
            clearTimeout(el._k);
            el._k = setTimeout(() => el.classList.remove('talk'), ms);
        };
        // tema claro: a árvore fica azul-marinho (no escuro, branca)
        const bg = getComputedStyle(document.body).backgroundColor.match(/\d+/g) || [0, 0, 0];
        if ((0.299 * bg[0] + 0.587 * bg[1] + 0.114 * bg[2]) > 150) el.classList.add('on-light');
        // humor: troca a cara por um tempo (ms = 0 fica até trocar de novo); emoji = balãozinho acima da copa
        const FACES = ['smile', 'scared', 'sleep', 'sleepy', 'wake', 'wink', 'love', 'sad', 'normal'];
        const bubble = el.querySelector('.ajm-emoji');
        const mood = (name = '', ms = 0, emoji = '') => {
            const cur = el.dataset.mood || '';
            clearTimeout(el._m);
            el.classList.remove(...FACES.map((f) => 'm-' + f));
            bubble.classList.remove('on');
            if ((cur === 'sleep' || cur === 'sleepy') && name !== 'sleep' && name !== 'sleepy' && CFG.builtin.wake) {   // despertando: espreguiça e arregala os olhos
                el.classList.add('m-wake');
                setTimeout(() => el.classList.remove('m-wake'), 1200);
            }
            el.dataset.mood = name;
            if (!name) return;
            el.classList.add('m-' + name);
            if (emoji) {
                bubble.textContent = emoji;
                void bubble.offsetWidth;
                bubble.classList.add('on');
            }
            if (ms > 0) el._m = setTimeout(() => mood(''), ms);
        };
        // uma expressão completa: cara + movimento + emoji, por alguns segundos
        const express = (x) => {
            mood(x.face || 'normal', Math.round((x.secs || 2.5) * 1000), x.emoji || '');
            play(x.move);
            if (x.face === 'smile' || x.move === 'nod') talk(1000);
        };
        el.ajm = {play, talk, mood, express};
        el.addEventListener('click', () => {
            const x = pick('click');
            if (x) express(x);
            else { if (CFG.builtin.smile) mood('smile', 1800); play('jump'); talk(1200); }
        });
        if (!reduced) el.classList.add('idle');
        return el;
    };

    // os olhos seguem o mouse (um único ouvinte para todos os mascotes da página)
    let raf = 0;
    document.addEventListener('mousemove', (e) => {
        if (raf) return;
        raf = requestAnimationFrame(() => {
            raf = 0;
            document.querySelectorAll('.ajm-eye').forEach((eye) => {
                const r = eye.getBoundingClientRect();
                if (!r.width) return;
                const dx = e.clientX - (r.left + r.width / 2);
                const dy = e.clientY - (r.top + r.height / 2);
                const a = Math.atan2(dy, dx);
                const d = Math.min(r.width * 0.3, Math.hypot(dx, dy) / 25);
                eye.firstElementChild.style.transform = `translate(${Math.cos(a) * d}px, ${Math.sin(a) * d}px)`;
            });
        });
    });

    // <div data-aj-mascot data-say="..."> monta o mascote com o balão ao lado
    const mount = (box) => {
        if (box.dataset.ajmReady) return;
        box.dataset.ajmReady = '1';
        box.classList.add('ajm-inline');
        const m = create({size: Number(box.dataset.size || 120)});
        if (box.dataset.say) {
            const say = document.createElement('div');
            say.className = 'ajm-say inline';
            say.innerHTML = esc(box.dataset.say);
            box.append(say, m);
            setTimeout(() => say.classList.add('on'), 900);
        } else {
            box.append(m);
        }
        m.ajm.play('enter');
        setTimeout(() => { m.ajm.play('wiggle'); m.ajm.talk(); }, 1000);
    };
    // rosto do mascote nos avatares do assistente: cabeçalho do chat, cartão da página inicial,
    // e botão "Precisa de ajuda?" (as respostas do chat ficam sem rosto)
    const face = (size) => { const m = create({size}); m.classList.add('av'); m.classList.remove('idle'); return m; };
    const decorate = () => {
        document.querySelectorAll('.aj-bot-av:not([data-ajm]), .aj-top-bot .av:not(.ajm):not([data-ajm])').forEach((h) => {
            h.dataset.ajm = '1';
            h.replaceChildren(face(84));
        });
        document.querySelectorAll('.aj-fab:not([data-ajm])').forEach((b) => {
            b.dataset.ajm = '1';
            b.prepend(face(156));
        });
        // dentro da conversa não há rosto: as respostas ficam limpas (o mascote está no cabeçalho do chat)
    };
    let pend = false;
    new MutationObserver(() => {
        if (pend) return;
        pend = true;
        requestAnimationFrame(() => { pend = false; decorate(); });
    }).observe(document.documentElement, {childList: true, subtree: true});

    const run = () => { document.querySelectorAll('[data-aj-mascot]').forEach(mount); decorate(); };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();

    // humores para todos os mascotes da página
    const all = () => document.querySelectorAll('.ajm');
    const moodAll = (name, ms) => all().forEach((m) => m.ajm?.mood(name, ms));
    const fold = (t) => String(t || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    // expressão nova para um momento (sorteia se houver mais de uma); "words" ganha de todas quando a pergunta tem a palavra
    function pick(when, text = '') {
        const q = ' ' + fold(text).replace(/[^a-z0-9]+/g, ' ') + ' ';
        const byWord = text ? CFG.custom.filter((c) => c.when === 'words' && c.words.some((w) => w && q.includes(' ' + w.replace(/[^a-z0-9]+/g, ' ').trim() + ' '))) : [];
        const list = byWord.length ? byWord : CFG.custom.filter((c) => c.when === when);
        return list.length ? list[Math.floor(Math.random() * list.length)] : null;
    }
    // um acontecimento do assistente: found (achou), notfound (não achou), login (aviso), com o texto da pergunta
    const event = (when, text = '') => {
        const x = pick(when, text);
        if (x) { all().forEach((m) => m.ajm?.express(x)); return; }
        if (when === 'found' && CFG.builtin.smile) moodAll('smile', 2200);
        if (when === 'notfound' && CFG.builtin.scared) moodAll('scared', 2600);
    };
    let asleep = false;
    let idleT = 0;
    let dozeT = 0;
    // sem mexer o mouse pelo tempo configurado (padrão 1 min): fica com sono (boceja, olhos pesados) e, uns segundos
    // depois, cochila com "zzzz"; mexeu o mouse (ou o teclado), desperta
    const awake = () => {
        if (asleep) { asleep = false; moodAll(''); }
        clearTimeout(idleT);
        clearTimeout(dozeT);
        if (!CFG.builtin.sleepy && !CFG.builtin.sleep) return;
        idleT = setTimeout(() => {
            if (document.hidden || !all().length) return;
            asleep = true;
            if (CFG.builtin.sleepy) moodAll('sleepy');
            if (CFG.builtin.sleep) dozeT = setTimeout(() => { if (asleep) moodAll('sleep'); }, CFG.builtin.sleepy ? CFG.doze * 1000 : 0);
        }, CFG.sleep * 1000);
    };
    ['mousemove', 'keydown', 'pointerdown', 'scroll', 'touchstart'].forEach((ev) => document.addEventListener(ev, awake, {passive: true, capture: true}));
    awake();
    // de vez em quando (só um mascote por vez, e não enquanto cochila ou está com outra cara): o sorriso e as novas "de vez em quando"
    const randomLater = () => setTimeout(() => {
        const free = [...all()].filter((m) => !m.dataset.mood && m.getBoundingClientRect().width);
        const pool = (CFG.builtin.smile ? [{face: 'smile', secs: 2.2}] : []).concat(CFG.custom.filter((c) => c.when === 'random'));
        if (!asleep && !document.hidden && free.length && pool.length) free[Math.floor(Math.random() * free.length)].ajm.express(pool[Math.floor(Math.random() * pool.length)]);
        randomLater();
    }, (CFG.smile[0] + Math.random() * Math.max(0, CFG.smile[1] - CFG.smile[0])) * 1000);
    if (!reduced) randomLater();

    // lê a configuração (guardada 1 min na sessão do navegador)
    const apply = (c) => { if (c && c.builtin) { Object.assign(CFG, c); if (window.ajMascotSleepSecs) CFG.sleep = window.ajMascotSleepSecs; awake(); } };
    if (SRC.includes('/js/mascote.js')) {
        try {
            const kept = JSON.parse(sessionStorage.getItem('ajm-cfg') || 'null');
            if (kept && Date.now() - kept.t < 60000 && kept.v === SRC) apply(kept.c);
            else {
                fetch(SRC.replace(/\/js\/mascote\.js.*$/, '/ajax/moods.php'), {credentials: 'same-origin'}).then((r) => r.ok ? r.json() : null).then((c) => {
                    if (!c) return;
                    apply(c);
                    try { sessionStorage.setItem('ajm-cfg', JSON.stringify({t: Date.now(), v: SRC, c})); } catch (e) { /* sem espaço */ }
                }).catch(() => {});
            }
        } catch (e) { /* segue com o padrão */ }
    }

    window.ajMascot = {create, mount, mood: moodAll, event, config: (c) => apply(Object.assign({}, CFG, c))};
})();
