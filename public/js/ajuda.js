/**
 * Central de Ajuda: busca ao vivo, assistente (chat), "isso resolveu?", abertura de chamado guiada e editor de artigo.
 * Sem JavaScript inline nas páginas (CSP do GLPI): tudo por data-atributos.
 */
(() => {
    if (window.AJ_LOADED) return;
    window.AJ_LOADED = true;
    const cfg = () => window.AJ || {ajax: '/plugins/ajuda/ajax/', front: '/plugins/ajuda/front/', bot: 'Assistente'};
    const csrf = () => (typeof window.getAjaxCsrfToken === 'function' ? window.getAjaxCsrfToken() : (document.querySelector('meta[property="glpi:csrf_token"]')?.getAttribute('content') || ''));
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const debounce = (fn, ms) => { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; };

    async function getJson(path, params = {}) {
        const res = await fetch(cfg().ajax + path + '?' + new URLSearchParams(params), {credentials: 'same-origin', headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'}});
        return res.json();
    }
    async function postJson(path, data) {
        const res = await fetch(cfg().ajax + path, {
            method: 'POST', credentials: 'same-origin', body: new URLSearchParams(data),
            headers: {'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest', 'X-Glpi-Csrf-Token': csrf(), Accept: 'application/json'},
        });
        let json = null;
        try { json = await res.json(); } catch (e) { json = {ok: false, error: 'Resposta inválida do servidor (' + res.status + ').'}; }
        return json;
    }
    window.AJAPI = {getJson, postJson};

    // ------------------------------------------------------------------ utilidades gerais
    document.addEventListener('change', (e) => {
        const el = e.target;
        if (el?.matches?.('[data-autosubmit]') && el.form) el.form.submit();
    });
    document.addEventListener('submit', (e) => {
        const f = e.target.closest('form[data-confirm]');
        if (f && !window.confirm(f.dataset.confirm)) e.preventDefault();
    });
    document.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-toggle]');
        const grp = btn?.closest('.aj-grp');
        if (grp) {
            const closed = grp.classList.toggle('closed');
            btn.setAttribute('aria-expanded', closed ? 'false' : 'true');
        }
    });

    // ------------------------------------------------------------------ busca ao vivo
    function liveSearch(input) {
        const form = input.closest('form');
        const box = form?.querySelector('.aj-results');
        if (!box) return;
        let sel = -1;
        const render = (data, q) => {
            const items = data.results || [];
            let h = '';
            for (const a of (data.apps || [])) {
                h += `<a class="aj-res" href="${esc(a.url)}"><span class="ic" style="--c:${esc(a.color)}"><i class="ti ${esc(a.icon)}"></i></span><span><div class="t">Ir para ${esc(a.label)}</div><div class="m">${esc(a.desc)}</div></span></a>`;
            }
            for (const r of items) {
                h += `<a class="aj-res" href="${esc(r.url)}"><span class="ic" style="--c:${esc(r.color)}"><i class="ti ${esc(r.icon)}"></i></span><span><div class="t">${esc(r.title)}</div><div class="m">${esc(r.category)}${r.summary ? ' · ' + esc(r.summary) : ''}</div></span></a>`;
            }
            for (const c of (data.categories || [])) {
                h += `<a class="aj-res" href="${esc(c.url)}"><span class="ic" style="--c:${esc(c.color)}"><i class="ti ${esc(c.icon)}"></i></span><span><div class="t">Assunto: ${esc(c.name)}</div><div class="m">ver todos os artigos deste assunto</div></span></a>`;
            }
            if (!items.length && !(data.categories || []).length && !(data.apps || []).length) {
                h += `<div class="aj-res"><span class="ic" style="--c:#94a3b8"><i class="ti ti-mood-empty"></i></span><span><div class="t">Nada encontrado para "${esc(q)}"</div><div class="m">Tente outras palavras ou pergunte ao assistente.</div></span></div>`;
            }
            h += `<div class="aj-res-foot"><a href="${esc(cfg().front)}portal.php?q=${encodeURIComponent(q)}"><i class="ti ti-list-search me-1"></i>Ver todos os resultados</a><a href="#" data-aj-ask="${esc(q)}"><i class="ti ti-message-chatbot me-1"></i>Perguntar ao assistente</a></div>`;
            box.innerHTML = h;
            box.hidden = false;
            sel = -1;
        };
        const run = debounce(async () => {
            const q = input.value.trim();
            if (q.length < 3) { box.hidden = true; return; }
            try { const data = await getJson('search.php', {q, channel: 'portal'}); if (input.value.trim() === q) render(data, q); } catch (e) { box.hidden = true; }
        }, 280);
        input.addEventListener('input', run);
        input.addEventListener('focus', () => { if (box.innerHTML && input.value.trim().length >= 3) box.hidden = false; });
        input.addEventListener('keydown', (e) => {
            const links = [...box.querySelectorAll('a.aj-res')];
            if (box.hidden || !links.length) return;
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                sel = (sel + (e.key === 'ArrowDown' ? 1 : -1) + links.length) % links.length;
                links.forEach((l, i) => l.classList.toggle('on', i === sel));
            } else if (e.key === 'Enter' && sel >= 0) {
                e.preventDefault();
                links[sel].click();
            } else if (e.key === 'Escape') {
                box.hidden = true;
            }
        });
        document.addEventListener('click', (e) => { if (!form.contains(e.target)) box.hidden = true; });
    }

    // ------------------------------------------------------------------ assistente (chat)
    function chat(root) {
        if (root.dataset.ready) return root._aj;
        root.dataset.ready = '1';
        const channel = root.dataset.channel || 'portal';
        // assunto fechado (ex.: telas do CRM): o chat responde só sobre ele, e a conversa guardada é a do assunto
        const subjName = root.dataset.subjectName || '';
        const subjKey = root.dataset.subject || '';
        root.innerHTML = `<div class="aj-chat-head"><span class="aj-bot-av"><i class="ti ti-message-chatbot"></i></span><div class="flex-grow-1"><b>${esc(cfg().bot)}</b>`
            + (subjName ? `<small>Só respondo sobre este assunto</small></div><span class="aj-subj" style="--c:${esc(root.dataset.subjectColor || '#3b82f6')}" title="Assunto desta conversa"><i class="ti ${esc(root.dataset.subjectIcon || 'ti-tag')}"></i>${esc(subjName)}</span>`
                : `<small>Leva você ao sistema certo ou à resposta na base de conhecimento</small></div>`)
            + (channel === 'widget' ? '<button type="button" class="btn-close" data-aj-close aria-label="Fechar"></button>' : '') + `</div>`
            + `<div class="aj-chat-log" aria-live="polite"></div><form class="aj-chat-form"><textarea class="form-control" rows="1" maxlength="1500" placeholder="Escreva sua dúvida..." aria-label="Sua pergunta"></textarea><button class="btn btn-primary" type="submit" aria-label="Enviar"><i class="ti ti-send"></i></button></form>`;
        const log = root.querySelector('.aj-chat-log');
        const ta = root.querySelector('textarea');
        const form = root.querySelector('form');
        const convKey = 'aj-conv-' + channel + (subjKey ? '-' + subjKey : '');
        let conv = Number(sessionStorage.getItem(convKey) || 0);
        let busy = false;

        const scroll = () => { log.scrollTop = log.scrollHeight; };
        // cara do mascote depois da resposta (o rosto da bolha nova entra no quadro seguinte)
        // achou → sorriso (ou a expressão nova "quando acha"); não achou → susto; palavras da pergunta → expressão nova ligada a elas
        const feel = (mood, q = '') => setTimeout(() => window.ajMascot?.event(mood === 'scared' ? 'notfound' : (mood === 'smile' ? 'found' : ''), q), 80);
        const add = (role, html) => {
            const div = document.createElement('div');
            div.className = 'aj-msg ' + role;
            div.innerHTML = html;
            log.appendChild(div);
            scroll();
            return div;
        };
        const botHtml = (d) => {
            let h = (d.ai ? '<span class="tag"><i class="ti ti-sparkles"></i> resposta com IA a partir da base</span>\n' : '') + esc(d.text);
            if (d.sources?.length) {
                h += '<div class="src">' + d.sources.map((s) => `<a href="${esc(s.url)}&from=assistant" target="_blank" rel="noopener" data-aj-src="${Number(s.id)}">${s.ill || `<i class="ti ${esc(s.icon)}"></i>`}<span><b>${esc(s.title)}</b><br><small class="text-secondary">${esc(s.category)}</small></span></a>`).join('') + '</div>';
            }
            if (d.categories?.length) {
                h += '<div class="acts">' + d.categories.map((c) => `<a class="aj-chip" href="${esc(c.url)}"><i class="ti ${esc(c.icon)} me-1"></i>${esc(c.name)}</a>`).join('') + '</div>';
            }
            if (d.groups?.length) {
                // saudação compacta: grupos com título e botões em duas colunas (cabe na primeira tela do chat)
                h += d.groups.map((g) => `<div class="aj-greet-grp"><div class="aj-greet-t"><i class="ti ${esc(g.icon || 'ti-point')} me-1"></i>${esc(g.title)}</div><div class="acts aj-greet-acts">`
                    + g.chips.map((c) => `<button type="button" class="aj-chip" data-aj-ask="${esc(c.ask)}" title="${esc(c.label)}"><i class="ti ${esc(c.icon)} me-1"></i><span>${esc(c.label)}</span></button>`).join('') + '</div></div>').join('');
            } else if (d.chips?.length) {
                h += '<div class="acts">' + d.chips.map((c) => `<button type="button" class="aj-chip" data-aj-ask="${esc(c.ask)}"><i class="ti ${esc(c.icon)} me-1"></i>${esc(c.label)}</button>`).join('') + '</div>';
            }
            if (d.actions?.length) {
                // dentro do formulário de outro plugin: "abrir chamado" volta ao formulário da tela
                const inline = root.dataset.inlineTicket === '1';
                h += '<div class="acts">' + d.actions.map((a) => (inline && (a.kind === 'ticket' || a.kind === 'ticket_go'))
                    ? `<button type="button" class="btn btn-sm ${a.kind === 'ticket_go' ? 'btn-primary' : 'btn-outline-primary'}" data-aj-close><i class="ti ti-arrow-back-up me-1"></i>${a.kind === 'ticket_go' ? 'Continuar o chamado' : 'Não resolveu: continuar o chamado'}</button>`
                    : (inline && a.kind === 'idea')
                    ? `<a class="btn btn-sm btn-outline-primary" href="${esc(a.url)}" target="_blank" rel="noopener"><i class="ti ${esc(a.icon)} me-1"></i>${esc(a.label)}</a>`
                    : a.url
                    ? `<a class="btn btn-sm ${(a.kind === 'idea' || a.kind === 'app' || a.kind === 'ticket_go') ? 'btn-primary' : 'btn-outline-primary'}" href="${esc(a.url)}"${a.event ? ` data-aj-event="${esc(a.event)}" data-aj-data="${esc(a.data || '')}"` : ''}><i class="ti ${esc(a.icon)} me-1"></i>${esc(a.label)}</a>`
                    : `<button type="button" class="btn btn-sm btn-success" data-aj-resolved><i class="ti ${esc(a.icon)} me-1"></i>${esc(a.label)}</button>`).join('') + '</div>';
            }
            return h;
        };
        const ask = async (q) => {
            q = (q || '').trim();
            if (!q || busy) return;
            busy = true;
            add('user', esc(q));
            const wait = add('bot', '<span class="aj-typing"><span></span><span></span><span></span></span>');
            try {
                const d = await postJson('assist.php', Object.assign({do: 'ask', q, conv, channel}, root.dataset.formId ? {form: root.dataset.formId} : {}, root.dataset.ctx ? {ctx: root.dataset.ctx} : {}));
                if (!d.ok) throw new Error(d.error || 'Falha ao responder.');
                conv = d.conversation;
                sessionStorage.setItem(convKey, String(conv));
                wait.innerHTML = botHtml(d);
                feel(d.mood, q);
            } catch (e) {
                feel('scared');
                // falha de rede ("Load failed", "Failed to fetch"): o servidor pode estar ocupado; oferece tentar de novo
                const net = /load failed|failed to fetch|networkerror|network request/i.test(String(e.message || ''));
                wait.innerHTML = esc(net ? 'Não consegui falar com o servidor agora (ele pode estar ocupado). Tente de novo em alguns segundos.' : (e.message || 'Não consegui responder agora.'))
                    + `<div class="acts">` + (net ? `<button type="button" class="aj-chip" data-aj-ask="${esc(q)}"><i class="ti ti-refresh me-1"></i>Tentar de novo</button>` : '')
                    + `<a class="btn btn-sm btn-outline-primary" href="${esc(cfg().front)}abrir.php"><i class="ti ti-ticket me-1"></i>Abrir chamado</a></div>`;
            }
            busy = false;
            scroll();
        };
        form.addEventListener('submit', (e) => { e.preventDefault(); const q = ta.value; ta.value = ''; ask(q); });
        ta.addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); form.requestSubmit(); } });
        root.addEventListener('click', async (e) => {
            // ação com evento (ex.: "Mostrar na tela" da Central de Chamados): a tela trata e o chat fecha; senão navega
            const evb = e.target.closest('[data-aj-event]');
            if (evb && !e.ctrlKey && !e.metaKey) {
                const ev = new CustomEvent(evb.dataset.ajEvent, {detail: evb.dataset.ajData, cancelable: true});
                document.dispatchEvent(ev);
                if (ev.defaultPrevented) {
                    e.preventDefault();
                    root.closest('[data-aj-pop]')?.setAttribute('hidden', '');
                    return;
                }
            }
            const chip = e.target.closest('[data-aj-ask]');
            if (chip) {
                e.preventDefault();
                // botões de escolha e do passo a passo valem uma vez (os da saudação continuam disponíveis)
                const msg = chip.closest('.aj-msg');
                if (msg && msg !== log.firstElementChild) {
                    chip.closest('.acts')?.querySelectorAll('[data-aj-ask]').forEach((b) => { b.disabled = true; b.classList.toggle('used', b === chip); });
                }
                ask(chip.dataset.ajAsk);
                return;
            }
            if (e.target.closest('[data-aj-resolved]')) {
                const b = e.target.closest('[data-aj-resolved]');
                b.disabled = true;
                const d = await postJson('assist.php', {do: 'resolved', conv});
                add('bot', esc(d.text || 'Obrigado!'));
                sessionStorage.removeItem(convKey);
                conv = 0;
            }
            if (e.target.closest('[data-aj-close]')) root.closest('[data-aj-pop]')?.setAttribute('hidden', '');
        });
        // a saudação fica sempre no topo (quando o chat abre já perguntando, a resposta pode chegar antes dela)
        getJson('assist.php', Object.assign({greet: 1}, root.dataset.ctx ? {ctx: root.dataset.ctx} : {})).then((d) => {
            if (!d.ok) return;
            const had = log.children.length > 0;
            const g = add('bot', botHtml({text: d.text, chips: d.chips, groups: d.groups}));
            g.classList.add('aj-greet');
            if (had) { log.prepend(g); scroll(); }
        }).catch(() => {});
        if (root.dataset.autofocus) setTimeout(() => ta.focus(), 50);
        if (root.dataset.askFirst) { const q0 = root.dataset.askFirst; delete root.dataset.askFirst; setTimeout(() => ask(q0), 400); }
        root._aj = {ask, focus: () => ta.focus()};
        return root._aj;
    }

    function openChat(question) {
        let root = document.querySelector('[data-aj-chat][data-channel="portal"]');
        if (!root) {
            const pop = document.querySelector('[data-aj-pop]');
            if (!pop) { window.location.href = cfg().front + 'assistente.php'; return; }
            pop.hidden = false;
            root = pop.querySelector('[data-aj-chat]');
        }
        const api = chat(root);
        if (question) setTimeout(() => api.ask(question), 300); else api.focus();
    }

    document.addEventListener('click', (e) => {
        const fab = e.target.closest('[data-aj-fab]');
        if (fab) {
            const pop = document.querySelector('[data-aj-pop]');
            if (pop) { if (pop.hidden) openChat(''); else pop.hidden = true; }
            return;
        }
        if (e.target.closest('[data-aj-open-chat]')) { e.preventDefault(); openChat(''); return; }
        const askChat = e.target.closest('[data-aj-ask-chat]');
        if (askChat) { e.preventDefault(); openChat(askChat.dataset.ajAskChat || ''); return; }
        const ask = e.target.closest('.aj-results [data-aj-ask]');
        if (ask) { e.preventDefault(); ask.closest('.aj-results').hidden = true; openChat(ask.dataset.ajAsk); }
    });

    // ------------------------------------------------------------------ solicitações (formulários do catálogo): busca na própria página
    const formsInit = () => {
    const formsQ = document.querySelector('[data-aj-forms-q]');
    if (formsQ && !formsQ.dataset.ready) {
        formsQ.dataset.ready = '1';
        const fold = (t) => String(t).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
        const filterForms = () => {
            const terms = fold(formsQ.value.trim()).split(/\s+/).filter(Boolean);
            let shown = 0;
            const seen = new Set();
            document.querySelectorAll('[data-aj-form]').forEach((c) => {
                const ok = terms.every((t) => fold(c.dataset.text).includes(t));
                c.hidden = !ok;
                if (ok && !seen.has(c.getAttribute('href'))) { seen.add(c.getAttribute('href')); shown++; }
            });
            document.querySelectorAll('[data-aj-forms-group]').forEach((g) => {
                g.hidden = !g.querySelector('[data-aj-form]:not([hidden])');
                if (terms.length && g.tagName === 'DETAILS') g.open = true;
            });
            const cnt = document.querySelector('[data-aj-forms-count]');
            if (cnt) cnt.textContent = shown + (shown === 1 ? ' formulário' : ' formulários');
            const empty = document.querySelector('[data-aj-forms-empty]');
            if (empty) empty.hidden = shown > 0;
        };
        formsQ.addEventListener('input', filterForms);
    }
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', formsInit); else formsInit();

    // ------------------------------------------------------------------ "isso resolveu?"
    document.addEventListener('click', async (e) => {
        const b = e.target.closest('[data-aj-helpful-btns] button');
        if (!b) return;
        const box = b.closest('[data-aj-helpful]');
        const yes = b.dataset.yes === '1';
        box.querySelector('[data-aj-helpful-btns]').hidden = true;
        const d = await postJson('event.php', {id: box.dataset.ajHelpful, yes: yes ? '1' : '0'});
        const done = box.querySelector('[data-aj-helpful-done]');
        done.hidden = false;
        done.innerHTML = `<span class="done"><i class="ti ti-${yes ? 'circle-check' : 'message-circle'} me-1"></i>${esc(d.text || 'Obrigado!')}</span>`;
        if (!yes) box.querySelector('[data-aj-helpful-no]').hidden = false;
    });

    // ------------------------------------------------------------------ abertura de chamado guiada
    function ticketForm(form) {
        const checks = JSON.parse(form.dataset.check || '{}');
        const itilMap = JSON.parse(form.dataset.itil || '{}');
        const title = form.querySelector('[name="title"]');
        const desc = form.querySelector('[name="description"]');
        const list = form.querySelector('[data-aj-live-list]');
        const liveBox = form.querySelector('[data-aj-live]');
        const liveTitle = form.querySelector('[data-aj-live-title]');
        const sugBox = form.querySelector('[data-aj-catsug]');
        const sugText = form.querySelector('[data-aj-catsug-text]');
        const sugField = form.querySelector('[data-aj-sug]');
        const seenField = form.querySelector('[data-aj-seen]');
        const checkBox = form.querySelector('[data-aj-checklist]');
        const dismissed = new Set();
        let current = null;
        const cat = () => Number(form.querySelector('[name="categories_id"]:checked')?.value || 0);

        const renderChecklist = () => {
            const lines = checks[cat()] || [];
            if (!lines.length) { checkBox.innerHTML = ''; return; }
            checkBox.innerHTML = '<h4 class="mb-2"><i class="ti ti-list-check me-1"></i>Para agilizar o atendimento</h4><div class="row g-2">'
                + lines.map((l, i) => `<div class="col-md-6"><label class="form-label small">${esc(l)}</label><input class="form-control form-control-sm" name="check[${i}]" maxlength="500"></div>`).join('') + '</div>';
        };
        const markSeen = (id) => {
            const ids = new Set((seenField.value || '').split(',').filter(Boolean));
            ids.add(String(id));
            seenField.value = [...ids].join(',');
        };
        const refresh = debounce(async () => {
            const text = (title.value + ' ' + desc.value).trim();
            if (text.length < 4 && !cat()) {
                liveTitle.textContent = 'Pode ser que isto resolva';
                list.innerHTML = 'Escolha o assunto ou comece a descrever o problema para ver sugestões da base.';
                return;
            }
            const d = await postJson('suggest.php', {text: text.length >= 4 ? text : '', cat: cat(), itil: itilMap[cat()] || 0});
            if (!d.ok) return;
            liveTitle.textContent = d.mode === 'cat' && d.category ? `Artigos de ${d.category}` : 'Pode ser que isto resolva';
            const intro = d.mode === 'cat' && d.results.length
                ? '<div class="small text-secondary mb-2">Antes de abrir, veja se um destes resolve. Descreva o problema para sugestões mais certeiras.</div>' : '';
            list.innerHTML = d.results.length
                ? intro + '<div class="aj-arts aj-arts-ill">' + d.results.map((r) => `<a class="aj-art" style="--c:${esc(r.color)}" href="${esc(r.url)}&from=ticket" target="_blank" rel="noopener" data-aj-seen-id="${Number(r.id)}">${r.ill || `<i class="ti ${esc(r.icon)} ic"></i>`}<div class="b"><div class="t">${esc(r.title)}</div><div class="m">${esc(r.summary || r.category)}</div>${d.mode === 'text' && d.category && r.in_cat ? `<span class="aj-incat"><i class="ti ti-check"></i>${esc(d.category)}</span>` : ''}</div></a>`).join('') + '</div><div class="small text-secondary mt-2">Abriu um artigo e resolveu? Ótimo, não precisa enviar o chamado.</div>'
                : (cat() ? 'Ainda não há artigos deste assunto. Descreva o problema: buscamos em toda a base.' : 'Nenhum artigo parecido por enquanto. Continue descrevendo: quanto mais detalhes, melhor.');
            liveBox.classList.remove('aj-pulse'); void liveBox.offsetWidth; liveBox.classList.add('aj-pulse');
            const s = d.suggestion || {};
            current = s;
            if (s.suggest && !dismissed.has(String(s.best))) {
                const chosen = cat() ? form.querySelector('[name="categories_id"]:checked')?.closest('label')?.innerText.trim() : '';
                sugText.innerHTML = `<b>Pelo que você descreveu, parece ser de <i class="ti ${esc(s.icon)}"></i> ${esc(s.name)}</b>`
                    + (chosen ? ` e não de ${esc(chosen)}.` : '.') + ` <span class="small text-secondary">(${Number(s.confidence)}% de confiança, com base em chamados parecidos)</span>`;
                sugBox.hidden = false;
                sugField.value = String(s.best);
            } else {
                sugBox.hidden = true;
            }
        }, 650);

        form.addEventListener('input', (e) => { if (e.target.matches('[data-aj-text]')) refresh(); });
        form.addEventListener('change', (e) => { if (e.target.name === 'categories_id') { renderChecklist(); refresh(); } });
        form.addEventListener('click', (e) => {
            const seen = e.target.closest('[data-aj-seen-id]');
            if (seen) markSeen(seen.dataset.ajSeenId);
            if (e.target.closest('[data-aj-catsug-accept]') && current) {
                const radio = current.portal_id ? form.querySelector(`[name="categories_id"][value="${current.portal_id}"]`) : null;
                if (radio) { radio.checked = true; radio.closest('label').scrollIntoView({block: 'nearest'}); }
                sugBox.hidden = true;
                renderChecklist();
            }
            if (e.target.closest('[data-aj-catsug-keep]') && current) {
                dismissed.add(String(current.best));
                sugBox.hidden = true;
            }
        });
        renderChecklist();
        if ((title.value + desc.value).trim().length >= 4 || cat()) refresh();
    }

    // ------------------------------------------------------------------ editor de artigo: prévia da ilustração
    document.addEventListener('change', (e) => {
        const sel = e.target.closest('[data-aj-ill-pick]');
        if (!sel) return;
        const box = sel.closest('form')?.querySelector('[data-aj-ill-preview]');
        const map = JSON.parse(sel.dataset.map || '{}');
        if (box) box.innerHTML = map[sel.value] ?? map[''] ?? '';
    });

    // ------------------------------------------------------------------ editor de artigo: passos
    function stepsEditor(box) {
        const list = box.querySelector('[data-aj-steps-list]');
        const tpl = box.querySelector('template');
        const renumber = () => list.querySelectorAll('.aj-step-ed').forEach((s, i) => { s.querySelector('.num').textContent = String(i + 1); });
        box.addEventListener('click', (e) => {
            if (e.target.closest('[data-aj-step-add]')) {
                list.appendChild(tpl.content.cloneNode(true));
                renumber();
                list.lastElementChild?.querySelector('input')?.focus();
            }
            const step = e.target.closest('.aj-step-ed');
            if (!step) return;
            if (e.target.closest('[data-aj-step-del]')) { step.remove(); renumber(); }
            if (e.target.closest('[data-aj-step-up]') && step.previousElementSibling) { list.insertBefore(step, step.previousElementSibling); renumber(); }
            if (e.target.closest('[data-aj-step-down]') && step.nextElementSibling) { list.insertBefore(step.nextElementSibling, step); renumber(); }
        });
        renumber();
    }

    // prévia do cartão no "Formulários no Portal": modelo, cor e ícone mudam na hora
    function formCfgPreview(form) {
        const card = form.querySelector('[data-aj-fprev] .aj-form-card');
        if (!card) return;
        const upd = () => {
            const model = form.querySelector('[name="model"]:checked')?.value || 'card';
            const color = form.querySelector('[name="color"]')?.value || '#0ea5e9';
            const icon = form.querySelector('[name="icon"]:checked')?.value || 'ti-forms';
            card.className = 'aj-form-card m-' + model;
            card.style.setProperty('--c', color);
            const i = card.querySelector('.ic i');
            if (i) i.className = 'ti ' + icon;
            card.classList.toggle('dim', !form.querySelector('[name="is_visible"]')?.checked);
            const pin = form.querySelector('[name="is_featured"]')?.checked;
            let p = card.querySelector('.pin');
            if (pin && !p) { card.insertAdjacentHTML('beforeend', "<span class='pin' title='Em destaque'><i class='ti ti-pin'></i></span>"); }
            if (!pin && p) p.remove();
        };
        form.addEventListener('input', upd);
        form.addEventListener('change', upd);
        form.querySelectorAll('[data-aj-swatch]').forEach((b) => b.addEventListener('click', () => {
            const c = form.querySelector('[name="color"]');
            c.value = b.dataset.ajSwatch;
            upd();
        }));
        card.addEventListener('click', (e) => e.preventDefault());   // na prévia o clique não sai da tela
        upd();
    }

    // prévia do cartão no cadastro de categoria
    function catPreview(form) {
        const prev = form.querySelector('[data-aj-cat-preview]');
        if (!prev) return;
        const upd = () => {
            const icon = form.querySelector('[name="icon"]:checked')?.value || 'ti-folder';
            const color = form.querySelector('[name="color"]')?.value || '#3b82f6';
            prev.style.setProperty('--c', color);
            prev.querySelector('.ic i').className = 'ti ' + icon;
            prev.querySelector('h3').textContent = form.querySelector('[name="name"]')?.value || 'Nome da categoria';
            prev.querySelector('p').textContent = form.querySelector('[name="description"]')?.value || 'Descrição curta que aparece no portal.';
        };
        form.addEventListener('input', upd);
        form.addEventListener('change', upd);
        upd();
    }

    // ------------------------------------------------------------------ carrossel de sistemas (portal)
    function carousel(root) {
        const track = root.querySelector('.aj-car-track');
        if (!track) return;
        const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const pauseBtn = root.querySelector('[data-aj-car="pause"]');
        let paused = reduce, hover = false, timer = null;
        const step = () => (track.querySelector('.aj-car-item')?.offsetWidth || 132) + 12;
        const atEnd = () => track.scrollLeft + track.clientWidth >= track.scrollWidth - 4;
        const go = (dir, page) => {
            const d = page ? Math.max(step(), track.clientWidth - step()) : step();
            if (dir > 0 && atEnd()) track.scrollTo({ left: 0 });
            else if (dir < 0 && track.scrollLeft <= 4) track.scrollTo({ left: track.scrollWidth });
            else track.scrollBy({ left: dir * d });
        };
        const setPaused = (p) => {
            paused = p;
            if (pauseBtn) {
                pauseBtn.innerHTML = `<i class="ti ${p ? 'ti-player-play' : 'ti-player-pause'}"></i>`;
                pauseBtn.setAttribute('aria-label', p ? 'Girar' : 'Pausar');
            }
        };
        setPaused(paused);
        timer = setInterval(() => { if (!paused && !hover && !document.hidden) go(1, false); }, 2800);
        root.addEventListener('click', (e) => {
            const b = e.target.closest('[data-aj-car]');
            if (!b) return;
            if (b.dataset.ajCar === 'pause') { setPaused(!paused); return; }
            go(b.dataset.ajCar === 'next' ? 1 : -1, true);
        });
        track.addEventListener('mouseenter', () => { hover = true; });
        track.addEventListener('mouseleave', () => { hover = false; });
        track.addEventListener('focusin', () => { hover = true; });
        track.addEventListener('focusout', () => { hover = false; });
        track.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowRight') { e.preventDefault(); go(1, false); }
            if (e.key === 'ArrowLeft') { e.preventDefault(); go(-1, false); }
        });
        // arrastar com o mouse (no toque, a rolagem nativa já resolve)
        let down = false, startX = 0, startLeft = 0, moved = false;
        track.addEventListener('pointerdown', (e) => {
            if (e.pointerType !== 'mouse' || e.button !== 0) return;
            down = true; moved = false; startX = e.clientX; startLeft = track.scrollLeft;
        });
        window.addEventListener('pointermove', (e) => {
            if (!down) return;
            const dx = e.clientX - startX;
            if (!moved && Math.abs(dx) > 5) { moved = true; track.classList.add('dragging'); }
            if (moved) track.scrollLeft = startLeft - dx;
        });
        window.addEventListener('pointerup', () => {
            if (!down) return;
            down = false;
            if (moved) setTimeout(() => track.classList.remove('dragging'), 0);
        });
        track.addEventListener('click', (e) => { if (moved) { e.preventDefault(); moved = false; } }, true);
    }

    // ------------------------------------------------------------------ saudação pelo horário de quem abre o portal
    function greet() {
        const now = new Date();
        const h = now.getHours();
        const hello = h >= 5 && h < 12 ? 'Bom dia' : (h >= 12 && h < 18 ? 'Boa tarde' : 'Boa noite');
        document.querySelectorAll('[data-aj-greet]').forEach((el) => {
            const name = el.dataset.ajGreet || '';
            el.textContent = hello + (name ? ', ' + name : '');
        });
        document.querySelectorAll('[data-aj-today]').forEach((el) => {
            el.textContent = now.toLocaleDateString('pt-BR', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
        });
    }

    const init = () => {
        document.querySelectorAll('input[data-aj-search]').forEach(liveSearch);
        document.querySelectorAll('[data-aj-chat]:not([data-channel="widget"])').forEach(chat);
        document.querySelectorAll('form[data-aj-ticket]').forEach(ticketForm);
        document.querySelectorAll('[data-aj-steps]').forEach(stepsEditor);
        document.querySelectorAll('form[data-aj-catform]').forEach(catPreview);
        document.querySelectorAll('form[data-aj-formcfg]').forEach(formCfgPreview);
        document.querySelectorAll('[data-aj-carousel]').forEach(carousel);
        greet();
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
