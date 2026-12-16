/**
 * MediaManager - Controlador de Campanhas, Uploads e Drops da Indústria com IA (Painel Admin)
 */
class MediaManager {
  constructor() {
    this.selectedFiles = [];
    this.uploadedItems = [];
    this.MAX_UPLOAD_SIZE = 500 * 1024 * 1024; // 500MB
    this.allowedTypes = [
      "image/jpeg",
      "image/png",
      "image/gif",
      "video/mp4",
      "video/webm",
      "video/quicktime",
    ];

    this.initElements();
    this.setupEventListeners();
    this.updateUploadedList();
  }

  resolveUrl(path) {
    if (!path) return "";
    if (/^(https?:|\/\/|data:)/i.test(path)) return path;
    const normalized = path.startsWith("admin/uploads/") ? path.replace(/^admin\//, "") : path;
    if (typeof window.getLocalUrl === "function") {
      return window.getLocalUrl(normalized);
    }
    return `../${normalized.replace(/^\/+/, "")}`;
  }

  getMediaUrl(item) {
    if (item && item.url) {
      const parts = item.url.split("/");
      const file = encodeURIComponent(parts.pop());
      return this.resolveUrl([...parts, file].join("/"));
    }
    const folder = item.type === "image" ? "photos" : "videos";
    return this.resolveUrl(`uploads/${folder}/${encodeURIComponent(item.file)}`);
  }

  escapeHtml(text) {
    const div = document.createElement("div");
    div.textContent = text ?? "";
    return div.innerHTML;
  }

  initElements() {
    this.elements = {
      dropZone: document.getElementById("drop-zone"),
      fileInput: document.getElementById("file-input"),
      feedbackMessage: document.getElementById("feedback-message"),
      filePreviewList: document.getElementById("file-preview-list"),
      uploadedList: document.getElementById("uploaded-list"),
      uploadButton: document.getElementById("upload-btn"),
      progressContainer: document.getElementById("progress-container"),
      progressBar: document.getElementById("progress-bar"),
      progressPercentage: document.getElementById("progress-percentage"),
      searchInput: document.getElementById("searchInput"),
      refreshBtn: document.getElementById("refreshBtn"),
      totalItems: document.getElementById("totalItems"),
      totalImages: document.getElementById("totalImages"),
      totalVideos: document.getElementById("totalVideos"),
      displayArea: document.getElementById("display-area"),
      previewContainer: document.querySelector(
        "#display-area .preview-container",
      ),
      btnAiTip: document.getElementById("btn-ai-tip"),
      modalBtnRegenerate: document.getElementById("modal-btn-regenerate"),
      modalAiCategory: document.getElementById("modal-ai-category"),
      modalAiTitle: document.getElementById("modal-ai-title"),
      modalAiSummary: document.getElementById("modal-ai-summary"),
    };
  }

  setupEventListeners() {
    const {
      dropZone,
      fileInput,
      uploadButton,
      refreshBtn,
      searchInput,
      btnAiTip,
      modalBtnRegenerate,
    } = this.elements;

    if (dropZone && fileInput) {
      dropZone.addEventListener("click", () => fileInput.click());
      dropZone.addEventListener("keydown", (e) => {
        if (e.key === "Enter" || e.key === " ") {
          e.preventDefault();
          fileInput.click();
        }
      });
      dropZone.addEventListener("dragover", (e) => this.handleDragOver(e));
      dropZone.addEventListener("dragleave", () => this.handleDragLeave());
      dropZone.addEventListener("drop", (e) => this.handleDrop(e));
    }

    if (fileInput)
      fileInput.addEventListener("change", (e) => this.handleFileSelect(e));
    if (uploadButton)
      uploadButton.addEventListener("click", () => this.uploadFiles());
    if (refreshBtn)
      refreshBtn.addEventListener("click", () => this.updateUploadedList());
    if (searchInput)
      searchInput.addEventListener("input", (e) => this.handleSearch(e));

    if (btnAiTip)
      btnAiTip.addEventListener("click", () => this.generateAiTip(true));
    if (modalBtnRegenerate)
      modalBtnRegenerate.addEventListener("click", () =>
        this.generateAiTip(true),
      );

    const btnAiNews = document.getElementById("btn-ai-news-refresh");
    if (btnAiNews) {
      btnAiNews.addEventListener("click", async () => {
        const orig = btnAiNews.innerHTML;
        btnAiNews.disabled = true;
        btnAiNews.innerHTML =
          '<i class="fas fa-spinner fa-spin me-2"></i>Buscando na web com Gemini...';
        try {
          const res = await fetch(
            `../backend/services/news_drops.php?force=1&_t=${Date.now()}`,
            {
              cache: "no-store",
            },
          );
          if (!res.ok) throw new Error(`HTTP ${res.status}`);
          if (window.DropsEngineInstance) {
            window.DropsEngineInstance.lastFetchTime = 0;
            window.DropsEngineInstance.cachedDrops = [];
          }
          await this.updateUploadedList(true);
          this.showFeedback(
            "📰 Notícias recentes pesquisadas e atualizadas pelo Gemini!",
            "success",
          );
        } catch (e) {
          this.showFeedback(
            "Erro ao buscar notícias recentes com IA.",
            "danger",
          );
        } finally {
          btnAiNews.disabled = false;
          btnAiNews.innerHTML = orig;
        }
      });
    }
  }

  async generateAiTip(force = true) {
    const {
      btnAiTip,
      modalBtnRegenerate,
      modalAiCategory,
      modalAiTitle,
      modalAiSummary,
    } = this.elements;

    const originalTextBtn = btnAiTip ? btnAiTip.innerHTML : "";
    const originalTextModal = modalBtnRegenerate
      ? modalBtnRegenerate.innerHTML
      : "";

    if (btnAiTip) {
      btnAiTip.disabled = true;
      btnAiTip.innerHTML =
        '<i class="fas fa-spinner fa-spin me-2"></i>Gerando com Gemini IA...';
    }
    if (modalBtnRegenerate) {
      modalBtnRegenerate.disabled = true;
      modalBtnRegenerate.innerHTML =
        '<i class="fas fa-spinner fa-spin me-2"></i>Criando nova dica...';
    }

    try {
      const url = `../backend/services/gemini_ai.php?action=daily_tip${force ? "&force=1" : ""}&_t=${Date.now()}`;
      const response = await fetch(url, { cache: "no-store" });
      if (!response.ok) throw new Error(`HTTP ${response.status}`);
      const data = await response.json();

      if (data && data.title && data.summary) {
        if (modalAiTitle) modalAiTitle.textContent = data.title;
        if (modalAiSummary) modalAiSummary.textContent = data.summary;
        if (modalAiCategory)
          modalAiCategory.textContent = data.category || "Inovação SENAI";

        const modalElement = document.getElementById("aiTipModal");
        if (modalElement && window.bootstrap) {
          const aiModal = bootstrap.Modal.getOrCreateInstance(modalElement);
          aiModal.show();
        }

        if (window.DropsEngineInstance) {
          window.DropsEngineInstance.lastAiFetchTime = 0;
          window.DropsEngineInstance.cachedAiDrops = [];
          window.DropsEngineInstance.lastFetchTime = 0;
          window.DropsEngineInstance.cachedDrops = [];
        }

        await this.updateUploadedList(true);

        this.showFeedback(
          "✨ Nova Dica da Indústria gerada e adicionada aos slides!",
          "success",
        );
      } else {
        throw new Error("Resposta inválida da IA.");
      }
    } catch (error) {
      console.error("Erro ao gerar dica com IA:", error);
      this.showFeedback(
        "Não foi possível conectar com a IA no momento. Tente novamente.",
        "danger",
      );
    } finally {
      if (btnAiTip) {
        btnAiTip.disabled = false;
        btnAiTip.innerHTML = originalTextBtn;
      }
      if (modalBtnRegenerate) {
        modalBtnRegenerate.disabled = false;
        modalBtnRegenerate.innerHTML = originalTextModal;
      }
    }
  }

  async updateUploadedList(forceDrops = false) {
    try {
      const response = await fetch("../backend/api/admin/media_list.php", {
        cache: "no-store",
      });
      const responseText = await response.text();

      try {
        this.uploadedItems = JSON.parse(responseText);
      } catch (parseErr) {
        console.error("Erro de parse na listagem de uploads:", responseText);
        throw new Error("O servidor retornou uma resposta não-JSON.");
      }

      if (!Array.isArray(this.uploadedItems)) {
        this.uploadedItems = this.uploadedItems.data || [];
      }

      this.renderUploadedItems();
      this.updateStats();

      let activeNewsDrops = [];
      if (window.DropsEngineInstance) {
        try {
          activeNewsDrops =
            await window.DropsEngineInstance.fetchAndProcessDrops(forceDrops);
        } catch (err) {
          console.warn("DropsEngine indisponível:", err.message);
        }
      }

      this.renderActiveDropsGrid(activeNewsDrops);

      const combinedQueue = [];
      let localIdx = 0;
      let newsIdx = 0;

      // Se acabou de gerar uma dica/notícia, exibe o primeiro drop imediatamente no preview
      if (forceDrops && newsIdx < activeNewsDrops.length) {
        combinedQueue.push(activeNewsDrops[newsIdx++]);
      }

      while (
        localIdx < this.uploadedItems.length ||
        newsIdx < activeNewsDrops.length
      ) {
        for (let k = 0; k < 2 && localIdx < this.uploadedItems.length; k++) {
          combinedQueue.push(this.uploadedItems[localIdx++]);
        }
        if (newsIdx < activeNewsDrops.length) {
          combinedQueue.push(activeNewsDrops[newsIdx++]);
        }
      }

      if (combinedQueue.length === 0) {
        combinedQueue.push(...this.uploadedItems);
      }

      const { displayArea } = this.elements;
      if (displayArea) {
        const playableQueue = combinedQueue.filter((item) => item && item.exists !== false);
        if (playableQueue.length > 0) {
          displayArea.classList.remove("d-none");
          if (window.startSlideshow) {
            window.startSlideshow(playableQueue);
          }
        } else {
          displayArea.classList.add("d-none");
        }
      }
    } catch (error) {
      console.error("Erro no carregamento de uploads:", error);
      this.showFeedback(
        "Não foi possível carregar a lista de arquivos.",
        "danger",
      );
    }
  }

  renderActiveDropsGrid(newsDrops) {
    let dropsCard = document.getElementById("admin-drops-card");
    if (!dropsCard) {
      dropsCard = document.createElement("section");
      dropsCard.id = "admin-drops-card";
      dropsCard.className = "card industrial-card border-0 shadow-sm mt-4";

      const uploadedCard = this.elements.uploadedList
        ? this.elements.uploadedList.closest(".card")
        : null;
      if (uploadedCard) {
        uploadedCard.parentNode.insertBefore(
          dropsCard,
          uploadedCard.nextSibling,
        );
      }
    }

    if (!newsDrops || newsDrops.length === 0) {
      dropsCard.innerHTML = `
        <div class="industrial-card-header">
          <h5 class="industrial-section-title mb-0"><i class="fas fa-bolt me-2 text-warning"></i>Notícias em Tempo Real & IA</h5>
        </div>
        <div class="card-body p-4 text-center text-muted">
          <i class="fas fa-unlink fa-2x mb-2 text-warning"></i>
          <p class="mb-0 small">Aguardando conexão com os feeds e IA...</p>
        </div>
      `;
      return;
    }

    let html = `
      <div class="industrial-card-header d-flex justify-content-between align-items-center">
        <h5 class="industrial-section-title mb-0">
          <i class="fas fa-bolt me-2 text-warning"></i>Fila de Drops da Indústria & IA
        </h5>
        <span class="badge bg-primary rounded-pill">${newsDrops.length} Slides</span>
      </div>
      <div class="card-body p-4">
        <div class="row g-3">
    `;

    newsDrops.forEach((item) => {
      const isQuiz = item.type === "quiz_drop";
      const isVideo = item.hasVideo && item.video;
      const isAi = !!item.isAi || isQuiz;
      const titleText = isQuiz
        ? item.question || "Quiz Técnico"
        : item.title || "";
      const summaryText = isQuiz
        ? "Resposta: " + (item.correct_option || "")
        : item.summary || "";

      const fallbackImg = this.resolveUrl(
        item.isInstagram
          ? "assets/images/fallbacks/instagram.jpg"
          : item.category && item.category.includes("FIEMG")
            ? "assets/images/fallbacks/fiemg.jpg"
            : item.category && item.category.includes("SENAI")
              ? "assets/images/fallbacks/senai.jpg"
              : "assets/images/fallbacks/industria.jpg",
      );
      const imgToShow = item.image ? this.resolveUrl(item.image) : fallbackImg;

      const mediaHtml = isVideo
        ? `<video class="img-fluid rounded" style="height: 100px; width: 100%; object-fit: cover;" muted preload="metadata"><source src="${this.resolveUrl(item.video)}#t=0.5" type="video/mp4"></video>`
        : `<img src="${imgToShow}" alt="Notícia" referrerpolicy="no-referrer" onerror="this.onerror=null;this.src='${fallbackImg}';" class="img-fluid rounded" style="height: 100px; width: 100%; object-fit: cover;">`;

      html += `
        <div class="col-12 col-xl-6">
          <div class="p-3 border rounded ${isAi ? "border-primary bg-primary bg-opacity-10" : "bg-light"} d-flex gap-3 h-100">
            <div style="width: 120px; flex-shrink: 0;" class="position-relative">
              ${mediaHtml}
              ${isAi ? '<span class="badge bg-primary position-absolute bottom-0 start-0 m-1" style="font-size:0.6rem;"><i class="fas fa-robot"></i> IA</span>' : ""}
            </div>
            <div class="flex-grow-1" style="min-width: 0;">
              <div class="d-flex justify-content-between align-items-center mb-1">
                <span class="badge ${isAi ? "bg-primary" : "bg-secondary"}" style="font-size: 0.7rem;">${this.escapeHtml(item.category || "Geral")}</span>
                <span class="text-muted" style="font-size: 0.7rem;">${this.escapeHtml(item.pubDate || "")}</span>
              </div>
              <h6 class="text-dark fw-bold text-truncate mb-1" style="font-size: 0.85rem;" title="${this.escapeHtml(titleText)}">${this.escapeHtml(titleText)}</h6>
              <p class="text-muted mb-0 text-truncate" style="font-size: 0.75rem;">${this.escapeHtml(summaryText)}</p>
              <div class="text-end mt-2" style="font-size: 0.7rem;">
                <span class="text-primary fw-semibold"><i class="fas fa-globe me-1"></i>${this.escapeHtml(item.source || "Feed")}</span>
              </div>
            </div>
          </div>
        </div>
      `;
    });

    html += `</div></div>`;
    dropsCard.innerHTML = html;
  }

  renderUploadedItems(items = this.uploadedItems) {
    const { uploadedList } = this.elements;
    if (!uploadedList) return;

    uploadedList.innerHTML = items.length ? "" : this.getEmptyStateHTML();

    items.forEach((item) => {
      const card = document.createElement("div");
      card.className = "col-12 col-md-6 col-lg-4 d-flex align-items-stretch";

      const itemElement = document.createElement("div");
      itemElement.className = "media-item w-100 d-flex flex-column";
      itemElement.innerHTML = this.getMediaItemHTML(item);

      if (item.type === "image") {
        const input = itemElement.querySelector("input");
        const saveBtn = itemElement.querySelector(".save-btn");
        if (saveBtn && input) {
          saveBtn.addEventListener("click", () =>
            this.updateTime(item.id, input.value),
          );
        }
      }

      const piBtn = itemElement.querySelector(".toggle-pi-btn");
      if (piBtn) {
        piBtn.addEventListener("click", () => this.togglePiVisibility(item.id));
      }

      const deleteBtn = itemElement.querySelector(".delete-btn");
      if (deleteBtn) {
        deleteBtn.addEventListener("click", () => this.deleteItem(item.id));
      }

      card.appendChild(itemElement);
      uploadedList.appendChild(card);
    });
  }

  getMediaItemHTML(item) {
    const isImage = item.type === "image";
    const badgeColor = isImage ? "success" : "info";
    const badgeText = isImage ? "Imagem" : "Vídeo";

    const mediaSrc = this.getMediaUrl(item);

    let previewContent;
    if (item.exists === false) {
      previewContent = `
        <div class="d-flex flex-column align-items-center justify-content-center w-100 h-100 text-warning bg-dark p-3 text-center">
          <i class="fas fa-exclamation-triangle fa-2x mb-2"></i>
          <small class="fw-semibold">Arquivo ausente no servidor</small>
        </div>
        <div class="media-type-icon"><i class="fas ${isImage ? "fa-image" : "fa-video"}"></i></div>`;
    } else if (isImage) {
      previewContent = `<img src="${mediaSrc}" alt="${this.escapeHtml(item.file)}" class="img-fluid rounded" onerror="this.outerHTML='<div class=&quot;d-flex flex-column align-items-center justify-content-center w-100 h-100 text-warning bg-dark p-3 text-center&quot;><i class=&quot;fas fa-exclamation-triangle fa-2x mb-2&quot;></i><small class=&quot;fw-semibold&quot;>Imagem não encontrada</small></div>'">
         <div class="media-type-icon"><i class="fas fa-image"></i></div>`;
    } else {
      previewContent = `<video class="img-fluid rounded" src="${mediaSrc}#t=0.5" muted preload="metadata" onerror="this.outerHTML='<div class=&quot;d-flex flex-column align-items-center justify-content-center w-100 h-100 text-warning bg-dark p-3 text-center&quot;><i class=&quot;fas fa-exclamation-triangle fa-2x mb-2&quot;></i><small class=&quot;fw-semibold&quot;>Vídeo não encontrado</small></div>'"></video>
         <div class="media-type-icon"><i class="fas fa-video"></i></div>`;
    }

    const sizeMb = item.size_bytes ? item.size_bytes / (1024 * 1024) : 0;
    const isHeavyVideo = !isImage && sizeMb > 25;
    const isHiddenPi = Number(item.ocultar_pi) === 1;

    const actionsContent = isImage
      ? `<div class="d-flex align-items-center justify-content-between gap-2 mt-auto">
          <div class="input-group input-group-sm" style="max-width: 140px;">
            <input type="number" class="form-control" value="${item.display_time || 5}" min="1" max="60" aria-label="Tempo em segundos da imagem ${this.escapeHtml(item.file)}">
            <span class="input-group-text">s</span>
          </div>
          <div class="d-flex gap-1">
            <button class="btn btn-sm btn-success save-btn" title="Salvar alteração de tempo" aria-label="Salvar tempo da imagem ${this.escapeHtml(item.file)}"><i class="fas fa-check" aria-hidden="true"></i></button>
            <button class="btn btn-sm btn-outline-danger delete-btn" title="Remover mídia" aria-label="Excluir imagem ${this.escapeHtml(item.file)}"><i class="fas fa-trash" aria-hidden="true"></i></button>
          </div>
         </div>`
      : `<div class="d-flex flex-column gap-2 mt-auto">
          ${isHeavyVideo ? '<span class="badge bg-warning text-dark text-start"><i class="fas fa-exclamation-triangle me-1"></i>Vídeo pesado (' + sizeMb.toFixed(1) + " MB) p/ Pi Zero W</span>" : ""}
          <div class="d-flex gap-1">
            <button class="btn btn-sm ${isHiddenPi ? "btn-warning text-dark" : "btn-outline-secondary"} toggle-pi-btn flex-grow-1" title="Ocultar ou exibir no Raspberry Pi Zero W">
              <i class="fas ${isHiddenPi ? "fa-eye-slash" : "fa-microchip"} me-1"></i>${isHiddenPi ? "Oculto no Pi" : "Visível no Pi"}
            </button>
            <button class="btn btn-sm btn-outline-danger delete-btn" title="Remover mídia" aria-label="Excluir vídeo ${this.escapeHtml(item.file)}"><i class="fas fa-trash" aria-hidden="true"></i></button>
          </div>
         </div>`;

    return `
      <div class="media-preview">
        ${previewContent}
      </div>
      <div class="media-info d-flex flex-column flex-grow-1 p-3">
        <h6 class="media-title text-truncate mb-2" title="${this.escapeHtml(item.file)}">${this.escapeHtml(item.file)}</h6>
        <div class="media-meta mb-3 d-flex align-items-center justify-content-between">
          <span class="badge bg-${badgeColor}">${badgeText}</span>
          <span class="text-muted small">${new Date(item.uploaded_at || Date.now()).toLocaleDateString("pt-BR")}</span>
        </div>
        ${actionsContent}
      </div>
    `;
  }

  getEmptyStateHTML() {
    return `
      <div class="col-12 text-center py-5">
        <div class="p-4 bg-light rounded d-inline-block">
          <i class="fas fa-cloud-upload-alt fa-3x text-muted mb-3"></i>
          <h5 class="text-secondary">Nenhuma campanha cadastrada</h5>
          <p class="text-muted mb-0">Arraste seus arquivos para a zona de upload acima para começar.</p>
        </div>
      </div>
    `;
  }

  updateStats() {
    const { totalItems, totalImages, totalVideos } = this.elements;
    if (!totalItems || !totalImages || !totalVideos) return;

    const total = this.uploadedItems.length;
    const images = this.uploadedItems.filter(
      (item) => item.type === "image",
    ).length;

    totalItems.textContent = total;
    totalImages.textContent = images;
    totalVideos.textContent = total - images;
  }

  async uploadFiles() {
    if (this.selectedFiles.length === 0) {
      return this.showFeedback(
        "Escolha pelo menos uma mídia para realizar o upload.",
        "warning",
      );
    }

    const formData = new FormData();
    this.selectedFiles.forEach((file) => formData.append("files[]", file));

    this.showProgress();

    try {
      const responseText = await this.sendUploadRequest(formData);
      let data;
      try {
        data = JSON.parse(responseText);
      } catch (e) {
        throw new Error("Resposta inválida do servidor.");
      }

      if (data.success) {
        this.showFeedback("Mídias publicadas com sucesso!", "success");
        this.resetFileSelection();
        await this.updateUploadedList();
      } else {
        this.showFeedback(data.message || "Erro no envio de mídia.", "danger");
      }
    } catch (error) {
      this.showFeedback(
        "Ocorreu um erro ao despachar o upload ao servidor.",
        "danger",
      );
      console.error("Upload error:", error);
    } finally {
      this.hideProgress();
    }
  }

  sendUploadRequest(formData) {
    return new Promise((resolve, reject) => {
      const xhr = new XMLHttpRequest();
      xhr.open("POST", "../backend/api/admin/media_upload.php");

      xhr.upload.addEventListener("progress", (e) => {
        if (e.lengthComputable) {
          const percentComplete = Math.round((e.loaded / e.total) * 100);
          this.updateProgress(percentComplete);
        }
      });

      xhr.onload = () =>
        xhr.status === 200 ? resolve(xhr.responseText) : reject(xhr.statusText);
      xhr.onerror = () => reject("Falha de rede na comunicação.");
      xhr.send(formData);
    });
  }

  async updateTime(itemId, newTime) {
    if (!newTime || isNaN(newTime) || newTime < 1) {
      return this.showFeedback(
        "Especifique um tempo válido em segundos.",
        "warning",
      );
    }

    try {
      const response = await fetch("../backend/api/admin/media_update.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ id: itemId, display_time: newTime }),
      });

      const data = await response.json();
      if (data.success) {
        this.showFeedback("Tempo de exibição ajustado com sucesso.", "success");
        this.updateUploadedList();
      } else {
        this.showFeedback(
          data.message || "Não foi possível atualizar o tempo.",
          "danger",
        );
      }
    } catch (error) {
      this.showFeedback("Erro interno ao salvar temporização.", "danger");
    }
  }

