/**
 * Central de Ajuda nos formulários NATIVOS de abertura de chamado do GLPI (chamado novo na interface padrão,
 * formulários do catálogo de serviços e abertura na interface simplificada): enquanto o usuário escreve,
 * mostra artigos da base que podem resolver, com atalhos para o portal e o assistente.
 * Carregado em todas as páginas; só age nas páginas de abertura de chamado.
 */
(() => {
    const path = location.pathname;
    const params = new URLSearchParams(location.search);
    const isNewTicket = /\/front\/ticket\.form\.php$/.test(path) && !Number(params.get('id') || 0);
    const isHelpdeskCreate = /\/front\/helpdesk\.public\.php$/.test(path) && params.has('create_ticket');
    const isForm = /\/Form\/Render\/\d+/.test(path);
    const isCatalog = /\/ServiceCatalog\/?$/.test(path);
    if (!isNewTicket && !isHelpdeskCreate && !isForm && !isCatalog) return;

    const me = document.currentScript?.src || '';
    const base = me.includes('/js/inject.js') ? me.split('/js/inject.js')[0] : (window.CFG_GLPI?.root_doc || '') + '/plugins/ajuda';
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const portal = base + '/front/portal.php';

    const box = document.createElement('div');
    box.className = 'aj-inject';
    box.innerHTML = `<div class="hd"><i class="ti ti-lifebuoy"></i><span>Antes de abrir o chamado, veja se a Central de Ajuda já tem a resposta</span></div>`
        + `<div class="small text-secondary" data-list>Comece a descrever o problema: mostramos aqui os artigos parecidos.</div>`
        + `<div class="small mt-2"><a href="${esc(portal)}" target="_blank" rel="noopener"><i class="ti ti-search me-1"></i>Pesquisar na Central</a> · `
        + `<a href="${esc(base)}/front/assistente.php" target="_blank" rel="noopener" data-aj-inject-ask><i class="ti ti-message-chatbot me-1"></i>Perguntar ao assistente</a></div>`;

    const textOf = () => {
        let t = '';
        document.querySelectorAll('input[name="name"], form input[type="text"]').forEach((i) => { if (i.offsetParent !== null) t += ' ' + i.value; });
        document.querySelectorAll('form textarea').forEach((ta) => { t += ' ' + ta.value; });
        if (window.tinymce?.editors) {
            for (const ed of window.tinymce.editors) { try { t += ' ' + ed.getContent({format: 'text'}); } catch (e) { /* editor ainda carregando */ } }
        }
        return t.replace(/\s+/g, ' ').trim().slice(0, 1500);
    };

    box.addEventListener('click', (e) => {
        const a = e.target.closest('[data-aj-inject-ask]');
        if (a && document.querySelector('[data-aj-fab]')) {
            e.preventDefault();
            document.querySelector('[data-aj-fab]').click();
        }
    });

    let timer = null;
    let last = '';
    const refresh = () => {
        clearTimeout(timer);
        timer = setTimeout(async () => {
            const q = textOf();
            if (q.length < 6 || q === last) return;
            last = q;
            try {
                const res = await fetch(base + '/ajax/search.php?' + new URLSearchParams({q, channel: 'native', limit: 4}), {credentials: 'same-origin', headers: {Accept: 'application/json'}});
                const d = await res.json();
                const list = box.querySelector('[data-list]');
                if (!d.ok) return;
                list.innerHTML = d.results.length
                    ? '<ul>' + d.results.map((r) => `<li><a href="${esc(r.url)}&from=native" target="_blank" rel="noopener"><b>${esc(r.title)}</b></a> <span class="text-secondary">· ${esc(r.category)}</span></li>`).join('') + '</ul>'
                    : 'Nenhum artigo parecido ainda. Continue descrevendo, ou siga com o chamado normalmente.';
            } catch (e) { /* sem rede ou sessão: não atrapalha o formulário */ }
        }, 700);
    };

    const place = () => {
        if (document.body.contains(box)) return true;
        if (isCatalog) {
            const main = document.querySelector('main, #page, .page-body');
            if (!main) return false;
            box.querySelector('[data-list]').innerHTML = 'Talvez nem precise de um chamado: pesquise na Central de Ajuda ou pergunte ao assistente.';
            main.prepend(box);
            return true;
        }
        // o campo "Título" visível do formulário (há outros input[name=name] escondidos em menus suspensos)
        const title = [...document.querySelectorAll('form input[name="name"]')].find((i) => i.offsetParent !== null && !i.closest('.dropdown-menu'));
        const anchor = title?.closest('.form-field, .mb-3') || title?.parentElement
            || document.querySelector('form [data-glpi-form-renderer-question], main form .card-body');
        if (anchor && anchor.closest('.dropdown-menu')) return false;
        if (!anchor) return false;
        anchor.parentNode.insertBefore(box, anchor);
        return true;
    };

    let tries = 0;
    const start = () => {
        // o formulário do GLPI termina de montar depois do carregamento: tenta por até 10 segundos
        if (!place()) {
            if (++tries < 20) setTimeout(start, 500);
            return;
        }
        document.addEventListener('input', refresh, true);
        document.addEventListener('keyup', refresh, true);
        setInterval(() => { if (window.tinymce?.editors?.length) refresh(); }, 4000);
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => setTimeout(start, 300)); else setTimeout(start, 300);
})();
