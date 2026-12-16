/**
 * AdminSlideshow — Controlador do Preview de Slides (Singleton Pattern)
 * Evita vazamento de memória e concorrência de timeouts na área de administração.
 * Suporta mídias locais, drops de notícias, avisos programados,
 * mapas de sala (lista/imagem) e aniversariantes do mês.
 */
class AdminSlideshow {
  constructor() {
    if (AdminSlideshow.instance) {
      AdminSlideshow.instance.destroy();
    }
    AdminSlideshow.instance = this;

    this.uploadedItems = [];
    this.currentIndex = 0;
    this.slideshowTimeout = null;
    this.activeVideoElement = null;
    this.consecutiveFailures = 0;

    // Bind explícito
    this.nextItem = this.nextItem.bind(this);
    this.showItem = this.showItem.bind(this);
    this.showImage = this.showImage.bind(this);
    this.showVideo = this.showVideo.bind(this);
    this.showNewsDrop = this.showNewsDrop.bind(this);
    this.showAviso = this.showAviso.bind(this);
    this.showMapaSalasLista = this.showMapaSalasLista.bind(this);
    this.showMapaSalasImagem = this.showMapaSalasImagem.bind(this);
    this.showAniversariantes = this.showAniversariantes.bind(this);
    this.showQuizDrop = this.showQuizDrop.bind(this);
  }

  /* =========================================================================
     HELPERS
     ========================================================================= */

