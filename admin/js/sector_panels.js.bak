/**
 * AdminFeaturesManager
 * Controla:
 *  1) Central de Avisos Programados (com prazo inicial e final) + Alertas Defesa Civil / INMET
 *  2) Mapa de Salas / Instrutores (Lista + Gerador de Arte PNG 1920x1080 + Upload)
 *  3) Aniversariantes do Mês (Cadastro com Foto/GIF + Frases de Alunos/Funcionários + Arte PNG)
 */
class AdminFeaturesManager {
  constructor() {
    this.avisos = [];
    this.salas = [];
    this.salasConfig = {
      modo: "lista",
      titulo_painel: "MAPA DE SALAS E LABORATÓRIOS",
      imagem_arquivo: null,
      display_time: 14,
    };
    this.aniversariantes = [];
    this.anivConfig = {
      titulo: "ANIVERSARIANTES DO MÊS",
      display_time: 12,
    };
    this.mesAtual = new Date().getMonth() + 1;
    this.diaAtual = new Date().getDate();

    this.init();
  }

  apiUrl(relPath) {
    if (typeof window.getLocalUrl === "function") {
      return window.getLocalUrl(relPath);
    }
    return `../${relPath}`;
  }

  escapeHtml(text) {
    const div = document.createElement("div");
    div.textContent = text ?? "";
    return div.innerHTML;
  }

  setDefaultNoticeDates() {
    const startEl = document.getElementById("aviso-inicio");
    const endEl = document.getElementById("aviso-fim");
    if (!startEl || !endEl) return;

    const toLocalInput = (d) => {
      const pad = (n) => String(n).padStart(2, "0");
      return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
    };

    const now = new Date();
    const endToday = new Date(now);
    endToday.setHours(22, 45, 0, 0);
    if (endToday <= now) {
      endToday.setDate(endToday.getDate() + 1);
    }

    if (!startEl.value) startEl.value = toLocalInput(now);
    if (!endEl.value) endEl.value = toLocalInput(endToday);
  }

  init() {
    this.setDefaultNoticeDates();
    this.bindEvents();
    this.loadAvisos();
    this.loadSalas();
    this.loadAniversariantes();
    this.eventos = [];
    this.intervalosList = [];
    this.loadOperacoes();
    setInterval(() => this.loadOperacoes(true), 25000);
  }

  bindEvents() {
    // --- AVISOS & DEFESA CIVIL ---
    const avisoForm = document.getElementById("aviso-form");
    if (avisoForm) {
      avisoForm.addEventListener("submit", (e) => {
        e.preventDefault();
        this.saveAviso();
      });
    }

    const btnSaveDc = document.getElementById("btn-save-dc");
    if (btnSaveDc) {
      btnSaveDc.addEventListener("click", () => this.saveDefesaCivilConfig());
    }

    const btnRefreshDc = document.getElementById("btn-refresh-dc");
    if (btnRefreshDc) {
      btnRefreshDc.addEventListener("click", () => this.loadAvisos(true));
    }

    // --- SALAS ---
    const salaForm = document.getElementById("sala-form");
    if (salaForm) {
      salaForm.addEventListener("submit", (e) => {
        e.preventDefault();
        this.saveSala();
      });
    }

    const btnSaveSalasConfig = document.getElementById("btn-save-salas-config");
    if (btnSaveSalasConfig) {
      btnSaveSalasConfig.addEventListener("click", () =>
        this.saveSalasConfig(),
      );
    }

    const btnUploadSalaImg = document.getElementById("btn-upload-sala-img");
    if (btnUploadSalaImg) {
      btnUploadSalaImg.addEventListener("click", () =>
        this.uploadSalaImageFile(),
      );
    }

    const btnRemoveSalaImg = document.getElementById("btn-remove-sala-img");
    if (btnRemoveSalaImg) {
      btnRemoveSalaImg.addEventListener("click", () => this.deleteSalaImage());
    }

    const btnGerarArte = document.getElementById("btn-gerar-arte-salas");
    if (btnGerarArte) {
      btnGerarArte.addEventListener("click", () =>
        this.renderPosterCanvas(true),
      );
    }

    const btnPublicarArte = document.getElementById("btn-publicar-arte-salas");
    if (btnPublicarArte) {
      btnPublicarArte.addEventListener("click", () =>
        this.publishGeneratedPoster(),
      );
    }

    const btnBaixarArte = document.getElementById("btn-baixar-arte-salas");
    if (btnBaixarArte) {
      btnBaixarArte.addEventListener("click", () =>
        this.downloadGeneratedPoster(),
      );
    }

    // --- ANIVERSARIANTES ---
    const anivForm = document.getElementById("aniv-form");
    if (anivForm) {
      anivForm.addEventListener("submit", (e) => {
        e.preventDefault();
        this.saveAniversariante();
      });
    }

    const anivMesSelect = document.getElementById("aniv-mes");
    const anivFiltroMes = document.getElementById("aniv-filtro-mes");
    if (anivMesSelect) anivMesSelect.value = String(this.mesAtual);
    if (anivFiltroMes) {
      anivFiltroMes.value = String(this.mesAtual);
      anivFiltroMes.addEventListener("change", () =>
        this.loadAniversariantes(),
      );
    }

    const btnSaveAnivConfig = document.getElementById("btn-save-aniv-config");
    if (btnSaveAnivConfig) {
      btnSaveAnivConfig.addEventListener("click", () => this.saveAnivConfig());
    }

    const btnAnivLimpar = document.getElementById("btn-aniv-limpar");
    if (btnAnivLimpar) {
      btnAnivLimpar.addEventListener("click", () => this.resetAnivForm());
    }

    const btnGerarArteAniv = document.getElementById("btn-gerar-arte-aniv");
    if (btnGerarArteAniv) {
      btnGerarArteAniv.addEventListener("click", () =>
        this.renderAniversariantesPoster(true),
      );
    }

    const btnBaixarArteAniv = document.getElementById("btn-baixar-arte-aniv");
    if (btnBaixarArteAniv) {
      btnBaixarArteAniv.addEventListener("click", () =>
        this.downloadAniversariantesPoster(),
      );
    }

    this.intranetParsedItems = [];
    this.setupIntranetBookmarkletAndBridge();

    const btnParseIntranet = document.getElementById("btn-parse-intranet");
    if (btnParseIntranet) {
      btnParseIntranet.addEventListener("click", () =>
        this.parseIntranetBirthdays(),
      );
    }

    const filterModeSelect = document.getElementById("intranet-filter-mode");
    if (filterModeSelect) {
      filterModeSelect.addEventListener("change", () => {
        if (
          (document.getElementById("intranet-raw-input")?.value || "").trim()
        ) {
          this.parseIntranetBirthdays();
        }
      });
    }

    const rawInputEl = document.getElementById("intranet-raw-input");
    if (rawInputEl) {
      rawInputEl.addEventListener("paste", () => {
        setTimeout(() => this.parseIntranetBirthdays(), 60);
      });
    }

    const btnConfirmImport = document.getElementById(
      "btn-confirm-intranet-import",
    );
    if (btnConfirmImport) {
      btnConfirmImport.addEventListener("click", () =>
        this.importIntranetBirthdays(),
      );
    }

    const btnCopyScript = document.getElementById("btn-copy-intranet-script");
    if (btnCopyScript) {
      btnCopyScript.addEventListener("click", () =>
        this.copyIntranetExtractorScript(),
      );
    }

    const fileInputIntranet = document.getElementById("intranet-file-input");
    if (fileInputIntranet) {
      fileInputIntranet.addEventListener("change", (e) => {
        const file = e.target.files?.[0];
        if (!file) return;
        const reader = new FileReader();
        reader.onload = () => {
          const area = document.getElementById("intranet-raw-input");
          if (area) area.value = String(reader.result || "");
          this.parseIntranetBirthdays();
        };
        reader.readAsText(file, "UTF-8");
        e.target.value = "";
      });
    }

    const selectAllIntranet = document.getElementById("intranet-select-all");
    if (selectAllIntranet) {
      selectAllIntranet.addEventListener("change", (e) => {
        const checked = !!e.target.checked;
        document.querySelectorAll(".intranet-row-check").forEach((cb) => {
          cb.checked = checked;
        });
      });
    }

    // --- OPERAÇÕES: TVs, CIPA, EVENTOS & INTERVALOS ---
    const ufForm = document.getElementById("unidade-fechada-form");
    if (ufForm) {
      ufForm.addEventListener("submit", (e) => {
        e.preventDefault();
        this.saveUnidadeFechada();
      });
    }

    const btnRefreshDevices = document.getElementById("btn-refresh-devices");
    if (btnRefreshDevices) {
      btnRefreshDevices.addEventListener("click", () => this.loadOperacoes(false));
    }

    const cipaForm = document.getElementById("cipa-form");
    if (cipaForm) {
      cipaForm.addEventListener("submit", (e) => {
        e.preventDefault();
        this.saveCipa();
      });
    }

    const btnCipaReset = document.getElementById("btn-cipa-reset");
    if (btnCipaReset) {
      btnCipaReset.addEventListener("click", () => this.resetCipaToday());
    }

    const eventoForm = document.getElementById("evento-form");
    if (eventoForm) {
      eventoForm.addEventListener("submit", (e) => {
        e.preventDefault();
        this.saveEvento();
      });
    }

    const btnEventoLimpar = document.getElementById("btn-evento-limpar");
    if (btnEventoLimpar) {
      btnEventoLimpar.addEventListener("click", () => this.resetEventoForm());
    }

    const btnAddInt = document.getElementById("btn-add-intervalo");
    if (btnAddInt) {
      btnAddInt.addEventListener("click", () => this.addIntervaloRow());
    }

    const intForm = document.getElementById("intervalos-form");
    if (intForm) {
      intForm.addEventListener("submit", (e) => {
        e.preventDefault();
        this.saveIntervalos();
      });
    }
  }

  showToast(elementId, message, type = "success") {
    const el = document.getElementById(elementId);
    if (el) {
      el.className = `alert alert-${type} py-2 px-3 small fw-semibold mb-3`;
      el.textContent = message;
      el.classList.remove("d-none");
      setTimeout(() => el.classList.add("d-none"), 5000);
    }
    if (window.SenaiA11y) {
      window.SenaiA11y.announce(message, { urgent: type === "danger", speak: true });
    }
  }

