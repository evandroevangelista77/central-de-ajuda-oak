/**
 * Assistente da Central de Ajuda visível no preenchimento dos formulários do GLPI (/Form/Render/{id}) e no
 * catálogo de serviços (/ServiceCatalog): a árvore "Precisa de ajuda?" no canto e o chat em janela.
 * No formulário, os botões "abrir chamado" do chat mandam continuar ali mesmo (o formulário já vira o chamado).
 * Carregado em todas as páginas; só age nessas telas.
 */
(() => {
    const path = location.pathname;
    if (!/\/Form\/Render\/\d+/.test(path) && !/\/ServiceCatalog\/?$/.test(path)) return;
    if (document.querySelector('[data-aj-fab]')) return;   // a tela já tem o assistente

    const root = window.CFG_GLPI?.root_doc || '';
    const base = root + '/plugins/ajuda';
    const ver = (document.currentScript?.src || '').split('?')[1] || '';
    window.AJ = window.AJ || {ajax: base + '/ajax/', front: base + '/front/', bot: 'Assistente OAK'};

    const run = () => {
        // estilos e script do chat (se a tela ainda não tiver)
        if (![...document.styleSheets].some((s) => (s.href || '').includes('/plugins/ajuda/css/ajuda.css'))) {
            const l = document.createElement('link');
            l.rel = 'stylesheet';
            l.href = base + '/css/ajuda.css' + (ver ? '?' + ver : '');
            document.head.appendChild(l);
        }
        const inForm = /\/Form\/Render\//.test(path);
        const label = inForm ? 'Dúvida neste formulário?' : 'Precisa de ajuda?';
        const formId = (path.match(/\/Form\/Render\/(\d+)/) || [])[1] || '';
        document.body.insertAdjacentHTML('beforeend',
            `<button type="button" class="aj-fab" data-aj-fab><i class="ti ti-message-chatbot"></i><span>${label}</span></button>`
            + `<div class="aj-pop" data-aj-pop hidden><div class="aj-chat" data-aj-chat data-channel="${inForm ? 'form' : 'widget'}"${inForm ? ` data-inline-ticket="1" data-form-id="${formId}"` : ''}></div></div>`);
        if (inForm && formId) guide(formId);
        document.body.classList.add('aj-has-assist');
        if (!window.ajChatLoaded && ![...document.scripts].some((s) => (s.src || '').includes('/plugins/ajuda/js/ajuda.js'))) {
            const sc = document.createElement('script');
            sc.src = base + '/js/ajuda.js' + (ver ? '?' + ver : '');
            document.body.appendChild(sc);
        }
    };
    // ------------------------------------------------------------------ orientação campo a campo (Regras dos formulários)
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    let tip = null;
    let hideT = null;
    const talk = () => document.querySelector('[data-aj-fab] .ajm')?.ajm?.talk(1400);
    const showTip = (html) => {
        if (!tip) {
            tip = document.createElement('div');
            tip.className = 'ajm-say aj-fieldtip';
            tip.setAttribute('role', 'status');
            tip.setAttribute('aria-live', 'polite');
            document.body.appendChild(tip);
            tip.addEventListener('click', (e) => {
                if (e.target.closest('[data-x]')) { tip.classList.remove('on'); }
                if (e.target.closest('[data-chat]')) { tip.classList.remove('on'); document.querySelector('[data-aj-fab]')?.click(); }
            });
        }
        clearTimeout(hideT);
        tip.innerHTML = '<button type="button" class="x" data-x aria-label="Fechar">×</button>' + html;
        requestAnimationFrame(() => tip.classList.add('on'));
        talk();
    };
    const fieldHtml = (f) => `<b>${esc(f.name)}${f.mandatory ? ' <span class="req">obrigatório</span>' : ''}</b>${esc(f.guide)}`
        + (f.rule ? `<span class="rule"><i class="ti ti-gavel"></i> ${esc(f.rule)}</span>` : '')
        + (f.example ? `<span class="ex"><i class="ti ti-bulb"></i> Exemplo: ${esc(f.example)}</span>` : '')
        + '<span class="muted">Assistente OAK · <a href="#" data-chat>tirar outra dúvida</a></span>';

    async function guide(formId) {
        let d;
        try {
            const r = await fetch(base + '/ajax/formguide.php?form=' + encodeURIComponent(formId), {credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}});
            d = await r.json();
        } catch (e) { return; }
        if (!d.ok || !d.fields?.length) return;
        const byId = new Map(d.fields.map((f) => [String(f.id), f]));
        document.body.classList.add('aj-has-guide');
        // "?" ao lado do nome de cada campo que tem orientação
        document.querySelectorAll('[data-glpi-form-renderer-question][data-glpi-form-renderer-id]').forEach((sec) => {
            const f = byId.get(sec.dataset.glpiFormRendererId);
            const h = sec.querySelector('h3');
            if (!f || !h || h.querySelector('.aj-qhelp')) return;
            h.insertAdjacentHTML('beforeend', ` <button type="button" class="aj-qhelp" title="Como preencher" aria-label="Como preencher ${esc(f.name)}"><i class="ti ti-help-circle"></i></button>`);
            h.querySelector('.aj-qhelp').addEventListener('click', (e) => { e.preventDefault(); showTip(fieldHtml(f)); });
        });
        // ao entrar num campo, o assistente explica o que vai nele
        let last = '';
        document.addEventListener('focusin', (e) => {
            const sec = e.target.closest?.('[data-glpi-form-renderer-question][data-glpi-form-renderer-id]');
            if (!sec) return;
            const f = byId.get(sec.dataset.glpiFormRendererId);
            if (!f || last === String(f.id)) return;
            last = String(f.id);
            showTip(fieldHtml(f));
        });
        // apresentação ao abrir
        const intro = d.form?.guide ? esc(d.form.guide) + '<br>' : '';
        showTip(`<b>${d.user ? esc(d.user) + ', vou' : 'Vou'} te orientar neste formulário</b>${intro}Clique em um campo (ou no <i class="ti ti-help-circle"></i>) e eu explico o que colocar e as regras.<span class="muted">Assistente OAK · <a href="#" data-chat>perguntar no chat</a></span>`);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
})();