  resolveUrl(path) {
    if (!path) return "";
    if (/^(https?:|\/\/|data:)/i.test(path)) return path;
    const clean = path.replace(/^\/+/, "");
    const normalized = clean.startsWith("admin/uploads/") ? clean.replace(/^admin\//, "") : clean;
    if (typeof window.getLocalUrl === "function") {
      return window.getLocalUrl(normalized);
    }
    return `../${normalized}`;
  }

  getMediaUrl(item, defaultFolder) {
    if (item && item.url) {
      const parts = item.url.split("/");
      const file = encodeURIComponent(parts.pop());
      return this.resolveUrl([...parts, file].join("/"));
    }
    const rawFile = item.file || item.imageFile || item.foto || "";
    return this.resolveUrl(`uploads/${defaultFolder}/${encodeURIComponent(rawFile)}`);
  }

  escapeHtml(text) {
    const div = document.createElement("div");
    div.textContent = text ?? "";
    return div.innerHTML;
  }

  formatDateTimeBR(sqlDateTime) {
    if (!sqlDateTime) return "";
    const [d, t] = sqlDateTime.split(" ");
    const [y, m, day] = (d || "").split("-");
    return `${day || ""}/${m || ""}/${y || ""} ${t ? t.slice(0, 5) : ""}`;
  }

  getIniciais(nome) {
    return (nome || "SN")
      .trim()
      .split(/\s+/)
      .slice(0, 2)
      .map((p) => p[0]?.toUpperCase() || "")
      .join("");
  }

  /* =========================================================================
     LIFECYCLE
     ========================================================================= */

  start(items) {
    this.cleanupCurrentMedia();
    this.uploadedItems = Array.isArray(items) ? items : [];
    this.currentIndex = 0;
    this.consecutiveFailures = 0;

    const displayArea = document.getElementById("display-area");
    const previewContainer = displayArea?.querySelector(".preview-container");
    if (previewContainer) previewContainer.innerHTML = "";

    if (this.uploadedItems.length === 0) return;

    this.showItem(this.currentIndex);
  }

  showItem(index) {
    const item = this.uploadedItems[index];
    const displayArea = document.getElementById("display-area");
    if (!displayArea || !item) return;

    const previewContainer = displayArea.querySelector(".preview-container");
    if (!previewContainer) return;

    previewContainer.innerHTML = "";
    this.cleanupCurrentMedia();

    switch (item.type) {
      case "image":
        this.showImage(item, previewContainer);
        break;
      case "video":
        this.showVideo(item, previewContainer);
        break;
      case "news_drop":
        this.showNewsDrop(item, previewContainer);
        break;
      case "aviso_programado":
        this.showAviso(item, previewContainer);
        break;
      case "mapa_salas_lista":
        this.showMapaSalasLista(item, previewContainer);
        break;
      case "mapa_salas_imagem":
        this.showMapaSalasImagem(item, previewContainer);
        break;
      case "aniversariantes_mes":
        this.showAniversariantes(item, previewContainer);
        break;
      case "quiz_drop":
        this.showQuizDrop(item, previewContainer);
        break;
      default:
        console.warn("[AdminSlideshow] Tipo desconhecido:", item.type);
        this.slideshowTimeout = setTimeout(() => this.nextItem(), 1000);
    }
  }

  /* =========================================================================
     TIPO: IMAGEM LOCAL
     ========================================================================= */
  showImage(item, container) {
    if (item.exists === false) {
      this.handleMediaLoadFailure(container, `Imagem ausente no servidor: ${item.file || ""}`);
      return;
    }

    const img = document.createElement("img");
    img.src = this.getMediaUrl(item, "photos");
    img.alt = "Preview do Slide";
    img.style.width = "100%";
    img.style.height = "100%";
    img.style.objectFit = "contain";
    img.className = "fade-in";
    img.onload = () => {
      this.consecutiveFailures = 0;
    };
    img.onerror = () => {
      this.handleMediaLoadFailure(container, `Imagem não encontrada (404): ${item.file || ""}`);
    };
    container.appendChild(img);

    const displayTime = (Number(item.display_time) || 5) * 1000;
    this.slideshowTimeout = setTimeout(() => this.nextItem(), displayTime);
  }

  /* =========================================================================
     TIPO: VÍDEO LOCAL
     ========================================================================= */
  showVideo(item, container) {
    const video = document.createElement("video");
    video.src = this.resolveUrl(`uploads/videos/${item.file}`);
    video.style.width = "100%";
    video.style.height = "100%";
    video.style.objectFit = "contain";
    video.autoplay = true;
    video.muted = true;
    video.controls = true;
    video.className = "fade-in";
    container.appendChild(video);

    this.activeVideoElement = video;

    video.play().catch((error) => {
      console.warn("Autoplay bloqueado no preview:", error.message);
      this.nextItem();
    });

    video.onended = () => this.nextItem();
  }

  /* =========================================================================
     TIPO: NEWS DROP
     ========================================================================= */
  showNewsDrop(item, container) {
    const dropsCard = document.createElement("div");
    dropsCard.className = "drops-card fade-in";
    dropsCard.style.width = "100%";
    dropsCard.style.height = "100%";
    dropsCard.style.display = "grid";
    dropsCard.style.gridTemplateColumns = "1.1fr 1fr";
    dropsCard.style.backgroundColor = "#090d16";
    dropsCard.style.color = "white";

    // --- Painel esquerdo (imagem/vídeo/fallback) ---
    const leftPane = document.createElement("div");
    leftPane.className = "drops-image-pane";
    leftPane.style.position = "relative";
    leftPane.style.width = "100%";
    leftPane.style.height = "100%";
    leftPane.style.overflow = "hidden";
    leftPane.style.backgroundColor = "#000";

    const overlayGradient =
      "linear-gradient(90deg, rgba(9,13,22,0) 60%, rgba(9,13,22,1) 100%)";

    let localFallback = this.resolveUrl("assets/images/fallbacks/industria.jpg");
    if (item.isInstagram) {
      localFallback = this.resolveUrl("assets/images/fallbacks/instagram.jpg");
    } else if (item.category && item.category.includes("SENAI")) {
      localFallback = this.resolveUrl("assets/images/fallbacks/senai.jpg");
    } else if (item.category && item.category.includes("FIEMG")) {
      localFallback = this.resolveUrl("assets/images/fallbacks/fiemg.jpg");
    }
    const imgSrc = item.image ? this.resolveUrl(item.image) : localFallback;

    if (item.hasVideo && item.video) {
      leftPane.innerHTML = `
        <video class="drops-img" style="width:100%;height:100%;object-fit:cover;" autoplay muted loop playsinline onerror="this.style.display='none';this.nextElementSibling.style.display='block';">
          <source src="${this.resolveUrl(item.video)}" type="video/mp4">
        </video>
        <img src="${imgSrc}" alt="Notícia" referrerpolicy="no-referrer" onerror="this.onerror=null;this.src='${localFallback}';" style="display:none;width:100%;height:100%;object-fit:cover;">
        <div class="drops-image-overlay" style="position:absolute;inset:0;background:${overlayGradient};"></div>
      `;
      this.activeVideoElement = leftPane.querySelector("video");
    } else {
      leftPane.innerHTML = `
        <img src="${imgSrc}" alt="Notícia" referrerpolicy="no-referrer" onerror="this.onerror=null;this.src='${localFallback}';" class="drops-img" style="width:100%;height:100%;object-fit:cover;">
        <div class="drops-image-overlay" style="position:absolute;inset:0;background:${overlayGradient};"></div>
      `;
    }

    // --- Painel direito (info) ---
    const rightPane = document.createElement("div");
    rightPane.className = "drops-info-pane";
    rightPane.style.padding = "1.5rem";
    rightPane.style.display = "flex";
    rightPane.style.flexDirection = "column";
    rightPane.style.justifyContent = "center";
    rightPane.style.backgroundColor = "#090d16";
    rightPane.style.textAlign = "left";

    rightPane.innerHTML = `
      <div class="drops-badge-row" style="display:flex;gap:8px;margin-bottom:.8rem;align-items:center;">
        <span class="drops-main-tag" style="background:linear-gradient(135deg,#045cac 0%,#00a1e4 100%);color:#fff;padding:4px 10px;font-weight:800;font-size:.65rem;border-radius:4px;text-transform:uppercase;letter-spacing:.5px;">
          <i class="fas fa-bolt me-1 animate-pulse"></i> Drops da Indústria
        </span>
        <span class="drops-category-tag" style="background:rgba(255,255,255,.1);color:#e2e8f0;padding:4px 10px;font-weight:700;font-size:.65rem;border-radius:4px;text-transform:uppercase;">
          ${this.escapeHtml(item.category || "Geral")}
        </span>
      </div>
      <h4 class="drops-headline" style="font-size:1.15rem;font-weight:800;line-height:1.3;color:#fff;margin-bottom:.8rem;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;">
        ${this.escapeHtml(item.title || "")}
      </h4>
      <p class="drops-summary" style="font-size:.8rem;color:#94a3b8;line-height:1.5;margin-bottom:1rem;display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden;">
        ${this.escapeHtml(item.summary || "")}
      </p>
      <div class="drops-source-row" style="display:flex;align-items:center;gap:10px;border-top:1px solid rgba(255,255,255,.08);padding-top:.8rem;font-size:.75rem;color:#64748b;margin-top:auto;">
        <span class="drops-source-badge" style="background:#1e293b;color:#cbd5e1;padding:2px 8px;border-radius:4px;font-weight:600;">
          ${this.escapeHtml(item.source || "SENAI")}
        </span>
        <span><i class="far fa-calendar-alt me-1"></i> ${this.escapeHtml(item.pubDate || "")}</span>
      </div>
    `;

    dropsCard.appendChild(leftPane);
    dropsCard.appendChild(rightPane);
    container.appendChild(dropsCard);

    if (item.hasVideo && this.activeVideoElement) {
      this.activeVideoElement.play().catch(() => {
        this.slideshowTimeout = setTimeout(() => this.nextItem(), 12000);
      });
      this.activeVideoElement.onended = () => this.nextItem();
    } else {
      this.slideshowTimeout = setTimeout(() => this.nextItem(), 12000);
    }
  }

  /* =========================================================================
     TIPO: AVISO PROGRAMADO
     ========================================================================= */
  showAviso(item, container) {
    const a = item.aviso || item;
    const prio = ["urgent", "warning", "info"].includes(a.prioridade)
      ? a.prioridade
      : "warning";

    const paletteMap = {
      urgent: {
        border: "#ef4444",
        badgeBg: "#ef4444",
        badgeColor: "#fff",
        strip: "#ef4444",
        icon: "fa-radiation",
        label: "COMUNICADO URGENTE",
      },
      warning: {
        border: "#f59e0b",
        badgeBg: "#f59e0b",
        badgeColor: "#090d16",
        strip: "#f59e0b",
        icon: "fa-exclamation-triangle",
        label: "ATENÇÃO ALUNOS",
      },
      info: {
        border: "#00a1e4",
        badgeBg: "linear-gradient(135deg,#045cac 0%,#00a1e4 100%)",
        badgeColor: "#fff",
        strip: "#00a1e4",
        icon: "fa-info-circle",
        label: "INFORMATIVO SENAI",
      },
    };
    const p = paletteMap[prio];

    const card = document.createElement("div");
    card.className = `notice-slide-card priority-${prio} fade-in`;
    card.style.cssText = `
      width:100%;height:100%;display:flex;flex-direction:column;justify-content:space-between;
      background:radial-gradient(circle at 20% 20%, #0f1b33 0%, #040811 75%);
      position:relative;overflow:hidden;
    `;
    card.innerHTML = `
      <div style="height:14px;width:100%;flex-shrink:0;background:repeating-linear-gradient(-45deg, ${p.strip}, ${p.strip} 22px, #111827 22px, #111827 44px);"></div>
      <div style="flex:1;min-height:0;padding:clamp(1.2rem,3vmin,3rem) clamp(1.5rem,4.5vmin,4rem);display:flex;flex-direction:column;justify-content:center;">
        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:1rem;margin-bottom:clamp(.8rem,2vmin,1.8rem);">
          <span style="padding:8px 18px;border-radius:6px;font-weight:900;font-size:clamp(.85rem,1.2vw,1.15rem);letter-spacing:2px;text-transform:uppercase;display:inline-flex;align-items:center;gap:8px;background:${p.badgeBg};color:${p.badgeColor};">
            <i class="fas ${p.icon}"></i> ${p.label}
          </span>
          <span style="font-size:clamp(.85rem,1.1vw,1.1rem);font-weight:800;letter-spacing:1.2px;text-transform:uppercase;color:rgba(255,255,255,.85);padding:6px 14px;border:1px solid rgba(255,255,255,.16);border-radius:6px;background:rgba(255,255,255,.04);">
            ${this.escapeHtml(a.titulo || "AVISO")}
          </span>
        </div>
        <div style="background:rgba(11,18,32,.88);border:1px solid rgba(255,255,255,.12);border-left:8px solid ${p.border};border-radius:12px;padding:clamp(1rem,2.4vmin,2.5rem) clamp(1.2rem,2.8vmin,3rem);">
          <p style="font-size:clamp(1.1rem,2.6vw,2.6rem);font-weight:800;line-height:1.3;color:#fff;margin:0;letter-spacing:-.5px;word-break:break-word;">
            ${this.escapeHtml(a.mensagem || "")}
          </p>
        </div>
      </div>
      <div style="flex-shrink:0;padding:.8rem clamp(1.2rem,3vmin,4rem);background:rgba(2,6,23,.92);border-top:1px solid rgba(255,255,255,.08);display:flex;justify-content:space-between;align-items:center;font-family:monospace;font-size:clamp(.7rem,.95vw,.9rem);color:#94a3b8;gap:.5rem;flex-wrap:wrap;">
        <span><i class="fas fa-industry me-2" style="color:#00a1e4;"></i>COMUNICAÇÃO OFICIAL SENAI</span>
        <span><i class="far fa-clock me-2" style="color:#f59e0b;"></i>VÁLIDO ATÉ ${this.formatDateTimeBR(a.fim_em)}</span>
      </div>
    `;
    container.appendChild(card);

    const displayTime = (Number(item.display_time) || 12) * 1000;
    this.slideshowTimeout = setTimeout(() => this.nextItem(), displayTime);
  }

  /* =========================================================================
     TIPO: MAPA DE SALAS — LISTA
     ========================================================================= */
  showMapaSalasLista(item, container) {
    const statusTexts = {
      normal: "EM AULA",
      substituicao: "SUBSTITUIÇÃO",
      alterada: "SALA ALTERADA",
      livre: "DISPONÍVEL",
    };

    const card = document.createElement("div");
    card.className = "rooms-slide-card fade-in";
    card.style.cssText = `
      width:100%;height:100%;display:flex;flex-direction:column;
      background:radial-gradient(circle at 80% 10%, #0b1e3b 0%, #040811 75%);
      padding:clamp(1rem,2.2vmin,2rem) clamp(1.2rem,3vmin,3rem);
    `;

    const roomsHtml = (item.rooms || [])
      .map((r) => {
        const st = r.status || "normal";
        const statusColor =
          st === "substituicao"
            ? "#f59e0b"
            : st === "alterada"
              ? "#ef4444"
              : st === "livre"
                ? "#10b981"
                : "#00a1e4";
        return `
        <div style="background:linear-gradient(135deg,rgba(15,23,42,.94) 0%,rgba(9,14,26,.98) 100%);border:1px solid rgba(255,255,255,.1);border-left:6px solid ${statusColor};border-radius:10px;padding:clamp(.6rem,1.2vmin,1.1rem) clamp(.8rem,1.4vmin,1.4rem);display:flex;flex-direction:column;justify-content:space-between;gap:.4rem;min-height:0;box-shadow:0 12px 30px rgba(0,0,0,.45);">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap;">
            <span style="font-family:monospace;font-size:clamp(.85rem,1.2vw,1.15rem);font-weight:900;color:#38bdf8;background:rgba(0,161,228,.12);padding:3px 10px;border-radius:5px;border:1px solid rgba(0,161,228,.3);">
              ${this.escapeHtml(r.sala || "")}
            </span>
            <span style="font-size:clamp(.62rem,.8vw,.75rem);font-weight:800;padding:3px 9px;border-radius:4px;text-transform:uppercase;letter-spacing:.7px;color:${statusColor};background:rgba(255,255,255,.06);border:1px solid ${statusColor}66;white-space:nowrap;">
              ${statusTexts[st] || "EM AULA"}
            </span>
          </div>
          <div style="font-size:clamp(.9rem,1.4vw,1.4rem);font-weight:800;color:#fff;line-height:1.2;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;">
            ${this.escapeHtml(r.curso || "")}
          </div>
          <div style="display:flex;justify-content:space-between;align-items:center;font-size:clamp(.7rem,1vw,1rem);color:#cbd5e1;border-top:1px solid rgba(255,255,255,.08);padding-top:.4rem;gap:.4rem;flex-wrap:wrap;">
            <span><i class="fas fa-user-tie me-1"></i>Instrutor: <strong style="color:#fbbf24;">${this.escapeHtml(r.instrutor || "")}</strong></span>
            <span style="font-family:monospace;color:#38bdf8;">${this.escapeHtml((r.turno || "").toUpperCase())}</span>
          </div>
        </div>
      `;
      })
      .join("");

    card.innerHTML = `
      <div style="flex-shrink:0;display:flex;justify-content:space-between;align-items:center;padding-bottom:.9rem;margin-bottom:1rem;border-bottom:2px solid rgba(0,161,228,.35);gap:1rem;flex-wrap:wrap;">
        <h2 style="font-size:clamp(1rem,1.9vw,2rem);font-weight:900;letter-spacing:1px;color:#fff;text-transform:uppercase;margin:0;display:flex;align-items:center;gap:.7rem;">
          <i class="fas fa-door-open" style="color:#f59e0b;"></i> ${this.escapeHtml(item.titulo || "MAPA DE SALAS")}
        </h2>
        <span style="font-family:monospace;font-size:clamp(.75rem,.95vw,.9rem);font-weight:800;background:rgba(0,161,228,.16);color:#38bdf8;border:1px solid rgba(0,161,228,.4);padding:5px 12px;border-radius:5px;white-space:nowrap;">
          PAINEL ${item.page || 1}/${item.totalPages || 1}
        </span>
      </div>
      <div style="flex:1;min-height:0;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));grid-template-rows:repeat(3,minmax(0,1fr));gap:clamp(.55rem,1.2vmin,1rem);overflow:hidden;">
        ${roomsHtml}
      </div>
    `;
    container.appendChild(card);

    const displayTime = (Number(item.display_time) || 14) * 1000;
    this.slideshowTimeout = setTimeout(() => this.nextItem(), displayTime);
  }

  /* =========================================================================
     TIPO: MAPA DE SALAS — IMAGEM
     ========================================================================= */
  showMapaSalasImagem(item, container) {
    const img = document.createElement("img");
    img.src = this.resolveUrl(`uploads/salas/${item.imageFile}`);
    img.alt = item.titulo || "Mapa de Salas SENAI";
    img.style.width = "100%";
    img.style.height = "100%";
    img.style.objectFit = "contain";
    img.className = "fade-in";
    container.appendChild(img);

    const displayTime = (Number(item.display_time) || 14) * 1000;
    this.slideshowTimeout = setTimeout(() => this.nextItem(), displayTime);
  }

  /* =========================================================================
     TIPO: ANIVERSARIANTES DO MÊS
     ========================================================================= */
  showAniversariantes(item, container) {
    const meses = [
      "",
      "JANEIRO",
      "FEVEREIRO",
      "MARÇO",
      "ABRIL",
      "MAIO",
      "JUNHO",
      "JULHO",
      "AGOSTO",
      "SETEMBRO",
      "OUTUBRO",
      "NOVEMBRO",
      "DEZEMBRO",
    ];

    const itemsHtml = (item.items || [])
      .map((a) => {
        const dia = String(a.dia).padStart(2, "0");
        const mes = String(a.mes).padStart(2, "0");
        const isToday = Boolean(a.is_today);

        const avatarInner = a.foto
          ? `<img src="${this.resolveUrl(`uploads/aniversariantes/${a.foto}`)}" alt="${this.escapeHtml(a.nome)}" style="width:100%;height:100%;object-fit:cover;">`
          : `<span>${this.escapeHtml(this.getIniciais(a.nome))}</span>`;

        return `
        <div style="background:${isToday ? "linear-gradient(145deg,rgba(45,31,8,.92) 0%,rgba(15,23,42,.96) 100%)" : "linear-gradient(145deg,rgba(15,23,42,.94) 0%,rgba(9,14,26,.98) 100%)"};border:1px solid ${isToday ? "rgba(245,158,11,.75)" : "rgba(255,255,255,.12)"};border-top:4px solid ${isToday ? "#f59e0b" : "#00a1e4"};border-radius:12px;padding:clamp(.6rem,1.3vmin,1.1rem) clamp(.7rem,1.4vmin,1.3rem);display:flex;align-items:center;gap:clamp(.6rem,1vmin,1rem);min-height:0;overflow:hidden;${isToday ? "box-shadow:0 0 28px rgba(245,158,11,.28),0 12px 30px rgba(0,0,0,.5);" : "box-shadow:0 12px 30px rgba(0,0,0,.4);"}">
          <div style="width:clamp(48px,8vmin,110px);height:clamp(48px,8vmin,110px);border-radius:50%;background:linear-gradient(135deg,#045cac 0%,#00a1e4 100%);border:${isToday ? "3px solid #f59e0b" : "3px solid rgba(255,255,255,.25)"};display:flex;align-items:center;justify-content:center;font-size:clamp(.9rem,1.8vmin,1.6rem);font-weight:900;color:#fff;flex-shrink:0;overflow:hidden;${isToday ? "box-shadow:0 0 18px rgba(245,158,11,.5);" : ""}">
            ${avatarInner}
          </div>
          <div style="min-width:0;flex:1;display:flex;flex-direction:column;justify-content:center;gap:2px;">
            <div style="display:flex;align-items:center;gap:5px;flex-wrap:wrap;margin-bottom:2px;">
              <span style="font-family:monospace;font-size:clamp(.68rem,.95vw,.95rem);font-weight:900;background:rgba(0,161,228,.16);color:#38bdf8;padding:2px 8px;border-radius:5px;">
                <i class="far fa-calendar-alt me-1"></i>${dia}/${mes}
              </span>
              ${isToday ? `<span style="font-size:clamp(.55rem,.7vw,.7rem);font-weight:900;background:#f59e0b;color:#090d16;padding:2px 8px;border-radius:5px;text-transform:uppercase;letter-spacing:.4px;">🎂 HOJE!</span>` : ""}
            </div>
            <div style="font-size:clamp(.85rem,1.4vw,1.4rem);font-weight:800;color:${isToday ? "#fef3c7" : "#fff"};line-height:1.2;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;word-break:break-word;">
              ${this.escapeHtml(a.nome || "")}
            </div>
            <div style="font-size:clamp(.65rem,.9vw,.95rem);color:${isToday ? "#fcd34d" : "#cbd5e1"};white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
              ${this.escapeHtml(a.setor_cargo || "Equipe SENAI")}
            </div>
          </div>
        </div>
      `;
      })
      .join("");

    const card = document.createElement("div");
    card.className = "birthdays-slide-card fade-in";
    card.style.cssText = `
      width:100%;height:100%;display:flex;flex-direction:column;
      background:radial-gradient(circle at 50% 0%, rgba(245,158,11,.14) 0%, transparent 55%),
                 radial-gradient(circle at 50% 100%, #10254a 0%, #040811 75%);
      padding:clamp(1rem,2.2vmin,2rem) clamp(1.2rem,3vmin,3rem);
      position:relative;overflow:hidden;
    `;

    card.innerHTML = `
      <div style="flex-shrink:0;display:flex;justify-content:space-between;align-items:center;padding-bottom:.9rem;margin-bottom:1rem;border-bottom:2px solid rgba(245,158,11,.45);gap:1rem;flex-wrap:wrap;">
        <h2 style="font-size:clamp(1rem,1.9vw,2.1rem);font-weight:900;color:#fff;text-transform:uppercase;margin:0;display:flex;align-items:center;gap:.7rem;letter-spacing:1px;">
          <i class="fas fa-birthday-cake" style="color:#f59e0b;"></i> ${this.escapeHtml(item.titulo || "ANIVERSARIANTES DO MÊS")}
        </h2>
        <span style="font-family:monospace;font-size:clamp(.7rem,1vw,1.05rem);font-weight:900;background:linear-gradient(135deg,#f59e0b 0%,#d97706 100%);color:#090d16;padding:6px 14px;border-radius:6px;text-transform:uppercase;letter-spacing:.8px;white-space:nowrap;">
          ${meses[Number(item.mesAtual)] || ""} • ${item.page || 1}/${item.totalPages || 1}
        </span>
      </div>
      <div style="flex:1;min-height:0;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));grid-template-rows:repeat(2,minmax(0,1fr));gap:clamp(.55rem,1.2vmin,1rem);overflow:hidden;">
        ${itemsHtml}
      </div>
    `;
    container.appendChild(card);

    const displayTime = (Number(item.display_time) || 12) * 1000;
    this.slideshowTimeout = setTimeout(() => this.nextItem(), displayTime);
  }

  /* =========================================================================
     TIPO: QUIZ TÉCNICO DO DIA
     ========================================================================= */
  showQuizDrop(item, container) {
    const q = item.quiz || item;
    const letras = ["A", "B", "C"];
    const card = document.createElement("div");
    card.className = "fade-in";
    card.style.cssText =
      "width:100%;height:100%;display:flex;flex-direction:column;justify-content:center;padding:1.5rem 2rem;background:radial-gradient(circle at 20% 20%,#0f2347 0%,#040811 80%);color:#fff;text-align:left;";
    card.innerHTML = `
      <div style="display:flex;gap:8px;margin-bottom:.75rem;">
        <span style="background:linear-gradient(135deg,#045cac 0%,#00a1e4 100%);padding:4px 10px;border-radius:4px;font-weight:800;font-size:.7rem;">QUIZ TÉCNICO • IA</span>
        <span style="background:rgba(255,255,255,.1);padding:4px 10px;border-radius:4px;font-weight:700;font-size:.7rem;">${this.escapeHtml(q.category || "SENAI")}</span>
      </div>
      <h4 style="font-size:1.25rem;font-weight:800;margin-bottom:1rem;">${this.escapeHtml(q.question || "")}</h4>
      <div style="display:flex;flex-direction:column;gap:.5rem;margin-bottom:1rem;">
        ${(q.options || [])
          .slice(0, 3)
          .map(
            (opt, idx) => `
          <div style="padding:.6rem .9rem;border-radius:8px;border:1px solid ${opt === q.correct_option ? "#10b981" : "rgba(255,255,255,.15)"};background:${opt === q.correct_option ? "rgba(16,185,129,.16)" : "rgba(255,255,255,.04)"};font-weight:700;font-size:.9rem;">
            <span style="color:#38bdf8;margin-right:8px;">${letras[idx]})</span> ${this.escapeHtml(opt)}
          </div>
        `,
          )
          .join("")}
      </div>
      <div style="font-size:.82rem;color:#a7f3d0;background:rgba(16,185,129,.12);padding:.65rem .9rem;border-radius:8px;border-left:4px solid #10b981;">
        <strong>Resposta:</strong> ${this.escapeHtml(q.explanation || "")}
      </div>
    `;
    container.appendChild(card);
    this.slideshowTimeout = setTimeout(() => this.nextItem(), 12000);
  }

