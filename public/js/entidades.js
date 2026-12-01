/**
 * Troca de área (entidade) em "menu em camadas" — Central de Ajuda.
 * Ao abrir a escolha de entidade do menu do usuário (ou ⌥⌘E / Ctrl+Alt+E), aparece um menu ancorado abaixo do
 * avatar: cada pasta desliza para dentro (← volta), "Usar X inteira" no topo de cada nível, busca com o caminho
 * e, no rodapé, a área selecionada + chave "Com subáreas" + botão "Entrar".
 * Usa as rotas do próprio GLPI (ajax/entitytreesons.php para a lista; Session/ChangeEntity para trocar; no
 * GLPI 11, ?active_entity=), então o que cada pessoa pode ver continua decidido pelo GLPI.
 * "Árvore original do GLPI" abre a árvore nativa, com título e dica em português e uma legenda dos ícones.
 * Carregado em todas as páginas; funciona no GLPI 12 (Vue) e no 11 (fancytree).
 */
(() => {
    if (window.ajEntNav) return;
    window.ajEntNav = true;

    const root = window.CFG_GLPI?.root_doc || '';
    const T = (s) => (typeof window.__ === 'function' ? window.__(s) : s);
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const norm = (s) => String(s ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
    const isMac = /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent);
    const keys = isMac ? '⌥ Option + ⌘ Command + E' : 'Ctrl + Alt + E';
    const INACTIVE = /^(inativos?|arquivad[oa]s?|desativad[oa]s?)$/i;

    // ================================================================== dados (mesma lista do GLPI)
    let tree = null;
    let byId = new Map();
    const label = (n) => {
        const raw = String(n.label ?? n.title ?? n.text ?? '').replace(/<[^>]*>/g, '').trim();
        return Number(n.key) === 0 && /^root$/i.test(raw) ? 'Raiz' : raw;
    };
    const adopt = (nodes, parent) => (nodes || []).map((n) => {
        const node = {id: Number(n.key), label: label(n), parent, lazy: !!n.lazy && !(n.children && n.children.length), children: []};
        node.children = adopt(n.children, node);
        byId.set(node.id, node);
        return node;
    });
    const fetchNodes = async (node) => {
        const r = await fetch(root + '/ajax/entitytreesons.php' + (node !== undefined ? '?node=' + encodeURIComponent(node) : ''),
            {headers: {'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json'}, credentials: 'same-origin'});
        if (!r.ok) throw new Error('HTTP ' + r.status);
        return r.json();
    };
    // a lista do GLPI demora alguns segundos: guarda por 10 minutos nesta sessão do navegador
    const CACHE_KEY = 'ajEntTree:' + root;
    const load = async () => {
        if (tree) return tree;
        let data = null;
        try { const c = JSON.parse(sessionStorage.getItem(CACHE_KEY) || 'null'); if (c && Date.now() - c.t < 600000) data = c.d; } catch (e) { /* sem cache */ }
        if (!data) {
            data = await fetchNodes();
            try { sessionStorage.setItem(CACHE_KEY, JSON.stringify({t: Date.now(), d: data})); } catch (e) { /* cheio */ }
        }
        byId = new Map();
        tree = adopt(data, null);
        return tree;
    };
    const ensureChildren = async (n) => { if (!n.lazy) return; n.children = adopt(await fetchNodes(n.id), n); n.lazy = false; };
    const path = (n) => { const out = []; for (let x = n; x; x = x.parent) out.unshift(x); return out; };
    const countDesc = (n) => n.children.reduce((s, c) => s + 1 + countDesc(c), 0);
    const hasKids = (n) => n.lazy || n.children.length > 0;
    const isInactive = (n) => path(n).some((x) => INACTIVE.test(x.label));
    const all = () => [...byId.values()];
    const sortKids = (list) => [...list].sort((a, b) => (isInactive(a) - isInactive(b)) || (hasKids(b) - hasKids(a)) || a.label.localeCompare(b.label, 'pt-BR'));
    // nó virtual de topo quando o GLPI devolve mais de uma raiz
    const topNode = () => (tree.length === 1 ? tree[0] : {id: -1, label: 'Todas as áreas', parent: null, lazy: false, children: tree, virtual: true});

    // ================================================================== onde estou
    const current = () => {
        const t = document.querySelector('[data-testid="current-entity"], .entity-dropdown-toggle, [title$="(estrutura de árvore)"]');
        let txt = (t?.getAttribute('title') || t?.textContent || '').trim();
        const rec = /\(estrutura de árvore\)|\(tree structure\)/i.test(txt);
        txt = txt.replace(/\s*\((estrutura de árvore|tree structure)\)\s*/i, '').trim();
        if (/^(root|raiz)$/i.test(txt) && tree && tree.length === 1) txt = tree[0].label;
        return {label: txt, rec};
    };
    const fullName = (n) => path(n).map((x) => x.label).join(' > ');
    const isHere = (n) => { const c = current(); return !!c.label && (fullName(n) === c.label || (!n.parent && n.label === c.label)); };

    // ================================================================== trocar de área
    const go = async (n, rec) => {
        panel.querySelector('[data-go]').disabled = true;
        panel.querySelector('[data-go]').innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Entrando…';
        const csrf = document.querySelector('meta[property="glpi:csrf_token"]')?.getAttribute('content');
        try {
            const r = await fetch(root + '/Session/ChangeEntity', {
                method: 'POST', credentials: 'same-origin',
                headers: Object.assign({'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest'}, csrf ? {'X-Glpi-Csrf-Token': csrf} : {}),
                body: new URLSearchParams({id: String(n.id), is_recursive: rec ? 'true' : 'false'}),
            });
            if (r.ok) { location.reload(); return; }
        } catch (e) { /* GLPI 11: segue pelo parâmetro da URL */ }
        const u = new URL(location.href);
        u.searchParams.set('active_entity', String(n.id));
        if (rec) u.searchParams.set('is_recursive', '1'); else u.searchParams.delete('is_recursive');
        location.href = u.toString();
    };

    // ================================================================== menu em camadas
    let panel = null;
    let stack = [];         // pastas abertas (a última é a camada visível)
    let sel = null;         // área selecionada
    let incl = true;        // com subáreas
    let lastFocus = null;

    const build = () => {
        const ov = document.createElement('div');
        ov.className = 'aj-lm-ov';
        ov.hidden = true;
        ov.innerHTML = `
<div class="aj-lm" role="dialog" aria-modal="true" aria-labelledby="aj-lm-title">
  <div class="aj-lm-hd">
    <button type="button" class="btn btn-ghost-secondary btn-icon btn-sm" data-back aria-label="Voltar" hidden><i class="ti ti-arrow-left"></i></button>
    <i class="ti ti-sitemap aj-lm-ic" aria-hidden="true"></i>
    <span class="aj-lm-title" id="aj-lm-title" data-title>Trocar de área</span>
    <button type="button" class="btn-close" data-close aria-label="Fechar"></button>
  </div>
  <div class="aj-lm-now" data-now></div>
  <div class="aj-lm-search">
    <i class="ti ti-search" aria-hidden="true"></i>
    <input type="search" class="form-control" data-q placeholder="Procurar área ou cliente" autocomplete="off" aria-label="Procurar área">
  </div>
  <div class="aj-lm-vp" data-vp></div>
  <div class="aj-lm-ft">
    <div class="aj-lm-sel"><span>Selecionada</span><b data-sel>—</b></div>
    <label class="form-check form-switch m-0 aj-lm-inc" title="Ligado: você vê também tudo o que fica abaixo da área">
      <input class="form-check-input" type="checkbox" data-inc checked><span class="form-check-label">Com subáreas</span>
    </label>
  </div>
  <div class="aj-lm-acts">
    <button type="button" class="btn btn-outline-secondary" data-back2 disabled title="Voltar para a área de cima (←)"><i class="ti ti-arrow-left me-1"></i>Voltar</button>
    <button type="button" class="btn btn-outline-secondary" data-close2 title="Sair desta área e voltar para a entidade raiz, com todas as subáreas"><i class="ti ti-logout me-1"></i>Sair</button>
    <button type="button" class="btn btn-primary ms-auto" data-go><i class="ti ti-login-2 me-1"></i>Entrar</button>
  </div>
  <div class="aj-lm-hint"><span>Atalho: <kbd>${esc(keys)}</kbd></span><a href="#" data-native>Árvore original do GLPI</a></div>
</div>`;
        document.body.appendChild(ov);
        ov.addEventListener('mousedown', (e) => { if (e.target === ov) close(); });
        ov.querySelector('[data-close]').addEventListener('click', close);
        ov.querySelector('[data-back]').addEventListener('click', back);
        ov.querySelector('[data-back2]').addEventListener('click', back);
        // Sair: volta para a entidade raiz (a do topo da árvore que a pessoa pode ver), com as subáreas
        ov.querySelector('[data-close2]').addEventListener('click', () => {
            const rootNode = tree && tree.length === 1 ? tree[0] : {id: 0, label: 'Raiz'};
            go(rootNode, true);
        });
        ov.querySelector('[data-native]').addEventListener('click', (e) => { e.preventDefault(); openNative(); });
        ov.querySelector('[data-inc]').addEventListener('change', (e) => { incl = e.target.checked; });
        ov.querySelector('[data-go]').addEventListener('click', () => { if (sel) go(sel, incl && hasKids(sel) && !sel.virtual); });
        const q = ov.querySelector('[data-q]');
        q.addEventListener('input', () => {
            if (q.value.trim()) renderSearch(); else layer(stack[stack.length - 1], 0);
            ov.querySelector('[data-back2]').disabled = !q.value.trim() && stack.length <= 1;
        });
        q.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') { const r = ov.querySelector('[data-vp] .aj-lm-row'); if (r) { e.preventDefault(); r.click(); if (sel) go(sel, incl && hasKids(sel)); } }
            if (e.key === 'ArrowDown') { const r = ov.querySelector('[data-vp] .aj-lm-row'); if (r) { e.preventDefault(); r.focus(); } }
        });
        ov.addEventListener('keydown', onKey);
        return ov;
    };

    const rowHtml = (n, extra = {}) => {
        const kids = hasKids(n);
        const total = n.lazy ? null : countDesc(n);
        const sub = extra.path !== undefined ? esc(extra.path || 'topo') : (kids ? (total === null ? 'tem subáreas' : `${total} ${total === 1 ? 'subárea' : 'subáreas'}`) : '');
        return `<button type="button" class="aj-lm-row${sel === n ? ' sel' : ''}${isInactive(n) ? ' dim' : ''}" data-id="${n.id}">`
            + `<i class="ti ${kids ? 'ti-folder' : 'ti-building'}" aria-hidden="true"></i>`
            + `<span class="aj-lm-txt"><span>${extra.hl || esc(n.label)}${isHere(n) ? ' <em class="aj-lm-here">você está aqui</em>' : ''}</span>${sub ? `<small>${sub}</small>` : ''}</span>`
            + (kids && extra.path === undefined ? '<i class="ti ti-chevron-right aj-lm-chev" aria-hidden="true"></i>' : '')
            + `</button>`;
    };

    // desenha uma camada; dir 1 = entra (vem da direita), -1 = volta, 0 = sem animação
    const layer = (node, dir) => {
        const vp = panel.querySelector('[data-vp]');
        const L = document.createElement('div');
        L.className = 'aj-lm-ly';
        const total = node.lazy ? null : countDesc(node);
        let html = '';
        if (!node.virtual) {
            html += `<button type="button" class="aj-lm-row whole${sel === node ? ' sel' : ''}" data-whole="${node.id}">`
                + `<i class="ti ti-circle-check" aria-hidden="true"></i><span class="aj-lm-txt"><span>Usar <b>${esc(node.label)}</b> inteira${isHere(node) ? ' <em class="aj-lm-here">você está aqui</em>' : ''}</span>`
                + `<small>${total ? `${total} ${total === 1 ? 'subárea' : 'subáreas'}` : 'sem subáreas'}</small></span></button>`;
        }
        const kids = sortKids(node.children);
        let arch = false;
        for (const c of kids) {
            if (isInactive(c) && !arch && !isInactive(node)) { arch = true; html += '<div class="aj-lm-sep"><i class="ti ti-archive me-1"></i>Arquivo (áreas inativas)</div>'; }
            html += rowHtml(c);
        }
        if (!kids.length) html += '<div class="aj-lm-empty">Esta área não tem subáreas.</div>';
        L.innerHTML = html;
        const old = [...vp.children];
        if (!dir) { old.forEach((o) => o.remove()); vp.appendChild(L); } else {
            L.style.transform = `translateX(${dir * 100}%)`;
            vp.appendChild(L);
            requestAnimationFrame(() => requestAnimationFrame(() => {
                L.style.transform = 'translateX(0)';
                old.forEach((o) => { o.style.transform = `translateX(${-dir * 100}%)`; setTimeout(() => o.remove(), 260); });
            }));
        }
        L.querySelector('.aj-lm-here')?.closest('.aj-lm-row')?.scrollIntoView({block: 'nearest'});
        header();
        footer();
    };

    const renderSearch = () => {
        const vp = panel.querySelector('[data-vp]');
        const qv = panel.querySelector('[data-q]').value.trim();
        const terms = norm(qv).split(/\s+/);
        const hits = all().filter((n) => { const p = norm(path(n).map((x) => x.label).join(' ')); return terms.every((t) => p.includes(t)); })
            .map((n) => ({n, s: (norm(n.label).startsWith(terms[0]) ? 0 : norm(n.label).includes(terms[0]) ? 1 : 2) + (isInactive(n) ? 5 : 0)}))
            .sort((a, b) => a.s - b.s || a.n.label.localeCompare(b.n.label)).slice(0, 50);
        const hl = (s) => { let h = esc(s); for (const t of terms) { const i = norm(s).indexOf(t); if (i >= 0 && t.length > 1) { const o = s.substr(i, t.length); h = h.replace(esc(o), `<mark>${esc(o)}</mark>`); } } return h; };
        vp.innerHTML = '<div class="aj-lm-ly">' + (hits.length
            ? `<div class="aj-lm-sep">${hits.length === 50 ? 'Primeiros 50 resultados' : hits.length + (hits.length === 1 ? ' resultado' : ' resultados')} · Enter entra no primeiro</div>`
                + hits.map(({n}) => rowHtml(n, {path: path(n).slice(0, -1).map((x) => x.label).join(' › '), hl: hl(n.label)})).join('')
            : `<div class="aj-lm-empty">Nenhuma área com "${esc(qv)}".</div>`) + '</div>';
    };

    const header = () => {
        const top = stack[stack.length - 1];
        panel.querySelector('[data-back]').hidden = stack.length <= 1;
        panel.querySelector('[data-back2]').disabled = stack.length <= 1 || !!panel.querySelector('[data-q]').value.trim();
        panel.querySelector('[data-title]').textContent = stack.length <= 1 ? 'Trocar de área' : stack.filter((n) => !n.virtual).map((n) => n.label).join(' › ');
        panel.querySelector('[data-title]').title = top && !top.virtual ? fullName(top).replace(/ > /g, ' › ') : '';
        const c = current();
        panel.querySelector('[data-now]').innerHTML = c.label
            ? `<i class="ti ti-map-pin" aria-hidden="true"></i>Agora você está em <b>${esc(c.label).replace(/ &gt; /g, ' › ')}</b>${c.rec ? ' <span class="aj-lm-tag">com subáreas</span>' : ''}`
            : '';
    };

    const footer = () => {
        const b = panel.querySelector('[data-sel]');
        const inc = panel.querySelector('[data-inc]');
        const goBtn = panel.querySelector('[data-go]');
        if (!sel || sel.virtual) { b.textContent = 'Escolha uma área'; goBtn.disabled = true; inc.disabled = true; return; }
        b.textContent = sel.label;
        b.title = fullName(sel).replace(/ > /g, ' › ');
        goBtn.disabled = false;
        const kids = hasKids(sel);
        inc.disabled = !kids;
        inc.checked = kids && incl;
    };

    const markSel = () => {
        panel.querySelectorAll('[data-vp] .aj-lm-row').forEach((r) => {
            const id = Number(r.dataset.id ?? r.dataset.whole);
            const top = stack[stack.length - 1];
            const on = !!sel && (r.dataset.whole !== undefined ? sel === top && id === sel.id : id === sel.id && sel !== top);
            r.classList.toggle('sel', on);
        });
        footer();
    };

    const enter = async (n) => {
        try { await ensureChildren(n); } catch (e) { /* segue */ }
        stack.push(n);
        sel = n;
        layer(n, 1);
        panel.querySelector('[data-vp] .aj-lm-row')?.focus({preventScroll: true});
    };
    const back = () => {
        const q = panel.querySelector('[data-q]');
        if (q.value.trim()) { q.value = ''; layer(stack[stack.length - 1], 0); return; }
        if (stack.length <= 1) return;
        stack.pop();
        const top = stack[stack.length - 1];
        sel = top.virtual ? null : top;
        layer(top, -1);
    };

    // cliques nas linhas (delegação no viewport)
    const onVpClick = async (e) => {
        const r = e.target.closest('.aj-lm-row');
        if (!r) return;
        if (r.dataset.whole !== undefined) { sel = byId.get(Number(r.dataset.whole)); markSel(); return; }
        const n = byId.get(Number(r.dataset.id));
        if (!n) return;
        const q = panel.querySelector('[data-q]');
        if (q.value.trim()) {
            // resultado da busca: abre as camadas até ele e o deixa selecionado
            q.value = '';
            const top = topNode();
            stack = [top];
            path(n).forEach((x) => { if (x !== top && x !== n && hasKids(x)) stack.push(x); });
            if (hasKids(n) && n !== top) stack.push(n);
            for (const x of stack) { try { await ensureChildren(x); } catch (err) { /* segue */ } }
            sel = n;
            layer(stack[stack.length - 1], 1);
            return;
        }
        if (hasKids(n)) { enter(n); return; }
        sel = n;
        markSel();
    };
    const onVpDbl = (e) => {
        const r = e.target.closest('.aj-lm-row');
        const n = r && byId.get(Number(r.dataset.id ?? r.dataset.whole));
        if (n && !hasKids(n)) go(n, false);
    };

    // teclado: ↑ ↓ entre as linhas, → entra na pasta, ← volta, Enter entra na área, Esc fecha
    function onKey(e) {
        if (e.key === 'Escape') { e.stopPropagation(); close(); return; }
        const r = e.target.closest?.('.aj-lm-row');
        if (!r) return;
        const rows = [...panel.querySelectorAll('[data-vp] .aj-lm-ly:last-child .aj-lm-row')];
        const i = rows.indexOf(r);
        const n = byId.get(Number(r.dataset.id ?? r.dataset.whole));
        if (e.key === 'ArrowDown') { e.preventDefault(); rows[i + 1]?.focus(); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); rows[i - 1]?.focus(); }
        else if (e.key === 'ArrowRight' && n && hasKids(n) && r.dataset.whole === undefined) { e.preventDefault(); enter(n); }
        else if (e.key === 'ArrowLeft') { e.preventDefault(); back(); }
        else if (e.key === 'Enter' && n) { e.preventDefault(); sel = n; go(n, incl && hasKids(n)); }
    }

    const open = async () => {
        document.dispatchEvent(new CustomEvent('aj:areas-open'));   // o aviso "precisa de ajuda?" deixa de aparecer
        if (!panel) {
            panel = build();
            panel.querySelector('[data-vp]').addEventListener('click', onVpClick);
            panel.querySelector('[data-vp]').addEventListener('dblclick', onVpDbl);
        }
        lastFocus = document.activeElement;
        panel.hidden = false;
        panel.querySelector('[data-q]').value = '';
        panel.querySelector('[data-vp]').innerHTML = '<div class="aj-lm-empty"><span class="spinner-border spinner-border-sm me-1"></span>Carregando as áreas…</div>';
        panel.querySelector('[data-go]').innerHTML = '<i class="ti ti-login-2 me-1"></i>Entrar';
        setTimeout(() => panel.querySelector('[data-q]').focus(), 30);
        try { await load(); } catch (err) {
            panel.querySelector('[data-vp]').innerHTML = '<div class="aj-lm-empty">Não foi possível carregar as áreas. Use a árvore original do GLPI (link abaixo).</div>';
            return;
        }
        // abre já dentro da pasta da área atual, com ela selecionada
        const c = current();
        incl = c.label ? c.rec : true;
        const hit = all().find((n) => fullName(n) === c.label) || all().find((n) => n.label === c.label);
        const top = topNode();
        stack = [top];
        if (hit) {
            path(hit).forEach((x) => { if (x !== top && hasKids(x) && x !== hit) stack.push(x); });
            if (hasKids(hit) && hit !== top) stack.push(hit);
        }
        sel = hit || (top.virtual ? null : top);
        layer(stack[stack.length - 1], 0);
        if (tree && tree.length === 1) panel.querySelector('[data-close2]').title = `Sair desta área e voltar para ${tree[0].label} (raiz), com todas as subáreas`;
    };
    const close = () => {
        if (!panel) return;
        panel.hidden = true;
        lastFocus?.focus?.();
    };

    // ================================================================== árvore original do GLPI (opção)
    const fixTexts = (scope) => {
        const tip = T('Tip: You can call this modal with %s keys combination').split('%s');
        const walker = document.createTreeWalker(scope, NodeFilter.SHOW_TEXT);
        let n;
        while ((n = walker.nextNode())) {
            const v = n.nodeValue;
            if (/Tip: You can call this modal with/.test(v)) n.nodeValue = v.replace(/Tip: You can call this modal with/, tip[0].trim());
            else if (/^\s*keys combination\s*$/.test(v)) n.nodeValue = ' ' + (tip[1] || '').trim();
            else if (/^\s*(Selecione a entidade desejada|Select the desired entity)\s*$/.test(v)) n.nodeValue = 'Escolha a área (entidade)';
            else if (/^\s*Go to menu\s*$/.test(v)) n.nodeValue = T('Go to menu');
        }
        scope.querySelectorAll('[data-bs-original-title]').forEach((el) => {
            const t = el.getAttribute('data-bs-original-title');
            const tr = T(t);
            if (tr && tr !== t) el.setAttribute('data-bs-original-title', tr);
        });
    };
    const LEGEND = `<div class="aj-ent-legend" data-aj-ent-legend><ul>
<li><b>Clique no nome</b> para entrar <b>só</b> naquela área.</li>
<li><span class="aj-ent-pill"><i class="ti ti-chevrons-down"></i>+ subáreas</span> entra na área <b>e</b> em tudo o que fica abaixo dela.</li>
<li><span class="aj-ent-pill"><i class="ti ti-eye"></i>Ver tudo</span> mostra todas as áreas que você pode acessar.</li></ul></div>`;
    const nativeMenus = () => [
        ...document.querySelectorAll('[data-testid="entity-menu-dropdown"]'),
        ...[...document.querySelectorAll('.dropdown-menu')].filter((m) => m.querySelector('[id^="tree_entity"]')),
    ];
    const enhanceNative = (menu) => {
        menu.classList.add('aj-ent-menu');
        fixTexts(menu);
        if (!menu.querySelector('[data-aj-ent-legend]')) {
            const anchor = menu.querySelector('.input-group') || menu.querySelector('[id^="tree_entity"]');
            if (anchor) anchor.insertAdjacentHTML(anchor.matches('[id^="tree_entity"]') ? 'beforebegin' : 'afterend', LEGEND);
        }
    };

    let skipNative = false;
    const isEntityToggle = (el) => {
        if (!(el instanceof Element)) return false;
        if (el.classList.contains('entity-dropdown-toggle')) return true;
        // o menu do usuário CONTÉM a escolha de entidade, mas não é ela: nunca sequestrar (senão some o "Sair")
        if (el.classList.contains('user-menu-dropdown-toggle')) return false;
        const menu = el.nextElementSibling;
        if (!menu || !menu.classList.contains('dropdown-menu')) return false;
        if (menu.querySelector('[data-bs-toggle="dropdown"]')) return false;   // menu com submenus = não é a árvore
        return !!menu.querySelector('input[name="entsearchtext"], [id^="tree_entity"]');
    };
    const hideDropdown = (el) => { try { window.bootstrap?.Dropdown.getOrCreateInstance(el).hide(); } catch (e) { /* sem bootstrap */ } };
    const openNative = () => {
        close();
        const t = document.querySelector('.entity-dropdown-toggle') || [...document.querySelectorAll('[data-bs-toggle="dropdown"]')].find(isEntityToggle);
        const user = document.querySelector('.user-menu-dropdown-toggle');
        skipNative = true;
        try {
            if (user && window.bootstrap) window.bootstrap.Dropdown.getOrCreateInstance(user).show();
            if (t && window.bootstrap) setTimeout(() => window.bootstrap.Dropdown.getOrCreateInstance(t).show(), 120);
        } catch (e) { /* segue */ }
        setTimeout(() => { skipNative = false; }, 1500);
    };

    // abrir a escolha de entidade do GLPI (clique ou atalho) abre o menu em camadas
    document.addEventListener('shown.bs.dropdown', (e) => {
        const el = e.target;
        if (!isEntityToggle(el)) return;
        if (skipNative) return;
        hideDropdown(el);
        const user = el.closest('.dropdown-menu')?.parentElement?.querySelector(':scope > .user-menu-dropdown-toggle, :scope > [data-bs-toggle="dropdown"]');
        if (user) hideDropdown(user);
        open();
    }, true);

    let pending = false;
    new MutationObserver(() => {
        if (pending) return;
        pending = true;
        requestAnimationFrame(() => { pending = false; nativeMenus().forEach(enhanceNative); });
    }).observe(document.documentElement, {childList: true, subtree: true});
    document.addEventListener('shown.bs.modal', (e) => fixTexts(e.target), true);
    setTimeout(() => document.querySelectorAll('.fuzzysearch').forEach(fixTexts), 1000);


    // ================================================================== perfil e área no canto do usuário
    // O GLPI mostra o perfil e a entidade em letra miúda ao lado do avatar. Aqui viram duas linhas com rótulo:
    // "Perfil" e "Área" (caminho com ›, a última parte em destaque e "+ subáreas" quando vale a árvore).
    // Os elementos originais continuam no DOM (escondidos), porque o GLPI e o menu em camadas leem deles.
    // o GLPI tem dois menus de usuário (um para tela pequena, escondido): decora os dois
    const decorateWho = () => {
        document.querySelectorAll('.user-menu-dropdown-toggle').forEach(decorateOne);
        // "Sair" do menu do usuário vira "Sair do GLPI" (não confunde com o Sair do seletor de área)
        document.querySelectorAll('a.dropdown-item[href*="/front/logout.php"]:not([data-aj-out])').forEach((a) => {
            a.dataset.ajOut = '1';
            [...a.childNodes].forEach((n) => { if (n.nodeType === 3 && n.nodeValue.trim()) n.nodeValue = ' Sair do GLPI '; });
            a.title = 'Encerrar a sessão no GLPI';
        });
    };
    const decorateOne = (btn) => {
        const ent = btn?.querySelector('[data-testid="current-entity"]');
        const box = ent?.parentElement;
        if (!box) return;
        const prof = [...box.children].find((c) => c !== ent && !c.classList.contains('aj-who'));
        const rawEnt = (ent.getAttribute('title') || ent.textContent || '').trim();
        const rec = /\(estrutura de árvore\)|\(tree structure\)/i.test(rawEnt);
        const entName = rawEnt.replace(/\s*\((estrutura de árvore|tree structure)\)\s*/i, '').trim();
        const profName = (prof?.textContent || '').trim();
        const sig = profName + '|' + rawEnt;
        let who = box.querySelector(':scope > .aj-who');
        if (who && who.dataset.sig === sig) return;
        if (!who) {
            who = document.createElement('div');
            who.className = 'aj-who';
            box.appendChild(who);
            box.classList.add('aj-who-box');
        }
        who.dataset.sig = sig;
        const parts = entName.split(/\s*>\s*/).filter(Boolean);
        const last = parts.pop() || entName;
        const before = parts.length > 1 ? '… › ' + parts[parts.length - 1] + ' › ' : (parts.length ? parts[0] + ' › ' : '');
        who.innerHTML = `<span class="aj-who-item aj-who-prof" title="Perfil em uso: ${esc(profName)}"><span class="aj-who-ic"><i class="ti ti-id-badge-2" aria-hidden="true"></i></span>`
            + `<span class="aj-who-tx"><small>Perfil</small><b>${esc(profName)}</b></span></span>`
            + `<span class="aj-who-item aj-who-ent" title="Área (entidade) em uso: ${esc(entName.replace(/ > /g, ' › '))}${rec ? ' — com as subáreas' : ''}. Clique para trocar o perfil ou a área."><span class="aj-who-ic"><i class="ti ti-building-skyscraper" aria-hidden="true"></i></span>`
            + `<span class="aj-who-tx"><small>Área${before ? ` <span class="aj-who-up">${esc(before.replace(/ › $/, ''))}</span>` : ''}</small>`
            + `<span class="aj-who-path"><b>${esc(last)}</b>${rec ? '<em title="com as subáreas"><i class="ti ti-sitemap"></i>subáreas</em>' : ''}</span></span></span>`
            + `<i class="ti ti-selector aj-who-chev" aria-hidden="true"></i>`;
        btn.setAttribute('aria-label', `Menu de usuário — perfil ${profName}, área ${entName}`);
    };
    let whoPending = false;
    new MutationObserver(() => {
        if (whoPending) return;
        whoPending = true;
        requestAnimationFrame(() => { whoPending = false; decorateWho(); });
    }).observe(document.documentElement, {childList: true, subtree: true, characterData: true});
    decorateWho();

    window.ajEntitiesOpen = open;
})();
