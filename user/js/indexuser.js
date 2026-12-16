/**
 * MediaViewer - Motor de Controle de Slideshow e Painel de TV
 * Gerencia a renderização, reprodução sequencial e gatilhos de exibição em Smart TVs.
 *
 * CORREÇÃO: Normalização dinâmica de caminhos locais.
 */
class MediaViewer {
  constructor() {
    // ===== DETECÇÃO AUTOMÁTICA DA BASE DO PROJETO =====
    const path = window.location.pathname;
    const match = path.match(/^(\/[^/]*\/)(?:user|admin)\//);
    this.basePath = match ? match[1] : "/";
    if (this.basePath === "/") this.basePath = "";
    console.log(`[MediaViewer] Caminho base detectado: "${this.basePath}"`);

    this.localSlides = [];
    this.newsDrops = [];
    this.compiledQueue = [];
    this.currentIndex = 0;
    this.slideshowTimeout = null;
    this.progressTimer = null;
    this.currentVideoListener = null;
    this.mediaElements = [];

    this.previousLocalHash = "";
    this.previousNewsHash = "";
    this.needsRebuild = false;
    this.isFullscreenActive = false;

    this.init();
  }

  // ===== NORMALIZAÇÃO DE CAMINHOS LOCAIS =====
  getLocalUrl(path) {
    if (!path) return "";
    if (
      path.startsWith("http://") ||
      path.startsWith("https://") ||
      path.startsWith("//")
    ) {
      return path;
    }
    if (this.basePath && path.startsWith(this.basePath)) {
      return path;
    }
    const clean = path.replace(/^\/+/, "");
    return this.basePath ? this.basePath + clean : "/" + clean;
  }

  init() {
    this.setupClock();
    this.setupWeather();
    this.setupTicker();
    this.setupGlobalInteractions();
    this.setupTvFullscreenMode();
    this.startPollingCycles();
  }

  setupClock() {
    const updateClock = () => {
      const now = new Date();
      const timeString = now.toLocaleTimeString("pt-BR", {
        hour: "2-digit",
        minute: "2-digit",
        second: "2-digit",
      });
      const clockElement = document.getElementById("clock");
      if (clockElement) {
        clockElement.textContent = timeString;
      }
    };
    updateClock();
    setInterval(updateClock, 1000);
  }

  setupWeather() {
    let hasLoadedWeather = false;

    const updateWeather = async () => {
      const controller = new AbortController();
      const timeoutId = setTimeout(() => controller.abort(), 6000);

      try {
        const res = await fetch(
          "https://api.open-meteo.com/v1/forecast?latitude=-19.75&longitude=-47.94&current_weather=true",
          { signal: controller.signal },
        );
        if (res.ok) {
          const data = await res.json();
          const temp = Math.round(data.current_weather.temperature);
          const code = data.current_weather.weathercode;

          const weatherMap = {
            0: { desc: "Céu Limpo", emoji: "☀️" },
            1: { desc: "Limpo", emoji: "🌤️" },
            2: { desc: "Parc. Nublado", emoji: "⛅" },
            3: { desc: "Nublado", emoji: "☁️" },
            45: { desc: "Nevoeiro", emoji: "🌫️" },
            48: { desc: "Nevoeiro", emoji: "🌫️" },
            51: { desc: "Chuvisco", emoji: "🌧️" },
            53: { desc: "Chuvisco", emoji: "🌧️" },
            55: { desc: "Chuvisco", emoji: "🌧️" },
            61: { desc: "Chuva Leve", emoji: "🌧️" },
            63: { desc: "Chuva", emoji: "🌧️" },
            65: { desc: "Chuva Forte", emoji: "🌧️" },
            71: { desc: "Neve Leve", emoji: "❄️" },
            73: { desc: "Neve", emoji: "❄️" },
            75: { desc: "Neve Forte", emoji: "❄️" },
            77: { desc: "Granizo", emoji: "🌨️" },
            80: { desc: "Pancadas", emoji: "🌧️" },
            81: { desc: "Pancadas", emoji: "🌧️" },
            82: { desc: "Tempestade", emoji: "⛈️" },
            85: { desc: "Pancadas Neve", emoji: "❄️" },
            86: { desc: "Pancadas Neve", emoji: "❄️" },
            95: { desc: "Tempestade", emoji: "⛈️" },
            96: { desc: "Tempestade", emoji: "⛈️" },
            99: { desc: "Tempestade", emoji: "⛈️" },
          };

          const weatherInfo = weatherMap[code] || {
            desc: "Clima",
            emoji: "🌡️",
          };
          const weatherElement = document.getElementById("weather-display");
          if (weatherElement) {
            hasLoadedWeather = true;
            weatherElement.innerHTML = `
              <span class="weather-city">UBERABA</span>
              <span class="weather-temp">${temp}°C</span>
              <span class="weather-emoji">${weatherInfo.emoji}</span>
              <span class="weather-desc">${weatherInfo.desc}</span>
            `;
          }
        }
      } catch (error) {
        console.warn("Falha ao buscar dados climáticos:", error.message);
        if (!hasLoadedWeather) {
          const weatherElement = document.getElementById("weather-display");
          if (weatherElement) {
            weatherElement.innerHTML = `
              <span class="weather-city">UBERABA</span>
              <span class="weather-temp">--°C</span>
              <span class="weather-emoji">🌡️</span>
              <span class="weather-desc">Indisponível</span>
            `;
          }
        }
      } finally {
        clearTimeout(timeoutId);
      }
    };
    updateWeather();
    setInterval(updateWeather, 15 * 60 * 1000);
  }

  setupTicker() {
    const tickerWrap = document.querySelector(".ticker-wrap");
    const tickerTrack = document.querySelector(".ticker");
    if (!tickerWrap || !tickerTrack) return;

    const baseItems = Array.from(tickerTrack.querySelectorAll(".ticker-item"));
    if (baseItems.length === 0) return;

    tickerTrack.classList.add("ticker--js");

    let wrapWidth = tickerWrap.clientWidth || window.innerWidth;
    let totalWidth = baseItems.reduce((sum, el) => sum + el.offsetWidth, 0);

    while (totalWidth < wrapWidth * 2 && baseItems.length > 0) {
      baseItems.forEach((orig) => {
        const clone = orig.cloneNode(true);
        clone.setAttribute("aria-hidden", "true");
        tickerTrack.appendChild(clone);
      });
      totalWidth = Array.from(tickerTrack.querySelectorAll(".ticker-item")).reduce(
        (sum, el) => sum + el.offsetWidth,
        0,
      );
      if (totalWidth === 0) break;
    }

    const items = Array.from(tickerTrack.querySelectorAll(".ticker-item")).map(
      (el) => ({
        el,
        width: Math.ceil(el.offsetWidth) || 300,
        x: 0,
      }),
    );

    const layoutItems = (resetPositions = false) => {
      wrapWidth = tickerWrap.clientWidth || window.innerWidth;

      if (!resetPositions) {
        items.sort((a, b) => a.x - b.x);
      }

      let cursorX = resetPositions
        ? Math.max(0, wrapWidth - 180)
        : items[0].x;

      for (let i = 0; i < items.length; i++) {
        items[i].width = Math.ceil(items[i].el.offsetWidth) || 300;
        items[i].x = cursorX;
        cursorX += items[i].width;
      }
    };

    layoutItems(true);

    if (document.fonts && document.fonts.ready) {
      document.fonts.ready.then(() => layoutItems(false));
    }
    window.addEventListener("resize", () => layoutItems(false));

    const SPEED_PX_PER_SEC = 125;
    let lastTime = performance.now();

    document.addEventListener("visibilitychange", () => {
      lastTime = performance.now();
    });

    const animate = (now) => {
      const dt = Math.min((now - lastTime) / 1000, 0.05);
      lastTime = now;

      const move = SPEED_PX_PER_SEC * dt;
      let maxRight = -Infinity;

      for (let i = 0; i < items.length; i++) {
        items[i].x -= move;
        const right = items[i].x + items[i].width;
        if (right > maxRight) maxRight = right;
      }

      for (let i = 0; i < items.length; i++) {
        if (items[i].x + items[i].width < -20) {
          items[i].x = Math.max(maxRight, wrapWidth);
          maxRight = items[i].x + items[i].width;
        }

        const item = items[i];
        if (item.x > wrapWidth + 50 || item.x + item.width < -50) {
          item.el.style.visibility = "hidden";
        } else {
          item.el.style.visibility = "visible";
          item.el.style.transform = `translate3d(${item.x.toFixed(1)}px, 0, 0)`;
        }
      }

      requestAnimationFrame(animate);
    };

    requestAnimationFrame(animate);
  }


  startPollingCycles() {
    this.syncLocalContent();
    this.syncExternalContent();
    setInterval(() => this.syncLocalContent(), 20 * 1000);
    setInterval(() => this.syncExternalContent(), 10 * 60 * 1000);
  }

  async syncLocalContent() {
    try {
      // AGORA BUSCA DO BANCO VIA PHP
      const configUrl = this.getLocalUrl("admin/php/list_uploads.php");
      const configRes = await fetch(configUrl, {
        cache: "no-store",
        headers: { Pragma: "no-cache", "Cache-Control": "no-cache" },
      });
      if (!configRes.ok) throw new Error("Falha ao puxar list_uploads.php");
      const localData = await configRes.json();
      const localHash = JSON.stringify(localData);

      if (this.previousLocalHash === "") {
        this.previousLocalHash = localHash;
        this.localSlides = localData;
        this.compileSlideshowQueue();
      } else if (localHash !== this.previousLocalHash) {
        console.log("[MediaViewer] Novas mídias locais detectadas!");
        this.previousLocalHash = localHash;
        this.localSlides = localData;
        this.needsRebuild = true;
      }
    } catch (error) {
      console.warn("Erro ao sincronizar mídias locais:", error.message);
    }
  }

  async syncExternalContent() {
    try {
      if (window.DropsEngineInstance) {
        const fetchedNews =
          await window.DropsEngineInstance.fetchAndProcessDrops();
        const newsHash = JSON.stringify(fetchedNews);
        if (this.previousNewsHash === "") {
          this.previousNewsHash = newsHash;
          this.newsDrops = fetchedNews;
          this.compileSlideshowQueue();
        } else if (newsHash !== this.previousNewsHash) {
          console.log("[MediaViewer] Novidades nas redes sociais/notícias!");
          this.previousNewsHash = newsHash;
          this.newsDrops = fetchedNews;
          this.needsRebuild = true;
        }
      }
    } catch (error) {
      console.warn("Erro ao sincronizar canais externos:", error.message);
    }
  }

  compileSlideshowQueue() {
    this.cleanupCurrentTimer();
    this.compiledQueue = [];

    let localIdx = 0;
    let newsIdx = 0;

    while (
      localIdx < this.localSlides.length ||
      newsIdx < this.newsDrops.length
    ) {
      for (let k = 0; k < 2 && localIdx < this.localSlides.length; k++) {
        this.compiledQueue.push(this.localSlides[localIdx++]);
      }
      if (newsIdx < this.newsDrops.length) {
        this.compiledQueue.push(this.newsDrops[newsIdx++]);
      }
    }

    if (this.compiledQueue.length === 0) {
      this.compiledQueue = this.localSlides;
    }

    this.currentIndex = 0;
    this.renderMediaElements();
    if (this.compiledQueue.length > 0) {
      this.displayCurrentIndex();
    }
  }

  renderMediaElements() {
    const displayArea = document.getElementById("display-area");
    if (!displayArea) return;
    displayArea.innerHTML = "";
    this.mediaElements = [];

    this.compiledQueue.forEach((item, index) => {
      const container = document.createElement("div");
      container.className = "media-container";

      let mediaElement;

      let localFallback = this.getLocalUrl(
        "admin/images/fallbacks/industria.jpg",
      );
      if (item.isInstagram) {
        localFallback = this.getLocalUrl(
          "admin/images/fallbacks/instagram.jpg",
        );
      } else if (item.category && item.category.includes("SENAI")) {
        localFallback = this.getLocalUrl("admin/images/fallbacks/senai.jpg");
      } else if (item.category && item.category.includes("FIEMG")) {
        localFallback = this.getLocalUrl("admin/images/fallbacks/fiemg.jpg");
      }

      if (item.type === "news_drop") {
        const dropsCard = document.createElement("div");
        dropsCard.className = `drops-card ${item.isInstagram ? "instagram-style" : ""}`;

        const leftPane = document.createElement("div");
        const hasVideo = item.isVideo || item.hasVideo;

        let videoSrc = item.video ? this.getLocalUrl(item.video) : null;
        let imageSrc = item.image
          ? this.getLocalUrl(item.image)
          : localFallback;

        if (item.image && item.image.includes("wsrv.nl")) {
          imageSrc = item.image;
        }

        if (hasVideo && videoSrc) {
          leftPane.className = "drops-image-pane";
          leftPane.innerHTML = `
                                    <video class="drops-img" src="${videoSrc}" autoplay muted loop playsinline referrerpolicy="no-referrer" onerror="this.style.display='none'; this.nextElementSibling.style.display='block';">
                                    </video>
                                    <img src="${imageSrc}" alt="Notícia" class="drops-img fallback-image" style="display:none;" referrerpolicy="no-referrer" onerror="this.src='${localFallback}';">
                                    <div class="drops-image-overlay"></div>
                                `;
        } else if (imageSrc) {
          leftPane.className = "drops-image-pane";
          leftPane.innerHTML = `
                                    <img src="${imageSrc}" alt="Notícia" class="drops-img" referrerpolicy="no-referrer" onerror="this.src='${localFallback}';">
                                    <div class="drops-image-overlay"></div>
                                `;
        } else {
          leftPane.className = "drops-fallback-pane";
          let iconClass = "fa-industry";
          if (item.category && item.category.includes("Instagram"))
            iconClass = "fa-instagram";
          else if (
            item.category === "SENAI MG" ||
            item.category === "SENAI Nacional" ||
            item.category === "SENAI Uberaba"
          )
            iconClass = "fa-graduation-cap";
          else if (item.category && item.category.includes("FIEMG"))
            iconClass = "fa-building";
          leftPane.innerHTML = `
                                    <i class="fas ${iconClass} drops-fallback-icon"></i>
                                    <div class="drops-image-overlay"></div>
                                `;
        }

        const rightPane = document.createElement("div");
        rightPane.className = "drops-info-pane";

        const mainTagHtml = item.isInstagram
          ? `<span class="drops-main-tag drops-instagram-badge"><i class="fab fa-instagram me-1"></i> Instagram</span>`
          : `<span class="drops-main-tag"><i class="fas fa-bolt me-1 animate-pulse"></i> Drops da Indústria</span>`;

        rightPane.innerHTML = `
                                <div class="drops-badge-row">
                                    ${mainTagHtml}
                                    <span class="drops-category-tag">${item.category || "Geral"}</span>
                                </div>
                                <h2 class="drops-headline">${item.title || "Notícia"}</h2>
                                <p class="drops-summary">${item.summary || "Acesse o portal do SENAI para conferir todos os detalhes e desdobramentos desta matéria pública."}</p>
                                <div class="drops-source-row">
                                    <span class="drops-source-badge">${item.source || "Portal"}</span>
                                    <span><i class="far fa-calendar-alt me-1"></i> ${item.pubDate || "Atualizado"}</span>
                                </div>
                            `;

        dropsCard.appendChild(leftPane);
        dropsCard.appendChild(rightPane);
        container.appendChild(dropsCard);
        mediaElement = dropsCard;
      } else {
        if (item.type === "image") {
          mediaElement = document.createElement("img");
          const imgUrl = this.getLocalUrl(`admin/uploads/photos/${item.file}`);
          mediaElement.src = imgUrl;
          mediaElement.alt = `Campaign ${index}`;
          mediaElement.style.width = "100%";
          mediaElement.style.height = "100%";
          mediaElement.style.objectFit = "contain";
          mediaElement.onerror = () => {
            mediaElement.src = localFallback;
          };
        } else {
          mediaElement = document.createElement("video");
          const videoUrl = this.getLocalUrl(
            `admin/uploads/videos/${item.file}`,
          );
          mediaElement.src = videoUrl;
          mediaElement.preload = "auto";
          mediaElement.style.width = "100%";
          mediaElement.style.height = "100%";
          mediaElement.style.objectFit = "contain";
          mediaElement.muted = true;
          mediaElement.playsInline = true;
          mediaElement.setAttribute("playsinline", "");
          mediaElement.setAttribute("webkit-playsinline", "");
          mediaElement.onerror = () => {
            console.warn(`Erro no carregamento do arquivo local: ${item.file}`);
          };
        }
        container.appendChild(mediaElement);
      }

      displayArea.appendChild(container);

      this.mediaElements.push({
        container: container,
        element: mediaElement,
        type: item.type,
        hasVideo: item.isVideo || item.hasVideo || false,
        displayTime:
          item.type === "news_drop"
            ? 12 * 1000
            : (item.display_time || 5) * 1000,
      });
    });
  }

  async displayCurrentIndex() {
    this.cleanupCurrentTimer();
    const currentMedia = this.mediaElements[this.currentIndex];
    if (!currentMedia) return;

    this.mediaElements.forEach((item, idx) => {
      if (idx !== this.currentIndex) {
        item.container.classList.remove("active");
        if (item.type === "video") {
          item.element.pause();
          item.element.currentTime = 0;
        } else if (item.type === "news_drop" && item.hasVideo) {
          const v = item.element.querySelector("video");
          if (v) {
            v.pause();
            v.currentTime = 0;
          }
        }
      }
    });

    currentMedia.container.classList.add("active");
    this.removeFloatingAudioHint();

    const isNewsWithVideo =
      currentMedia.type === "news_drop" && currentMedia.hasVideo;

    if (currentMedia.type === "image" || currentMedia.type === "news_drop") {
      this.updateProgressBar(currentMedia.displayTime);
      this.slideshowTimeout = setTimeout(
        () => this.advanceSlideshow(),
        currentMedia.displayTime,
      );

      if (isNewsWithVideo) {
        const video = currentMedia.element.querySelector("video");
        if (video) {
          try {
            video.currentTime = 0;
            video.loop = true;
            await video.play();
            if (window.globalUserHasInteracted) {
              video.muted = false;
            } else {
              this.createFloatingAudioHint(video);
            }
          } catch (error) {
            console.warn(
              "Autoplay do vídeo da notícia bloqueado:",
              error.message,
            );
            video.muted = true;
            video.play().catch((e) => console.error(e));
          }
        }
      }
    } else {
      let video = currentMedia.element;
      if (video) {
        video.onerror = () => {
          console.warn("Falha crítica no vídeo local. Avançando...");
          this.advanceSlideshow();
        };
        try {
          video.currentTime = 0;
          await video.play();
          if (window.globalUserHasInteracted) {
            video.muted = false;
          } else {
            this.createFloatingAudioHint(video);
          }
          this.updateProgressBarForVideo(video);
        } catch (error) {
          console.warn("Autoplay bloqueado:", error.message);
          video.muted = true;
          video.play().catch((e) => {
            console.error("Falha ao inicializar player:", e);
            this.advanceSlideshow();
          });
          this.createFloatingAudioHint(video);
          this.updateProgressBarForVideo(video);
        }
        video.onended = () => this.advanceSlideshow();
      } else {
        this.updateProgressBar(5000);
        this.slideshowTimeout = setTimeout(() => this.advanceSlideshow(), 5000);
      }
    }
  }

  advanceSlideshow() {
    if (this.needsRebuild) {
      console.log("[MediaViewer] Novas mídias detectadas. Atualizando fila...");
      this.needsRebuild = false;
      this.compileSlideshowQueue();
      return;
    }
    if (this.compiledQueue.length === 0) return;
    this.currentIndex = (this.currentIndex + 1) % this.compiledQueue.length;
    this.displayCurrentIndex();
  }

  updateProgressBar(duration) {
    const progressBar = document.getElementById("slide-progress-bar");
    if (!progressBar) return;
    progressBar.style.transition = "none";
    progressBar.style.width = "0%";
    progressBar.offsetHeight;
    progressBar.style.transition = `width ${duration}ms linear`;
    progressBar.style.width = "100%";
  }

  updateProgressBarForVideo(video) {
    const progressBar = document.getElementById("slide-progress-bar");
    if (!progressBar) return;
    progressBar.style.transition = "none";
    progressBar.style.width = "0%";
    const onTimeUpdate = () => {
      if (video.duration) {
        const percent = (video.currentTime / video.duration) * 100;
        progressBar.style.transition = "width 0.15s linear";
        progressBar.style.width = `${percent}%`;
      }
    };
    video.addEventListener("timeupdate", onTimeUpdate);
    this.currentVideoListener = { video, listener: onTimeUpdate };
  }

  cleanupVideoListener() {
    if (this.currentVideoListener) {
      const { video, listener } = this.currentVideoListener;
      video.removeEventListener("timeupdate", listener);
      this.currentVideoListener = null;
    }
  }

  setupGlobalInteractions() {
    const enableGlobalAudio = () => {
      window.globalUserHasInteracted = true;
      this.unmuteAllVideos();
      this.removeFloatingAudioHint();
    };
    document.addEventListener("click", enableGlobalAudio, { once: true });
    document.addEventListener("touchstart", enableGlobalAudio, { once: true });
    document.addEventListener("keydown", enableGlobalAudio, { once: true });
  }

  unmuteAllVideos() {
    this.mediaElements.forEach((item) => {
      if (item.type === "video") {
        item.element.muted = false;
      } else if (item.type === "news_drop" && item.hasVideo) {
        const v = item.element.querySelector("video");
        if (v) v.muted = false;
      }
    });
  }

  setupTvFullscreenMode() {
    const overlay = document.getElementById("tv-activation-overlay");
    if (!overlay) return;

    const requestFullscreenOnTV = () => {
      const docEl = document.documentElement;
      const requestFS =
        docEl.requestFullscreen ||
        docEl.webkitRequestFullscreen ||
        docEl.mozRequestFullScreen ||
        docEl.msRequestFullscreen;
      if (requestFS) {
        requestFS
          .call(docEl)
          .then(() => {
            this.isFullscreenActive = true;
            overlay.classList.add("hidden");
            window.globalUserHasInteracted = true;
            this.unmuteAllVideos();
            this.removeFloatingAudioHint();
          })
          .catch((err) => {
            console.warn("Fullscreen bloqueado:", err);
            overlay.classList.add("hidden");
            window.globalUserHasInteracted = true;
          });
      } else {
        overlay.classList.add("hidden");
        window.globalUserHasInteracted = true;
      }
    };

    setTimeout(() => {
      const docEl = document.documentElement;
      const requestFS =
        docEl.requestFullscreen ||
        docEl.webkitRequestFullscreen ||
        docEl.mozRequestFullScreen ||
        docEl.msRequestFullscreen;
      if (requestFS && !this.isFullscreenActive) {
        requestFS
          .call(docEl)
          .then(() => {
            console.log("[MediaViewer] Tela cheia automática iniciada.");
            this.isFullscreenActive = true;
            overlay.classList.add("hidden");
            window.globalUserHasInteracted = true;
            this.unmuteAllVideos();
          })
          .catch(() => {
            console.log(
              "[MediaViewer] Tela cheia automática indisponível na carga inicial.",
            );
          });
      }
    }, 1000);

    overlay.addEventListener("click", requestFullscreenOnTV);
    overlay.addEventListener("touchstart", requestFullscreenOnTV);
    document.addEventListener("keydown", () => {
      if (!this.isFullscreenActive) requestFullscreenOnTV();
    });

    const handleFullscreenChange = () => {
      const activeFS =
        document.fullscreenElement ||
        document.webkitFullscreenElement ||
        document.mozFullScreenElement ||
        document.msFullscreenElement;
      if (!activeFS) {
        this.isFullscreenActive = false;
        overlay.classList.remove("hidden");
      }
    };
    document.addEventListener("fullscreenchange", handleFullscreenChange);
    document.addEventListener("webkitfullscreenchange", handleFullscreenChange);
    document.addEventListener("mozfullscreenchange", handleFullscreenChange);
    document.addEventListener("MSFullscreenChange", handleFullscreenChange);
  }

  createFloatingAudioHint(activeVideo) {
    this.removeFloatingAudioHint();
    const hint = document.createElement("button");
    hint.className = "unmute-btn fade-in";
    hint.innerHTML =
      '<i class="fas fa-volume-mute me-2"></i> Ativar Som da Transmissão';
    hint.style.position = "absolute";
    hint.style.bottom = "24px";
    hint.style.right = "24px";
    hint.style.zIndex = "999";
    hint.onclick = (e) => {
      e.stopPropagation();
      window.globalUserHasInteracted = true;
      activeVideo.muted = false;
      hint.remove();
    };
    const displayArea = document.getElementById("display-area");
    if (displayArea) displayArea.appendChild(hint);
  }

  removeFloatingAudioHint() {
    const existingHint = document.querySelector(".unmute-btn");
    if (existingHint) existingHint.remove();
  }

  cleanupCurrentTimer() {
    if (this.slideshowTimeout) {
      clearTimeout(this.slideshowTimeout);
    }
    this.cleanupVideoListener();
  }
}

// Instancia o MediaViewer após o DOM estar pronto
document.addEventListener("DOMContentLoaded", () => {
  new MediaViewer();
});