  /* =========================================================================
     NAVEGAÇÃO & LIMPEZA
     ========================================================================= */
  nextItem() {
    if (this.uploadedItems.length === 0) return;
    this.currentIndex = (this.currentIndex + 1) % this.uploadedItems.length;
    this.showItem(this.currentIndex);
  }

  cleanupCurrentMedia() {
    if (this.slideshowTimeout) {
      clearTimeout(this.slideshowTimeout);
      this.slideshowTimeout = null;
    }
    if (this.activeVideoElement) {
      try {
        this.activeVideoElement.pause();
        this.activeVideoElement.onended = null;
        this.activeVideoElement.onerror = null;
        this.activeVideoElement.onloadeddata = null;
        this.activeVideoElement.removeAttribute("src");
        this.activeVideoElement.load();
      } catch (_) {}
      this.activeVideoElement = null;
    }
  }

  destroy() {
    this.cleanupCurrentMedia();
    this.uploadedItems = [];
    this.currentIndex = 0;
    const displayArea = document.getElementById("display-area");
    const previewContainer = displayArea?.querySelector(".preview-container");
    if (previewContainer) previewContainer.innerHTML = "";
  }
}

/* ============================================================================
   API PÚBLICA
   ============================================================================ */
window.startSlideshow = function (items) {
  const previewer = new AdminSlideshow();
  previewer.start(items);
};