  // =========================================================================
  // MÓDULO 1: AVISOS PROGRAMADOS + DEFESA CIVIL / INMET
  // =========================================================================
  async loadAvisos(refreshDc = false) {
    try {
      const url = this.apiUrl(
        `backend/api/admin/avisos.php${refreshDc ? "?refresh_dc=1" : ""}`,
      );
      const res = await fetch(url, { cache: "no-store" });
      const json = await res.json();
      if (json.success) {
        this.avisos = json.data || [];
        this.renderAvisos();
        window.SenaiA11y?.decorateIconsAndForms();

        const dcCfg = json.defesa_civil_config || {};
        const dcAlerts = json.defesa_civil_ativos || [];

        const ativoEl = document.getElementById("dc-ativo");
        const cidadeEl = document.getElementById("dc-cidade");
        const ibgeEl = document.getElementById("dc-ibge");
        const tempoEl = document.getElementById("dc-tempo");
        const tickerEl = document.getElementById("dc-ticker");

        if (ativoEl) ativoEl.checked = dcCfg.ativo !== false;
        if (cidadeEl && dcCfg.cidade) cidadeEl.value = dcCfg.cidade;
        if (ibgeEl && dcCfg.ibge) ibgeEl.value = dcCfg.ibge;
        if (tempoEl && dcCfg.display_time) tempoEl.value = dcCfg.display_time;
        if (tickerEl) tickerEl.checked = dcCfg.exibir_ticker !== false;
        const travarEl = document.getElementById("dc-travar");
        if (travarEl) travarEl.checked = dcCfg.travar_alerta_severo !== false;

        this.renderDefesaCivilAlerts(dcAlerts, dcCfg);

        const badge = document.getElementById("totalAvisosAtivos");
        if (badge) {
          badge.textContent =
            this.avisos.filter((a) => a.estado === "ativo").length +
            dcAlerts.length;
        }

        if (refreshDc) {
          this.showToast(
            "aviso-feedback",
            dcAlerts.length > 0
              ? `Consulta INMET concluída: ${dcAlerts.length} alerta(s) ativo(s) para ${dcCfg.cidade || "Uberaba"}!`
              : `Consulta INMET concluída: nenhum alerta ativo para ${dcCfg.cidade || "Uberaba"} no momento.`,
            dcAlerts.length > 0 ? "warning" : "info",
          );
        }
      }
    } catch (err) {
      console.error("Erro ao carregar avisos:", err);
    }
  }

  async saveDefesaCivilConfig() {
    const payload = {
      action: "save_defesa_civil",
      ativo: document.getElementById("dc-ativo")?.checked ? 1 : 0,
      cidade: document.getElementById("dc-cidade")?.value.trim() || "Uberaba",
      ibge: document.getElementById("dc-ibge")?.value.trim() || "3170107",
      display_time: Number(document.getElementById("dc-tempo")?.value || 14),
      exibir_ticker: document.getElementById("dc-ticker")?.checked ? 1 : 0,
      travar_alerta_severo: document.getElementById("dc-travar")?.checked ? 1 : 0,
    };

    try {
      const res = await fetch(this.apiUrl("backend/api/admin/avisos.php"), {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(payload),
      });
      const json = await res.json();
      if (json.success) {
        this.showToast("aviso-feedback", json.message, "success");
        await this.loadAvisos(false);
      } else {
        this.showToast(
          "aviso-feedback",
          json.message || "Erro ao salvar configuração.",
          "danger",
        );
      }
    } catch (err) {
      this.showToast(
        "aviso-feedback",
        "Falha ao salvar configuração da Defesa Civil.",
        "danger",
      );
    }
  }

  renderDefesaCivilAlerts(alerts, cfg) {
    const box = document.getElementById("dc-ativos-box");
    if (!box) return;

    if (!cfg || cfg.ativo === false) {
      box.innerHTML = `<div class="text-muted"><i class="fas fa-pause-circle me-1"></i>Monitoramento automático pausado.</div>`;
      return;
    }

    if (!alerts || alerts.length === 0) {
      box.innerHTML = `<div class="text-success fw-semibold"><i class="fas fa-check-circle me-1"></i>Sem alertas severos da Defesa Civil/INMET vigentes para ${this.escapeHtml(cfg.cidade || "Uberaba")} (IBGE ${this.escapeHtml(cfg.ibge || "3170107")}).</div>`;
      return;
    }

    box.innerHTML = alerts
      .map(
        (a) => `
      <div class="notice-admin-item priority-${this.escapeHtml(a.prioridade)} mt-2">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
          <span class="badge bg-danger">DEFESA CIVIL / INMET</span>
          <span class="badge bg-dark">${this.escapeHtml(a.severidade || "")}</span>
          <strong class="text-dark">${this.escapeHtml(a.titulo)}</strong>
        </div>
        <div class="text-dark small mb-1">${this.escapeHtml(a.mensagem)}</div>
        <div class="text-muted font-monospace" style="font-size:0.75rem;">
          Vigência: ${this.escapeHtml(a.inicio_em)} até ${this.escapeHtml(a.fim_em)}
        </div>
      </div>
    `,
      )
      .join("");
  }

  async saveAviso() {
    const payload = {
      action: "save",
      titulo:
        document.getElementById("aviso-titulo")?.value.trim() ||
        "COMUNICADO IMPORTANTE",
      prioridade:
        document.getElementById("aviso-prioridade")?.value || "warning",
      display_time: Number(document.getElementById("aviso-tempo")?.value || 12),
      exibir_ticker: document.getElementById("aviso-ticker")?.checked ? 1 : 0,
      fixar_tela: document.getElementById("aviso-fixar")?.checked ? 1 : 0,
      mensagem: document.getElementById("aviso-mensagem")?.value.trim() || "",
      inicio_em: document.getElementById("aviso-inicio")?.value || "",
      fim_em: document.getElementById("aviso-fim")?.value || "",
    };

    try {
      const res = await fetch(this.apiUrl("backend/api/admin/avisos.php"), {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(payload),
      });
      const json = await res.json();
      if (json.success) {
        this.showToast("aviso-feedback", json.message, "success");
        document.getElementById("aviso-mensagem").value = "";
        await this.loadAvisos();
        if (window.mediaManagerInstance) {
          window.mediaManagerInstance.updateUploadedList();
        }
      } else {
        this.showToast(
          "aviso-feedback",
          json.message || "Erro ao salvar aviso.",
          "danger",
        );
      }
    } catch (err) {
      this.showToast(
        "aviso-feedback",
        "Falha de comunicação ao salvar aviso.",
        "danger",
      );
    }
  }

