/**
 * SenaiA11y — Sistema Completo de Acessibilidade e Inclusão (Leitor Integrado + NVDA/Orca)
 * Atalhos:
 *   Alt + 1..6     : Trocar setor (1 Avisos, 2 Salas, 3 Aniversariantes, 4 Mídias, 5 CIPA/TVs, 6 Tudo)
 *   Alt + V        : Ligar / Desligar Guia por Voz (lê foco, mudanças e feedback)
 *   Alt + L        : Ler todo o setor atual de ponta a ponta
 *   Alt + T        : Ler todas as listas e tabelas do setor atual
 *   Alt + S        : Ouvir resumo geral do sistema
 *   Alt + Seta ↓/↑ : Navegar e ler bloco por bloco (cards, avisos, linhas de tabela, guias)
 *   Alt + R        : Repetir última fala
 *   Alt + P / Esc  : Parar a fala imediatamente
 *   Alt + + / -    : Aumentar / diminuir velocidade da voz
 *   Alt + C        : Alto Contraste
 *   Alt + H        : Abrir Ajuda
 */
(function () {
  const VOICE_KEY = "senai_a11y_voice_guide";
  const CONTRAST_KEY = "senai_a11y_high_contrast";
  const RATE_KEY = "senai_a11y_voice_rate";

  class SenaiA11yManager {
    constructor() {
      this.voiceEnabled = false;
      this.highContrast = false;
      this.voiceRate = 1.05;
      this.lastSpoken = "";
      this.lastSpokenAt = 0;
      this.speechQueue = [];
      this.isSpeakingQueue = false;
      this.blockCursor = -1;
      this.lastFocusedBeforeModal = null;

      try {
        this.voiceEnabled = localStorage.getItem(VOICE_KEY) === "1";
        this.highContrast = localStorage.getItem(CONTRAST_KEY) === "1";
        const r = parseFloat(localStorage.getItem(RATE_KEY) || "1.05");
        if (!isNaN(r) && r >= 0.7 && r <= 1.8) this.voiceRate = r;
      } catch (_) {}

      this.init();
    }

    init() {
      if (this.highContrast) {
        document.body.classList.add("high-contrast");
      }
      this.ensureVoiceCaptionBox();
      this.initVoices();
      this.syncToggleButtons();
      this.bindControls();
      this.bindKeyboardShortcuts();
      this.bindFocusAndInputReaders();
      this.bindModalFocusHandlers();
      this.decorateIconsAndForms(document);
    }

    initVoices() {
      try {
        if ("speechSynthesis" in window) {
          window.speechSynthesis.getVoices();
          if (typeof window.speechSynthesis.onvoiceschanged !== "undefined") {
            window.speechSynthesis.onvoiceschanged = () => {
              window.speechSynthesis.getVoices();
            };
          }
        }
      } catch (_) {}
    }

    ensureVoiceCaptionBox() {
      if (document.getElementById("a11y-voice-caption")) return;
      const box = document.createElement("div");
      box.id = "a11y-voice-caption";
      box.className = "a11y-voice-caption d-none";
      box.setAttribute("aria-hidden", "true");
      document.body.appendChild(box);
    }

    showCaption(text) {
      const box = document.getElementById("a11y-voice-caption");
      if (!box) return;
      if (!this.voiceEnabled && !box.dataset.forceShow) {
        box.classList.add("d-none");
        return;
      }
      box.textContent = "🔊 " + text;
      box.classList.remove("d-none");
      clearTimeout(this._captionTimer);
      this._captionTimer = setTimeout(() => {
        delete box.dataset.forceShow;
        box.classList.add("d-none");
      }, 6500);
    }

    syncToggleButtons() {
      const btnVoice = document.getElementById("btn-toggle-voice-guide");
      if (btnVoice) {
        const isNavbar = !!btnVoice.closest(".navbar");
        btnVoice.setAttribute("aria-pressed", this.voiceEnabled ? "true" : "false");
        btnVoice.classList.toggle("btn-success", this.voiceEnabled);
        btnVoice.classList.toggle("btn-outline-dark", !this.voiceEnabled && !isNavbar);
        btnVoice.classList.toggle("btn-outline-light", !this.voiceEnabled && isNavbar);
        const lbl = btnVoice.querySelector("[data-voice-label]");
        if (lbl) lbl.textContent = this.voiceEnabled ? "Voz: Ligada" : "Guia por Voz";
      }

      const btnContrast = document.getElementById("btn-toggle-contrast");
      if (btnContrast) {
        btnContrast.setAttribute("aria-pressed", this.highContrast ? "true" : "false");
        btnContrast.classList.toggle("btn-warning", this.highContrast);
        btnContrast.classList.toggle("btn-outline-dark", !this.highContrast);
      }
    }

    bindControls() {
      document.getElementById("btn-toggle-voice-guide")?.addEventListener("click", () => {
        this.toggleVoiceGuide();
      });
      document.getElementById("btn-toggle-contrast")?.addEventListener("click", () => {
        this.toggleHighContrast();
      });
      document.getElementById("btn-speak-summary")?.addEventListener("click", () => {
        this.speakSystemSummary();
      });
      document.getElementById("btn-speak-sector")?.addEventListener("click", () => {
        this.readCurrentSectorAll();
      });
    }

    bindKeyboardShortcuts() {
      document.addEventListener("keydown", (e) => {
        if (e.key === "Escape") {
          const openModal = document.querySelector(".modal.show");
          if (!openModal) {
            this.stopSpeech();
          }
          return;
        }

        if (!e.altKey || e.ctrlKey || e.metaKey) return;
        const k = String(e.key || "").toLowerCase();

        const sectorMap = {
          "1": "avisos",
          "2": "salas",
          "3": "aniversariantes",
          "4": "midias",
          "5": "operacoes",
          "6": "all",
        };

        if (sectorMap[k]) {
          e.preventDefault();
          this.blockCursor = -1;
          const btn = document.querySelector(`[data-sector-target="${sectorMap[k]}"]`);
          if (btn) btn.click();
          return;
        }

        if (k === "v") {
          e.preventDefault();
          this.toggleVoiceGuide();
        } else if (k === "c") {
          e.preventDefault();
          this.toggleHighContrast();
        } else if (k === "s") {
          e.preventDefault();
          this.speakSystemSummary();
        } else if (k === "l") {
          e.preventDefault();
          this.readCurrentSectorAll();
        } else if (k === "t") {
          e.preventDefault();
          this.readCurrentTablesAndLists();
        } else if (k === "r") {
          e.preventDefault();
          if (this.lastSpoken) this.announce(this.lastSpoken, { forceSpeak: true });
        } else if (k === "p") {
          e.preventDefault();
          this.stopSpeech();
        } else if (e.key === "ArrowDown") {
          e.preventDefault();
          this.navigateReadableBlock(1);
        } else if (e.key === "ArrowUp") {
          e.preventDefault();
          this.navigateReadableBlock(-1);
        } else if (k === "=" || k === "+") {
          e.preventDefault();
          this.adjustRate(0.15);
        } else if (k === "-" || k === "_") {
          e.preventDefault();
          this.adjustRate(-0.15);
        } else if (k === "h") {
          e.preventDefault();
          const modalEl = document.getElementById("helpModal");
          if (modalEl && window.bootstrap) {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
          }
        }
      });
    }

    adjustRate(delta) {
      this.voiceRate = Math.max(0.7, Math.min(1.7, Number((this.voiceRate + delta).toFixed(2))));
      try {
        localStorage.setItem(RATE_KEY, String(this.voiceRate));
      } catch (_) {}
      this.announce(`Velocidade da voz em ${this.voiceRate.toFixed(1)} vezes.`, { forceSpeak: true });
    }

    getFieldLabel(el) {
      if (!el) return "";
      const aria = el.getAttribute("aria-label");
      if (aria) return aria.trim();

      const labelledBy = el.getAttribute("aria-labelledby");
      if (labelledBy) {
        const ref = document.getElementById(labelledBy);
        if (ref) return ref.textContent.replace(/\s+/g, " ").trim();
      }

      if (el.id) {
        const lbl = document.querySelector(`label[for="${CSS.escape(el.id)}"]`);
        if (lbl) return lbl.textContent.replace(/\s+/g, " ").trim();
      }

      const wrappingLabel = el.closest("label");
      if (wrappingLabel) return wrappingLabel.textContent.replace(/\s+/g, " ").trim();

      const formCheck = el.closest(".form-check");
      if (formCheck) {
        const fcLabel = formCheck.querySelector("label");
        if (fcLabel) return fcLabel.textContent.replace(/\s+/g, " ").trim();
      }

      const ig = el.closest(".input-group");
      if (ig) {
        const igText = ig.querySelector(".input-group-text");
        if (igText && igText.textContent.trim().length > 1) {
          return igText.textContent.replace(/\s+/g, " ").trim();
        }
      }

      if (el.getAttribute("placeholder")) return el.getAttribute("placeholder").trim();
      if (el.getAttribute("title")) return el.getAttribute("title").trim();
      return el.textContent.replace(/\s+/g, " ").trim();
    }

    describeFocusedElement(el) {
      if (!el || el === document.body || el.classList.contains("skip-link")) {
        if (el && el.classList.contains("skip-link")) {
          return "Atalho: " + el.textContent.trim() + ". Pressione Enter para pular o menu.";
        }
        return "";
      }

      const tag = el.tagName;
      const label = this.getFieldLabel(el);

      if (el.getAttribute("role") === "tab") {
        const selected = el.getAttribute("aria-selected") === "true";
        return `Aba ${label}. ${selected ? "Selecionada no momento." : "Pressione Enter para abrir."}`;
      }

      if (tag === "A") {
        return `Link: ${label}.`;
      }

      if (tag === "BUTTON" || el.getAttribute("role") === "button") {
        const pressed = el.getAttribute("aria-pressed");
        const stateTxt = pressed === "true" ? " Ativado." : pressed === "false" ? " Desativado." : "";
        return `Botão: ${label}.${stateTxt}`;
      }

      if (tag === "SELECT") {
        const opt = el.options?.[el.selectedIndex];
        const optText = opt ? opt.textContent.trim() : "";
        return `Lista de seleção: ${label}. Selecionado: ${optText || "nenhum"}. Use setas para escolher.`;
      }

      if (tag === "TEXTAREA") {
        const val = el.value.trim();
        const req = el.required ? " Obrigatório." : "";
        return `Área de texto: ${label}.${req} ${val ? "Conteúdo atual: " + val.slice(0, 120) : "Campo vazio."}`;
      }

      if (tag === "INPUT") {
        const type = (el.type || "text").toLowerCase();
        if (type === "checkbox" || type === "radio") {
          return `Caixa de seleção: ${label}. ${el.checked ? "Marcado." : "Desmarcado."} Pressione Espaço para alterar.`;
        }
        if (type === "file") {
          const filesCount = el.files ? el.files.length : 0;
          return `Selecionar arquivo: ${label}. ${filesCount > 0 ? filesCount + " arquivo selecionado." : "Nenhum arquivo selecionado."}`;
        }
        if (type === "password") {
          return `Campo de senha: ${label}. ${el.value ? "Senha preenchida." : "Campo vazio."}`;
        }
        const typeNames = {
          text: "Campo de texto",
          number: "Campo numérico",
          date: "Campo de data",
          time: "Campo de horário",
          "datetime-local": "Campo de data e hora",
          url: "Campo de endereço web",
        };
        const req = el.required ? " Obrigatório." : "";
        const val = el.value ? `Valor atual: ${el.value}.` : "Campo vazio.";
        return `${typeNames[type] || "Campo"}: ${label}.${req} ${val}`;
      }

      if (el.matches("h1,h2,h3,h4,h5,h6")) {
        return `Título: ${el.textContent.replace(/\s+/g, " ").trim()}`;
      }

      return label;
    }

    bindFocusAndInputReaders() {
      document.addEventListener("focusin", (e) => {
        if (!this.voiceEnabled) return;
        const target = e.target;
        if (!target || target.closest("#a11y-voice-caption")) return;
        const desc = this.describeFocusedElement(target);
        if (desc) {
          this.announce(desc, { speak: true, clearQueue: true });
        }
      });

      document.addEventListener("change", (e) => {
        if (!this.voiceEnabled) return;
        const el = e.target;
        if (!el) return;
        if (el.tagName === "SELECT") {
          const opt = el.options?.[el.selectedIndex];
          this.announce(`Selecionado: ${opt ? opt.textContent.trim() : ""}`, { speak: true, clearQueue: true });
        } else if (el.tagName === "INPUT" && (el.type === "checkbox" || el.type === "radio")) {
          const lbl = this.getFieldLabel(el);
          this.announce(`${lbl}: ${el.checked ? "marcado" : "desmarcado"}.`, { speak: true, clearQueue: true });
        } else if (el.tagName === "INPUT" && el.type === "file" && el.files?.length) {
          const names = Array.from(el.files).map((f) => f.name).join(", ");
          this.announce(`Arquivo selecionado: ${names}`, { speak: true, clearQueue: true });
        }
      });
    }

    bindModalFocusHandlers() {
      document.addEventListener("show.bs.modal", () => {
        this.lastFocusedBeforeModal = document.activeElement;
      });
      document.addEventListener("shown.bs.modal", (e) => {
        const modal = e.target;
        const title = modal.querySelector(".modal-title")?.textContent?.trim() || "Janela aberta";
        const bodyText = modal.querySelector(".modal-body")?.innerText?.replace(/\s+/g, " ").trim().slice(0, 260) || "";
        const firstFocus = modal.querySelector("input:not([type=hidden]), textarea, select, button:not(.btn-close)");
        if (firstFocus) firstFocus.focus();
        this.announce(`${title}. ${bodyText}`, { speak: true });
      });
      document.addEventListener("hidden.bs.modal", () => {
        if (this.lastFocusedBeforeModal && typeof this.lastFocusedBeforeModal.focus === "function") {
          this.lastFocusedBeforeModal.focus();
        }
        this.lastFocusedBeforeModal = null;
      });
    }

    getReadableBlocks() {
      const scope = document.getElementById("main-panel") || document.body;
      const selectors = [
        ".sector-panel:not(.is-hidden) .industrial-section-title",
        ".sector-panel:not(.is-hidden) .sector-guide-box",
        ".sector-panel:not(.is-hidden) .alert:not(.d-none)",
        ".sector-panel:not(.is-hidden) .tv-device-card",
        ".sector-panel:not(.is-hidden) .cipa-admin-counter",
        ".sector-panel:not(.is-hidden) .notice-admin-item",
        ".sector-panel:not(.is-hidden) tbody tr",
        ".sector-panel:not(.is-hidden) .media-item",
        ".sector-panel:not(.is-hidden) #admin-drops-card .border",
        ".sector-panel:not(.is-hidden) #musicas-lista > div",
        ".access-card",
      ];
      const all = Array.from(scope.querySelectorAll(selectors.join(",")));
      return all.filter((el) => el.offsetParent !== null && el.innerText.trim().length > 0);
    }

    navigateReadableBlock(step) {
      const blocks = this.getReadableBlocks();
      if (!blocks.length) {
        this.announce("Nenhum bloco de conteúdo visível neste setor.", { forceSpeak: true });
        return;
      }
      blocks.forEach((b) => b.classList.remove("a11y-reading-focus"));
      this.blockCursor = (this.blockCursor + step + blocks.length) % blocks.length;
      const cur = blocks[this.blockCursor];
      cur.classList.add("a11y-reading-focus");
      cur.setAttribute("tabindex", "-1");
      cur.scrollIntoView({ behavior: "smooth", block: "center" });
      const text = cur.innerText.replace(/\s+/g, " ").trim();
      this.announce(`Item ${this.blockCursor + 1} de ${blocks.length}: ${text}`, { forceSpeak: true, clearQueue: true });
    }

    readCurrentSectorAll() {
      const blocks = this.getReadableBlocks();
      if (!blocks.length) {
        this.announce("Não há itens visíveis para ler neste setor.", { forceSpeak: true });
        return;
      }
      const chunks = blocks.map((b) => b.innerText.replace(/\s+/g, " ").trim()).filter(Boolean);
      this.speakQueueChunks(chunks);
    }

    readCurrentTablesAndLists() {
      const scope = document.getElementById("main-panel") || document.body;
      const listSelectors = [
        ".sector-panel:not(.is-hidden) .tv-device-card",
        ".sector-panel:not(.is-hidden) .notice-admin-item",
        ".sector-panel:not(.is-hidden) tbody tr",
        ".sector-panel:not(.is-hidden) .media-item",
        ".sector-panel:not(.is-hidden) #musicas-lista > div",
      ];
      const nodes = Array.from(scope.querySelectorAll(listSelectors.join(","))).filter(
        (el) => el.offsetParent !== null && el.innerText.trim().length > 0,
      );
      if (!nodes.length) {
        this.announce("As listas e tabelas deste setor estão vazias no momento.", { forceSpeak: true });
        return;
      }
      const chunks = [`Total de ${nodes.length} registros encontrados.`].concat(
        nodes.map((n, idx) => `Item ${idx + 1}: ${n.innerText.replace(/\s+/g, " ").trim()}`),
      );
      this.speakQueueChunks(chunks);
    }

    speakQueueChunks(chunks) {
      if (!chunks.length) return;
      this.stopSpeech();
      this.speechQueue = chunks.slice();
      this.isSpeakingQueue = true;

      const box = document.getElementById("a11y-voice-caption");
      if (box) box.dataset.forceShow = "1";

      const next = () => {
        if (!this.isSpeakingQueue || this.speechQueue.length === 0) {
          this.isSpeakingQueue = false;
          return;
        }
        const chunk = this.speechQueue.shift();
        this.showCaption(chunk);
        this.lastSpoken = chunk;

        const region = document.getElementById("a11y-announcer");
        if (region) region.textContent = chunk;

        if (!("speechSynthesis" in window)) {
          this.isSpeakingQueue = false;
          return;
        }
        try {
          const utter = this.createUtterance(chunk);
          utter.onend = () => next();
          utter.onerror = () => { this.isSpeakingQueue = false; };
          window.speechSynthesis.speak(utter);
        } catch (_) {
          this.isSpeakingQueue = false;
        }
      };
      next();
    }

    toggleVoiceGuide() {
      this.voiceEnabled = !this.voiceEnabled;
      try {
        localStorage.setItem(VOICE_KEY, this.voiceEnabled ? "1" : "0");
      } catch (_) {}
      this.syncToggleButtons();

      if (this.voiceEnabled) {
        this.announce(
          "Guia por voz total ativado. Tudo que você focar com Tab será lido. Use Alt+L para ler o setor inteiro, Alt+T para ler as listas, Alt+Setas para ler bloco a bloco, Alt+1 a 6 para trocar de setor, e Esc para calar a voz.",
          { speak: true, forceSpeak: true, clearQueue: true },
        );
      } else {
        this.stopSpeech();
        this.announce("Guia por voz desativado.", { speak: false });
      }
    }

    toggleHighContrast() {
      this.highContrast = !this.highContrast;
      document.body.classList.toggle("high-contrast", this.highContrast);
      try {
        localStorage.setItem(CONTRAST_KEY, this.highContrast ? "1" : "0");
      } catch (_) {}
      this.syncToggleButtons();
      this.announce(
        this.highContrast ? "Modo alto contraste ativado." : "Modo alto contraste desativado.",
        { speak: true, forceSpeak: true },
      );
    }

    stopSpeech() {
      this.speechQueue = [];
      this.isSpeakingQueue = false;
      try {
        if ("speechSynthesis" in window) {
          window.speechSynthesis.cancel();
        }
      } catch (_) {}
    }

    createUtterance(text) {
      const utter = new SpeechSynthesisUtterance(String(text));
      utter.lang = "pt-BR";
      utter.rate = this.voiceRate;
      utter.pitch = 1.0;
      try {
        const voices = window.speechSynthesis.getVoices ? window.speechSynthesis.getVoices() : [];
        const ptVoice =
          voices.find((v) => /pt[-_]BR/i.test(v.lang)) ||
          voices.find((v) => /^pt/i.test(v.lang));
        if (ptVoice) utter.voice = ptVoice;
      } catch (_) {}
      return utter;
    }

    speakText(text, clearQueue = true) {
      if (!text) return;
      this.showCaption(text);
      if (!("speechSynthesis" in window)) return;
      const now = Date.now();
      if (text === this.lastSpoken && now - this.lastSpokenAt < 600) return;
      this.lastSpoken = text;
      this.lastSpokenAt = now;

      try {
        if (clearQueue) {
          this.speechQueue = [];
          this.isSpeakingQueue = false;
          window.speechSynthesis.cancel();
        }
        window.speechSynthesis.speak(this.createUtterance(text));
      } catch (_) {}
    }

    announce(message, opts = {}) {
      if (!message) return;
      const clean = String(message).replace(/\s+/g, " ").trim();
      const elId = opts.urgent ? "a11y-announcer-urgent" : "a11y-announcer";
      const region = document.getElementById(elId);
      if (region) {
        region.textContent = "";
        setTimeout(() => {
          region.textContent = clean;
        }, 25);
      }
      if (opts.forceSpeak) {
        const box = document.getElementById("a11y-voice-caption");
        if (box) box.dataset.forceShow = "1";
      }
      if ((this.voiceEnabled && opts.speak !== false) || opts.forceSpeak) {
        this.speakText(clean, opts.clearQueue !== false);
      }
    }

    speakSystemSummary() {
      const avisos = document.getElementById("totalAvisosAtivos")?.textContent?.trim() || "0";
      const tvs = document.getElementById("totalTvsOnline")?.textContent?.trim() || "0";
      const itens = document.getElementById("totalItems")?.textContent?.trim() || "0";
      const cipa = document.getElementById("cipa-dias-preview")?.textContent?.trim() || "0";
      const tvNames = Array.from(document.querySelectorAll("#tv-devices-list .tv-device-card"))
        .map((c) => c.innerText.replace(/\s+/g, " ").trim())
        .join(". ");
      const summary = `Resumo do painel SENAI: ${tvs} TV online agora. ${avisos} avisos ativos no ar. ${itens} mídias na galeria. CIPA com ${cipa} dias sem acidentes. ${tvNames ? "Dispositivos: " + tvNames : ""}`;
      this.announce(summary, { forceSpeak: true, clearQueue: true });
    }

    decorateIconsAndForms(scope = document) {
      if (!scope || !scope.querySelectorAll) return;
      scope.querySelectorAll("i.fas, i.far, i.fab").forEach((icon) => {
        if (!icon.hasAttribute("aria-hidden")) {
          icon.setAttribute("aria-hidden", "true");
        }
      });

      scope.querySelectorAll("table").forEach((tbl) => {
        tbl.querySelectorAll("thead th").forEach((th) => {
          if (!th.hasAttribute("scope")) th.setAttribute("scope", "col");
        });
      });

      // Garante que todo input/select/textarea dentro de um bloco com <label> fique ligado ao label
      scope.querySelectorAll("input, select, textarea").forEach((field) => {
        if (field.type === "hidden") return;
        if (field.getAttribute("aria-label")) return;
        if (field.id && document.querySelector(`label[for="${CSS.escape(field.id)}"]`)) return;

        const container = field.closest(".col-md-1,.col-md-2,.col-md-3,.col-md-4,.col-md-5,.col-md-6,.col-md-7,.col-md-8,.col-md-9,.col-md-10,.col-md-12,.col-12,.mb-3,.form-check");
        const lbl = container ? container.querySelector("label") : null;
        if (lbl) {
          if (!field.id) {
            field.id = "a11y_field_" + Math.random().toString(36).slice(2, 8);
          }
          if (!lbl.getAttribute("for")) {
            lbl.setAttribute("for", field.id);
          }
        } else if (field.placeholder) {
          field.setAttribute("aria-label", field.placeholder);
        }
      });
    }
  }

  document.addEventListener("DOMContentLoaded", () => {
    window.SenaiA11y = new SenaiA11yManager();
  });
})();
