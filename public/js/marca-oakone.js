/* Marca da aba do navegador: logo do OAK One no lugar do logo e "OAK One" no lugar de "GLPI" no título. */
(function () {
  'use strict';
  var base = (document.currentScript && document.currentScript.src || '').replace(/\/js\/marca(-oakone)?\.js.*$/, '');
  if (!base) { return; }
  var href = base + '/img/favicon-oak-one.png?v=oakone1';  // o ?v= força o navegador a pedir o ícone de novo (Safari guarda o antigo)
  function apply() {
    var links = document.querySelectorAll('link[rel~="icon"], link[rel="shortcut icon"], link[rel="apple-touch-icon"]');
    var done = false;
    Array.prototype.forEach.call(links, function (l) {
      if (l.getAttribute('data-oak') === '1') { done = true; return; }
      l.parentNode.removeChild(l);
    });
    if (done && document.querySelector('link[data-oak="1"]')) { return; }
    var n = document.createElement('link');
    n.rel = 'icon'; n.type = 'image/png'; n.href = href; n.setAttribute('data-oak', '1');
    document.head.appendChild(n);
  }
  var NOME = 'OAK One';
  function titulo() {
    var t = document.title || '';
    var n = t.replace(/(^|[\s\-–—|·:])GLPI(?=$|[\s\-–—|·:,.])/g, '$1' + NOME).replace(/OAK Hub|OAK HUB/g, NOME);
    // a página inicial do portal vira só "OAK One" na aba
    if (/^Portal OAK(\s|$)/.test(n)) { n = NOME; }
    if (n !== t) { document.title = n; }
  }
  apply();
  titulo();

  // textos visíveis da página: "GLPI" vira "OAK One" (não mexe em campos de edição, código, scripts nem endereços)
  var SKIP = /^(SCRIPT|STYLE|TEXTAREA|INPUT|CODE|PRE|SELECT|OPTION|NOSCRIPT)$/;
  var RE = /\bGLPI\b/g;
  function texto(raiz) {
    if (!raiz || raiz.nodeType === 8) { return; }
    if (raiz.nodeType === 3) {
      var pai = raiz.parentNode;
      if (pai && !SKIP.test(pai.nodeName) && !(pai.isContentEditable) && RE.test(raiz.nodeValue)) {
        RE.lastIndex = 0; raiz.nodeValue = raiz.nodeValue.replace(RE, NOME);
      }
      RE.lastIndex = 0;
      return;
    }
    if (raiz.nodeType !== 1 || SKIP.test(raiz.nodeName)) { return; }
    var w = document.createTreeWalker(raiz, NodeFilter.SHOW_TEXT, null), n, lista = [];
    while ((n = w.nextNode())) { lista.push(n); }
    lista.forEach(texto);
    if (raiz.hasAttribute && raiz.hasAttribute('placeholder')) { raiz.setAttribute('placeholder', raiz.getAttribute('placeholder').replace(RE, NOME)); }
  }
  function varrer() {
    texto(document.body);
    new MutationObserver(function (m) {
      m.forEach(function (r) {
        r.addedNodes.forEach(texto);
        if (r.type === 'characterData') { texto(r.target); }
      });
    }).observe(document.body, { childList: true, subtree: true, characterData: true });
  }
  if (document.body) { varrer(); } else { document.addEventListener('DOMContentLoaded', varrer); }
  var el = document.querySelector('title');
  if (el) { new MutationObserver(titulo).observe(el, { childList: true, characterData: true, subtree: true }); }
  new MutationObserver(function (m) {
    for (var i = 0; i < m.length; i++) {
      var a = m[i].addedNodes;
      for (var j = 0; j < a.length; j++) {
        if (a[j].nodeName === 'LINK' && /icon/.test(a[j].rel || '') && a[j].getAttribute('data-oak') !== '1') { apply(); return; }
      }
    }
  }).observe(document.head, { childList: true });
})();