  async toggleAviso(id) {
    await fetch(this.apiUrl("backend/api/admin/avisos.php"), {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ action: "toggle", id }),
    });
    await this.loadAvisos();
  }

  async toggleFixarAviso(id) {
    await fetch(this.apiUrl("backend/api/admin/avisos.php"), {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ action: "toggle_fixar", id }),
    });
    await this.loadAvisos();
  }

  async deleteAviso(id) {
    if (!confirm("Remover este aviso permanentemente?")) return;
    await fetch(this.apiUrl("backend/api/admin/avisos.php"), {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ action: "delete", id }),
    });
    await this.loadAvisos();
  }

  renderAvisos() {
    const container = document.getElementById("avisos-lista");
    if (!container) return;

    if (!this.avisos.length) {
      container.innerHTML = `<div class="text-center text-muted py-4 small border rounded bg-light">Nenhum aviso programado cadastrado.</div>`;
      return;
    }

    const estadoBadge = {
      ativo:
        '<span class="badge bg-success"><i class="fas fa-broadcast-tower me-1"></i>NO AR AGORA</span>',
      agendado:
        '<span class="badge bg-info text-dark"><i class="fas fa-clock me-1"></i>AGENDADO</span>',
      expirado:
        '<span class="badge bg-secondary"><i class="fas fa-history me-1"></i>EXPIRADO</span>',
      pausado:
        '<span class="badge bg-dark"><i class="fas fa-pause me-1"></i>PAUSADO</span>',
    };

    const fmtDate = (str) => {
      if (!str) return "";
      const [d, t] = str.split(" ");
      const [y, m, day] = d.split("-");
      return `${day}/${m}/${y} ${t ? t.slice(0, 5) : ""}`;
    };

    container.innerHTML = this.avisos
      .map(
        (a) => `
      <div class="notice-admin-item priority-${this.escapeHtml(a.prioridade)} ${a.estado === "expirado" ? "is-expired" : ""}">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
          <div class="d-flex flex-wrap align-items-center gap-2">
            ${estadoBadge[a.estado] || ""}
            <span class="badge bg-dark text-uppercase">${this.escapeHtml(a.titulo)}</span>
            ${Number(a.exibir_ticker) ? '<span class="badge bg-warning text-dark">Letreiro + Slide</span>' : '<span class="badge bg-secondary">Somente Slide</span>'}
            ${Number(a.fixar_tela) ? '<span class="badge bg-danger"><i class="fas fa-thumbtack me-1"></i>TRAVADO NA TELA</span>' : ""}
          </div>
          <div class="d-flex gap-1">
            <button class="btn btn-sm ${Number(a.fixar_tela) ? "btn-danger" : "btn-outline-danger"}" onclick="window.adminFeatures.toggleFixarAviso(${a.id})" title="Fixar/Desafixar na TV" aria-label="${Number(a.fixar_tela) ? "Desafixar" : "Fixar"} aviso ${this.escapeHtml(a.titulo)} na tela da TV" aria-pressed="${Number(a.fixar_tela) ? "true" : "false"}">
              <i class="fas fa-thumbtack" aria-hidden="true"></i>
            </button>
            <button class="btn btn-sm btn-outline-secondary" onclick="window.adminFeatures.toggleAviso(${a.id})" title="Pausar/Ativar" aria-label="${Number(a.ativo) ? "Pausar" : "Ativar"} aviso ${this.escapeHtml(a.titulo)}">
              <i class="fas ${Number(a.ativo) ? "fa-pause" : "fa-play"}" aria-hidden="true"></i>
            </button>
            <button class="btn btn-sm btn-outline-danger" onclick="window.adminFeatures.deleteAviso(${a.id})" title="Excluir" aria-label="Excluir aviso ${this.escapeHtml(a.titulo)}">
              <i class="fas fa-trash" aria-hidden="true"></i>
            </button>
          </div>
        </div>
        <p class="fw-bold text-dark mb-2" style="font-size: 0.98rem;">${this.escapeHtml(a.mensagem)}</p>
        <div class="small text-muted font-monospace d-flex flex-wrap gap-3">
          <span><i class="far fa-calendar-check me-1 text-success"></i>Início: ${fmtDate(a.inicio_em)}</span>
          <span><i class="far fa-calendar-times me-1 text-danger"></i>Fim: ${fmtDate(a.fim_em)}</span>
          <span><i class="fas fa-stopwatch me-1"></i>${a.display_time}s</span>
        </div>
      </div>
    `,
      )
      .join("");
  }

  // =========================================================================
  // MÓDULO 2: MAPA DE SALAS / INSTRUTORES + GERADOR DE ARTE PNG
  // =========================================================================
  async loadSalas() {
    try {
      const res = await fetch(this.apiUrl("backend/api/admin/salas.php"), {
        cache: "no-store",
      });
      const json = await res.json();
      if (json.success) {
        this.salasConfig = json.config || this.salasConfig;
        this.salas = json.salas || [];

        const modoEl = document.getElementById("salas-modo");
        const tituloEl = document.getElementById("salas-titulo-painel");
        const tempoEl = document.getElementById("salas-tempo");
        const turnoEl = document.getElementById("salas-filtrar-turno");

        if (modoEl) modoEl.value = this.salasConfig.modo || "lista";
        if (tituloEl)
          tituloEl.value =
            this.salasConfig.titulo_painel || "MAPA DE SALAS E LABORATÓRIOS";
        if (tempoEl) tempoEl.value = this.salasConfig.display_time || 14;
        if (turnoEl) turnoEl.checked = Number(this.salasConfig.filtrar_turno) === 1;

        this.renderSalasList();
        window.SenaiA11y?.decorateIconsAndForms();
        this.renderCurrentSalaImagePreview();
        this.renderPosterCanvas(false);
      }
    } catch (err) {
      console.error("Erro ao carregar salas:", err);
    }
  }

  async saveSalasConfig() {
    const payload = {
      action: "update_config",
      modo: document.getElementById("salas-modo")?.value || "lista",
      titulo_painel:
        document.getElementById("salas-titulo-painel")?.value.trim() ||
        "MAPA DE SALAS E LABORATÓRIOS",
      display_time: Number(document.getElementById("salas-tempo")?.value || 14),
      filtrar_turno: document.getElementById("salas-filtrar-turno")?.checked ? 1 : 0,
    };

    const res = await fetch(this.apiUrl("backend/api/admin/salas.php"), {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(payload),
    });
    const json = await res.json();
    this.showToast(
      "salas-feedback",
      json.message || "Configuração salva!",
      json.success ? "success" : "danger",
    );
    await this.loadSalas();
  }

  async saveSala() {
    const id = Number(document.getElementById("sala-edit-id")?.value || 0);
    const payload = {
      action: "save_sala",
      id,
      sala: document.getElementById("sala-nome")?.value.trim() || "",
      curso: document.getElementById("sala-curso")?.value.trim() || "",
      instrutor: document.getElementById("sala-instrutor")?.value.trim() || "",
      turno: document.getElementById("sala-turno")?.value || "Noite",
      status: document.getElementById("sala-status")?.value || "normal",
    };

    const res = await fetch(this.apiUrl("backend/api/admin/salas.php"), {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(payload),
    });
    const json = await res.json();
    if (json.success) {
      this.showToast("salas-feedback", json.message, "success");
      document.getElementById("sala-edit-id").value = "";
      document.getElementById("sala-nome").value = "";
      document.getElementById("sala-curso").value = "";
      document.getElementById("sala-instrutor").value = "";
      await this.loadSalas();
    } else {
      this.showToast(
        "salas-feedback",
        json.message || "Erro ao salvar sala.",
        "danger",
      );
    }
  }

  editSala(id) {
    const s = this.salas.find((item) => Number(item.id) === Number(id));
    if (!s) return;
    document.getElementById("sala-edit-id").value = s.id;
    document.getElementById("sala-nome").value = s.sala;
    document.getElementById("sala-curso").value = s.curso;
    document.getElementById("sala-instrutor").value = s.instrutor;
    document.getElementById("sala-turno").value = s.turno;
    document.getElementById("sala-status").value = s.status;
    document.getElementById("sala-nome").focus();
    window.SenaiA11y?.announce(`Editando sala ${s.sala}, curso ${s.curso}. Altere os campos e salve.`, { speak: true });
  }

  async deleteSala(id) {
    if (!confirm("Remover esta sala do mapa?")) return;
    await fetch(this.apiUrl("backend/api/admin/salas.php"), {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ action: "delete_sala", id }),
    });
    await this.loadSalas();
  }

  renderSalasList() {
    const tbody = document.getElementById("salas-table-body");
    if (!tbody) return;

    if (!this.salas.length) {
      tbody.innerHTML = `<tr><td colspan="6" class="text-center text-muted py-4">Nenhuma sala cadastrada ainda. Adicione acima ou envie uma imagem pronta.</td></tr>`;
      return;
    }

    const statusLabel = {
      normal: '<span class="badge bg-success">Em Aula</span>',
      substituicao:
        '<span class="badge bg-warning text-dark">Substituição</span>',
      alterada: '<span class="badge bg-danger">Sala Alterada</span>',
      livre: '<span class="badge bg-secondary">Disponível</span>',
    };

    tbody.innerHTML = this.salas
      .map(
        (s) => `
      <tr>
        <td><span class="room-badge-code">${this.escapeHtml(s.sala)}</span></td>
        <td class="fw-semibold">${this.escapeHtml(s.curso)}</td>
        <td>${this.escapeHtml(s.instrutor)}</td>
        <td><span class="badge bg-light text-dark border">${this.escapeHtml(s.turno)}</span></td>
        <td>${statusLabel[s.status] || ""}</td>
        <td class="text-end text-nowrap">
          <button class="btn btn-sm btn-outline-primary me-1" onclick="window.adminFeatures.editSala(${s.id})" title="Editar" aria-label="Editar sala ${this.escapeHtml(s.sala)}">
            <i class="fas fa-pen" aria-hidden="true"></i>
          </button>
          <button class="btn btn-sm btn-outline-danger" onclick="window.adminFeatures.deleteSala(${s.id})" title="Excluir" aria-label="Excluir sala ${this.escapeHtml(s.sala)}">
            <i class="fas fa-trash" aria-hidden="true"></i>
          </button>
        </td>
      </tr>
    `,
      )
      .join("");
  }

  renderCurrentSalaImagePreview() {
    const box = document.getElementById("sala-imagem-atual-box");
    const img = document.getElementById("sala-imagem-atual");
    if (!box || !img) return;

    if (this.salasConfig.imagem_arquivo && this.salasConfig.imagem_exists !== false) {
      const rel = this.salasConfig.imagem_url || `uploads/salas/${encodeURIComponent(this.salasConfig.imagem_arquivo)}`;
      img.src = this.apiUrl(`${rel}?t=${Date.now()}`);
      box.classList.remove("d-none");
    } else {
      box.classList.add("d-none");
    }
  }

  async uploadSalaImageFile() {
    const input = document.getElementById("sala-imagem-input");
    if (!input || !input.files.length) {
      return this.showToast(
        "salas-feedback",
        "Selecione uma imagem JPG, PNG ou WEBP primeiro.",
        "warning",
      );
    }

    const fd = new FormData();
    fd.append("sala_imagem", input.files[0]);
    fd.append("modo", document.getElementById("salas-modo")?.value || "imagem");

    const res = await fetch(this.apiUrl("backend/api/admin/salas.php"), {
      method: "POST",
      body: fd,
    });
    const json = await res.json();
    this.showToast(
      "salas-feedback",
      json.message || "Imagem enviada!",
      json.success ? "success" : "danger",
    );
    input.value = "";
    await this.loadSalas();
  }

  async deleteSalaImage() {
    if (!confirm("Remover a imagem atual do Mapa de Salas?")) return;
    const res = await fetch(this.apiUrl("backend/api/admin/salas.php"), {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ action: "delete_imagem" }),
    });
    const json = await res.json();
    this.showToast("salas-feedback", json.message, "info");
    await this.loadSalas();
  }

  async renderPosterCanvas(notify = false) {
    const canvas = document.getElementById("salas-poster-canvas");
    if (!canvas) return null;

    const ctx = canvas.getContext("2d");
    const W = 1920;
    const H = 1080;
    canvas.width = W;
    canvas.height = H;

    const bgGrad = ctx.createLinearGradient(0, 0, W, H);
    bgGrad.addColorStop(0, "#050d1a");
    bgGrad.addColorStop(0.55, "#081933");
    bgGrad.addColorStop(1, "#030712");
    ctx.fillStyle = bgGrad;
    ctx.fillRect(0, 0, W, H);

    ctx.strokeStyle = "rgba(0, 161, 228, 0.08)";
    ctx.lineWidth = 1;
    for (let x = 0; x <= W; x += 48) {
      ctx.beginPath();
      ctx.moveTo(x, 0);
      ctx.lineTo(x, H);
      ctx.stroke();
    }
    for (let y = 0; y <= H; y += 48) {
      ctx.beginPath();
      ctx.moveTo(0, y);
      ctx.lineTo(W, y);
      ctx.stroke();
    }

    ctx.fillStyle = "#005ca9";
    ctx.fillRect(0, 0, W, 150);
    ctx.fillStyle = "#00a1e4";
    ctx.fillRect(0, 146, W, 6);

    ctx.save();
    ctx.beginPath();
    ctx.moveTo(W - 380, 0);
    ctx.lineTo(W, 0);
    ctx.lineTo(W, 146);
    ctx.lineTo(W - 440, 146);
    ctx.closePath();
    ctx.fillStyle = "#f59e0b";
    ctx.fill();
    ctx.restore();

    try {
      const logoImg = await new Promise((resolve, reject) => {
        const i = new Image();
        i.crossOrigin = "anonymous";
        i.onload = () => resolve(i);
        i.onerror = reject;
        i.src = this.apiUrl("assets/images/senai-logo-0.png");
      });
      const ratio = logoImg.width / logoImg.height;
      const logoH = 74;
      ctx.drawImage(logoImg, 64, 38, logoH * ratio, logoH);
    } catch (_) {}

    const titulo = (
      document.getElementById("salas-titulo-painel")?.value ||
      this.salasConfig.titulo_painel ||
      "MAPA DE SALAS E LABORATÓRIOS"
    ).toUpperCase();
    ctx.fillStyle = "#ffffff";
    ctx.font = "900 44px Inter, Arial, sans-serif";
    ctx.fillText(titulo, 360, 82);

    ctx.fillStyle = "#bae6fd";
    ctx.font = "600 22px Inter, Arial, sans-serif";
    ctx.fillText("ENSALAMENTO OFICIAL • CURSOS, SALAS E INSTRUTORES", 360, 120);

    ctx.fillStyle = "#090d16";
    ctx.font = "900 26px monospace";
    const hoje = new Date().toLocaleDateString("pt-BR");
    ctx.fillText(`ATUALIZADO: ${hoje}`, W - 345, 86);

    const lista = this.salas.slice(0, 10);
    if (lista.length === 0) {
      ctx.fillStyle = "rgba(255,255,255,0.65)";
      ctx.font = "700 36px Inter, Arial, sans-serif";
      ctx.textAlign = "center";
      ctx.fillText(
        "Adicione salas na lista para gerar o quadro visual",
        W / 2,
        H / 2,
      );
      ctx.textAlign = "left";
    } else {
      const cols = 2;
      const marginX = 64;
      const startY = 190;
      const gapX = 36;
      const gapY = 24;
      const cardW = (W - marginX * 2 - gapX) / cols;
      const rowsCount = Math.ceil(lista.length / cols);
      const availH = H - startY - 95;
      const cardH = Math.min(
        165,
        (availH - gapY * (rowsCount - 1)) / Math.max(rowsCount, 1),
      );

      const statusPalette = {
        normal: {
          bar: "#10b981",
          label: "EM AULA",
          bg: "rgba(16,185,129,0.2)",
          text: "#34d399",
        },
        substituicao: {
          bar: "#f59e0b",
          label: "SUBSTITUIÇÃO",
          bg: "rgba(245,158,11,0.22)",
          text: "#fbbf24",
        },
        alterada: {
          bar: "#ef4444",
          label: "SALA ALTERADA",
          bg: "rgba(239,68,68,0.22)",
          text: "#f87171",
        },
        livre: {
          bar: "#94a3b8",
          label: "DISPONÍVEL",
          bg: "rgba(148,163,184,0.18)",
          text: "#cbd5e1",
        },
      };

      const drawRoundedRect = (x, y, w, h, r) => {
        ctx.beginPath();
        ctx.roundRect(x, y, w, h, r);
      };

      lista.forEach((item, idx) => {
        const col = idx % cols;
        const row = Math.floor(idx / cols);
        const x = marginX + col * (cardW + gapX);
        const y = startY + row * (cardH + gapY);
        const st = statusPalette[item.status] || statusPalette.normal;

        ctx.fillStyle = "rgba(15, 23, 42, 0.92)";
        drawRoundedRect(x, y, cardW, cardH, 14);
        ctx.fill();

        ctx.strokeStyle = "rgba(255,255,255,0.12)";
        ctx.lineWidth = 2;
        ctx.stroke();

        ctx.fillStyle = st.bar;
        drawRoundedRect(x, y, 12, cardH, [14, 0, 0, 14]);
        ctx.fill();

        ctx.fillStyle = "rgba(0, 161, 228, 0.16)";
        drawRoundedRect(x + 30, y + 18, 280, 38, 8);
        ctx.fill();
        ctx.fillStyle = "#38bdf8";
        ctx.font = "900 22px monospace";
        ctx.fillText(item.sala.toUpperCase().slice(0, 20), x + 44, y + 44);

        ctx.fillStyle = st.bg;
        drawRoundedRect(x + cardW - 220, y + 18, 195, 36, 8);
        ctx.fill();
        ctx.fillStyle = st.text;
        ctx.font = "800 18px Inter, Arial, sans-serif";
        ctx.fillText(st.label, x + cardW - 204, y + 42);

        ctx.fillStyle = "#ffffff";
        ctx.font = "800 28px Inter, Arial, sans-serif";
        ctx.fillText(item.curso.slice(0, 42), x + 30, y + cardH * 0.62);

        ctx.fillStyle = "#fbbf24";
        ctx.font = "700 22px Inter, Arial, sans-serif";
        ctx.fillText(`Instrutor: ${item.instrutor}`, x + 30, y + cardH - 22);

        ctx.fillStyle = "#94a3b8";
        ctx.font = "700 20px monospace";
        ctx.fillText(
          `TURNO: ${item.turno.toUpperCase()}`,
          x + cardW - 230,
          y + cardH - 22,
        );
      });
    }

    ctx.fillStyle = "#020617";
    ctx.fillRect(0, H - 56, W, 56);
    ctx.fillStyle = "#64748b";
    ctx.font = "600 20px Inter, Arial, sans-serif";
    ctx.fillText("SENAI • SISTEMA DE COMUNICAÇÃO INDUSTRIAL", 64, H - 20);

    if (notify) {
      this.showToast(
        "salas-feedback",
        "Arte Full HD (1920x1080) atualizada! Clique em Salvar Arte na TV ou Baixar PNG.",
        "info",
      );
    }
    return canvas;
  }

  async publishGeneratedPoster() {
    const canvas = await this.renderPosterCanvas(false);
    if (!canvas) return;

    canvas.toBlob(async (blob) => {
      if (!blob) return;
      const fd = new FormData();
      fd.append("sala_imagem", blob, `mapa_salas_${Date.now()}.png`);
      fd.append("modo", "imagem");

      const res = await fetch(this.apiUrl("backend/api/admin/salas.php"), {
        method: "POST",
        body: fd,
      });
      const json = await res.json();
      this.showToast(
        "salas-feedback",
        json.message || "Arte publicada no Mapa de Salas da TV!",
        json.success ? "success" : "danger",
      );
      await this.loadSalas();
    }, "image/png");
  }

  async downloadGeneratedPoster() {
    const canvas = await this.renderPosterCanvas(false);
    if (!canvas) return;
    const link = document.createElement("a");
    link.download = `mapa_salas_senai_${new Date().toISOString().slice(0, 10)}.png`;
    link.href = canvas.toDataURL("image/png");
    link.click();
  }

  // =========================================================================
  // MÓDULO 3: ANIVERSARIANTES DO MÊS (FOTO/GIF + FRASES DOS ALUNOS/EQUIPE)
  // =========================================================================
  getNomeMes(mes) {
    const meses = [
      "",
      "Janeiro",
      "Fevereiro",
      "Março",
      "Abril",
      "Maio",
      "Junho",
      "Julho",
      "Agosto",
      "Setembro",
      "Outubro",
      "Novembro",
      "Dezembro",
    ];
    return meses[Number(mes)] || "";
  }

  async loadAniversariantes() {
    try {
      const filtro = document.getElementById("aniv-filtro-mes")?.value || "";
      const url = this.apiUrl(
        `backend/api/admin/aniversariantes.php${filtro ? `?mes=${filtro}` : ""}`,
      );
      const res = await fetch(url, { cache: "no-store" });
      const json = await res.json();

      if (json.success) {
        this.aniversariantes = json.data || [];
        this.anivConfig = json.config || this.anivConfig;
        this.mesAtual = json.mes_atual || this.mesAtual;
        this.diaAtual = json.dia_atual || this.diaAtual;

        const tituloEl = document.getElementById("aniv-titulo-painel");
        const tempoEl = document.getElementById("aniv-tempo");
        const badgeEl = document.getElementById("aniv-mes-badge");

        if (tituloEl)
          tituloEl.value = this.anivConfig.titulo || "ANIVERSARIANTES DO MÊS";
        if (tempoEl) tempoEl.value = this.anivConfig.display_time || 12;
        if (badgeEl)
          badgeEl.textContent = `MÊS ATUAL NA TV: ${this.getNomeMes(this.mesAtual).toUpperCase()}`;

        this.renderAniversariantesTable();
        window.SenaiA11y?.decorateIconsAndForms();
        this.renderAniversariantesPoster(false);
      }
    } catch (err) {
      console.error("Erro ao carregar aniversariantes:", err);
    }
  }

  async saveAnivConfig() {
    const payload = {
      action: "update_config",
      titulo:
        document.getElementById("aniv-titulo-painel")?.value.trim() ||
        "ANIVERSARIANTES DO MÊS",
      display_time: Number(document.getElementById("aniv-tempo")?.value || 12),
    };

    const res = await fetch(this.apiUrl("backend/api/admin/aniversariantes.php"), {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(payload),
    });
    const json = await res.json();
    this.showToast(
      "aniv-feedback",
      json.message || "Configuração salva!",
      json.success ? "success" : "danger",
    );
    await this.loadAniversariantes();
  }

  resetAnivForm() {
    document.getElementById("aniv-edit-id").value = "";
    document.getElementById("aniv-nome").value = "";
    document.getElementById("aniv-setor").value = "";
    document.getElementById("aniv-dia").value = "";
    document.getElementById("aniv-mes").value = String(this.mesAtual);
    document.getElementById("aniv-foto").value = "";
    const msgEl = document.getElementById("aniv-mensagem");
    if (msgEl) msgEl.value = "";
  }

  async saveAniversariante() {
    const fd = new FormData();
    fd.append("action", "save");
    fd.append("id", document.getElementById("aniv-edit-id")?.value || "");
    fd.append("nome", document.getElementById("aniv-nome")?.value.trim() || "");
    fd.append(
      "setor_cargo",
      document.getElementById("aniv-setor")?.value.trim() || "Equipe SENAI",
    );
    fd.append("dia", document.getElementById("aniv-dia")?.value || "");
    fd.append("mes", document.getElementById("aniv-mes")?.value || "");
    fd.append(
      "mensagem",
      document.getElementById("aniv-mensagem")?.value.trim() || "",
    );

    const fotoInput = document.getElementById("aniv-foto");
    if (fotoInput && fotoInput.files.length > 0) {
      fd.append("foto", fotoInput.files[0]);
    }

    const res = await fetch(this.apiUrl("backend/api/admin/aniversariantes.php"), {
      method: "POST",
      body: fd,
    });
    const json = await res.json();
    if (json.success) {
      this.showToast("aniv-feedback", json.message, "success");
      this.resetAnivForm();
      await this.loadAniversariantes();
    } else {
      this.showToast(
        "aniv-feedback",
        json.message || "Erro ao salvar.",
        "danger",
      );
    }
  }

  editAniversariante(id) {
    const item = this.aniversariantes.find((a) => Number(a.id) === Number(id));
    if (!item) return;
    document.getElementById("aniv-edit-id").value = item.id;
    document.getElementById("aniv-nome").value = item.nome;
    document.getElementById("aniv-setor").value = item.setor_cargo;
    document.getElementById("aniv-dia").value = item.dia;
    document.getElementById("aniv-mes").value = String(item.mes);
    const msgEl = document.getElementById("aniv-mensagem");
    if (msgEl) msgEl.value = item.mensagem || "";
    document.getElementById("aniv-nome").focus();
    window.SenaiA11y?.announce(`Editando aniversariante ${item.nome}.`, { speak: true });
  }

  async toggleAniversariante(id) {
    await fetch(this.apiUrl("backend/api/admin/aniversariantes.php"), {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ action: "toggle", id }),
    });
    await this.loadAniversariantes();
  }

  async deleteAniversariante(id) {
    if (!confirm("Remover este aniversariante?")) return;
    await fetch(this.apiUrl("backend/api/admin/aniversariantes.php"), {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ action: "delete", id }),
    });
    await this.loadAniversariantes();
  }

  renderAniversariantesTable() {
    const tbody = document.getElementById("aniv-table-body");
    if (!tbody) return;

    if (!this.aniversariantes.length) {
      tbody.innerHTML = `<tr><td colspan="5" class="text-center text-muted py-4">Nenhum aniversariante encontrado para o filtro selecionado.</td></tr>`;
      return;
    }

    tbody.innerHTML = this.aniversariantes
      .map((a) => {
        const diaFmt = String(a.dia).padStart(2, "0");
        const mesFmt = String(a.mes).padStart(2, "0");
        const isHoje =
          Number(a.dia) === Number(this.diaAtual) &&
          Number(a.mes) === Number(this.mesAtual);
        const fotoSrc = a.foto_url || (a.foto ? `uploads/aniversariantes/${encodeURIComponent(a.foto)}` : "");
        const fotoHtml = (a.foto && a.foto_exists !== false && fotoSrc)
          ? `<img src="${this.apiUrl(fotoSrc)}" class="rounded-circle me-2" style="width:28px;height:28px;object-fit:cover;" onerror="this.outerHTML='<span class=&quot;badge bg-secondary rounded-circle me-2&quot;><i class=&quot;fas fa-user&quot;></i></span>'">`
          : `<span class="badge bg-secondary rounded-circle me-2"><i class="fas fa-user"></i></span>`;

        const qtdFrases = (a.mensagem || "")
          .split(/\r?\n|\|/)
          .map((l) => l.trim())
          .filter(Boolean).length;
        const msgBadge =
          qtdFrases > 0
            ? `<span class="badge bg-info text-dark ms-1" title="Mensagens cadastradas"><i class="fas fa-comment-dots me-1"></i>${qtdFrases}</span>`
            : "";

        return `
          <tr>
            <td>
              <span class="room-badge-code">${diaFmt}/${mesFmt}</span>
              ${isHoje ? '<span class="badge bg-warning text-dark ms-1">HOJE!</span>' : ""}
            </td>
            <td class="fw-semibold">${fotoHtml}${this.escapeHtml(a.nome)} ${msgBadge}</td>
            <td>${this.escapeHtml(a.setor_cargo)}</td>
            <td>${Number(a.ativo) ? '<span class="badge bg-success">Ativo</span>' : '<span class="badge bg-dark">Pausado</span>'}</td>
            <td class="text-end text-nowrap">
              <button class="btn btn-sm btn-outline-secondary me-1" onclick="window.adminFeatures.toggleAniversariante(${a.id})" title="Pausar/Ativar" aria-label="${Number(a.ativo) ? "Pausar" : "Ativar"} aniversariante ${this.escapeHtml(a.nome)}">
                <i class="fas ${Number(a.ativo) ? "fa-pause" : "fa-play"}" aria-hidden="true"></i>
              </button>
              <button class="btn btn-sm btn-outline-primary me-1" onclick="window.adminFeatures.editAniversariante(${a.id})" title="Editar" aria-label="Editar aniversariante ${this.escapeHtml(a.nome)}">
                <i class="fas fa-pen" aria-hidden="true"></i>
              </button>
              <button class="btn btn-sm btn-outline-danger" onclick="window.adminFeatures.deleteAniversariante(${a.id})" title="Excluir" aria-label="Excluir aniversariante ${this.escapeHtml(a.nome)}">
                <i class="fas fa-trash" aria-hidden="true"></i>
              </button>
            </td>
          </tr>
        `;
      })
      .join("");
  }

  async renderAniversariantesPoster(notify = false) {
    const canvas = document.getElementById("aniv-poster-canvas");
    if (!canvas) return null;

    const ctx = canvas.getContext("2d");
    const W = 1920;
    const H = 1080;
    canvas.width = W;
    canvas.height = H;

    const grad = ctx.createLinearGradient(0, 0, W, H);
    grad.addColorStop(0, "#050d1a");
    grad.addColorStop(0.55, "#0a1f44");
    grad.addColorStop(1, "#040811");
    ctx.fillStyle = grad;
    ctx.fillRect(0, 0, W, H);

    ctx.fillStyle = "#005ca9";
    ctx.fillRect(0, 0, W, 155);
    ctx.fillStyle = "#f59e0b";
    ctx.fillRect(0, 150, W, 7);

    const mesLabel = this.getNomeMes(
      Number(
        document.getElementById("aniv-filtro-mes")?.value || this.mesAtual,
      ),
    ).toUpperCase();
    const titulo = (
      document.getElementById("aniv-titulo-painel")?.value ||
      "ANIVERSARIANTES DO MÊS"
    ).toUpperCase();

    ctx.fillStyle = "#ffffff";
    ctx.font = "900 48px Inter, Arial, sans-serif";
    ctx.fillText(`🎂 ${titulo}`, 70, 82);

    ctx.fillStyle = "#fbbf24";
    ctx.font = "800 28px monospace";
    ctx.fillText(
      `EDIÇÃO DE ${mesLabel || "TODOS OS MESES"} • FAMÍLIA SENAI`,
      70,
      126,
    );

    const lista = this.aniversariantes
      .filter((a) => Number(a.ativo) === 1)
      .slice(0, 9);
    if (!lista.length) {
      ctx.fillStyle = "rgba(255,255,255,0.65)";
      ctx.font = "700 36px Inter, Arial, sans-serif";
      ctx.textAlign = "center";
      ctx.fillText(
        "Cadastre os aniversariantes para gerar o quadro comemorativo",
        W / 2,
        H / 2,
      );
      ctx.textAlign = "left";
    } else {
      const cols = 3;
      const marginX = 64;
      const startY = 200;
      const gap = 28;
      const cardW = (W - marginX * 2 - gap * 2) / cols;
      const cardH = 240;

      lista.forEach((a, idx) => {
        const col = idx % cols;
        const row = Math.floor(idx / cols);
        const x = marginX + col * (cardW + gap);
        const y = startY + row * (cardH + gap);

        ctx.beginPath();
        ctx.roundRect(x, y, cardW, cardH, 16);
        ctx.fillStyle = "rgba(15, 23, 42, 0.92)";
        ctx.fill();
        ctx.strokeStyle = "rgba(245, 158, 11, 0.45)";
        ctx.lineWidth = 2;
        ctx.stroke();

        ctx.beginPath();
        ctx.roundRect(x + 24, y + 24, 110, 56, 10);
        ctx.fillStyle = "#f59e0b";
        ctx.fill();
        ctx.fillStyle = "#090d16";
        ctx.font = "900 30px monospace";
        ctx.fillText(
          `${String(a.dia).padStart(2, "0")}/${String(a.mes).padStart(2, "0")}`,
          x + 34,
          y + 63,
        );

        ctx.fillStyle = "#ffffff";
        ctx.font = "800 30px Inter, Arial, sans-serif";
        ctx.fillText(a.nome.slice(0, 26), x + 24, y + 140);

        ctx.fillStyle = "#38bdf8";
        ctx.font = "600 22px Inter, Arial, sans-serif";
        ctx.fillText(
          (a.setor_cargo || "Equipe SENAI").slice(0, 34),
          x + 24,
          y + 188,
        );
      });
    }

    ctx.fillStyle = "#020617";
    ctx.fillRect(0, H - 56, W, 56);
    ctx.fillStyle = "#94a3b8";
    ctx.font = "600 20px Inter, Arial, sans-serif";
    ctx.fillText("SENAI • PARABÉNS A TODOS OS ANIVERSARIANTES!", 64, H - 20);

    if (notify) {
      this.showToast(
        "aniv-feedback",
        "Arte de aniversariantes atualizada!",
        "info",
      );
    }
    return canvas;
  }

  buildIntranetExtractorCode(autoSendToAdmin = true) {
    const adminBase = new URL(
      "index.php?auto_import=1",
      window.location.href,
    ).href;
    const adminOrigin = window.location.origin;

    return `(async () => {
  const sleep = ms => new Promise(r => setTimeout(r, ms));
  for (let k = 0; k < 15; k++) {
    const btnMore = document.querySelector('.btn-carregar-mais:not(.ng-hide)');
    if (!btnMore) break;
    btnMore.click();
    await sleep(600);
  }
  const mesMap = {janeiro:1,fevereiro:2,marco:3,março:3,abril:4,maio:5,junho:6,julho:7,agosto:8,setembro:9,outubro:10,novembro:11,dezembro:12,jan:1,fev:2,mar:3,abr:4,mai:5,jun:6,jul:7,ago:8,set:9,out:10,nov:11,dez:12};
  const norm = s => (s||'').normalize('NFD').replace(/[\\u0300-\\u036f]/g,'').toLowerCase().trim();
  const isUberaba = s => /uberaba|fidelis\\s*reis|cfp\\s*fidelis/.test(norm(s));
  const toThumbBase64 = async (imgEl) => {
    try {
      const src = imgEl ? (imgEl.currentSrc || imgEl.src || imgEl.getAttribute('ng-src') || '') : '';
      if (!src || /placeholder|no-?photo|blank|spacer/i.test(src)) return null;
      const res = await fetch(src, { credentials: 'include' });
      if (!res.ok) return null;
      const blob = await res.blob();
      if (!blob.type.startsWith('image/') || blob.size < 300) return null;
      const objUrl = URL.createObjectURL(blob);
      const im = await new Promise((ok, err) => { const i = new Image(); i.onload = () => ok(i); i.onerror = err; i.src = objUrl; });
      URL.revokeObjectURL(objUrl);
      if (im.width < 32 || im.height < 32) return null;
      const max = 264;
      const scale = Math.min(1, max / Math.max(im.width, im.height));
      const c = document.createElement('canvas');
      c.width = Math.round(im.width * scale);
      c.height = Math.round(im.height * scale);
      c.getContext('2d').drawImage(im, 0, 0, c.width, c.height);
      return c.toDataURL('image/jpeg', 0.82);
    } catch (_) { return null; }
  };
  const out = [];
  const seen = new Set();
  const grupos = document.querySelectorAll('.aniversarios-grupo');
  for (const g of grupos) {
    const dia = parseInt((g.querySelector('.header .dia')?.textContent || '').trim(), 10);
    const mesTxt = norm(g.querySelector('.header .mes')?.textContent || '');
    const mes = mesMap[mesTxt] || parseInt(mesTxt, 10) || 0;
    if (dia < 1 || dia > 31 || mes < 1 || mes > 12) continue;
    const pessoas = g.querySelectorAll('.aniversarios-pessoa');
    for (const p of pessoas) {
      const nome = (p.querySelector('.nome')?.textContent || '').replace(/\\s+/g, ' ').trim();
      const cargo = (p.querySelector('.cargo')?.textContent || '').replace(/\\s+/g, ' ').trim();
      const resumo = (p.querySelector('.aniversarios-resumo')?.textContent || '').replace(/\\s+/g, ' ').trim();
      if (!nome || !isUberaba(resumo)) continue;
      const key = norm(nome) + '|' + dia + '|' + mes + '|' + norm(resumo);
      if (seen.has(key)) continue;
      seen.add(key);
      const imgEl = p.querySelector('.aniversarios-imagem img, img');
      const foto_base64 = await toThumbBase64(imgEl);
      out.push({
        nome,
        dia,
        mes,
        cargo,
        unidade: resumo,
        setor_cargo: cargo ? (cargo + ' • ' + resumo.split('/')[0].trim()) : resumo,
        foto_base64
      });
    }
  }
  if (out.length === 0) {
    alert('Nenhum aniversariante de Uberaba encontrado nesta tela.');
    return [];
  }
  const json = JSON.stringify(out, null, 2);
  window.__ANIV_JSON__ = json;
  const baixarArquivo = () => {
    const blob = new Blob([json], { type: 'application/json' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = 'aniversariantes_uberaba.json';
    document.body.appendChild(a);
    a.click();
    setTimeout(() => { URL.revokeObjectURL(a.href); a.remove(); }, 1000);
  };
  if (${autoSendToAdmin ? "true" : "false"}) {
    const w = window.open('${adminBase}', '_blank');
    if (w) {
      let sent = false;
      const onMsg = (ev) => {
        if (ev.origin === '${adminOrigin}' && ev.data && ev.data.type === 'SENAI_ADMIN_READY') {
          sent = true;
          w.postMessage({ type: 'SENAI_INTRANET_IMPORT', items: out }, '${adminOrigin}');
          window.removeEventListener('message', onMsg);
        }
      };
      window.addEventListener('message', onMsg);
      setTimeout(() => {
        if (!sent) {
          window.removeEventListener('message', onMsg);
          baixarArquivo();
          alert(out.length + ' aniversariante(s) extraído(s)! Baixamos "aniversariantes_uberaba.json" — selecione-o no Admin.');
        }
      }, 8000);
      return out;
    }
  }
  baixarArquivo();
  if (typeof copy === 'function') { try { copy(json); } catch (_) {} }
  alert(out.length + ' aniversariante(s) de Uberaba extraído(s)! Arquivo "aniversariantes_uberaba.json" baixado.');
  return out;
})();`;
  }

  setupIntranetBookmarkletAndBridge() {
    const dragLink = document.getElementById("bookmarklet-drag-link");
    if (dragLink) {
      const code = this.buildIntranetExtractorCode(true);
      dragLink.setAttribute("href", "javascript:" + encodeURIComponent(code));
    }

    window.addEventListener("message", (ev) => {
      if (
        ev.origin !== "https://nossaintranet.fiemg.com.br" ||
        !ev.data ||
        ev.data.type !== "SENAI_INTRANET_IMPORT" ||
        !Array.isArray(ev.data.items)
      ) {
        return;
      }

      if (this._intranetHandshakeTimer) {
        clearInterval(this._intranetHandshakeTimer);
        this._intranetHandshakeTimer = null;
      }

      const anivTabBtn = document.querySelector(
        '[data-sector-target="aniversariantes"]',
      );
      if (anivTabBtn) anivTabBtn.click();

      const area = document.getElementById("intranet-raw-input");
      if (area) area.value = JSON.stringify(ev.data.items);

      const modalEl = document.getElementById("intranetImportModal");
      if (modalEl && window.bootstrap) {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
      }
      this.parseIntranetBirthdays();
    });

    if (/[?&]auto_import=1/i.test(window.location.search) && window.opener) {
      let tries = 0;
      const pingOpener = () => {
        tries++;
        try {
          window.opener.postMessage(
            { type: "SENAI_ADMIN_READY" },
            "https://nossaintranet.fiemg.com.br",
          );
        } catch (_) {}
        if (tries >= 14 && this._intranetHandshakeTimer) {
          clearInterval(this._intranetHandshakeTimer);
          this._intranetHandshakeTimer = null;
        }
      };
      this._intranetHandshakeTimer = setInterval(pingOpener, 500);
      pingOpener();
    }
  }

  copyIntranetExtractorScript() {
    const snippet = this.buildIntranetExtractorCode(false);
    navigator.clipboard?.writeText(snippet).then(
      () =>
        this.showToast(
          "intranet-import-feedback",
          "Extrator copiado! Cole no Console (F12) da Intranet — ele baixa o arquivo .json pronto!",
          "info",
        ),
      () =>
        prompt(
          "Copie o script abaixo e cole no Console (F12) da aba da Intranet:",
          snippet,
        ),
    );
  }

  parseIntranetBirthdays() {
    const raw = (
      document.getElementById("intranet-raw-input")?.value || ""
    ).trim();
    const filterMode =
      document.getElementById("intranet-filter-mode")?.value || "fidelis";
    const statusEl =
      document.getElementById("intranet-import-feedback") ||
      document.getElementById("intranet-parse-status");
    const previewBox = document.getElementById("intranet-preview-box");
    const tbody = document.getElementById("intranet-preview-body");
    const confirmBtn = document.getElementById("btn-confirm-intranet-import");

    const showStatus = (msg, type) => {
      if (!statusEl) return;
      statusEl.className = `alert alert-${type} small py-2 mb-3`;
      statusEl.textContent = msg;
      statusEl.classList.remove("d-none");
    };

    if (!raw) {
      showStatus(
        "Escolha o arquivo salvo ou use o botão de favorito na Intranet.",
        "warning",
      );
      return;
    }

    const norm = (s) =>
      String(s || "")
        .normalize("NFD")
        .replace(/[\u0300-\u036f]/g, "")
        .toLowerCase()
        .trim();

    const matchesFilter = (unidadeOuTexto) => {
      if (filterMode === "all") return true;
      const n = norm(unidadeOuTexto);
      if (filterMode === "fidelis") {
        return /fidelis\s*reis|cfp\s*fidelis|cfpfr/.test(n);
      }
      return /uberaba|fidelis\s*reis|cfp\s*fidelis|cfpfr/.test(n);
    };

    const mesMap = {
      janeiro: 1,
      fevereiro: 2,
      marco: 3,
      abril: 4,
      maio: 5,
      junho: 6,
      julho: 7,
      agosto: 8,
      setembro: 9,
      outubro: 10,
      novembro: 11,
      dezembro: 12,
      jan: 1,
      fev: 2,
      mar: 3,
      abr: 4,
      mai: 5,
      jun: 6,
      jul: 7,
      ago: 8,
      set: 9,
      out: 10,
      nov: 11,
      dez: 12,
    };

    let parsed = [];
    const seen = new Set();

    if (raw.startsWith("[") || raw.startsWith("{")) {
      try {
        const jsonData = JSON.parse(raw);
        const arr = Array.isArray(jsonData) ? jsonData : [jsonData];
        arr.forEach((item) => {
          const nome = String(item.nome || "").trim();
          const dia = Number(item.dia || 0);
          const mes = Number(item.mes || 0);
          const unidade = String(item.unidade || item.setor_cargo || "").trim();
          const cargo = String(item.cargo || "").trim();
          const setor = String(
            item.setor_cargo ||
              (cargo ? `${cargo} • ${unidade}` : unidade) ||
              "CFP Fidélis Reis • Uberaba",
          ).trim();
          if (nome && dia >= 1 && dia <= 31 && mes >= 1 && mes <= 12) {
            if (matchesFilter(unidade + " " + setor)) {
              const key = norm(nome) + "|" + dia + "|" + mes;
              if (!seen.has(key)) {
                seen.add(key);
                parsed.push({
                  nome,
                  dia,
                  mes,
                  setor_cargo: setor.slice(0, 120),
                  foto_base64: item.foto_base64 || null,
                });
              }
            }
          }
        });
      } catch (_) {}
    }

    if (
      parsed.length === 0 &&
      /aniversarios-grupo|aniversarios-pessoa/i.test(raw)
    ) {
      try {
        const doc = new DOMParser().parseFromString(raw, "text/html");
        const grupos = doc.querySelectorAll(".aniversarios-grupo");
        grupos.forEach((g) => {
          const dia = parseInt(
            (g.querySelector(".header .dia")?.textContent || "").trim(),
            10,
          );
          const mesTxt = norm(
            g.querySelector(".header .mes")?.textContent || "",
          );
          const mes = mesMap[mesTxt] || parseInt(mesTxt, 10) || 0;
          if (dia < 1 || dia > 31 || mes < 1 || mes > 12) return;

          g.querySelectorAll(".aniversarios-pessoa").forEach((p) => {
            const nome = (p.querySelector(".nome")?.textContent || "")
              .replace(/\s+/g, " ")
              .trim();
            const cargo = (p.querySelector(".cargo")?.textContent || "")
              .replace(/\s+/g, " ")
              .trim();
            const resumo = (
              p.querySelector(".aniversarios-resumo")?.textContent || ""
            )
              .replace(/\s+/g, " ")
              .trim();
            if (!nome || !matchesFilter(resumo)) return;
            const key = norm(nome) + "|" + dia + "|" + mes;
            if (!seen.has(key)) {
              seen.add(key);
              const unitShort = resumo.split("/")[0].trim();
              const setor = cargo ? `${cargo} • ${unitShort}` : resumo;
              parsed.push({
                nome,
                dia,
                mes,
                setor_cargo: setor.slice(0, 120),
                foto_base64: null,
              });
            }
          });
        });
      } catch (_) {}
    }

    if (parsed.length === 0) {
      const lines = raw
        .split(/\r?\n/)
        .map((l) => l.trim())
        .filter(Boolean);
      let curDia = 0;
      let curMes = 0;

      for (let i = 0; i < lines.length; i++) {
        const l = lines[i];
        const lNorm = norm(l);

        if (
          /^\d{1,2}$/.test(l) &&
          i + 1 < lines.length &&
          mesMap[norm(lines[i + 1])]
        ) {
          const d = Number(l);
          const m = mesMap[norm(lines[i + 1])];
          if (d >= 1 && d <= 31) {
            curDia = d;
            curMes = m;
            i++;
            continue;
          }
        }

        const inlineDate =
          lNorm.match(/^(\d{1,2})\s*[\/\-]\s*(\d{1,2})\b/) ||
          lNorm.match(/^(\d{1,2})\s+(?:de\s+)?([a-z]{3,10})$/);
        if (inlineDate) {
          const d = Number(inlineDate[1]);
          const m = mesMap[inlineDate[2]] || Number(inlineDate[2]);
          if (d >= 1 && d <= 31 && m >= 1 && m <= 12) {
            curDia = d;
            curMes = m;
            continue;
          }
        }

        if (
          curDia >= 1 &&
          curMes >= 1 &&
          /uberaba|fidelis\s*reis|cfp\s*fidelis/i.test(lNorm)
        ) {
          if (!matchesFilter(l)) continue;
          const prev1 = lines[i - 1] || "";
          const prev2 = lines[i - 2] || "";
          let nome = "";
          let cargo = "";
          if (
            prev2 &&
            !/^\d{1,2}$/.test(prev2) &&
            !mesMap[norm(prev2)] &&
            !/envie um cartao/i.test(norm(prev2))
          ) {
            nome = prev2;
            cargo = prev1;
          } else if (prev1 && !/envie um cartao/i.test(norm(prev1))) {
            nome = prev1;
          }
          if (nome && nome.length >= 4) {
            const key = norm(nome) + "|" + curDia + "|" + curMes;
            if (!seen.has(key)) {
              seen.add(key);
              const unitShort = l.split("/")[0].trim();
              parsed.push({
                nome,
                dia: curDia,
                mes: curMes,
                setor_cargo: (cargo ? `${cargo} • ${unitShort}` : l).slice(
                  0,
                  120,
                ),
                foto_base64: null,
              });
            }
          }
        }
      }
    }

    this.intranetParsedItems = parsed;

    if (parsed.length === 0) {
      if (previewBox) previewBox.classList.add("d-none");
      if (confirmBtn) confirmBtn.disabled = true;
      showStatus(
        "Nenhuma pessoa encontrada para esse filtro. Se quiser ver toda Uberaba (SESI + SENAI), mude o filtro acima.",
        "warning",
      );
      return;
    }

    if (tbody) {
      tbody.innerHTML = parsed
        .map(
          (item, idx) => `
        <tr>
          <td><input type="checkbox" class="form-check-input intranet-row-check" data-idx="${idx}" checked></td>
          <td class="font-monospace fw-bold">${String(item.dia).padStart(2, "0")}/${String(item.mes).padStart(2, "0")}</td>
          <td class="fw-semibold">${item.foto_base64 ? `<img src="${item.foto_base64}" class="rounded-circle me-2" style="width:28px;height:28px;object-fit:cover;">` : ""}${this.escapeHtml(item.nome)}</td>
          <td class="text-muted">${this.escapeHtml(item.setor_cargo)}</td>
        </tr>
      `,
        )
        .join("");
    }

    if (previewBox) previewBox.classList.remove("d-none");
    if (confirmBtn) confirmBtn.disabled = false;
    const comFoto = parsed.filter((p) => !!p.foto_base64).length;
    showStatus(
      `Pronto! Encontramos ${parsed.length} pessoa(s) (${comFoto} com foto). Clique em "Confirmar e Salvar na TV"!`,
      "success",
    );
  }

  async importIntranetBirthdays() {
    const checks = Array.from(
      document.querySelectorAll(".intranet-row-check:checked"),
    );
    const selected = checks
      .map((cb) => this.intranetParsedItems[Number(cb.dataset.idx)])
      .filter(Boolean);

    if (selected.length === 0) {
      this.showToast(
        "intranet-import-feedback",
        "Marque pelo menos 1 pessoa para salvar.",
        "warning",
      );
      return;
    }

    const res = await fetch(this.apiUrl("backend/api/admin/aniversariantes.php"), {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ action: "import_batch", items: selected }),
    });
    const json = await res.json();

    if (json.success) {
      this.showToast("aniv-feedback", json.message, "success");
      const modalEl = document.getElementById("intranetImportModal");
      if (modalEl && window.bootstrap) {
        bootstrap.Modal.getOrCreateInstance(modalEl).hide();
      }
      await this.loadAniversariantes();
    } else {
      this.showToast(
        "intranet-import-feedback",
        json.message || "Erro ao salvar.",
        "danger",
      );
    }
  }

  async downloadAniversariantesPoster() {
    const canvas = await this.renderAniversariantesPoster(false);
    if (!canvas) return;
    const link = document.createElement("a");
    link.download = `aniversariantes_senai_${new Date().toISOString().slice(0, 7)}.png`;
    link.href = canvas.toDataURL("image/png");
    link.click();
  }

  // =========================================================================
  // MÓDULO 5: OPERAÇÕES (TV HEARTBEAT, CIPA, EVENTOS & INTERVALOS)
  // =========================================================================
  async loadOperacoes(silentDevicesOnly = false) {
    try {
      const res = await fetch(this.apiUrl("backend/api/admin/operacoes.php"), {
        cache: "no-store",
      });
      const json = await res.json();
      if (!json.success) return;

      this.renderTvDevices(json.devices || []);
      if (silentDevicesOnly) return;

      const uf = json.unidade_fechada || {};
      const ufAtv = document.getElementById("uf-ativo");
      const ufIni = document.getElementById("uf-inicio");
      const ufFim = document.getElementById("uf-fim");
      const ufDom = document.getElementById("uf-domingo");
      const ufSab = document.getElementById("uf-sabado");
      const ufTit = document.getElementById("uf-titulo");
      const ufMsg = document.getElementById("uf-mensagem");
      if (ufAtv) ufAtv.checked = Number(uf.ativo) !== 0;
      if (ufIni && uf.inicio) ufIni.value = uf.inicio;
      if (ufFim && uf.fim) ufFim.value = uf.fim;
      if (ufDom) ufDom.checked = Number(uf.domingo_fechado) !== 0;
      if (ufSab) ufSab.checked = Number(uf.sabado_fechado) === 1;
      if (ufTit && uf.titulo) ufTit.value = uf.titulo;
      if (ufMsg && uf.mensagem) ufMsg.value = uf.mensagem;

      const cipa = json.cipa || {};
      const diasEl = document.getElementById("cipa-dias-preview");
      const recPrevEl = document.getElementById("cipa-recorde-preview");
      if (diasEl) diasEl.textContent = cipa.dias_sem_acidentes ?? 0;
      if (recPrevEl) recPrevEl.textContent = cipa.recorde_efetivo ?? 0;

      const cData = document.getElementById("cipa-data");
      const cRec = document.getElementById("cipa-recorde");
      const cTmp = document.getElementById("cipa-tempo");
      const cAtv = document.getElementById("cipa-ativo");
      const cTik = document.getElementById("cipa-ticker");
      const cEpi = document.getElementById("cipa-epi");
      const cNr = document.getElementById("cipa-nr");
      const cDic = document.getElementById("cipa-dica");

      if (cData && cipa.data_ultimo_acidente) cData.value = cipa.data_ultimo_acidente;
      if (cRec) cRec.value = cipa.recorde_dias ?? 0;
      if (cTmp) cTmp.value = cipa.display_time ?? 12;
      if (cAtv) cAtv.checked = Number(cipa.ativo) !== 0;
      if (cTik) cTik.checked = Number(cipa.exibir_ticker) !== 0;
      if (cEpi && cipa.epi_semana) cEpi.value = cipa.epi_semana;
      if (cNr && cipa.nr_destaque) cNr.value = cipa.nr_destaque;
      if (cDic && cipa.dica_seguranca) cDic.value = cipa.dica_seguranca;

      this.eventos = json.eventos || [];
      this.renderEventosTable();
        window.SenaiA11y?.decorateIconsAndForms();

      const intCfg = json.intervalos || {};
      const iAtv = document.getElementById("int-ativo");
      const iSld = document.getElementById("int-slide");
      const iTik = document.getElementById("int-ticker");
      const iTmp = document.getElementById("int-tempo");
      if (iAtv) iAtv.checked = Number(intCfg.ativo) !== 0;
      if (iSld) iSld.checked = Number(intCfg.exibir_slide) !== 0;
      if (iTik) iTik.checked = Number(intCfg.exibir_ticker) !== 0;
      if (iTmp) iTmp.value = intCfg.display_time ?? 10;

      this.intervalosList = Array.isArray(intCfg.horarios) ? intCfg.horarios : [];
      this.renderIntervaloRows();
        window.SenaiA11y?.decorateIconsAndForms();
    } catch (err) {
      console.error("Erro ao carregar operações:", err);
    }
  }

  formatSecondsAgo(sec) {
    if (sec < 60) return `há ${sec}s`;
    const min = Math.floor(sec / 60);
    if (min < 60) return `há ${min} min`;
    const h = Math.floor(min / 60);
    return `há ${h}h`;
  }

  renderTvDevices(devices) {
    const onlineCount = devices.filter((d) => d.online).length;
    const pillText = document.getElementById("tv-heartbeat-text");
    const pillDot = document.getElementById("tv-heartbeat-dot");
    const tabCount = document.getElementById("totalTvsOnline");

    if (tabCount) tabCount.textContent = String(onlineCount);
    if (pillText) {
      pillText.textContent =
        onlineCount > 0
          ? `${onlineCount} TV${onlineCount > 1 ? "s" : ""} ONLINE`
          : devices.length > 0
            ? "TVs OFFLINE"
            : "AGUARDANDO TV";
    }
    if (pillDot) {
      pillDot.style.background = onlineCount > 0 ? "#10b981" : "#f59e0b";
      pillDot.style.boxShadow =
        onlineCount > 0 ? "0 0 8px #10b981" : "0 0 8px #f59e0b";
    }

    const box = document.getElementById("tv-devices-list");
    if (!box) return;

    if (!devices.length) {
      box.innerHTML = `<div class="col-12"><div class="text-center text-muted py-4 border rounded bg-light small">Nenhuma TV enviou sinal ainda. Assim que a tela da TV estiver aberta, ela aparecerá aqui em tempo real.</div></div>`;
      return;
    }

    box.innerHTML = devices
      .map(
        (d) => `
      <div class="col-md-6 col-xl-4">
        <div class="tv-device-card ${d.online ? "is-online" : ""}">
          <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
            <div>
              <span class="badge ${d.online ? "bg-success" : "bg-secondary"} me-1">${d.online ? "ONLINE" : "OFFLINE"}</span>
              <span class="badge ${d.client_mode === "pi" ? "bg-warning text-dark" : "bg-dark"}">${d.client_mode === "pi" ? "Raspberry Pi" : "PC / SmartTV"}</span>
            </div>
            <div class="d-flex gap-1">
              <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2" aria-label="Renomear TV" onclick="window.adminFeatures.renameDevice('${this.escapeHtml(d.device_id)}', '${this.escapeHtml(d.device_name)}')" title="Renomear TV">
                <i class="fas fa-pen"></i>
              </button>
              <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2" aria-label="Remover TV da lista" onclick="window.adminFeatures.deleteDevice('${this.escapeHtml(d.device_id)}')" title="Remover">
                <i class="fas fa-trash"></i>
              </button>
            </div>
          </div>
          <div class="fw-bold text-dark mt-1">${this.escapeHtml(d.device_name)}</div>
          <div class="small text-muted font-monospace">
            ID: ${this.escapeHtml(d.device_id)} · IP: ${this.escapeHtml(d.ip_address || "-")}
          </div>
          <div class="small mt-1 ${d.online ? "text-success fw-semibold" : "text-muted"}">
            <i class="far fa-clock me-1"></i>Último sinal ${this.formatSecondsAgo(Number(d.seconds_ago || 0))}
          </div>
        </div>
      </div>
    `,
      )
      .join("");
  }

  async renameDevice(deviceId, currentName) {
    const novo = prompt("Digite o nome/local desta TV (ex: TV Hall Principal):", currentName);
    if (!novo || !novo.trim()) return;
    await fetch(this.apiUrl("backend/api/admin/operacoes.php"), {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        action: "rename_device",
        device_id: deviceId,
        device_name: novo.trim(),
      }),
    });
    await this.loadOperacoes(true);
  }

  async deleteDevice(deviceId) {
    if (!confirm("Remover este registro de TV da lista?")) return;
    await fetch(this.apiUrl("backend/api/admin/operacoes.php"), {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ action: "delete_device", device_id: deviceId }),
    });
    await this.loadOperacoes(true);
  }

  async saveUnidadeFechada() {
    const payload = {
      action: "save_unidade_fechada",
      ativo: document.getElementById("uf-ativo")?.checked ? 1 : 0,
      inicio: document.getElementById("uf-inicio")?.value || "23:00",
      fim: document.getElementById("uf-fim")?.value || "05:30",
      domingo_fechado: document.getElementById("uf-domingo")?.checked ? 1 : 0,
      sabado_fechado: document.getElementById("uf-sabado")?.checked ? 1 : 0,
      titulo: document.getElementById("uf-titulo")?.value.trim() || "",
      mensagem: document.getElementById("uf-mensagem")?.value.trim() || "",
    };
    const res = await fetch(this.apiUrl("backend/api/admin/operacoes.php"), {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(payload),
    });
    const json = await res.json();
    this.showToast("operacoes-feedback", json.message || "Salvo!", json.success ? "success" : "danger");
    await this.loadOperacoes();
  }

  async saveCipa() {
    const payload = {
      action: "save_cipa",
      ativo: document.getElementById("cipa-ativo")?.checked ? 1 : 0,
      exibir_ticker: document.getElementById("cipa-ticker")?.checked ? 1 : 0,
      data_ultimo_acidente: document.getElementById("cipa-data")?.value || "",
      recorde_dias: Number(document.getElementById("cipa-recorde")?.value || 0),
      display_time: Number(document.getElementById("cipa-tempo")?.value || 12),
      epi_semana: document.getElementById("cipa-epi")?.value.trim() || "",
      nr_destaque: document.getElementById("cipa-nr")?.value.trim() || "",
      dica_seguranca: document.getElementById("cipa-dica")?.value.trim() || "",
    };
    const res = await fetch(this.apiUrl("backend/api/admin/operacoes.php"), {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(payload),
    });
    const json = await res.json();
    this.showToast("operacoes-feedback", json.message || "Salvo!", json.success ? "success" : "danger");
    await this.loadOperacoes();
  }

  async resetCipaToday() {
    if (!confirm("Reiniciar o contador CIPA para 0 dias (data de hoje)? O recorde anterior será preservado.")) return;
    const res = await fetch(this.apiUrl("backend/api/admin/operacoes.php"), {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ action: "reset_cipa_today" }),
    });
    const json = await res.json();
    this.showToast("operacoes-feedback", json.message || "Reiniciado!", json.success ? "warning" : "danger");
    await this.loadOperacoes();
  }

  resetEventoForm() {
    document.getElementById("evento-edit-id").value = "";
    document.getElementById("evento-titulo").value = "";
    document.getElementById("evento-data").value = "";
    document.getElementById("evento-desc").value = "";
    document.getElementById("evento-tempo").value = "10";
    document.getElementById("evento-slide").checked = true;
    document.getElementById("evento-ticker").checked = true;
  }

  async saveEvento() {
    const payload = {
      action: "save_evento",
      id: Number(document.getElementById("evento-edit-id")?.value || 0),
      titulo: document.getElementById("evento-titulo")?.value.trim() || "",
      categoria: document.getElementById("evento-categoria")?.value || "Evento SENAI",
      data_evento: document.getElementById("evento-data")?.value || "",
      descricao: document.getElementById("evento-desc")?.value.trim() || "",
      display_time: Number(document.getElementById("evento-tempo")?.value || 10),
      exibir_slide: document.getElementById("evento-slide")?.checked ? 1 : 0,
      exibir_ticker: document.getElementById("evento-ticker")?.checked ? 1 : 0,
    };
    const res = await fetch(this.apiUrl("backend/api/admin/operacoes.php"), {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(payload),
    });
    const json = await res.json();
    if (json.success) {
      this.showToast("operacoes-feedback", json.message, "success");
      this.resetEventoForm();
      await this.loadOperacoes();
    } else {
      this.showToast("operacoes-feedback", json.message || "Erro ao salvar evento.", "danger");
    }
  }

  editEvento(id) {
    const ev = this.eventos.find((e) => Number(e.id) === Number(id));
    if (!ev) return;
    document.getElementById("evento-edit-id").value = ev.id;
    document.getElementById("evento-titulo").value = ev.titulo;
    document.getElementById("evento-categoria").value = ev.categoria;
    document.getElementById("evento-data").value = ev.data_evento;
    document.getElementById("evento-desc").value = ev.descricao || "";
    document.getElementById("evento-tempo").value = ev.display_time || 10;
    document.getElementById("evento-slide").checked = Number(ev.exibir_slide) === 1;
    document.getElementById("evento-ticker").checked = Number(ev.exibir_ticker) === 1;
    document.getElementById("evento-titulo").focus();
    window.SenaiA11y?.announce(`Editando evento ${ev.titulo}.`, { speak: true });
  }

  async toggleEvento(id) {
    await fetch(this.apiUrl("backend/api/admin/operacoes.php"), {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ action: "toggle_evento", id }),
    });
    await this.loadOperacoes();
  }

  async deleteEvento(id) {
    if (!confirm("Excluir este evento do calendário?")) return;
    await fetch(this.apiUrl("backend/api/admin/operacoes.php"), {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ action: "delete_evento", id }),
    });
    await this.loadOperacoes();
  }

  renderEventosTable() {
    const tbody = document.getElementById("eventos-table-body");
    if (!tbody) return;
    if (!this.eventos.length) {
      tbody.innerHTML = `<tr><td colspan="6" class="text-center text-muted py-4">Nenhum evento cadastrado. Adicione datas como Mundo SENAI, Provas ou Feriados acima.</td></tr>`;
      return;
    }

    tbody.innerHTML = this.eventos
      .map((e) => {
        const [y, m, d] = (e.data_evento || "").split("-");
        const dataBr = d ? `${d}/${m}/${y}` : e.data_evento;
        const dr = Number(e.dias_restantes);
        const contBadge =
          dr < 0
            ? `<span class="badge bg-secondary">Encerrado</span>`
            : dr === 0
              ? `<span class="badge bg-warning text-dark">É HOJE!</span>`
              : dr === 1
                ? `<span class="badge bg-info text-dark">AMANHÃ</span>`
                : `<span class="badge bg-primary">Faltam ${dr} dias</span>`;
        return `
        <tr>
          <td><span class="room-badge-code">${dataBr}</span></td>
          <td>${contBadge}</td>
          <td class="fw-semibold">${this.escapeHtml(e.titulo)}</td>
          <td><span class="badge bg-light text-dark border">${this.escapeHtml(e.categoria)}</span></td>
          <td>${Number(e.ativo) ? '<span class="badge bg-success">Ativo</span>' : '<span class="badge bg-dark">Pausado</span>'}</td>
          <td class="text-end text-nowrap">
            <button class="btn btn-sm btn-outline-secondary me-1" onclick="window.adminFeatures.toggleEvento(${e.id})" title="Pausar/Ativar" aria-label="${Number(e.ativo) ? "Pausar" : "Ativar"} evento ${this.escapeHtml(e.titulo)}">
              <i class="fas ${Number(e.ativo) ? "fa-pause" : "fa-play"}" aria-hidden="true"></i>
            </button>
            <button class="btn btn-sm btn-outline-primary me-1" onclick="window.adminFeatures.editEvento(${e.id})" title="Editar" aria-label="Editar evento ${this.escapeHtml(e.titulo)}">
              <i class="fas fa-pen" aria-hidden="true"></i>
            </button>
            <button class="btn btn-sm btn-outline-danger" onclick="window.adminFeatures.deleteEvento(${e.id})" title="Excluir" aria-label="Excluir evento ${this.escapeHtml(e.titulo)}">
              <i class="fas fa-trash" aria-hidden="true"></i>
            </button>
          </td>
        </tr>
      `;
      })
      .join("");
  }

  renderIntervaloRows() {
    const container = document.getElementById("intervalos-rows");
    if (!container) return;
    if (!this.intervalosList.length) {
      container.innerHTML = `<div class="text-muted small py-3 text-center border rounded bg-light">Nenhum horário configurado. Clique em "Adicionar Janela de Horário".</div>`;
      return;
    }

    container.innerHTML = this.intervalosList
      .map(
        (w, idx) => `
      <div class="row g-2 p-2 border rounded bg-light align-items-center int-row-item">
        <div class="col-md-3">
          <input type="text" class="form-control form-control-sm int-label" value="${this.escapeHtml(w.label || "")}" placeholder="Nome (ex: Intervalo Noite)" aria-label="Nome do horário ${idx + 1}" required>
        </div>
        <div class="col-md-2">
          <select class="form-select form-select-sm int-tipo" aria-label="Tipo do horário ${idx + 1}">
            <option value="intervalo" ${w.tipo === "troca" ? "" : "selected"}>Intervalo</option>
            <option value="troca" ${w.tipo === "troca" ? "selected" : ""}>Troca de Turno</option>
          </select>
        </div>
        <div class="col-md-2">
          <input type="time" class="form-control form-control-sm int-inicio" value="${this.escapeHtml(w.inicio || "20:40")}" aria-label="Início do horário ${idx + 1}" required>
        </div>
        <div class="col-md-2">
          <input type="time" class="form-control form-control-sm int-fim" value="${this.escapeHtml(w.fim || "21:00")}" aria-label="Término do horário ${idx + 1}" required>
        </div>
        <div class="col-md-2">
          <input type="text" class="form-control form-control-sm int-msg" value="${this.escapeHtml(w.mensagem || "")}" placeholder="Mensagem na TV" aria-label="Mensagem do horário ${idx + 1}">
        </div>
        <div class="col-md-1 text-end">
          <button type="button" class="btn btn-sm btn-outline-danger" onclick="window.adminFeatures.removeIntervaloRow(${idx})" title="Remover" aria-label="Remover janela ${this.escapeHtml(w.label || String(idx + 1))}">
            <i class="fas fa-trash" aria-hidden="true"></i>
          </button>
        </div>
      </div>
    `,
      )
      .join("");
  }

  collectIntervaloRowsFromDom() {
    const rows = Array.from(document.querySelectorAll(".int-row-item"));
    return rows.map((row) => ({
      label: row.querySelector(".int-label")?.value.trim() || "",
      tipo: row.querySelector(".int-tipo")?.value || "intervalo",
      inicio: row.querySelector(".int-inicio")?.value || "",
      fim: row.querySelector(".int-fim")?.value || "",
      mensagem: row.querySelector(".int-msg")?.value.trim() || "",
    }));
  }

  addIntervaloRow() {
    this.intervalosList = this.collectIntervaloRowsFromDom();
    this.intervalosList.push({
      label: "Novo Intervalo",
      tipo: "intervalo",
      inicio: "20:40",
      fim: "21:00",
      mensagem: "Intervalo em andamento.",
    });
    this.renderIntervaloRows();
  }

  removeIntervaloRow(idx) {
    this.intervalosList = this.collectIntervaloRowsFromDom();
    this.intervalosList.splice(idx, 1);
    this.renderIntervaloRows();
  }

  async saveIntervalos() {
    this.intervalosList = this.collectIntervaloRowsFromDom();
    const payload = {
      action: "save_intervalos",
      ativo: document.getElementById("int-ativo")?.checked ? 1 : 0,
      exibir_slide: document.getElementById("int-slide")?.checked ? 1 : 0,
      exibir_ticker: document.getElementById("int-ticker")?.checked ? 1 : 0,
      display_time: Number(document.getElementById("int-tempo")?.value || 10),
      horarios: this.intervalosList,
    };
    const res = await fetch(this.apiUrl("backend/api/admin/operacoes.php"), {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(payload),
    });
    const json = await res.json();
    this.showToast("operacoes-feedback", json.message || "Horários salvos!", json.success ? "success" : "danger");
    await this.loadOperacoes();
  }
}

document.addEventListener("DOMContentLoaded", () => {
  window.adminFeatures = new AdminFeaturesManager();
});
