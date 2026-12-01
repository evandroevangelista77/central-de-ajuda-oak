/**
 * Leitura automática de plugins: nas telas /plugins/<chave>/front/... de um plugin que o administrador ligou em
 * Central de Ajuda → Configuração → "O assistente conversa com", acrescenta o botão "Dúvida sobre <plugin>?" e o chat
 * (fechado no assunto do plugin). Plugins com assistente próprio (CRM, Customer 360, Chamados) já trazem o botão: nada a fazer.
 */
(() => {
    const m = location.pathname.match(/\/plugins\/([a-z0-9_]+)\/front\//i);
    if (!m || m[1].toLowerCase() === 'ajuda') return;
    const start = async () => {
        if (document.querySelector('[data-aj-fab]')) return;
        let d;
        try {
            const res = await fetch(location.pathname.replace(/\/plugins\/.*/, '/plugins/ajuda/ajax/auto.php') + '?plugin=' + encodeURIComponent(m[1]), {credentials: 'same-origin', headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'}});
            d = await res.json();
        } catch (e) { return; }
        if (!d || !d.show || document.querySelector('[data-aj-fab]')) return;
        window.AJ = window.AJ || d.cfg;
        const wrap = document.createElement('div');
        const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
        wrap.innerHTML = `<button type="button" class="aj-fab" data-aj-fab><i class="ti ti-message-chatbot"></i><span>${esc(d.label)}</span></button>`
            + `<div class="aj-pop" data-aj-pop hidden><div class="aj-chat" data-aj-chat data-channel="widget" data-ctx="${esc(JSON.stringify(d.ctx))}" data-subject="${esc(d.subject.key)}" data-subject-name="${esc(d.subject.name)}" data-subject-icon="${esc(d.subject.icon)}" data-subject-color="${esc(d.subject.color)}"></div></div>`;
        while (wrap.firstChild) document.body.appendChild(wrap.firstChild);
        if (!window.AJ_LOADED) {
            const s = document.createElement('script');
            s.src = d.script;
            document.body.appendChild(s);
        }
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