/* ============================================================================
   SIDEBAR DRAWER (mobile / tablet)
   ============================================================================ */
(function initSidebarDrawer() {
  const ready = () => {
    const sidebar = document.querySelector(".sidebar");
    const toggle = document.getElementById("sidebar-toggle");
    const backdrop = document.getElementById("sidebar-backdrop");
    if (!sidebar || !toggle || !backdrop) return;

    const isMobile = () => window.matchMedia("(max-width: 1024px)").matches;

    const close = () => {
      sidebar.classList.remove("is-open");
      backdrop.classList.remove("is-open");
      document.body.style.overflow = "";
    };

    const open = () => {
      sidebar.classList.add("is-open");
      backdrop.classList.add("is-open");
      document.body.style.overflow = "hidden";
    };

    toggle.addEventListener("click", (e) => {
      e.stopPropagation();
      if (sidebar.classList.contains("is-open")) {
        close();
      } else {
        open();
      }
    });

    backdrop.addEventListener("click", close);

    // Fecha ao clicar em qualquer nav-link em mobile
    sidebar.querySelectorAll(".nav-link").forEach((link) => {
      link.addEventListener("click", () => {
        if (isMobile()) close();
      });
    });

    // Fecha ao apertar ESC
    document.addEventListener("keydown", (e) => {
      if (e.key === "Escape") close();
    });

    // Se redimensionar para desktop, garante que drawer feche
    window.addEventListener("resize", () => {
      if (!isMobile()) close();
    });
  };

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", ready, { once: true });
  } else {
    ready();
  }
})();
