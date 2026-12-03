/*!
 * Consentio - Banner de cookies ligero con Google Consent Mode v2
 * Sin dependencias. Vanilla JS. ~7 KB gzip (minificado).
 *
 * Uso:
 *   <script>
 *     window.ConsentioConfig = { ... };  // opcional, ver defaults abajo
 *   </script>
 *   <script src="https://tu-dominio.com/consentio.js" defer></script>
 */
(function () {
  "use strict";

  // Evita duplicar banner, parches y registros si el script se incluye dos veces.
  if (window.__consentioLoaded) return;
  window.__consentioLoaded = true;

  // Referencia al propio <script> para deducir el origen de la API.
  var SELF = document.currentScript;

  // --- 1. Google Consent Mode v2: por defecto TODO denegado (antes de cargar tags) ---
  window.dataLayer = window.dataLayer || [];
  function gtag() {
    window.dataLayer.push(arguments);
  }
  // Exponer gtag por si el cliente no lo ha definido.
  window.gtag = window.gtag || gtag;

  var STORAGE_KEY = "consentio_consent_v1";

  var DEFAULTS = {
    // Texto y comportamiento
    company: "este sitio web",
    policyUrl: "#",
    logo: null, // URL de un logo a mostrar en el banner (white-label)
    position: "center", // "center" (mejor conversión) | "bottom"
    theme: "light", // "light" | "dark"
    accentColor: "#4f46e5",
    // "es" | "en" | "fr" | "de" | "it" | "pt"
    //   | "auto" (idioma del navegador del visitante)
    //   | "geo"  (idioma según el país del visitante, con respaldo al navegador)
    locale: "es",
    // Categorías de consentimiento (necessary siempre activa)
    categories: {
      analytics: true,
      marketing: true,
      preferences: true,
    },
    // Respeta la señal Global Privacy Control del navegador
    respectGPC: true,
    // Régimen legal a aplicar:
    //   "gdpr"   → opt-in (bloquea hasta el consentimiento; UE/RGPD)
    //   "optout" → opt-out (permitido por defecto + "No vender/compartir"; EE.UU.)
    //   "auto"   → según el país del visitante (UE/EEE/UK → gdpr; resto → optout)
    //   "off"    → no mostrar banner
    region: "gdpr",
    // Caducidad del consentimiento en días: se vuelve a preguntar al expirar.
    consentExpiryDays: 180,
    // Versión de la política: si cambia, se pide el consentimiento de nuevo.
    policyVersion: "1",
    // Auto-bloqueo de scripts de proveedores conocidos sin etiquetarlos a mano.
    // Recomendado cargar Consentio como primer script para máxima cobertura.
    autoBlock: false,
    branding: true, // muestra "Powered by Consentio"; false en planes de pago (white-label)
    // A/B testing: { variants: [{ id, title?, body?, accentColor?, position? }] }
    // Se elige una variante por visitante (persistente) y se reporta al medir.
    abTest: null,
    // Registro de consentimientos en servidor (función Pro).
    siteKey: null, // identifica tu web ante la API de Consentio
    apiUrl: null, // por defecto se deduce del origen del script
  };

  // Patrones de proveedores conocidos para el auto-bloqueo (best-effort).
  // Cada entrada mapea un fragmento de URL a su categoría de consentimiento.
  //
  // MANTENIMIENTO: revisar trimestralmente. Para añadir un proveedor:
  //   1) Añade { re: /patron/i, cat: "analytics|marketing|preferences" } aquí.
  //   2) Si procede, añade también el servicio y sus cookies en
  //      src/content/cookie-db.ts (alimenta el escáner y la declaración).
  //   3) Regenera el minificado: `npm run build:script`.
  //   4) `npm test` valida la lista (test/trackers.test.ts): patrones válidos,
  //      categorías correctas, sin duplicados y clasificación esperada.
  // Fuentes útiles: documentación del propio proveedor y listas públicas
  // (p. ej. EasyList / EasyPrivacy) para confirmar hosts y finalidad.
  var KNOWN_TRACKERS = [
    { re: /google-analytics\.com|googletagmanager\.com\/gtag|analytics\.google\.com/i, cat: "analytics" },
    { re: /googletagmanager\.com\/gtm/i, cat: "analytics" },
    { re: /connect\.facebook\.net|facebook\.com\/tr/i, cat: "marketing" },
    { re: /googlesyndication\.com|doubleclick\.net|googleadservices\.com/i, cat: "marketing" },
    { re: /analytics\.tiktok\.com|tiktok\.com\/i18n\/pixel/i, cat: "marketing" },
    { re: /snap\.licdn\.com|ads\.linkedin\.com/i, cat: "marketing" },
    { re: /static\.ads-twitter\.com|analytics\.twitter\.com/i, cat: "marketing" },
    { re: /static\.hotjar\.com|script\.hotjar\.com/i, cat: "analytics" },
    { re: /clarity\.ms/i, cat: "analytics" },
    { re: /cdn\.mxpnl\.com|mixpanel/i, cat: "analytics" },
    { re: /js\.hs-scripts\.com|js\.hsforms\.net|hs-analytics\.net/i, cat: "marketing" },
    { re: /pippio|bat\.bing\.com/i, cat: "marketing" },
    { re: /widget\.intercom\.io|js\.intercomcdn\.com/i, cat: "preferences" },
    { re: /player\.vimeo\.com|youtube\.com\/iframe_api|youtube-nocookie\.com/i, cat: "preferences" },
  ];

  var I18N = {
    es: {
      title: "Valoramos tu privacidad",
      body:
        "Usamos cookies propias y de terceros para analizar el uso del sitio, recordar tus preferencias y mostrar publicidad. Puedes aceptarlas todas, rechazarlas o configurarlas.",
      acceptAll: "Aceptar todo",
      rejectAll: "Rechazar todo",
      customize: "Configurar",
      save: "Guardar preferencias",
      policy: "Política de cookies",
      necessary: "Necesarias",
      necessaryDesc: "Imprescindibles para el funcionamiento del sitio. Siempre activas.",
      analytics: "Analíticas",
      analyticsDesc: "Nos ayudan a entender cómo se usa el sitio.",
      marketing: "Marketing",
      marketingDesc: "Permiten mostrarte publicidad personalizada según tu navegación.",
      preferences: "Preferencias",
      preferencesDesc: "Recuerdan tus ajustes y personalización.",
      always: "Siempre activas",
      doNotSell: "No vender ni compartir mi información personal",
      optOutBody:
        "Usamos cookies para analítica y publicidad. Puedes oponerte a la venta o compartición de tu información personal.",
    },
    en: {
      title: "We value your privacy",
      body:
        "We use our own and third-party cookies to analyze how the site is used, remember your preferences and show advertising. You can accept all, reject all or choose which to allow.",
      acceptAll: "Accept all",
      rejectAll: "Reject all",
      customize: "Customize",
      save: "Save preferences",
      policy: "Cookie policy",
      necessary: "Necessary",
      necessaryDesc: "Essential for the site to function. Always on.",
      analytics: "Analytics",
      analyticsDesc: "Help us understand how the site is used.",
      marketing: "Marketing",
      marketingDesc: "Allow us to show you personalised advertising based on your browsing.",
      preferences: "Preferences",
      preferencesDesc: "Remember your settings and personalization.",
      always: "Always on",
      doNotSell: "Do Not Sell or Share My Personal Information",
      optOutBody:
        "We use cookies for analytics and advertising. You can opt out of the sale or sharing of your personal information.",
    },
    fr: {
      title: "Nous respectons votre vie privée",
      body:
        "Nous utilisons des cookies, les nôtres et ceux de tiers, pour mesurer l'audience du site, mémoriser vos préférences et afficher de la publicité. Vous pouvez tout accepter, tout refuser ou choisir cookie par cookie.",
      acceptAll: "Tout accepter",
      rejectAll: "Tout refuser",
      customize: "Configurer",
      save: "Enregistrer les préférences",
      policy: "Politique de cookies",
      necessary: "Nécessaires",
      necessaryDesc: "Indispensables au fonctionnement du site. Toujours actifs.",
      analytics: "Statistiques",
      analyticsDesc: "Nous aident à comprendre comment le site est utilisé.",
      marketing: "Marketing",
      marketingDesc: "Permettent d'afficher des publicités personnalisées selon votre navigation.",
      preferences: "Préférences",
      preferencesDesc: "Mémorisent vos réglages et votre personnalisation.",
      always: "Toujours actifs",
      doNotSell: "Ne pas vendre ni partager mes informations personnelles",
      optOutBody:
        "Nous utilisons des cookies pour l'analyse et la publicité. Vous pouvez refuser la vente ou le partage de vos informations personnelles.",
    },
    de: {
      title: "Wir schätzen Ihre Privatsphäre",
      body:
        "Wir verwenden eigene Cookies und Cookies von Drittanbietern, um die Nutzung der Website zu analysieren, Ihre Einstellungen zu speichern und Werbung anzuzeigen. Sie können alle akzeptieren, alle ablehnen oder selbst auswählen.",
      acceptAll: "Alle akzeptieren",
      rejectAll: "Alle ablehnen",
      customize: "Einstellungen",
      save: "Einstellungen speichern",
      policy: "Cookie-Richtlinie",
      necessary: "Notwendig",
      necessaryDesc: "Unverzichtbar für den Betrieb der Website. Immer aktiv.",
      analytics: "Statistiken",
      analyticsDesc: "Helfen uns zu verstehen, wie die Website genutzt wird.",
      marketing: "Marketing",
      marketingDesc: "Ermöglichen personalisierte Werbung anhand Ihres Surfverhaltens.",
      preferences: "Präferenzen",
      preferencesDesc: "Merken sich Ihre Einstellungen, z. B. Sprache oder Darstellung.",
      always: "Immer aktiv",
      doNotSell: "Meine personenbezogenen Daten nicht verkaufen oder weitergeben",
      optOutBody:
        "Wir verwenden Cookies für Analyse und Werbung. Sie können dem Verkauf oder der Weitergabe Ihrer personenbezogenen Daten widersprechen.",
    },
    it: {
      title: "Teniamo alla tua privacy",
      body:
        "Usiamo cookie propri e di terze parti per analizzare l'uso del sito, ricordare le tue preferenze e mostrare pubblicità. Puoi accettarli tutti, rifiutarli o scegliere quali consentire.",
      acceptAll: "Accetta tutto",
      rejectAll: "Rifiuta tutto",
      customize: "Configura",
      save: "Salva preferenze",
      policy: "Informativa sui cookie",
      necessary: "Necessari",
      necessaryDesc: "Indispensabili per il funzionamento del sito. Sempre attivi.",
      analytics: "Analitici",
      analyticsDesc: "Ci aiutano a capire come viene usato il sito.",
      marketing: "Marketing",
      marketingDesc: "Permettono di mostrare pubblicità personalizzata in base alla tua navigazione.",
      preferences: "Preferenze",
      preferencesDesc: "Ricordano le tue impostazioni e personalizzazioni.",
      always: "Sempre attivi",
      doNotSell: "Non vendere né condividere le mie informazioni personali",
      optOutBody:
        "Usiamo i cookie per analisi e pubblicità. Puoi opporti alla vendita o alla condivisione delle tue informazioni personali.",
    },
    pt: {
      title: "Respeitamos a sua privacidade",
      body:
        "Usamos cookies próprios e de terceiros para analisar a utilização do site, memorizar as suas preferências e mostrar publicidade. Pode aceitá-los todos, rejeitá-los ou escolher quais permitir.",
      acceptAll: "Aceitar tudo",
      rejectAll: "Rejeitar tudo",
      customize: "Configurar",
      save: "Guardar preferências",
      policy: "Política de cookies",
      necessary: "Necessários",
      necessaryDesc: "Imprescindíveis para o funcionamento do site. Sempre ativos.",
      analytics: "Estatísticas",
      analyticsDesc: "Ajudam-nos a perceber como o site é usado.",
      marketing: "Marketing",
      marketingDesc: "Permitem mostrar publicidade personalizada com base na sua navegação.",
      preferences: "Preferências",
      preferencesDesc: "Memorizam as suas definições e personalização.",
      always: "Sempre ativos",
      doNotSell: "Não vender nem partilhar as minhas informações pessoais",
      optOutBody:
        "Usamos cookies para análise e publicidade. Pode opor-se à venda ou partilha das suas informações pessoais.",
    },
  };

  // --- Merge de configuración del usuario ---
  function mergeConfig(user) {
    var cfg = JSON.parse(JSON.stringify(DEFAULTS));
    user = user || {};
    for (var k in user) {
      if (k === "categories" && user.categories) {
        for (var c in user.categories) cfg.categories[c] = user.categories[c];
      } else {
        cfg[k] = user[k];
      }
    }
    return cfg;
  }

  // Detecta el idioma del navegador del visitante y lo mapea a uno soportado.
  function detectBrowserLocale() {
    try {
      var langs =
        navigator.languages && navigator.languages.length
          ? navigator.languages
          : [navigator.language || navigator.userLanguage];
      for (var i = 0; i < langs.length; i++) {
        var code = (langs[i] || "").slice(0, 2).toLowerCase();
        if (I18N[code]) return code;
      }
    } catch {}
    return null;
  }

  // locale: "auto" → idioma del navegador (con respaldo a español).
  // "geo" se resuelve de forma asíncrona en init() consultando la API.
  function resolveLocale(loc) {
    if (loc === "auto") return detectBrowserLocale() || "es";
    if (loc === "geo") return loc;
    var code = String(loc || "").slice(0, 2).toLowerCase();
    return I18N[code] ? code : "es";
  }

  var config = mergeConfig(window.ConsentioConfig);
  // Instalación mínima: <script src=".../consentio.min.js" data-site-key="cs_..." defer>.
  // Los atributos data-* completan la configuración (lo escrito en ConsentioConfig manda).
  var userCfg = window.ConsentioConfig || {};
  var ATTRS = {
    "data-site-key": "siteKey",
    "data-company": "company",
    "data-policy-url": "policyUrl",
    "data-locale": "locale",
    "data-theme": "theme",
    "data-accent-color": "accentColor",
    "data-position": "position",
    "data-region": "region",
  };
  var attrSet = {};
  if (SELF && SELF.getAttribute) {
    for (var attrName in ATTRS) {
      var attrVal = SELF.getAttribute(attrName);
      if (attrVal && userCfg[ATTRS[attrName]] == null) {
        config[ATTRS[attrName]] = attrVal;
        attrSet[ATTRS[attrName]] = true;
      }
    }
  }
  // Con solo la clave del sitio, el texto, la política y los colores se leen de lo guardado en el panel.
  var needRemote = Boolean(attrSet.siteKey && userCfg.company == null && userCfg.policyUrl == null);
  if (attrSet.siteKey && userCfg.autoBlock == null) config.autoBlock = true; // mismo valor por defecto que el panel
  // Valores que acaban en href/src/CSS: se descartan si no tienen forma segura.
  function safeUrl(u) {
    return typeof u === "string" && (/^https?:\/\//i.test(u) || /^\/(?!\/)/.test(u)) ? u : "";
  }
  function safeColor(c, fallback) {
    return typeof c === "string" &&
      (/^#[0-9a-f]{3,8}$/i.test(c) || /^(rgb|hsl)a?\([\d\s,.%\/]+\)$/i.test(c))
      ? c
      : fallback;
  }
  // Texto negro o blanco según la luminancia del acento (WCAG), para que el botón sea legible.
  function readableOn(c) {
    var h = String(c).replace("#", "");
    var r, g, b;
    if (/^#/.test(c) && (h.length === 3 || h.length === 4)) {
      r = parseInt(h[0] + h[0], 16); g = parseInt(h[1] + h[1], 16); b = parseInt(h[2] + h[2], 16);
    } else if (/^#/.test(c) && h.length >= 6) {
      r = parseInt(h.slice(0, 2), 16); g = parseInt(h.slice(2, 4), 16); b = parseInt(h.slice(4, 6), 16);
    } else {
      var m = String(c).match(/[\d.]+/g);
      if (!m || m.length < 3) return "#fff";
      r = +m[0]; g = +m[1]; b = +m[2];
    }
    function lin(v) { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); }
    var L = 0.2126 * lin(r) + 0.7152 * lin(g) + 0.0722 * lin(b);
    return L > 0.4 ? "#111" : "#fff";
  }
  if (config.policyUrl !== "#") config.policyUrl = safeUrl(config.policyUrl) || "#";
  config.logo = safeUrl(config.logo);
  config.accentColor = safeColor(config.accentColor, DEFAULTS.accentColor);
  config.locale = resolveLocale(config.locale);
  var t = I18N[config.locale] || I18N.es;

  // Reasigna el idioma activo una vez resuelto (usado por la detección por país).
  function setLocale(loc) {
    config.locale = loc;
    t = I18N[loc] || I18N.es;
  }

  // --- A/B testing del banner ---
  // Elige una variante por visitante (persistente en localStorage para que vea
  // siempre la misma) y aplica sus overrides de texto, color y posición. La
  // variante elegida se incluye al medir para comparar tasas de aceptación.
  var activeVariant = null;
  var abText = {};
  (function applyAbTest() {
    var ab = config.abTest;
    if (!ab || !ab.variants || !ab.variants.length) return;
    var ids = [];
    for (var i = 0; i < ab.variants.length; i++) ids.push(ab.variants[i].id);
    var key = "consentio_ab";
    var chosenId = null;
    try { chosenId = localStorage.getItem(key); } catch {}
    if (!chosenId || ids.indexOf(chosenId) === -1) {
      chosenId = ab.variants[Math.floor(Math.random() * ab.variants.length)].id;
      try { localStorage.setItem(key, chosenId); } catch {}
    }
    var v = null;
    for (var j = 0; j < ab.variants.length; j++) {
      if (ab.variants[j].id === chosenId) { v = ab.variants[j]; break; }
    }
    if (!v) return;
    activeVariant = v.id;
    if (v.title) abText.title = v.title;
    if (v.body) abText.body = v.body;
    if (v.accentColor) config.accentColor = safeColor(v.accentColor, config.accentColor);
    if (v.position) config.position = v.position;
  })();

  // --- Estado por defecto de Consent Mode v2: denegado ---
  gtag("consent", "default", {
    ad_storage: "denied",
    analytics_storage: "denied",
    ad_user_data: "denied",
    ad_personalization: "denied",
    functionality_storage: "denied",
    personalization_storage: "denied",
    security_storage: "granted",
    wait_for_update: 500,
  });

  // Activa el auto-bloqueo cuanto antes (durante el parseo del documento) para
  // capturar el máximo de scripts de terceros antes del consentimiento.
  if (config.autoBlock) installAutoBlock();

  // --- 2. Persistencia ---
  function loadConsent() {
    try {
      return JSON.parse(localStorage.getItem(STORAGE_KEY));
    } catch {
      // localStorage bloqueado (modo privado, ajustes del navegador): se usa la cookie
      // de respaldo, que solo guarda el estado de las categorías.
      try {
        var m = document.cookie.match(new RegExp("(?:^|; )" + STORAGE_KEY + "=([^;]*)"));
        var st = m ? JSON.parse(decodeURIComponent(m[1])) : null;
        return st && typeof st === "object" ? { state: st, v: 1 } : null;
      } catch {
        return null;
      }
    }
  }

  function saveConsent(state) {
    var record = {
      state: state,
      ts: new Date().toISOString(),
      v: 1,
      pv: config.policyVersion,
    };
    try {
      localStorage.setItem(STORAGE_KEY, JSON.stringify(record));
    } catch {}
    // Cookie de respaldo (1 año) para SSR / lectura en servidor.
    document.cookie =
      STORAGE_KEY +
      "=" +
      encodeURIComponent(JSON.stringify(state)) +
      ";max-age=31536000;path=/;SameSite=Lax";
  }

  // --- 2.b. Registro de consentimiento en servidor (opcional, requiere siteKey) ---
  var VID_KEY = "consentio_vid";
  function visitorId() {
    try {
      var id = localStorage.getItem(VID_KEY);
      if (!id) {
        id =
          "v_" +
          Date.now().toString(36) +
          Math.random().toString(36).slice(2, 10);
        localStorage.setItem(VID_KEY, id);
      }
      return id;
    } catch {
      return "v_anon";
    }
  }

  function resolveApiUrl() {
    if (config.apiUrl) return config.apiUrl;
    try {
      if (SELF && SELF.src) {
        return new URL("/api/consent", SELF.src).href;
      }
    } catch {}
    return null;
  }

  function logConsent(state, method) {
    if (!config.siteKey) return; // solo si el cliente tiene cuenta/Pro
    var url = resolveApiUrl();
    if (!url) return;
    var payload = JSON.stringify({
      siteKey: config.siteKey,
      visitorId: visitorId(),
      state: state,
      locale: config.locale,
      policyVersion: config.policyVersion,
      // Prueba versionada: base legal, método y texto exacto mostrado.
      regime: activeRegime,
      method: method || "custom",
      bannerText: shownText,
      variant: activeVariant,
    });
    try {
      if (navigator.sendBeacon) {
        // text/plain es "simple": evita preflight CORS desde dominios de clientes.
        navigator.sendBeacon(url, new Blob([payload], { type: "text/plain" }));
      } else {
        fetch(url, {
          method: "POST",
          headers: { "Content-Type": "application/json" },
          body: payload,
          keepalive: true,
        });
      }
    } catch {}
  }

  // Señal técnica de instalación: avisa a Consentio de que el banner está cargado en
  // esta web, para que el panel lo detecte aunque se cargue con GTM o por JavaScript.
  // Solo envía la clave pública del sitio: sin identificador de visitante, sin cookies
  // y sin escribir nada en el navegador. Visitas con consentimiento ya guardado: 10 %.
  function pingInstall(hasSaved) {
    if (!config.siteKey) return;
    if (hasSaved && Math.random() > 0.1) return;
    var url = resolveApiUrl();
    if (!url || !/\/api\/consent(\?.*)?$/.test(url)) return;
    url = url.replace(/\/api\/consent(\?.*)?$/, "/api/ping");
    var body = JSON.stringify({ siteKey: config.siteKey });
    try {
      if (navigator.sendBeacon) {
        navigator.sendBeacon(url, new Blob([body], { type: "text/plain" }));
      } else {
        fetch(url, { method: "POST", headers: { "Content-Type": "text/plain" }, body: body, keepalive: true });
      }
    } catch {}
  }

  // Estado de consentimiento conocido (para el auto-bloqueo).
  var consentState = null;

  // Prueba de consentimiento: régimen legal efectivo y texto mostrado al usuario.
  var activeRegime = config.region;
  var shownText = "";

  // --- 3. Aplicar consentimiento a Consent Mode v2 ---
  function applyConsent(state) {
    consentState = state;
    gtag("consent", "update", {
      analytics_storage: state.analytics ? "granted" : "denied",
      ad_storage: state.marketing ? "granted" : "denied",
      ad_user_data: state.marketing ? "granted" : "denied",
      ad_personalization: state.marketing ? "granted" : "denied",
      functionality_storage: state.preferences ? "granted" : "denied",
      personalization_storage: state.preferences ? "granted" : "denied",
    });
    // Desbloquear scripts marcados con type="text/plain" data-consentio="categoria"
    unblockScripts(state);
    // Recargar los scripts de proveedores conocidos bloqueados automáticamente
    loadPendingBlocked(state);
    // Evento para integraciones del cliente
    window.dispatchEvent(
      new CustomEvent("consentio:change", { detail: state })
    );
  }

  // --- 4. Bloqueo real de scripts antes del consentimiento ---
  // Los scripts de terceros deben marcarse así para que NO se ejecuten hasta el consentimiento:
  //   <script type="text/plain" data-consentio="analytics" src="..."></script>
  // Iframes de terceros (YouTube, mapas...): <iframe data-consentio="marketing" data-src="URL">
  // no cargan hasta que se concede esa categoría. Mientras tanto no tienen src.
  function unblockIframes(state) {
    var frames = document.querySelectorAll("iframe[data-consentio][data-src]");
    for (var i = 0; i < frames.length; i++) {
      var f = frames[i];
      var cat = f.getAttribute("data-consentio");
      var url = safeUrl(f.getAttribute("data-src"));
      if (url && (cat === "necessary" || state[cat])) {
        f.setAttribute("src", url);
        f.removeAttribute("data-src");
      }
    }
  }

  function unblockScripts(state) {
    unblockIframes(state);
    var blocked = document.querySelectorAll(
      'script[type="text/plain"][data-consentio]'
    );
    blocked.forEach(function (node) {
      var cat = node.getAttribute("data-consentio");
      if (cat === "necessary" || state[cat]) {
        var s = document.createElement("script");
        for (var i = 0; i < node.attributes.length; i++) {
          var a = node.attributes[i];
          if (a.name === "type" || a.name === "data-consentio") continue;
          s.setAttribute(a.name, a.value);
        }
        if (node.textContent) s.textContent = node.textContent;
        // Los scripts creados por DOM son async por defecto: se conserva el orden original.
        if (s.src && !node.hasAttribute("async")) s.async = false;
        node.parentNode.replaceChild(s, node);
      }
    });
  }

  // --- 4.b. Auto-bloqueo de proveedores conocidos (opt-in, best-effort) ---
  // Bloquea scripts de terceros conocidos insertados dinámicamente antes del
  // consentimiento. Para máxima cobertura, carga Consentio como primer script.
  var pendingBlocked = [];

  function trackerCategory(src) {
    if (!config.autoBlock) return null; // se puede desactivar tras instalar (config remota)
    for (var i = 0; i < KNOWN_TRACKERS.length; i++) {
      if (KNOWN_TRACKERS[i].re.test(src)) return KNOWN_TRACKERS[i].cat;
    }
    return null;
  }

  function isGranted(cat) {
    if (cat === "necessary") return true;
    return !!(consentState && consentState[cat]);
  }

  function maybeBlockNode(node) {
    if (!node || node.nodeType !== 1 || node.tagName !== "SCRIPT") return;
    var src = node.src;
    if (!src) return;
    var cat = trackerCategory(src);
    if (!cat || isGranted(cat)) return;
    pendingBlocked.push({ src: src, cat: cat, async: !!node.async, defer: !!node.defer });
    node.type = "javascript/blocked";
    if (node.parentNode) node.parentNode.removeChild(node);
  }

  function loadPendingBlocked(state) {
    if (!pendingBlocked.length) return;
    var still = [];
    pendingBlocked.forEach(function (info) {
      if (info.cat === "necessary" || state[info.cat]) {
        var s = document.createElement("script");
        s.src = info.src;
        if (info.async) s.async = true;
        if (info.defer) s.defer = true;
        document.head.appendChild(s);
      } else {
        still.push(info);
      }
    });
    pendingBlocked = still;
  }

  var autoBlockActive = false;
  function installAutoBlock() {
    if (autoBlockActive || typeof MutationObserver !== "function") return;
    autoBlockActive = true;
    // El observer actúa cuando el navegador ya ha lanzado la descarga del script
    // insertado. Para evitarlo, se neutraliza el tipo en cuanto se asigna un src
    // de tracker conocido (antes de la inserción); el observer lo recoge después.
    try {
      var proto = HTMLScriptElement.prototype;
      var desc = Object.getOwnPropertyDescriptor(proto, "src");
      if (desc && desc.set) {
        Object.defineProperty(proto, "src", {
          configurable: true,
          enumerable: desc.enumerable,
          get: desc.get,
          set: function (v) {
            desc.set.call(this, v);
            try {
              var c = trackerCategory(String(this.src));
              if (c && !isGranted(c)) this.type = "javascript/blocked";
            } catch {}
          },
        });
      }
      var origSetAttr = Element.prototype.setAttribute;
      Element.prototype.setAttribute = function (name, value) {
        origSetAttr.call(this, name, value);
        try {
          if (this.tagName === "SCRIPT" && String(name).toLowerCase() === "src") {
            var c = trackerCategory(String(this.src));
            if (c && !isGranted(c)) origSetAttr.call(this, "type", "javascript/blocked");
          }
        } catch {}
      };
    } catch {}
    var obs = new MutationObserver(function (muts) {
      for (var i = 0; i < muts.length; i++) {
        var added = muts[i].addedNodes;
        for (var j = 0; j < added.length; j++) maybeBlockNode(added[j]);
      }
    });
    try {
      obs.observe(document.documentElement, { childList: true, subtree: true });
    } catch {}
  }

  // --- 5. Señal Global Privacy Control (GPC) ---
  function gpcEnabled() {
    return !!(config.respectGPC && (navigator.globalPrivacyControl === true || navigator.doNotTrack === "1"));
  }
  // Método a registrar: GPC real o la señal heredada Do Not Track (no son lo mismo).
  function gpcMethod() {
    return navigator.globalPrivacyControl === true ? "gpc" : "dnt";
  }

  // --- 6. UI ---
  function el(tag, attrs, children) {
    var node = document.createElement(tag);
    attrs = attrs || {};
    for (var k in attrs) {
      if (k === "style") node.style.cssText = attrs[k];
      else if (k === "class") node.className = attrs[k];
      else if (k === "html") node.innerHTML = attrs[k];
      else node.setAttribute(k, attrs[k]);
    }
    (children || []).forEach(function (c) {
      node.appendChild(typeof c === "string" ? document.createTextNode(c) : c);
    });
    return node;
  }

  var styleId = "consentio-styles";
  function injectStyles() {
    if (document.getElementById(styleId)) return;
    var dark = config.theme === "dark";
    var bg = dark ? "#1f2937" : "#ffffff";
    var fg = dark ? "#f9fafb" : "#111827";
    var muted = dark ? "#9ca3af" : "#6b7280";
    var border = dark ? "#374151" : "#e5e7eb";
    var css =
      "#consentio-root *{box-sizing:border-box;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif}" +
      "#consentio-overlay{position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:2147483646;display:flex;align-items:center;justify-content:center;padding:16px}" +
      "#consentio-card{background:" + bg + ";color:" + fg + ";max-width:440px;width:100%;border-radius:16px;box-shadow:0 20px 60px rgba(0,0,0,.25);padding:24px;animation:consentio-in .2s ease}" +
      "#consentio-card.bottom{position:fixed;bottom:16px;left:16px;right:16px;max-width:none;margin:0 auto}" +
      "@keyframes consentio-in{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:none}}" +
      ".consentio-logo{max-height:40px;max-width:60%;margin:0 0 14px;display:block}" +
      ".consentio-title{font-size:18px;font-weight:700;margin:0 0 8px}" +
      ".consentio-body{font-size:14px;line-height:1.5;color:" + muted + ";margin:0 0 16px}" +
      ".consentio-actions{display:flex;gap:8px;flex-wrap:wrap}" +
      ".consentio-btn{flex:1;min-width:120px;border:0;border-radius:10px;padding:11px 14px;font-size:14px;font-weight:600;cursor:pointer;transition:opacity .15s}" +
      ".consentio-btn:hover{opacity:.9}" +
      ".consentio-btn-primary{background:" + config.accentColor + ";color:" + readableOn(config.accentColor) + "}" +
      ".consentio-btn-secondary{background:transparent;color:" + fg + ";border:1px solid " + border + "}" +
      ".consentio-link{background:none;border:0;color:" + config.accentColor + ";font-size:13px;cursor:pointer;padding:0;margin-top:12px;text-decoration:underline}" +
      ".consentio-badge{display:block;margin-top:10px;text-align:center;font-size:11px;color:" + muted + ";text-decoration:none;opacity:.85}" +
      ".consentio-badge:hover{opacity:1;text-decoration:underline}" +
      ".consentio-cat{display:flex;align-items:flex-start;gap:12px;padding:12px 0;border-top:1px solid " + border + "}" +
      ".consentio-cat h4{margin:0 0 2px;font-size:14px;font-weight:600}" +
      ".consentio-cat p{margin:0;font-size:12px;color:" + muted + "}" +
      ".consentio-switch{position:relative;width:40px;height:22px;flex:0 0 auto;margin-top:2px}" +
      ".consentio-switch input{opacity:0;width:0;height:0}" +
      ".consentio-slider{position:absolute;inset:0;background:" + border + ";border-radius:22px;transition:.2s;cursor:pointer}" +
      ".consentio-slider:before{content:'';position:absolute;height:16px;width:16px;left:3px;top:3px;background:#fff;border-radius:50%;transition:.2s}" +
      ".consentio-switch input:checked+.consentio-slider{background:" + config.accentColor + "}" +
      ".consentio-switch input:checked+.consentio-slider:before{transform:translateX(18px)}" +
      ".consentio-switch input:disabled+.consentio-slider{opacity:.5;cursor:not-allowed}" +
      // Foco visible por teclado (WCAG 2.4.7) sin afectar al clic de ratón.
      ".consentio-btn:focus-visible,.consentio-link:focus-visible,.consentio-badge:focus-visible{outline:2px solid " + config.accentColor + ";outline-offset:2px}" +
      ".consentio-switch input:focus-visible+.consentio-slider{box-shadow:0 0 0 2px " + bg + ",0 0 0 4px " + config.accentColor + "}" +
      "#consentio-card:focus{outline:none}" +
      "#consentio-fab{position:fixed;bottom:16px;left:16px;z-index:2147483645;width:44px;height:44px;border-radius:50%;border:1px solid " + border + ";background:" + bg + ";color:" + fg + ";cursor:pointer;box-shadow:0 4px 12px rgba(0,0,0,.15);font-size:20px}" +
      "#consentio-fab:focus-visible{outline:2px solid " + config.accentColor + ";outline-offset:2px}";
    document.head.appendChild(el("style", { id: styleId, html: css }));
  }

  var root;

  // --- Accesibilidad: gestión de foco para el diálogo modal ---
  var lastFocused = null; // elemento a devolver el foco al cerrar
  var keydownHandler = null; // captura Tab (trap) y Escape

  function focusables(container) {
    var sel =
      'a[href],button:not([disabled]),input:not([disabled]),select:not([disabled]),textarea:not([disabled]),[tabindex]:not([tabindex="-1"])';
    return Array.prototype.slice
      .call(container.querySelectorAll(sel))
      .filter(function (n) {
        return n.offsetWidth > 0 || n.offsetHeight > 0 || n === document.activeElement;
      });
  }

  // Activa el diálogo: recuerda el foco previo, lo lleva al primer control y
  // atrapa el tabulado dentro del modal (WCAG 2.1 AA). opts.dismissible permite
  // cerrar con Escape (solo cuando ya existe un consentimiento guardado).
  function openDialog(container, opts) {
    opts = opts || {};
    if (lastFocused === null) lastFocused = document.activeElement;
    setTimeout(function () {
      var f = focusables(container);
      if (f.length) f[0].focus();
      else if (container.focus) container.focus();
    }, 0);
    keydownHandler = function (e) {
      if (e.key === "Tab" || e.keyCode === 9) {
        var f = focusables(container);
        if (!f.length) return;
        var first = f[0];
        var last = f[f.length - 1];
        if (e.shiftKey && document.activeElement === first) {
          e.preventDefault();
          last.focus();
        } else if (!e.shiftKey && document.activeElement === last) {
          e.preventDefault();
          first.focus();
        }
      } else if ((e.key === "Escape" || e.keyCode === 27) && opts.dismissible) {
        e.preventDefault();
        if (typeof opts.onEscape === "function") opts.onEscape();
      }
    };
    document.addEventListener("keydown", keydownHandler, true);
  }

  function removeUI() {
    if (keydownHandler) {
      document.removeEventListener("keydown", keydownHandler, true);
      keydownHandler = null;
    }
    if (root && root.parentNode) root.parentNode.removeChild(root);
    root = null;
  }

  // Devuelve el foco al elemento que abrió el diálogo (o lo limpia).
  function restoreFocus() {
    if (lastFocused && typeof lastFocused.focus === "function") {
      try {
        lastFocused.focus();
      } catch {}
    }
    lastFocused = null;
  }

  function makeSwitch(category, checked, disabled, label) {
    var input = el("input", { type: "checkbox" });
    input.checked = checked;
    if (disabled) input.disabled = true;
    if (label) input.setAttribute("aria-label", label);
    input.dataset.cat = category;
    return el("label", { class: "consentio-switch" }, [
      input,
      el("span", { class: "consentio-slider", "aria-hidden": "true" }),
    ]);
  }

  function categoryRow(cat, title, desc, checked, disabled) {
    return el("div", { class: "consentio-cat" }, [
      makeSwitch(cat, checked, disabled, title),
      el("div", {}, [
        el("h4", {}, [title]),
        el("p", {}, [desc]),
      ]),
    ]);
  }

  function buildCard(showDetails, current) {
    injectStyles();
    var cardClass = "consentio-card" + (config.position === "bottom" ? " bottom" : "");
    // tabindex="-1" permite enfocar la tarjeta como respaldo del foco inicial.
    var card = el("div", { id: "consentio-card", class: cardClass, tabindex: "-1" });

    if (config.logo) {
      card.appendChild(el("img", { class: "consentio-logo", src: config.logo, alt: config.company || "" }));
    }
    card.appendChild(el("h2", { id: "consentio-title", class: "consentio-title" }, [abText.title || t.title]));
    card.appendChild(el("p", { id: "consentio-desc", class: "consentio-body" }, [abText.body || t.body]));

    var detailWrap;
    if (showDetails) {
      detailWrap = el("div", {}, [
        categoryRow("necessary", t.necessary, t.necessaryDesc, true, true),
      ]);
      if (config.categories.analytics)
        detailWrap.appendChild(
          categoryRow("analytics", t.analytics, t.analyticsDesc, current.analytics, false)
        );
      if (config.categories.marketing)
        detailWrap.appendChild(
          categoryRow("marketing", t.marketing, t.marketingDesc, current.marketing, false)
        );
      if (config.categories.preferences)
        detailWrap.appendChild(
          categoryRow("preferences", t.preferences, t.preferencesDesc, current.preferences, false)
        );
      card.appendChild(detailWrap);
    }

    var actions = el("div", { class: "consentio-actions" });

    if (showDetails) {
      var saveBtn = el("button", { class: "consentio-btn consentio-btn-primary" }, [t.save]);
      saveBtn.onclick = function () {
        var state = { necessary: true, analytics: false, marketing: false, preferences: false };
        card.querySelectorAll("input[data-cat]").forEach(function (i) {
          state[i.dataset.cat] = i.checked;
        });
        commit(state, "custom");
      };
      var rejectBtn = el("button", { class: "consentio-btn consentio-btn-secondary" }, [t.rejectAll]);
      rejectBtn.onclick = function () { commit(rejectState(), "reject_all"); };
      actions.appendChild(rejectBtn);
      actions.appendChild(saveBtn);
    } else {
      var acceptBtn = el("button", { class: "consentio-btn consentio-btn-primary" }, [t.acceptAll]);
      acceptBtn.onclick = function () { commit(acceptState(), "accept_all"); };
      var rejectBtn2 = el("button", { class: "consentio-btn consentio-btn-primary" }, [t.rejectAll]);
      rejectBtn2.onclick = function () { commit(rejectState(), "reject_all"); };
      var customBtn = el("button", { class: "consentio-btn consentio-btn-secondary" }, [t.customize]);
      customBtn.onclick = function () { render(true); };
      actions.appendChild(rejectBtn2);
      actions.appendChild(customBtn);
      actions.appendChild(acceptBtn);
    }
    card.appendChild(actions);

    if (config.policyUrl && config.policyUrl !== "#") {
      var policy = el("a", { class: "consentio-link", href: config.policyUrl, target: "_blank", rel: "noopener" }, [t.policy]);
      card.appendChild(policy);
    }

    // Marca "Powered by Consentio". Se oculta cuando branding === false
    // (planes de pago: white-label). El plan controla esta flag en el snippet.
    if (config.branding !== false) {
      var badge = el(
        "a",
        {
          class: "consentio-badge",
          // Enlace a la portada del idioma del banner: reparte autoridad entre
          // las portadas localizadas en vez de apuntar siempre a la española.
          href: "https://getconsentio.com" + (["en", "de", "fr", "it", "pt"].indexOf(config.locale) > -1 ? "/" + config.locale : "") + "/?utm_source=banner&utm_medium=badge",
          title: "Consentio - cookie banner + Google Consent Mode v2",
          target: "_blank",
          rel: "noopener",
        },
        ["Powered by Consentio"]
      );
      card.appendChild(badge);
    }
    return card;
  }

  function acceptState() {
    return {
      necessary: true,
      analytics: !!config.categories.analytics,
      marketing: !!config.categories.marketing,
      preferences: !!config.categories.preferences,
    };
  }
  function rejectState() {
    return { necessary: true, analytics: false, marketing: false, preferences: false };
  }

  function commit(state, method) {
    saveConsent(state);
    applyConsent(state);
    logConsent(state, method);
    removeUI();
    addFab();
    // Tras decidir, llevamos el foco al botón flotante para no perder el contexto
    // de teclado (en vez de dejarlo en un botón que acaba de desaparecer).
    var fab = document.getElementById("consentio-fab");
    if (fab) {
      try {
        fab.focus();
      } catch {}
    }
    lastFocused = null;
  }

  function dismiss() {
    removeUI();
    addFab();
    restoreFocus();
  }

  function render(showDetails) {
    removeUI();
    shownText = ((abText.title || t.title) || "") + " — " + ((abText.body || t.body) || "");
    var saved = loadConsent();
    // Un consentimiento caducado o de otra versión de política no cuenta como decisión.
    if (!validSaved(saved)) saved = null;
    var current = saved ? saved.state : rejectState();
    root = el("div", { id: "consentio-root" });
    var card = buildCard(showDetails, current);
    // El banner inicial en posición "bottom" es una barra no modal; el resto
    // (centrado o el detalle de preferencias) se presenta como diálogo modal.
    var isModal = !(config.position === "bottom" && !showDetails);
    if (isModal) {
      card.setAttribute("role", "dialog");
      card.setAttribute("aria-modal", "true");
      card.setAttribute("aria-labelledby", "consentio-title");
      card.setAttribute("aria-describedby", "consentio-desc");
      var overlay = el("div", { id: "consentio-overlay" }, [card]);
      root.appendChild(overlay);
    } else {
      card.setAttribute("role", "region");
      card.setAttribute("aria-label", t.title);
      root.appendChild(card);
    }
    document.body.appendChild(root);
    if (isModal) {
      // Solo permitimos cerrar con Escape si ya hay un consentimiento previo
      // (gestión); en el primer banner RGPD no debe haber cierre implícito.
      openDialog(card, { dismissible: !!saved, onEscape: dismiss });
    }
  }

  function addFab() {
    if (document.getElementById("consentio-fab")) return;
    // El <span class="wp-exclude-emoji"> evita que WordPress sustituya el emoji por una imagen de s.w.org
    // (petición externa). Debe ir en un hijo: WordPress no comprueba la clase del nodo recién añadido.
    var fab = el("button", { id: "consentio-fab", title: "Cookies", "aria-label": "Cookies: " + t.customize }, [el("span", { "class": "wp-exclude-emoji" }, ["🍪"])]);
    fab.onclick = function () { render(true); };
    document.body.appendChild(fab);
  }

  // --- 6.b. Geolocalización (país del visitante) ---
  function resolveGeoUrl() {
    if (config.apiUrl) {
      try {
        return new URL("/api/geo", config.apiUrl).href;
      } catch {}
    }
    try {
      if (SELF && SELF.src) return new URL("/api/geo", SELF.src).href;
    } catch {}
    return null;
  }

  // Consulta { country, eu, locale } del visitante. Timeout corto para no
  // retrasar la aparición del banner; si falla, devuelve null.
  function fetchGeo(cb) {
    var url = resolveGeoUrl();
    if (!url || typeof fetch !== "function") {
      cb(null);
      return;
    }
    var done = false;
    function finish(geo) {
      if (done) return;
      done = true;
      clearTimeout(timer);
      cb(geo);
    }
    var timer = setTimeout(function () { finish(null); }, 1200);
    try {
      fetch(url, { method: "GET", credentials: "omit" })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (d) { finish(d || null); })
        .catch(function () { finish(null); });
    } catch {
      finish(null);
    }
  }

  // --- 6.c. Banner opt-out (EE.UU.: permitido por defecto + "No vender") ---
  function renderOptOutBar() {
    injectStyles();
    removeUI();
    shownText = (t.title || "") + " — " + (t.optOutBody || "");
    root = el("div", { id: "consentio-root" });
    var bar = el("div", {
      id: "consentio-card",
      class: "consentio-card bottom",
      role: "region",
      "aria-label": t.title,
    });
    if (config.logo) {
      bar.appendChild(el("img", { class: "consentio-logo", src: config.logo, alt: config.company || "" }));
    }
    bar.appendChild(el("p", { id: "consentio-desc", class: "consentio-body" }, [t.optOutBody]));
    var actions = el("div", { class: "consentio-actions" });
    var dns = el("button", { class: "consentio-btn consentio-btn-secondary" }, [t.doNotSell]);
    dns.onclick = function () { commit(rejectState(), "do_not_sell"); };
    var manage = el("button", { class: "consentio-btn consentio-btn-secondary" }, [t.customize]);
    manage.onclick = function () { render(true); };
    var ok = el("button", { class: "consentio-btn consentio-btn-primary" }, [t.acceptAll]);
    ok.onclick = function () { commit(acceptState(), "accept_all"); };
    actions.appendChild(dns);
    actions.appendChild(manage);
    actions.appendChild(ok);
    bar.appendChild(actions);
    root.appendChild(bar);
    document.body.appendChild(root);
  }

  // --- 7. Arranque ---
  // ¿Es válido el consentimiento guardado? (no caducado y misma versión)
  function validSaved(saved) {
    if (!saved || !saved.state) return false;
    if (
      saved.pv != null &&
      config.policyVersion != null &&
      String(saved.pv) !== String(config.policyVersion)
    ) {
      return false;
    }
    var days = config.consentExpiryDays;
    if (days && saved.ts) {
      var age = Date.now() - new Date(saved.ts).getTime();
      if (age > days * 86400000) return false;
    }
    return true;
  }

  // Decide el régimen efectivo cuando region === "auto".
  function resolveRegion(geo) {
    if (config.region !== "auto") return config.region;
    if (geo && typeof geo.eu === "boolean") return geo.eu ? "gdpr" : "optout";
    // Sin geo fiable aplicamos el régimen más estricto por seguridad.
    return "gdpr";
  }

  function start(region) {
    activeRegime = region;
    if (region === "off") {
      // Sin regulación: se permite todo y no se muestra banner.
      applyConsent(acceptState());
      return;
    }
    if (region === "optout") {
      if (gpcEnabled()) {
        // GPC equivale a la solicitud de exclusión: rechazamos.
        commit(rejectState(), gpcMethod());
        return;
      }
      // Permitido por defecto; el usuario puede oponerse desde la barra.
      applyConsent(acceptState());
      renderOptOutBar();
      return;
    }
    // gdpr (opt-in)
    if (gpcEnabled()) {
      commit(rejectState(), gpcMethod());
      return;
    }
    render(false);
  }

  function init() {
    if (config.autoBlock) installAutoBlock();

    var saved = loadConsent();
    pingInstall(validSaved(saved));
    if (validSaved(saved)) {
      if (!consentState) applyConsent(saved.state); // ya aplicado si el script cargó antes del DOM
      addFab();
      return;
    }

    var needGeo = config.locale === "geo" || config.region === "auto";
    if (needGeo) {
      fetchGeo(function (geo) {
        if (config.locale === "geo") {
          setLocale(
            geo && geo.locale && I18N[geo.locale]
              ? geo.locale
              : detectBrowserLocale() || "es"
          );
        }
        start(resolveRegion(geo));
      });
      return;
    }
    start(config.region);
  }

  // --- 8. Declaración de cookies embebible ---
  function renderDeclaration(targetSel) {
    var host =
      typeof targetSel === "string"
        ? document.querySelector(targetSel)
        : targetSel;
    if (!host || !config.siteKey || typeof fetch !== "function") return;
    var base = resolveApiUrl() || (SELF && SELF.src);
    var url;
    try {
      url = new URL("/api/declaration", base).href;
    } catch {
      return;
    }
    var lang = (config.locale || "es").slice(0, 2);
    url += "?siteKey=" + encodeURIComponent(config.siteKey) + "&lang=" + encodeURIComponent(lang);
    fetch(url)
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) {
        if (!d || !d.cookies || !d.cookies.length) return;
        host.innerHTML = "";
        host.appendChild(buildDeclarationTable(d));
      })
      .catch(function () {});
  }

  function buildDeclarationTable(d) {
    var L = d.labels || {};
    var catLabel = function (c) { return L[c] || c; };
    var wrap = el("div", { class: "consentio-decl" });
    var table = el("table", { class: "consentio-decl-table" });
    var thead = el("thead", {}, [
      el("tr", {}, [
        el("th", {}, [L.cookie || "Cookie"]),
        el("th", {}, [L.provider || "Provider"]),
        el("th", {}, [L.category || "Category"]),
        el("th", {}, [L.duration || "Duration"]),
        el("th", {}, [L.purpose || "Purpose"]),
      ]),
    ]);
    var tbody = el("tbody", {});
    d.cookies.forEach(function (c) {
      tbody.appendChild(
        el("tr", {}, [
          el("td", {}, [c.name]),
          el("td", {}, [c.provider]),
          el("td", {}, [catLabel(c.category)]),
          el("td", {}, [c.duration]),
          el("td", {}, [c.purpose]),
        ])
      );
    });
    table.appendChild(thead);
    table.appendChild(tbody);
    wrap.appendChild(table);
    injectDeclStyles();
    return wrap;
  }

  function injectDeclStyles() {
    if (document.getElementById("consentio-decl-styles")) return;
    var css =
      ".consentio-decl{overflow-x:auto;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif}" +
      ".consentio-decl-table{width:100%;border-collapse:collapse;font-size:13px}" +
      ".consentio-decl-table th,.consentio-decl-table td{text-align:left;padding:8px 10px;border-bottom:1px solid #e5e7eb;vertical-align:top}" +
      ".consentio-decl-table th{font-weight:600;color:#6b7280;white-space:nowrap}" +
      ".consentio-decl-table td:first-child{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;white-space:nowrap}";
    document.head.appendChild(el("style", { id: "consentio-decl-styles", html: css }));
  }

  // API pública mínima
  window.Consentio = {
    open: function () { render(true); },
    renderDeclaration: renderDeclaration,
    reset: function () {
      try { localStorage.removeItem(STORAGE_KEY); } catch {}
      document.cookie = STORAGE_KEY + "=;max-age=0;path=/";
      var fab = document.getElementById("consentio-fab");
      if (fab) fab.remove();
      // Vuelve a denegar todo en Consent Mode hasta que el visitante decida de nuevo.
      applyConsent(rejectState());
      render(false);
    },
    get: function () { var c = loadConsent(); return c ? c.state : null; },
  };

  // Descarga la configuración pública del sitio (máx. 1,5 s); si falla se usan los valores por defecto.
  function loadRemoteConfig(done) {
    var finished = false;
    function fin() { if (!finished) { finished = true; done(); } }
    var url = null;
    try { url = new URL("/api/public/banner-config", SELF.src).href; } catch {}
    if (!url || typeof fetch !== "function") { fin(); return; }
    var timer = setTimeout(fin, 1500);
    fetch(url + "?siteKey=" + encodeURIComponent(config.siteKey))
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) {
        if (!d || finished) return;
        if (d.autoBlock === false && userCfg.autoBlock == null) config.autoBlock = false;
        var keys = ["company", "policyUrl", "theme", "accentColor", "position", "logo", "branding"];
        for (var i = 0; i < keys.length; i++) {
          var k = keys[i];
          if (d[k] != null && userCfg[k] == null && !attrSet[k]) config[k] = d[k];
        }
      })
      .catch(function () {})
      .then(function () { clearTimeout(timer); fin(); });
  }

  if (needRemote) {
    // La configuración remota y el DOM deben estar listos antes de pintar el banner.
    if (config.autoBlock) installAutoBlock(); // bloquea ya, sin esperar a la red
    try {
      var early0 = loadConsent();
      if (document.readyState === "loading" && validSaved(early0)) applyConsent(early0.state);
    } catch {}
    var pendingBoot = 2;
    var oneReady = function () { if (--pendingBoot === 0) init(); };
    loadRemoteConfig(oneReady);
    if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", oneReady);
    else oneReady();
    return;
  }

  if (document.readyState === "loading") {
    // Script síncrono en <head>: aplica el consentimiento guardado sin esperar al DOM,
    // para que las etiquetas de Google no arranquen en "denied" con un visitante que ya aceptó.
    try {
      var early = loadConsent();
      if (validSaved(early)) applyConsent(early.state);
    } catch {}
    document.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }
})();