  async togglePiVisibility(id) {
    try {
      const response = await fetch("../backend/api/admin/media_update.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ action: "toggle_pi", id }),
      });
      const data = await response.json();
      if (data.success) {
        this.showFeedback(
          "Visibilidade no Raspberry Pi atualizada.",
          "success",
        );
        this.updateUploadedList();
      }
    } catch (error) {
      this.showFeedback("Erro ao alterar visibilidade no Pi.", "danger");
    }
  }

  async deleteItem(id) {
    if (
      !confirm("Confirmar remoção permanente desta campanha? Ela sairá do ar.")
    )
      return;

    try {
      const response = await fetch("../backend/api/admin/media_delete.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ id }),
      });

      const data = await response.json();
      if (data.success) {
        this.showFeedback("Mídia excluída com sucesso.", "success");
        this.updateUploadedList();
      } else {
        this.showFeedback(
          data.message || "Não foi possível excluir a mídia.",
          "danger",
        );
      }
    } catch (error) {
      this.showFeedback("Erro interno ao solicitar exclusão.", "danger");
    }
  }

  handleFileSelect(event) {
    const files = Array.from(event.target.files);
    this.processFiles(files);
    event.target.value = "";
  }

  handleDragOver(event) {
    event.preventDefault();
    if (this.elements.dropZone)
      this.elements.dropZone.classList.add("dragging");
  }

  handleDragLeave() {
    if (this.elements.dropZone)
      this.elements.dropZone.classList.remove("dragging");
  }

  handleDrop(event) {
    event.preventDefault();
    if (this.elements.dropZone)
      this.elements.dropZone.classList.remove("dragging");
    const files = Array.from(event.dataTransfer.files);
    this.processFiles(files);
  }

  processFiles(files) {
    if (files.length === 0) return;
    const { validFiles, invalidFiles } = this.validateFiles(files);

    if (invalidFiles.length > 0) {
      this.showFeedback(
        `Arquivos incompatíveis: ${invalidFiles.join(", ")}.`,
        "warning",
      );
    }
    if (validFiles.length > 0) {
      this.addFilesToSelection(validFiles);
    }
  }

  validateFiles(files) {
    const validFiles = [];
    const invalidFiles = [];
    let cumulativeSize = 0;

    files.forEach((file) => {
      if (!this.allowedTypes.includes(file.type)) {
        invalidFiles.push(`${file.name} (Formato inválido)`);
        return;
      }
      cumulativeSize += file.size;
      if (!this.isFileAlreadySelected(file)) {
        validFiles.push(file);
      }
    });

    if (cumulativeSize > this.MAX_UPLOAD_SIZE) {
      return {
        validFiles: [],
        invalidFiles: [
          `Lote excede o teto de 500MB (${this.formatFileSize(cumulativeSize)})`,
        ],
      };
    }

    return { validFiles, invalidFiles };
  }

  isFileAlreadySelected(file) {
    return this.selectedFiles.some(
      (f) =>
        f.name === file.name &&
        f.size === file.size &&
        f.lastModified === file.lastModified,
    );
  }

  addFilesToSelection(files) {
    files.forEach((file) => {
      this.selectedFiles.push(file);
      this.createFilePreview(file);
    });
  }

  createFilePreview(file) {
    const fileItem = document.createElement("div");
    fileItem.className =
      "file-item d-flex align-items-center justify-content-between p-2 mb-2 border rounded bg-white fade-in";
    fileItem.innerHTML = `
      <div class="d-flex align-items-center gap-3">
        <i class="fas ${this.getFileIcon(file.type)} fs-4 text-primary"></i>
        <div>
          <div class="file-name fw-semibold text-truncate" style="max-width: 250px;">${this.escapeHtml(file.name)}</div>
          <div class="file-size text-muted small">${this.formatFileSize(file.size)} ${file.type.startsWith("video/") && file.size > 25 * 1024 * 1024 ? '<span class="badge bg-warning text-dark ms-1">Pesado p/ Pi Zero W</span>' : ""}</div>
        </div>
      </div>
      <button class="btn btn-sm btn-outline-danger cancel-btn" type="button" aria-label="Remover ${this.escapeHtml(file.name)} da fila de envio">
        <i class="fas fa-times" aria-hidden="true"></i>
      </button>
    `;

    fileItem.querySelector(".cancel-btn").addEventListener("click", (e) => {
      e.stopPropagation();
      this.removeFileFromSelection(file, fileItem);
    });

    this.elements.filePreviewList.appendChild(fileItem);
  }

  removeFileFromSelection(file, fileItem) {
    fileItem.remove();
    this.selectedFiles = this.selectedFiles.filter((f) => f !== file);
  }

  resetFileSelection() {
    this.selectedFiles = [];
    if (this.elements.filePreviewList) {
      this.elements.filePreviewList.innerHTML = "";
    }
  }

  handleSearch(event) {
    const searchTerm = event.target.value.toLowerCase();
    const filteredItems = this.uploadedItems.filter((item) =>
      item.file.toLowerCase().includes(searchTerm),
    );
    this.renderUploadedItems(filteredItems);
  }

  showProgress() {
    this.elements.progressContainer.classList.remove("d-none");
    this.updateProgress(0);
  }

  updateProgress(percent) {
    this.elements.progressBar.style.width = `${percent}%`;
    this.elements.progressPercentage.textContent = `${percent}%`;
  }

  hideProgress() {
    this.elements.progressContainer.classList.add("d-none");
  }

  showFeedback(message, type) {
    const { feedbackMessage } = this.elements;
    if (!feedbackMessage) return;

    feedbackMessage.textContent = message;
    feedbackMessage.className = `alert alert-${type} fade-in mb-3 d-block`;
    if (window.SenaiA11y) {
      window.SenaiA11y.announce(message, {
        urgent: type === "danger",
        speak: true,
      });
    }

    setTimeout(() => {
      feedbackMessage.classList.add("d-none");
    }, 6000);
  }

  getFileIcon(type) {
    if (type.startsWith("image/")) return "fa-file-image";
    if (type.startsWith("video/")) return "fa-file-video";
    return "fa-file";
  }

  formatFileSize(bytes) {
    if (bytes === 0) return "0 Bytes";
    const k = 1024;
    const sizes = ["Bytes", "KB", "MB", "GB"];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + " " + sizes[i];
  }
}

document.addEventListener("DOMContentLoaded", () => {
  window.mediaManagerInstance = new MediaManager();
});
