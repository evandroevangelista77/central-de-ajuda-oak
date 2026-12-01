/**
 * "Precisa de ajuda?" do assistente depois do login (Central de Ajuda).
 * Pergunta ao servidor (ajax/nudge.php) se é hora: a contagem começa no login e, se no tempo configurado (padrão 1 minuto) a pessoa não
 * abriu a troca de área nem trocou de entidade, o assistente aparece no canto da tela — uma única vez na sessão —
 * oferecendo ajuda para localizar as partes do sistema.
 * Carregado em todas as páginas.
 */
(() => {
    if (window.ajNudge) return;
    window.ajNudge = true;

    const root = window.CFG_GLPI?.root_doc || '';
    const base = root + '/plugins/ajuda';
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const DONE = 'ajNudgeDone';

    let timer = null;
    let box = null;
    const check = async (touched) => {
        try {
            const r = await fetch(base + '/ajax/nudge.php' + (touched ? '?touched=1' : ''), {credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}});
            return r.ok ? r.json() : {show: false};
        } catch (e) { return {show: false}; }
    };

    const hide = () => {
        const say = box?.querySelector('.ajm-say');
        say?.classList.remove('on');
        box?.querySelector('.ajm')?.classList.add('ajm-out');
        setTimeout(() => box?.remove(), 400);
    };
    const show = (d) => {
        sessionStorage.setItem(DONE, '1');
        const hasAreas = !!window.ajEntitiesOpen;
        box = document.createElement('div');
        box.className = 'ajm-dock';
        box.setAttribute('role', 'dialog');
        box.setAttribute('aria-label', 'Assistente OAK');
        box.innerHTML = `
<div class="ajm-say">
  <button type="button" class="x" data-x aria-label="Fechar">×</button>
  <b>${d.name ? `Oi, ${esc(d.name)}! ` : 'Oi! '}Precisa de ajuda para localizar as partes do sistema?</b>
  Posso mostrar como trocar de área (entidade) e onde fica cada coisa.
  <span class="muted">${esc(d.bot || 'Assistente OAK')}</span>
  <div class="acts">
    <button type="button" class="pri" data-yes>Sim, me ajude</button>
    ${hasAreas ? '<button type="button" data-areas>Mostrar as áreas</button>' : ''}
    <button type="button" data-x>Agora não</button>
  </div>
</div>`;
        const m = window.ajMascot ? window.ajMascot.create({size: 210}) : null;
        if (m) box.appendChild(m);
        document.body.appendChild(box);
        if (m) {
            m.ajm.play('enter');
            setTimeout(() => {
                m.ajm.play('wiggle');
                m.ajm.talk();
                box.querySelector('.ajm-say').classList.add('on');
                window.ajMascot.event?.('login');   // expressão nova "no aviso depois do login", se houver
            }, 950);
        } else {
            requestAnimationFrame(() => box.querySelector('.ajm-say').classList.add('on'));
        }
        box.addEventListener('click', (e) => {
            if (e.target.closest('[data-x]')) { hide(); return; }
            if (e.target.closest('[data-areas]')) { hide(); window.ajEntitiesOpen?.(); return; }
            if (e.target.closest('[data-yes]')) {
                hide();
                // chat na própria tela (portal, artigo, "Novo chamado"...) ou a tela do assistente já perguntando
                if (document.querySelector('[data-aj-pop], [data-aj-chat][data-channel="portal"]')) {
                    const b = document.createElement('button');
                    b.hidden = true;
                    b.dataset.ajAskChat = d.ask;
                    document.body.appendChild(b);
                    b.click();
                    b.remove();
                } else {
                    location.href = d.url;
                }
            }
        });
    };

    const run = async () => {
        const d = await check(false);
        // na tela do Assistente o mascote já está lá conversando: não precisa do aviso
        if (d.show && document.querySelector('[data-aj-mascot]')) { sessionStorage.setItem(DONE, '1'); return; }
        if (d.show) { show(d); return; }
        if (d.wait) timer = setTimeout(run, d.wait * 1000 + 300);
    };

    // abrir a troca de área conta como "mexeu": não incomoda mais nesta sessão
    document.addEventListener('aj:areas-open', () => {
        if (sessionStorage.getItem(DONE)) return;
        sessionStorage.setItem(DONE, '1');
        clearTimeout(timer);
        check(true);
    });

    // pré-visualização (suporte/testes): mostra o aviso sem esperar o minuto
    window.ajNudgePreview = () => show({bot: 'Assistente OAK', name: '', ask: 'Como encontro as partes do sistema e troco de área?',
        url: base + '/front/assistente.php?q=' + encodeURIComponent('Como encontro as partes do sistema e troco de área?')});

    if (sessionStorage.getItem(DONE)) return;
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
})();
