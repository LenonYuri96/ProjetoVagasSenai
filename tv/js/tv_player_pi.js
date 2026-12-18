/**
 * MediaViewerPi - Versão dedicada para Quiosque em Raspberry Pi Zero W v1.1 (512MB RAM / Single Core ARMv6)
 * - Relógio e datas sincronizados com o servidor (America/Sao_Paulo), imune a falta de RTC ou fuso errado no Pi
 * - 1 slide por vez no DOM + preload="metadata" + watchdog de vídeo + limpeza agressiva de memória
 * - Imagens redimensionadas via image_optimizer.php (1280x720)
 * - Auto-reload quando app_version muda no servidor + reload noturno seguro às 03h (horário do servidor)
 */
class MediaViewerPi {
  constructor() {
    const path = window.location.pathname || "/";
    const match = path.match(/^(.*\/)(?:tv|user|admin)\//);
    this.basePath = match ? match[1] : "/";
    if (this.basePath === "/") this.basePath = "";

    this.localSlides = [];
    this.activeNotices = [];
    this.roomsConfig = null;
    this.roomsList = [];
    this.newsDrops = [];

    this.compiledQueue = [];
    this.currentIndex = 0;
    this.slideshowTimeout = null;
    this.videoWatchdogInterval = null;
    this.currentVideoListener = null;
    this.activeSlideRecord = null;
    this.prefetchImg = null;
    this.initialRetryTimeout = null;

    this.previousLocalHash = "";
    this.previousNewsHash = "";
    this.previousTickerHash = "";
    this.needsRebuild = false;
    this.currentAppVersion = null;
    this.isSyncingLocal = false;
    this.isSyncingExternal = false;
    this.hasSyncedNetworkOnce = false;

    this.serverWallUtcMs = null;
    this.serverEpochMs = null;
    this.serverSyncMonoMs = null;

    this.birthdaysConfig = null;
    this.birthdaysList = [];
    this.cipaData = null;
    this.eventosList = [];
    this.intervalosConfig = null;
    this.turnoAtual = "";
    this.weatherAlertText = "";
    this.lastIntervalKey = "";
    this.quizRevealTimeout = null;
    this.intervalCountdownInterval = null;
    this.unidadeFechadaConfig = null;
    this.destaquesList = [];
    this.conhecaList = [];
    this.projetosList = [];
    this.vagasList = [];
    this.desafio5sList = [];
    this.palavrasList = [];
    this.isSleepingMode = false;
    this.lastSleepCheckKey = "";
    this.deviceInfo = this.getOrCreateDeviceIdentity("pi");
    this.mesAtual = new Date().getMonth() + 1;
    this.diaAtual = new Date().getDate();

    this.kioskMode = true;
    this.piLiteMode = this.getQueryParam("lite") !== "0";
    this.allowVideo = this.getQueryParam("video") !== "0";
    this.allowDrops = this.getQueryParam("drops") !== "0";
    this.tryUnmutedAutoplay = this.getQueryParam("sound") !== "0";

    window.__SENAI_KIOSK__ = true;
    window.__SENAI_PI_LITE__ = this.piLiteMode;
    window.__SENAI_GET_SERVER_EPOCH_MS__ = () => this.getSyncedEpochMs();

    if (document.body && !this.piLiteMode) {
      document.body.classList.remove("pi-lite-mode");
    }

    const tickerEl = document.querySelector(".ticker");
    this.defaultTickerHtml = tickerEl ? tickerEl.innerHTML : "";

    this.init();
  }

  getMonotonicMs() {
    if (
      typeof window.performance !== "undefined" &&
      typeof window.performance.now === "function"
    ) {
      return window.performance.now();
    }
    return Date.now();
  }

  syncClockFromServer(data, rttMs) {
    if (!data) return;
    const halfRtt = Math.min(1500, Math.max(0, Math.round((rttMs || 0) / 2)));
    const monoNow = this.getMonotonicMs();

    if (data.server_parts && typeof data.server_parts.year === "number") {
      const p = data.server_parts;
      this.serverWallUtcMs =
        Date.UTC(p.year, p.month - 1, p.day, p.hour, p.minute, p.second) +
        halfRtt;
      this.serverSyncMonoMs = monoNow;
      this.mesAtual = p.month;
      this.diaAtual = p.day;
    } else if (data.server_time) {
      const m = /^(\d{4})-(\d{2})-(\d{2})\s+(\d{2}):(\d{2}):(\d{2})/.exec(
        String(data.server_time),
      );
      if (m) {
        this.serverWallUtcMs =
          Date.UTC(
            Number(m[1]),
            Number(m[2]) - 1,
            Number(m[3]),
            Number(m[4]),
            Number(m[5]),
            Number(m[6]),
          ) + halfRtt;
        this.serverSyncMonoMs = monoNow;
        this.mesAtual = Number(m[2]);
        this.diaAtual = Number(m[3]);
      }
    }

    if (typeof data.server_epoch_ms === "number" && data.server_epoch_ms > 0) {
      this.serverEpochMs = data.server_epoch_ms + halfRtt;
      if (this.serverSyncMonoMs === null) {
        this.serverSyncMonoMs = monoNow;
      }
    }
  }

  getSyncedEpochMs() {
    if (this.serverEpochMs !== null && this.serverSyncMonoMs !== null) {
      const elapsed = Math.max(
        0,
        this.getMonotonicMs() - this.serverSyncMonoMs,
      );
      return this.serverEpochMs + elapsed;
    }
    return Date.now();
  }

  getSyncedWallParts() {
    if (this.serverWallUtcMs !== null && this.serverSyncMonoMs !== null) {
      const elapsed = Math.max(
        0,
        this.getMonotonicMs() - this.serverSyncMonoMs,
      );
      const d = new Date(this.serverWallUtcMs + elapsed);
      return {
        year: d.getUTCFullYear(),
        month: d.getUTCMonth() + 1,
        day: d.getUTCDate(),
        hour: d.getUTCHours(),
        minute: d.getUTCMinutes(),
        second: d.getUTCSeconds(),
        weekday: d.getUTCDay(),
      };
    }

    const now = new Date();
    return {
      year: now.getFullYear(),
      month: now.getMonth() + 1,
      day: now.getDate(),
      hour: now.getHours(),
      minute: now.getMinutes(),
      second: now.getSeconds(),
      weekday: now.getDay(),
    };
  }

  getQueryParam(name) {
    try {
      const search = window.location.search || "";
      const regex = new RegExp("[?&]" + name + "=([^&#]*)", "i");
      const res = regex.exec(search);
      return res ? decodeURIComponent(res[1].replace(/\+/g, " ")) : null;
    } catch (e) {
      return null;
    }
  }

  async fetchWithTimeout(url, options, timeoutMs) {
    const opts = options ? Object.assign({}, options) : {};
    if (typeof AbortController !== "undefined") {
      const controller = new AbortController();
      const timeoutId = setTimeout(() => controller.abort(), timeoutMs);
      opts.signal = controller.signal;
      try {
        return await fetch(url, opts);
      } finally {
        clearTimeout(timeoutId);
      }
    }

    return await Promise.race([
      fetch(url, opts),
      new Promise((_, reject) => {
        setTimeout(() => reject(new Error("Timeout")), timeoutMs);
      }),
    ]);
  }

  getOrCreateDeviceIdentity(defaultMode) {
    try {
      const search = window.location.search || "";
      const pId = (this.getQueryParam("device") || "").replace(
        /[^a-zA-Z0-9_-]/g,
        "",
      );
      const pName = (
        this.getQueryParam("nome") ||
        this.getQueryParam("device_name") ||
        ""
      ).trim();
      let storedId = "";
      try {
        storedId = localStorage.getItem("senai_tv_device_id") || "";
      } catch (e) {}
      if (pId) {
        storedId = pId;
      } else if (!storedId) {
        storedId = "pi_" + Math.random().toString(36).slice(2, 8);
        try {
          localStorage.setItem("senai_tv_device_id", storedId);
        } catch (e) {}
      }
      return {
        id: storedId,
        fallbackName:
          pName ||
          (defaultMode === "pi"
            ? "Raspberry Pi TV (" + storedId + ")"
            : "Painel TV"),
        mode: defaultMode,
      };
    } catch (e) {
      return {
        id: "pi_tv",
        fallbackName: "Raspberry Pi TV",
        mode: defaultMode,
      };
    }
  }

  getLocalUrl(path) {
    if (!path) return "";
    const raw = String(path).trim();
    if (/^(?:file|javascript|vbscript):/i.test(raw)) return "";
    if (/^(https?:|\/\/)/i.test(raw)) return raw;
    if (this.basePath && raw.indexOf(this.basePath) === 0) return raw;
    const clean = raw.replace(/^\/+/, "");
    return this.basePath ? this.basePath + clean : "/" + clean;
  }

  getOptimizedImageUrl(tipo, filename) {
    const rawUrl = this.getLocalUrl("uploads/" + tipo + "/" + filename);
    if (!this.piLiteMode) return rawUrl;
    return this.getLocalUrl(
      "backend/api/tv/image_optimizer.php?tipo=" +
        encodeURIComponent(tipo) +
        "&f=" +
        encodeURIComponent(filename),
    );
  }

  escapeHtml(text) {
    const div = document.createElement("div");
    div.textContent = text !== null && text !== undefined ? String(text) : "";
    return div.innerHTML;
  }

  isBirthdayToday(person) {
    if (!person) return false;
    if (this.serverWallUtcMs !== null) {
      return (
        Number(person.dia) === Number(this.diaAtual) &&
        Number(person.mes) === Number(this.mesAtual)
      );
    }
    return person.is_today === true || Number(person.is_today) === 1;
  }

  init() {
    this.setupClock();
    this.setupWeather();
    this.setupTicker();
    this.startIntervalWatcher();
    this.setupGlobalInteractions();
    this.setupNightlyMaintenanceReload();
    window.addEventListener("online", () => {
      this.syncLocalContent();
      if (this.allowDrops) this.syncExternalContent();
    });
    this.startPollingCycles();
  }

  loadOfflineCacheIfEmpty() {
    if (this.compiledQueue.length > 0) return;
    try {
      const raw = localStorage.getItem("senai_pi_tv_cache");
      if (!raw) return;
      const data = JSON.parse(raw);
      if (data && typeof data === "object") {
        if (Array.isArray(data.avisos) && this.serverWallUtcMs !== null) {
          const nowSql = this.formatWallSql();
          data.avisos = data.avisos.filter(
            (a) =>
              (!a.inicio_em || a.inicio_em <= nowSql) &&
              (!a.fim_em || a.fim_em >= nowSql),
          );
        }
        this.applyTvPayload(data, true);
      }
    } catch (e) {}
  }

  formatWallSql() {
    const p = this.getSyncedWallParts();
    const pad = (n) => (n < 10 ? "0" + n : String(n));
    return (
      p.year +
      "-" +
      pad(p.month) +
      "-" +
      pad(p.day) +
      " " +
      pad(p.hour) +
      ":" +
      pad(p.minute) +
      ":" +
      pad(p.second)
    );
  }

  saveOfflineCache(data) {
    try {
      localStorage.setItem("senai_pi_tv_cache", JSON.stringify(data));
    } catch (e) {}
  }

  setupClock() {
    const clockElement = document.getElementById("clock");
    let lastTimeStr = "";
    const pad = (n) => (n < 10 ? "0" + n : String(n));

    const updateClock = () => {
      if (!clockElement) return;
      const p = this.getSyncedWallParts();
      const timeStr = pad(p.hour) + ":" + pad(p.minute) + ":" + pad(p.second);
      if (timeStr !== lastTimeStr) {
        lastTimeStr = timeStr;
        clockElement.textContent = timeStr;
      }
    };
    updateClock();
    setInterval(updateClock, 1000);
  }

  setupWeather() {
    const updateWeather = async () => {
      if (this.isSleepingMode) return;
      try {
        const res = await this.fetchWithTimeout(
          "https://api.open-meteo.com/v1/forecast?latitude=-19.75&longitude=-47.94&current_weather=true&daily=temperature_2m_max,temperature_2m_min,precipitation_probability_max&hourly=precipitation_probability&timezone=America%2FSao_Paulo&forecast_days=1&_t=" +
            Date.now(),
          { cache: "no-store" },
          5000,
        );
        if (!res.ok) return;
        const data = await res.json();
        if (!data || !data.current_weather) return;

        const temp = Math.round(data.current_weather.temperature);
        const code = data.current_weather.weathercode;
        const tMin =
          data.daily && data.daily.temperature_2m_min
            ? data.daily.temperature_2m_min[0]
            : null;
        const tMax =
          data.daily && data.daily.temperature_2m_max
            ? data.daily.temperature_2m_max[0]
            : null;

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

        const info = weatherMap[code] || { desc: "Clima", emoji: "🌡️" };
        const minMaxHtml =
          typeof tMin === "number" && typeof tMax === "number"
            ? '<span class="weather-minmax">' +
              Math.round(tMin) +
              "°/" +
              Math.round(tMax) +
              "°</span>"
            : "";

        const el = document.getElementById("weather-display");
        if (el) {
          el.innerHTML =
            '<span class="weather-city">UBERABA</span>' +
            '<span class="weather-temp">' +
            temp +
            "°C</span>" +
            '<span class="weather-emoji">' +
            info.emoji +
            "</span>" +
            '<span class="weather-desc">' +
            info.desc +
            minMaxHtml +
            "</span>";
        }

        let rainAlert = "";
        const times = data.hourly && data.hourly.time ? data.hourly.time : [];
        const probs =
          data.hourly && data.hourly.precipitation_probability
            ? data.hourly.precipitation_probability
            : [];
        const nowHour = this.getSyncedWallParts().hour;
        const exitHours = [11, 12, 17, 18, 21, 22];
        const pad = (n) => (n < 10 ? "0" + n : String(n));

        for (let i = 0; i < times.length; i++) {
          const h = Number(String(times[i]).slice(11, 13));
          const p = Number(probs[i] || 0);
          if (h >= nowHour && exitHours.indexOf(h) !== -1 && p >= 55) {
            rainAlert =
              "Previsão de chuva (" +
              p +
              "%) por volta das " +
              pad(h) +
              "h — atenção na saída das aulas!";
            break;
          }
        }
        if (rainAlert !== this.weatherAlertText) {
          this.weatherAlertText = rainAlert;
          this.updateTickerWithNotices();
        }
      } catch (e) {
        console.warn("Falha ao buscar clima:", e.message);
      }
    };
    updateWeather();
    setInterval(updateWeather, 15 * 60 * 1000);
  }

  getActiveIntervalWindow() {
    const cfg = this.intervalosConfig;
    if (!cfg || !cfg.ativo || !Array.isArray(cfg.horarios)) return null;
    const p = this.getSyncedWallParts();
    const nowSec = p.hour * 3600 + p.minute * 60 + p.second;

    for (let i = 0; i < cfg.horarios.length; i++) {
      const w = cfg.horarios[i];
      const iniParts = String(w.inicio || "").split(":");
      const fimParts = String(w.fim || "").split(":");
      const ih = Number(iniParts[0]);
      const im = Number(iniParts[1]);
      const fh = Number(fimParts[0]);
      const fm = Number(fimParts[1]);
      if (isNaN(ih) || isNaN(im) || isNaN(fh) || isNaN(fm)) continue;
      const startSec = ih * 3600 + im * 60;
      const endSec = fh * 3600 + fm * 60;
      if (nowSec >= startSec && nowSec < endSec) {
        return Object.assign({}, w, {
          remainingSeconds: endSec - nowSec,
          key: w.label + "|" + w.inicio + "|" + w.fim,
        });
      }
    }
    return null;
  }

  isUnidadeFechadaAgora() {
    const hasEmergencia = (this.activeNotices || []).some(
      (n) => Number(n.fixar_tela) === 1,
    );
    if (hasEmergencia) return false;

    const cfg = this.unidadeFechadaConfig;
    if (!cfg || !cfg.ativo) return false;

    const p = this.getSyncedWallParts();
    if (cfg.domingo_fechado && p.weekday === 0) return true;
    if (cfg.sabado_fechado && p.weekday === 6) return true;

    const iniParts = String(cfg.inicio || "23:00").split(":");
    const fimParts = String(cfg.fim || "05:30").split(":");
    const ih = Number(iniParts[0]);
    const im = Number(iniParts[1]);
    const fh = Number(fimParts[0]);
    const fm = Number(fimParts[1]);
    if (isNaN(ih) || isNaN(im) || isNaN(fh) || isNaN(fm)) return false;

    const nowMin = p.hour * 60 + p.minute;
    const iniMin = ih * 60 + im;
    const fimMin = fh * 60 + fm;
    if (iniMin > fimMin) {
      return nowMin >= iniMin || nowMin < fimMin;
    }
    return nowMin >= iniMin && nowMin < fimMin;
  }

  renderSleepScreen() {
    this.cleanupCurrentTimer();
    this.disposeAllSlides();
    if (typeof this.stopIntervalMusic === "function") this.stopIntervalMusic();
    const displayArea = document.getElementById("display-area");
    if (!displayArea) return;
    const cfg = this.unidadeFechadaConfig || {};
    const p = this.getSyncedWallParts();
    const pad = (n) => (n < 10 ? "0" + n : String(n));
    displayArea.innerHTML =
      '<div class="media-container active">' +
      '<div class="sleep-mode-screen">' +
      '<div class="sleep-mode-box">' +
      '<div class="sleep-mode-icon"><i class="fas fa-moon"></i></div>' +
      '<div class="sleep-mode-title">' +
      this.escapeHtml(cfg.titulo || "SENAI UBERABA • UNIDADE EM REPOUSO") +
      "</div>" +
      '<div class="sleep-mode-clock">' +
      pad(p.hour) +
      ":" +
      pad(p.minute) +
      "</div>" +
      '<div class="sleep-mode-msg">' +
      this.escapeHtml(cfg.mensagem || "Retornamos no próximo turno.") +
      "</div>" +
      '<div class="sleep-mode-reopen">Retornamos às ' +
      this.escapeHtml(cfg.fim || "05:30") +
      "</div>" +
      "</div></div></div>";
  }

  startIntervalWatcher() {
    setInterval(() => {
      const active = this.getActiveIntervalWindow();
      const key = active ? active.key : "";
      if (key !== this.lastIntervalKey) {
        this.lastIntervalKey = key;
        this.updateTickerWithNotices();
        if (this.compiledQueue.length > 0) {
          this.needsRebuild = true;
        }
      }
      const closed = this.isUnidadeFechadaAgora();
      if (closed) {
        this.isSleepingMode = true;
        const p = this.getSyncedWallParts();
        const sleepKey = p.hour + ":" + p.minute;
        if (sleepKey !== this.lastSleepCheckKey) {
          this.lastSleepCheckKey = sleepKey;
          this.renderSleepScreen();
        }
        return;
      } else if (this.isSleepingMode) {
        this.isSleepingMode = false;
        this.lastSleepCheckKey = "";
        this.compileSlideshowQueue();
      }
    }, 15000);
  }

  setupNightlyMaintenanceReload() {
    setInterval(async () => {
      try {
        if (this.serverWallUtcMs === null) return;
        const p = this.getSyncedWallParts();
        if (p.hour === 3 && p.minute <= 5) {
          const todayKey = p.year + "-" + p.month + "-" + p.day;
          const lastReload = localStorage.getItem(
            "senai_pi_last_nightly_reload",
          );
          if (lastReload !== todayKey) {
            const check = await this.fetchWithTimeout(
              this.getLocalUrl(
                "backend/api/tv/feed.php?known_hash=ping&_t=" + Date.now(),
              ),
              { cache: "no-store" },
              5000,
            );
            if (check && check.ok) {
              localStorage.setItem("senai_pi_last_nightly_reload", todayKey);
              window.location.reload();
            }
          }
        }
      } catch (e) {}
    }, 60 * 1000);
  }

  setupTicker() {
    this.tickerItems = Array.isArray(this.tickerItems) ? this.tickerItems : [];
    if (!this.tickerBound) {
      this.tickerBound = true;
      if (document.fonts && document.fonts.ready) {
        document.fonts.ready.then(() => this.refreshTicker(false));
      }
      window.addEventListener("load", () => this.refreshTicker(false));
      window.addEventListener("resize", () => this.refreshTicker(false));
      document.addEventListener("visibilitychange", () => {
        this.tickerLastTime = performance.now();
      });
    }
    this.refreshTicker(true);
    this.startTickerAnimation();
  }

  refreshTicker(resetPosition = false) {
    const tickerWrap = document.querySelector(".ticker-wrap");
    const tickerTrack = document.querySelector(".ticker");
    if (!tickerWrap || !tickerTrack) return;

    tickerTrack.querySelectorAll('.ticker-item[data-clone="1"]').forEach((c) => c.remove());

    const baseItems = Array.from(tickerTrack.querySelectorAll(".ticker-item"));
    if (baseItems.length === 0) {
      this.tickerItems = [];
      return;
    }

    tickerTrack.classList.add("ticker--js");

    baseItems.forEach((el) => {
      el.style.visibility = "hidden";
      el.style.transform = "none";
    });

    const wrapWidth = tickerWrap.clientWidth || window.innerWidth || 1280;
    let totalWidth = baseItems.reduce((sum, el) => sum + (Math.ceil(el.offsetWidth) || 300), 0);

    let guard = 0;
    while (totalWidth < wrapWidth * 2 && totalWidth > 0 && guard < 12) {
      guard++;
      baseItems.forEach((orig) => {
        const clone = orig.cloneNode(true);
        clone.setAttribute("aria-hidden", "true");
        clone.setAttribute("data-clone", "1");
        clone.style.visibility = "hidden";
        clone.style.transform = "none";
        tickerTrack.appendChild(clone);
      });
      totalWidth = Array.from(tickerTrack.querySelectorAll(".ticker-item")).reduce(
        (sum, el) => sum + (Math.ceil(el.offsetWidth) || 300),
        0
      );
    }

    let cursorX = resetPosition
      ? Math.max(0, wrapWidth - 180)
      : (this.tickerItems.length > 0 ? Math.min(...this.tickerItems.map((i) => i.x)) : Math.max(0, wrapWidth - 180));

    if (!isFinite(cursorX)) {
      cursorX = Math.max(0, wrapWidth - 180);
    }

    this.tickerItems = Array.from(tickerTrack.querySelectorAll(".ticker-item")).map((el) => {
      const width = Math.ceil(el.offsetWidth) || 300;
      const item = { el, width, x: cursorX };
      cursorX += width;
      return item;
    });
  }

  startTickerAnimation() {
    if (this.tickerAnimRunning) return;
    this.tickerAnimRunning = true;

    const SPEED_PX_PER_SEC = 125;
    this.tickerLastTime = performance.now();

    const animate = (now) => {
      const dt = Math.min((now - this.tickerLastTime) / 1000, 0.05);
      this.tickerLastTime = now;

      const tickerWrap = document.querySelector(".ticker-wrap");
      const wrapWidth = (tickerWrap && tickerWrap.clientWidth) || window.innerWidth || 1280;
      const items = this.tickerItems || [];

      if (items.length > 0) {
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
      }

      requestAnimationFrame(animate);
    };

    requestAnimationFrame(animate);
  }

  startPollingCycles() {
    this.syncLocalContent();
    if (this.allowDrops) {
      this.syncExternalContent();
      setInterval(() => this.syncExternalContent(), 10 * 60 * 1000);
    }
    setInterval(() => this.syncLocalContent(), 20 * 1000);
  }

  handleAppVersion(appVersion) {
    if (!appVersion) return false;
    if (!this.currentAppVersion) {
      this.currentAppVersion = appVersion;
      return false;
    }
    if (this.currentAppVersion !== appVersion) {
      try {
        const url = new URL(window.location.href);
        url.searchParams.set("_v", appVersion);
        window.location.replace(url.toString());
      } catch (e) {
        window.location.reload();
      }
      return true;
    }
    return false;
  }

  applyTvPayload(data, isFromCache) {
    let midias = (data.midias || []).filter((m) => Number(m.ocultar_pi) !== 1);
    if (!this.allowVideo) {
      midias = midias.filter((m) => m.type !== "video");
    }

    const payloadForHash = {
      midias: midias,
      avisos: data.avisos || [],
      salas_config: data.salas_config || {},
      salas: data.salas || [],
      aniversariantes_config: data.aniversariantes_config || {},
      aniversariantes: data.aniversariantes || [],
      cipa: data.cipa || {},
      eventos: data.eventos || [],
      intervalos_config: data.intervalos_config || {},
      unidade_fechada_config: data.unidade_fechada_config || {},
      funcionarios_destaque: data.funcionarios_destaque || [],
      conheca_colaboradores: data.conheca_colaboradores || [],
      projetos_alunos: data.projetos_alunos || [],
      mural_vagas: data.mural_vagas || [],
      desafio_5s: data.desafio_5s || [],
      palavras_tecnicas: data.palavras_tecnicas || [],
    };
    const localHash = data.hash || JSON.stringify(payloadForHash);

    this.localSlides = payloadForHash.midias;
    this.activeNotices = payloadForHash.avisos;
    this.roomsConfig = payloadForHash.salas_config;
    this.roomsList = payloadForHash.salas;
    this.turnoAtual = data.turno_atual || "";

    this.birthdaysConfig = payloadForHash.aniversariantes_config;
    this.birthdaysList = payloadForHash.aniversariantes;
    this.cipaData = payloadForHash.cipa;
    this.eventosList = payloadForHash.eventos;
    this.intervalosConfig = payloadForHash.intervalos_config;
    this.unidadeFechadaConfig = payloadForHash.unidade_fechada_config;
    this.destaquesList = payloadForHash.funcionarios_destaque;
    this.conhecaList = payloadForHash.conheca_colaboradores;
    this.projetosList = payloadForHash.projetos_alunos;
    this.vagasList = payloadForHash.mural_vagas;
    this.desafio5sList = payloadForHash.desafio_5s;
    this.palavrasList = payloadForHash.palavras_tecnicas;
    const activeInt = this.getActiveIntervalWindow();
    this.lastIntervalKey = activeInt ? activeInt.key : "";
    this.mesAtual = data.mes_atual || this.mesAtual;
    this.diaAtual = data.dia_atual || this.diaAtual;

    this.updateTickerWithNotices();

    if (!isFromCache && localHash !== this.previousLocalHash) {
      this.saveOfflineCache(data);
    }

    if (this.previousLocalHash === "") {
      this.previousLocalHash = isFromCache ? "" : localHash;
      this.compileSlideshowQueue();
    } else if (localHash !== this.previousLocalHash) {
      this.previousLocalHash = localHash;
      if (this.compiledQueue.length === 0) {
        this.needsRebuild = false;
        this.compileSlideshowQueue();
      } else {
        this.needsRebuild = true;
      }
    }
  }

  async syncLocalContent() {
    if (this.isSyncingLocal) return;
    this.isSyncingLocal = true;

    try {
      const reqStart = this.getMonotonicMs();
      let url = this.getLocalUrl(
        "backend/api/tv/feed.php?_t=" +
          Date.now() +
          "&device=" +
          encodeURIComponent(this.deviceInfo.id) +
          "&device_name=" +
          encodeURIComponent(this.deviceInfo.fallbackName) +
          "&mode=pi",
      );
      if (this.previousLocalHash) {
        url += "&known_hash=" + encodeURIComponent(this.previousLocalHash);
      }

      const res = await this.fetchWithTimeout(
        url,
        {
          cache: "no-store",
          headers: { Pragma: "no-cache", "Cache-Control": "no-cache" },
        },
        8000,
      );
      if (!res.ok) {
        let serverDetail = "";
        try {
          const errText = await res.text();
          try {
            const errJson = JSON.parse(errText);
            serverDetail = errJson.error || errJson.message || errText;
          } catch (_) {
            serverDetail = errText.slice(0, 200);
          }
        } catch (_) {}
        throw new Error(
          "HTTP " + res.status + (serverDetail ? " - " + serverDetail : ""),
        );
      }

      const data = await res.json();
      const rtt = this.getMonotonicMs() - reqStart;
      this.hasSyncedNetworkOnce = true;
      this.initialRetryDelay = 5000;

      this.syncClockFromServer(data, rtt);
      if (this.handleAppVersion(data.app_version)) return;
      if (data.drops_version) {
        if (!this.currentDropsVersion) {
          this.currentDropsVersion = data.drops_version;
        } else if (this.currentDropsVersion !== data.drops_version) {
          this.currentDropsVersion = data.drops_version;
          if (window.DropsEngineInstance) {
            window.DropsEngineInstance.lastAiFetchTime = 0;
            window.DropsEngineInstance.cachedAiDrops = [];
            window.DropsEngineInstance.lastFetchTime = 0;
            window.DropsEngineInstance.cachedDrops = [];
          }
          this.syncExternalContent(true);
        }
      }
      if (data && data.unchanged) {
        return;
      }

      this.applyTvPayload(data, false);
    } catch (error) {
      console.warn("Erro ao sincronizar feed.php:", error.message);
      if (!this.hasSyncedNetworkOnce && this.compiledQueue.length === 0) {
        this.loadOfflineCacheIfEmpty();
      }
      if (this.previousLocalHash === "" && !this.initialRetryTimeout) {
        this.initialRetryDelay = Math.min(
          30000,
          Math.round((this.initialRetryDelay || 5000) * 1.5),
        );
        this.initialRetryTimeout = setTimeout(() => {
          this.initialRetryTimeout = null;
          this.syncLocalContent();
        }, this.initialRetryDelay);
      }
    } finally {
      this.isSyncingLocal = false;
    }
  }

  updateTickerWithNotices() {
    const tickerEl = document.querySelector(".ticker");
    if (!tickerEl) return;

    const tickerNotices = this.activeNotices.filter(
      (n) => Number(n.exibir_ticker) === 1,
    );

    const aniversariantesHoje = this.birthdaysList.filter((b) =>
      this.isBirthdayToday(b),
    );
    const activeInterval =
      this.intervalosConfig && Number(this.intervalosConfig.exibir_ticker) === 1
        ? this.getActiveIntervalWindow()
        : null;
    const tickerEventos = (this.eventosList || []).filter(
      (e) => Number(e.exibir_ticker) === 1,
    );
    const cipaTicker =
      this.cipaData &&
      this.cipaData.ativo &&
      Number(this.cipaData.exibir_ticker) === 1
        ? this.cipaData
        : null;

    const hash = JSON.stringify({
      tickerNotices,
      aniversariantesHoje,
      weatherAlert: this.weatherAlertText,
      intervalKey: activeInterval ? activeInterval.key : "",
      tickerEventos,
      cipaTicker,
    });
    if (hash === this.previousTickerHash) return;
    this.previousTickerHash = hash;

    const noticeItemsHtml = tickerNotices
      .map(
        (n) =>
          '<div class="ticker-item ticker-aviso">' +
          '<i class="fas fa-exclamation-triangle text-warning me-2"></i>' +
          "<strong>[" +
          this.escapeHtml(n.titulo) +
          "]</strong> " +
          this.escapeHtml(n.mensagem) +
          "</div>",
      )
      .join("");

    const birthdayTickerHtml = aniversariantesHoje
      .map(
        (b) =>
          '<div class="ticker-item ticker-aviso">' +
          '<i class="fas fa-birthday-cake text-warning me-2"></i>' +
          "<strong>PARABÉNS HOJE!</strong> Desejamos muitas felicidades para <strong>" +
          this.escapeHtml(b.nome) +
          "</strong> (" +
          this.escapeHtml(b.setor_cargo) +
          ")!" +
          "</div>",
      )
      .join("");

    const intervalHtml = activeInterval
      ? '<div class="ticker-item ticker-intervalo"><i class="fas fa-stopwatch me-2"></i><strong>' +
        this.escapeHtml(String(activeInterval.label || "").toUpperCase()) +
        ":</strong> " +
        this.escapeHtml(activeInterval.mensagem) +
        " Retorno às " +
        this.escapeHtml(activeInterval.fim) +
        ".</div>"
      : "";

    const weatherHtml = this.weatherAlertText
      ? '<div class="ticker-item ticker-clima"><i class="fas fa-cloud-showers-heavy me-2"></i><strong>CLIMA UBERABA:</strong> ' +
        this.escapeHtml(this.weatherAlertText) +
        "</div>"
      : "";

    const eventsHtml = tickerEventos
      .map((ev) => {
        const dr = Number(ev.dias_restantes);
        const prefix =
          dr === 0 ? "É HOJE" : dr === 1 ? "AMANHÃ" : "FALTAM " + dr + " DIAS";
        const parts = String(ev.data_evento || "").split("-");
        return (
          '<div class="ticker-item ticker-evento"><i class="fas fa-calendar-check me-2"></i><strong>' +
          prefix +
          ":</strong> " +
          this.escapeHtml(ev.titulo) +
          " (" +
          (parts[2] || "") +
          "/" +
          (parts[1] || "") +
          ")</div>"
        );
      })
      .join("");

    const cipaHtml = cipaTicker
      ? '<div class="ticker-item ticker-cipa"><i class="fas fa-hard-hat me-2"></i><strong>CIPA SENAI:</strong> Estamos há <strong>' +
        cipaTicker.dias_sem_acidentes +
        " dias</strong> sem acidentes · EPIs: " +
        this.escapeHtml(cipaTicker.epi_semana) +
        "</div>"
      : "";

    tickerEl.innerHTML =
      intervalHtml +
      noticeItemsHtml +
      weatherHtml +
      birthdayTickerHtml +
      eventsHtml +
      cipaHtml +
      this.defaultTickerHtml;

    this.refreshTicker(true);
  }

  async syncExternalContent(force = false) {
    if (this.isSyncingExternal || this.isUnidadeFechadaAgora()) return;
    this.isSyncingExternal = true;
    try {
      if (window.DropsEngineInstance) {
        const fetchedNews =
          await window.DropsEngineInstance.fetchAndProcessDrops(force);
        const newsHash = JSON.stringify(fetchedNews);
        if (this.previousNewsHash === "") {
          this.previousNewsHash = newsHash;
          this.newsDrops = fetchedNews;
          if (this.compiledQueue.length === 0) {
            this.compileSlideshowQueue();
          } else {
            this.needsRebuild = true;
          }
        } else if (newsHash !== this.previousNewsHash) {
          this.previousNewsHash = newsHash;
          this.newsDrops = fetchedNews;
          if (this.compiledQueue.length === 0) {
            this.needsRebuild = false;
            this.compileSlideshowQueue();
          } else {
            this.needsRebuild = true;
          }
        }
      }
    } catch (error) {
      console.warn("Erro ao sincronizar notícias:", error.message);
    } finally {
      this.isSyncingExternal = false;
    }
  }

  buildSpecialSlides() {
    const specials = [];

    const activeInterval =
      this.intervalosConfig && Number(this.intervalosConfig.exibir_slide) === 1
        ? this.getActiveIntervalWindow()
        : null;
    if (activeInterval) {
      specials.push({
        type: "intervalo_turno",
        janela: activeInterval,
        display_time: Number(this.intervalosConfig.display_time || 10),
      });
    }

    this.activeNotices.forEach((aviso) => {
      specials.push({
        type: "aviso_programado",
        aviso: aviso,
        display_time: Number(aviso.display_time || 12),
      });
    });

    const cfg = this.roomsConfig || {};
    const modo = cfg.modo || "lista";
    const tempoSalas = Number(cfg.display_time || 14);
    const tituloSalas = cfg.titulo_painel || "MAPA DE SALAS E LABORATÓRIOS";

    if ((modo === "imagem" || modo === "ambos") && cfg.imagem_arquivo) {
      specials.push({
        type: "mapa_salas_imagem",
        imageFile: cfg.imagem_arquivo,
        imagemUrl: cfg.imagem_url || null,
        titulo: tituloSalas,
        display_time: tempoSalas,
      });
    }

    if ((modo === "lista" || modo === "ambos") && this.roomsList.length > 0) {
      const perPage = 6;
      const totalPages = Math.ceil(this.roomsList.length / perPage);
      for (let p = 0; p < totalPages; p++) {
        specials.push({
          type: "mapa_salas_lista",
          titulo: tituloSalas,
          rooms: this.roomsList.slice(p * perPage, (p + 1) * perPage),
          page: p + 1,
          totalPages: totalPages,
          display_time: tempoSalas,
        });
      }
    }

    if (this.birthdaysList.length > 0) {
      const bCfg = this.birthdaysConfig || {};
      const tempoAniv = Number(bCfg.display_time || 12);
      const tituloAniv = bCfg.titulo || "ANIVERSARIANTES DO MÊS";

      const aniversariantesHoje = this.birthdaysList.filter((b) =>
        this.isBirthdayToday(b),
      );
      aniversariantesHoje.forEach((pessoa) => {
        specials.push({
          type: "aniversariante_dia",
          pessoa: pessoa,
          display_time: tempoAniv,
        });
      });

      const perPage = 6;
      const totalPages = Math.ceil(this.birthdaysList.length / perPage);
      for (let p = 0; p < totalPages; p++) {
        specials.push({
          type: "aniversariantes_mes",
          titulo: tituloAniv,
          mesAtual: this.mesAtual,
          items: this.birthdaysList.slice(p * perPage, (p + 1) * perPage),
          page: p + 1,
          totalPages: totalPages,
          display_time: tempoAniv,
        });
      }
    }

    if (this.cipaData && this.cipaData.ativo) {
      specials.push({
        type: "cipa_seguranca",
        cipa: this.cipaData,
        display_time: Number(this.cipaData.display_time || 12),
      });
    }

    const slideEventos = (this.eventosList || []).filter(
      (e) => Number(e.exibir_slide) === 1,
    );
    if (slideEventos.length > 0) {
      specials.push({
        type: "calendario_eventos",
        items: slideEventos.slice(0, 4),
        display_time: Number(slideEventos[0].display_time || 10),
      });
    }

    (this.destaquesList || []).forEach((dest) => {
      specials.push({
        type: "funcionario_destaque",
        destaque: dest,
        display_time: Number(dest.display_time || 15),
      });
    });

    (this.conhecaList || []).forEach((colab) => {
      specials.push({
        type: "conheca_instrutor",
        colaborador: colab,
        display_time: Number(colab.display_time || 13),
      });
    });

    (this.projetosList || []).forEach((proj) => {
      specials.push({
        type: "projeto_alunos",
        projeto: proj,
        display_time: Number(proj.display_time || 14),
      });
    });

    if ((this.vagasList || []).length > 0) {
      const perPage = 4;
      const totalPages = Math.ceil(this.vagasList.length / perPage);
      for (let p = 0; p < totalPages; p++) {
        const slice = this.vagasList.slice(p * perPage, (p + 1) * perPage);
        specials.push({
          type: "mural_vagas",
          items: slice,
          page: p + 1,
          totalPages,
          display_time: Number(slice[0]?.display_time || 14),
        });
      }
    }

    if ((this.desafio5sList || []).length > 0) {
      specials.push({
        type: "desafio_5s",
        items: this.desafio5sList.slice(0, 4),
        display_time: Number(this.desafio5sList[0]?.display_time || 12),
      });
    }

    if ((this.palavrasList || []).length > 0) {
      const daySeed = Number(this.diaAtual || 1);
      const chosen = this.palavrasList[daySeed % this.palavrasList.length];
      specials.push({
        type: "palavra_tecnica",
        palavra: chosen,
        display_time: Number(chosen.display_time || 11),
      });
    }

    return specials;
  }

  compileSlideshowQueue() {
    this.cleanupCurrentTimer();
    this.disposeAllSlides();
    this.compiledQueue = [];

    if (this.isUnidadeFechadaAgora()) {
      this.isSleepingMode = true;
      this.renderSleepScreen();
      return;
    }
    this.isSleepingMode = false;

    const pinnedNotices = (this.activeNotices || []).filter(
      (n) => Number(n.fixar_tela) === 1,
    );
    if (pinnedNotices.length > 0) {
      pinnedNotices.forEach((aviso) => {
        this.compiledQueue.push({
          type: "aviso_programado",
          aviso: aviso,
          display_time: Number(aviso.display_time || 12),
        });
      });
      this.currentIndex = 0;
      this.displayCurrentIndex();
      return;
    }

    const specialSlides = this.buildSpecialSlides();

    let specialIdx = 0;
    let localIdx = 0;
    let newsIdx = 0;

    while (
      specialIdx < specialSlides.length ||
      localIdx < this.localSlides.length ||
      newsIdx < this.newsDrops.length
    ) {
      if (specialIdx < specialSlides.length) {
        this.compiledQueue.push(specialSlides[specialIdx++]);
      }
      for (let k = 0; k < 2 && localIdx < this.localSlides.length; k++) {
        this.compiledQueue.push(this.localSlides[localIdx++]);
      }
      if (newsIdx < this.newsDrops.length) {
        this.compiledQueue.push(this.newsDrops[newsIdx++]);
      }
    }

    this.currentIndex = 0;
    if (this.compiledQueue.length > 0) {
      this.displayCurrentIndex();
    } else {
      this.renderWaitingState();
    }
  }

  renderWaitingState() {
    const displayArea = document.getElementById("display-area");
    if (!displayArea) return;
    displayArea.innerHTML =
      '<div class="media-container active" style="display:flex;align-items:center;justify-content:center;color:#94a3b8;text-align:center;padding:2rem;">' +
      '<div><i class="fas fa-satellite-dish fa-3x mb-3 text-info"></i>' +
      '<h3 class="text-white fw-bold">Painel de Comunicação SENAI</h3>' +
      '<p class="mb-0">Sincronizando programação da unidade...</p></div></div>';
  }

  formatDateTimeBR(sqlDateTime) {
    if (!sqlDateTime) return "";
    const parts = String(sqlDateTime).split(" ");
    const d = parts[0] || "";
    const t = parts[1] || "";
    const dParts = d.split("-");
    return (
      (dParts[2] || "") +
      "/" +
      (dParts[1] || "") +
      "/" +
      (dParts[0] || "") +
      " " +
      (t ? t.slice(0, 5) : "")
    );
  }

  formatWishBubble(rawLine) {
    const clean = (rawLine || "").trim();
    const sepIndex =
      clean.lastIndexOf(" — ") !== -1
        ? clean.lastIndexOf(" — ")
        : clean.lastIndexOf(" - ");

    if (sepIndex > 0) {
      const quote = this.escapeHtml(clean.slice(0, sepIndex).trim());
      const author = this.escapeHtml(clean.slice(sepIndex + 3).trim());
      return (
        '<span class="bday-wish-text">“' +
        quote +
        "”</span>" +
        '<span class="bday-wish-author"><i class="fas fa-heart text-danger me-1"></i> ' +
        author +
        "</span>"
      );
    }

    return (
      '<span class="bday-wish-text">“' + this.escapeHtml(clean) + "”</span>"
    );
  }

  attachImageFallback(imgEl, rawUrl, finalFallback) {
    let triedRaw = false;
    imgEl.onerror = () => {
      if (!triedRaw && rawUrl && imgEl.src.indexOf("image_optimizer.php") !== -1) {
        triedRaw = true;
        imgEl.src = rawUrl;
      } else {
        imgEl.onerror = null;
        imgEl.src = finalFallback;
      }
    };
  }

  createSlideElement(item, index) {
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

    const getIniciais = (nome) =>
      (nome || "SN")
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((p) => (p[0] ? p[0].toUpperCase() : ""))
        .join("");

    const pad2 = (val) => {
      const s = String(val !== null && val !== undefined ? val : "");
      return s.length < 2 ? "0" + s : s;
    };

    const container = document.createElement("div");
    container.className = "media-container";

    let mediaElement;
    let localFallback = this.getLocalUrl(
      "assets/images/fallbacks/industria.jpg",
    );
    if (item.isInstagram) {
      localFallback = this.getLocalUrl("assets/images/fallbacks/instagram.jpg");
    } else if (item.category && item.category.indexOf("SENAI") !== -1) {
      localFallback = this.getLocalUrl("assets/images/fallbacks/senai.jpg");
    } else if (item.category && item.category.indexOf("FIEMG") !== -1) {
      localFallback = this.getLocalUrl("assets/images/fallbacks/fiemg.jpg");
    }

    if (item.type === "aviso_programado") {
      const a = item.aviso;
      const prio =
        ["urgent", "warning", "info"].indexOf(a.prioridade) !== -1
          ? a.prioridade
          : "warning";
      const badgeIcon =
        prio === "urgent"
          ? "fa-radiation"
          : prio === "warning"
            ? "fa-exclamation-triangle"
            : "fa-info-circle";
      const badgeLabel =
        prio === "urgent"
          ? "COMUNICADO URGENTE"
          : prio === "warning"
            ? "ATENÇÃO ALUNOS"
            : "INFORMATIVO SENAI";

      const card = document.createElement("div");
      card.className = "notice-slide-card priority-" + prio;
      card.innerHTML =
        '<div class="notice-hazard-strip"></div>' +
        '<div class="notice-slide-body">' +
        '<div class="notice-top-meta">' +
        '<span class="notice-badge-industrial"><i class="fas ' +
        badgeIcon +
        '"></i> ' +
        badgeLabel +
        "</span>" +
        '<span class="notice-tag-title">' +
        this.escapeHtml(a.titulo) +
        "</span>" +
        "</div>" +
        '<div class="notice-message-box">' +
        '<p class="notice-main-text">' +
        this.escapeHtml(a.mensagem) +
        "</p>" +
        "</div>" +
        "</div>" +
        '<div class="notice-slide-footer">' +
        '<span><i class="fas fa-industry me-2 text-info"></i>COMUNICAÇÃO OFICIAL SENAI</span>' +
        '<span><i class="far fa-clock me-2 text-warning"></i>VÁLIDO ATÉ ' +
        this.formatDateTimeBR(a.fim_em) +
        "</span>" +
        "</div>";
      container.appendChild(card);
      mediaElement = card;
    } else if (item.type === "mapa_salas_lista") {
      const statusTexts = {
        normal: "EM AULA",
        substituicao: "SUBSTITUIÇÃO",
        alterada: "SALA ALTERADA",
        livre: "DISPONÍVEL",
      };
      const card = document.createElement("div");
      card.className = "rooms-slide-card";
      card.innerHTML =
        '<div class="rooms-slide-header">' +
        '<h2 class="rooms-slide-title"><i class="fas fa-door-open"></i> ' +
        this.escapeHtml(item.titulo) +
        "</h2>" +
        '<span class="rooms-page-badge">PAINEL ' +
        item.page +
        "/" +
        item.totalPages +
        "</span>" +
        "</div>" +
        '<div class="rooms-grid-board">' +
        item.rooms
          .map(
            (r) =>
              '<div class="room-board-item status-' +
              this.escapeHtml(r.status) +
              '">' +
              '<div class="room-board-top">' +
              '<span class="room-code-tag">' +
              this.escapeHtml(r.sala) +
              "</span>" +
              '<span class="room-status-pill ' +
              this.escapeHtml(r.status) +
              '">' +
              (statusTexts[r.status] || "EM AULA") +
              "</span>" +
              "</div>" +
              '<div class="room-course-name">' +
              this.escapeHtml(r.curso) +
              "</div>" +
              '<div class="room-bottom-meta">' +
              '<span class="room-instructor-name"><i class="fas fa-user-tie me-2"></i>Instrutor: <strong>' +
              this.escapeHtml(r.instrutor) +
              "</strong></span>" +
              '<span class="font-monospace text-info">' +
              this.escapeHtml((r.turno || "").toUpperCase()) +
              "</span>" +
              "</div>" +
              "</div>",
          )
          .join("") +
        "</div>";
      container.appendChild(card);
      mediaElement = card;
    } else if (item.type === "mapa_salas_imagem") {
      const rawUrl = this.getLocalUrl(item.imagemUrl || ("uploads/salas/" + encodeURIComponent(item.imageFile)));
      mediaElement = document.createElement("img");
      mediaElement.decoding = "async";
      mediaElement.src = this.getOptimizedImageUrl("salas", item.imageFile);
      mediaElement.alt = item.titulo || "Mapa de Salas SENAI";
      mediaElement.style.width = "100%";
      mediaElement.style.height = "100%";
      mediaElement.style.objectFit = "contain";
      this.attachImageFallback(mediaElement, rawUrl, localFallback);
      container.appendChild(mediaElement);
    } else if (item.type === "aniversariante_dia") {
      const p = item.pessoa || {};
      const diaStr = pad2(p.dia);
      const mesNome = meses[Number(p.mes || this.mesAtual)] || "";
      const iniciais = this.escapeHtml(getIniciais(p.nome));

      const fotoOpt = p.foto
        ? this.getOptimizedImageUrl("aniversariantes", p.foto)
        : "";
      const fotoRaw = p.foto
        ? this.getLocalUrl(p.foto_url || ("uploads/aniversariantes/" + encodeURIComponent(p.foto)))
        : "";

      const mediaHtml = p.foto
        ? '<img src="' +
          fotoOpt +
          '" alt="' +
          this.escapeHtml(p.nome) +
          '" decoding="async" class="bday-day-photo" onerror="if(!this.dataset.raw&&this.src.indexOf(\'image_optimizer.php\')!==-1){this.dataset.raw=1;this.src=\'' +
          fotoRaw +
          "';}else{this.style.display='none';this.nextElementSibling.style.display='flex';}\"><div class=\"bday-day-initials\" style=\"display:none;\"><span>🎂</span><small>" +
          iniciais +
          "</small></div>"
        : '<div class="bday-day-initials"><span>🎂</span><small>' +
          iniciais +
          "</small></div>";

      const rawMensagens = (p.mensagem || "")
        .split(/\r?\n|\|/)
        .map((line) => line.trim())
        .filter(Boolean)
        .slice(0, 4);

      const frases =
        rawMensagens.length > 0
          ? rawMensagens
          : [
              "A família SENAI deseja um dia cheio de alegria, saúde, realizações e muito sucesso! — Alunos e Equipe SENAI",
            ];

      const wishesHtml = frases
        .map(
          (frase, idx) =>
            '<div class="bday-wish-bubble ' +
            (frases.length === 1 ? "single" : "") +
            '">' +
            '<div class="bday-wish-icon"><i class="fas ' +
            (idx % 2 === 0 ? "fa-comment-dots" : "fa-gift") +
            '"></i></div>' +
            '<div class="bday-wish-content">' +
            this.formatWishBubble(frase) +
            "</div>" +
            "</div>",
        )
        .join("");

      const card = document.createElement("div");
      card.className = "birthday-day-slide";
      card.innerHTML =
        '<div class="bday-day-content">' +
        '<div class="bday-day-media-col">' +
        '<div class="bday-day-halo">' +
        '<div class="bday-day-photo-frame">' +
        mediaHtml +
        "</div>" +
        "</div>" +
        '<div class="bday-day-date-pill">🎉 HOJE • ' +
        diaStr +
        " DE " +
        mesNome +
        "</div>" +
        "</div>" +
        '<div class="bday-day-text-col">' +
        '<div class="bday-day-kicker"><span>✨</span> DIA DE COMEMORAÇÃO NO SENAI <span>🎈</span></div>' +
        '<h2 class="bday-day-headline">FELIZ ANIVERSÁRIO!</h2>' +
        '<div class="bday-day-name">' +
        this.escapeHtml(p.nome) +
        "</div>" +
        '<div class="bday-day-role"><i class="fas fa-award me-2"></i>' +
        this.escapeHtml(p.setor_cargo || "Equipe SENAI") +
        "</div>" +
        '<div class="bday-day-wishes-label"><i class="fas fa-users me-2 text-warning"></i>MENSAGENS DE ALUNOS &amp; COLEGAS</div>' +
        '<div class="bday-day-wishes-list ' +
        (frases.length > 2 ? "compact" : "") +
        '">' +
        wishesHtml +
        "</div>" +
        "</div>" +
        "</div>";
      container.appendChild(card);
      mediaElement = card;
    } else if (item.type === "aniversariantes_mes") {
      const card = document.createElement("div");
      card.className = "birthdays-slide-card";
      card.innerHTML =
        '<div class="birthdays-slide-header">' +
        '<h2 class="birthdays-slide-title"><i class="fas fa-birthday-cake"></i> ' +
        this.escapeHtml(item.titulo) +
        "</h2>" +
        '<span class="birthdays-month-pill">' +
        (meses[Number(item.mesAtual)] || "") +
        " • " +
        item.page +
        "/" +
        item.totalPages +
        "</span>" +
        "</div>" +
        '<div class="birthdays-grid-board">' +
        item.items
          .map((a) => {
            const dia = pad2(a.dia);
            const mes = pad2(a.mes);
            const isToday = this.isBirthdayToday(a);
            const iniciais = this.escapeHtml(getIniciais(a.nome));
            const avOpt = a.foto
              ? this.getOptimizedImageUrl("aniversariantes", a.foto)
              : "";
            const avRaw = a.foto
              ? this.getLocalUrl(a.foto_url || ("uploads/aniversariantes/" + encodeURIComponent(a.foto)))
              : "";
            const avatar = a.foto
              ? '<img src="' +
                avOpt +
                '" alt="' +
                this.escapeHtml(a.nome) +
                '" decoding="async" onerror="if(!this.dataset.raw&&this.src.indexOf(\'image_optimizer.php\')!==-1){this.dataset.raw=1;this.src=\'' +
                avRaw +
                "';}else{this.style.display='none';this.nextElementSibling.style.display='inline';}\"><span style=\"display:none;\">" +
                iniciais +
                "</span>"
              : "<span>" + iniciais + "</span>";

            return (
              '<div class="birthday-item-card ' +
              (isToday ? "is-today" : "") +
              '">' +
              '<div class="birthday-avatar">' +
              avatar +
              "</div>" +
              '<div class="birthday-info">' +
              '<div class="birthday-date-row">' +
              '<span class="birthday-date-badge"><i class="far fa-calendar-alt me-1"></i>' +
              dia +
              "/" +
              mes +
              "</span>" +
              (isToday
                ? '<span class="birthday-today-badge">🎂 HOJE!</span>'
                : "") +
              "</div>" +
              '<div class="birthday-name">' +
              this.escapeHtml(a.nome) +
              "</div>" +
              '<div class="birthday-role">' +
              this.escapeHtml(a.setor_cargo || "Equipe SENAI") +
              "</div>" +
              "</div>" +
              "</div>"
            );
          })
          .join("") +
        "</div>";
      container.appendChild(card);
      mediaElement = card;
    } else if (item.type === "intervalo_turno") {
      const j = item.janela || {};
      const isTroca = j.tipo === "troca";
      const card = document.createElement("div");
      card.className = "interval-slide-card";
      const mins = Math.floor((j.remainingSeconds || 0) / 60);
      const secs = (j.remainingSeconds || 0) % 60;
      const mmss = pad2(mins) + ":" + pad2(secs);
      card.innerHTML =
        '<div class="interval-badge"><i class="fas ' +
        (isTroca ? "fa-exchange-alt" : "fa-coffee") +
        ' me-2"></i>' +
        (isTroca ? "TROCA DE TURNO EM ANDAMENTO" : "INTERVALO EM ANDAMENTO") +
        "</div>" +
        '<h2 class="interval-title">' +
        this.escapeHtml(j.label || "Intervalo") +
        "</h2>" +
        '<div class="interval-timer-box" data-interval-countdown>' +
        mmss +
        "</div>" +
        '<div class="interval-return-text"><i class="far fa-clock me-2"></i>Retorno / Início às ' +
        this.escapeHtml(j.fim || "") +
        "</div>" +
        '<p class="interval-sub-msg">' +
        this.escapeHtml(j.mensagem || "") +
        "</p>";
      container.appendChild(card);
      mediaElement = card;
    } else if (item.type === "cipa_seguranca") {
      const c = item.cipa || {};
      const card = document.createElement("div");
      card.className = "cipa-slide-card";
      const dStr = String(
        c.dias_sem_acidentes !== undefined ? c.dias_sem_acidentes : 0,
      );
      const diasPad =
        dStr.length === 1 ? "00" + dStr : dStr.length === 2 ? "0" + dStr : dStr;
      card.innerHTML =
        '<div class="rooms-slide-header" style="border-bottom-color:rgba(16,185,129,0.45);">' +
        '<h2 class="rooms-slide-title"><i class="fas fa-hard-hat" style="color:#10b981;"></i> SEGURANÇA DO TRABALHO • CIPA SENAI</h2>' +
        '<span class="rooms-page-badge" style="color:#34d399;border-color:rgba(16,185,129,0.45);background:rgba(16,185,129,0.14);">META ZERO ACIDENTE</span>' +
        "</div>" +
        '<div class="cipa-board-grid">' +
        '<div class="cipa-counter-col">' +
        '<div class="cipa-counter-kicker">ESTAMOS HÁ</div>' +
        '<div class="cipa-big-days">' +
        diasPad +
        "</div>" +
        '<div class="cipa-counter-sub">DIAS SEM ACIDENTES<br>NOS LABORATÓRIOS</div>' +
        '<div class="cipa-record-pill"><i class="fas fa-trophy me-2"></i>NOSSO RECORDE: ' +
        (c.recorde_dias || 0) +
        " DIAS</div>" +
        "</div>" +
        '<div class="cipa-info-col">' +
        '<div class="cipa-info-box epi"><div class="cipa-box-label"><i class="fas fa-shield-alt me-2"></i>EPIs OBRIGATÓRIOS DA SEMANA</div><div class="cipa-box-value">' +
        this.escapeHtml(c.epi_semana || "") +
        "</div></div>" +
        '<div class="cipa-info-box"><div class="cipa-box-label"><i class="fas fa-clipboard-check me-2"></i>NORMA EM DESTAQUE</div><div class="cipa-box-value">' +
        this.escapeHtml(c.nr_destaque || "") +
        "</div></div>" +
        '<div class="cipa-info-box dica"><div class="cipa-box-label"><i class="fas fa-lightbulb me-2"></i>DICA DE PREVENÇÃO</div><div class="cipa-box-value" style="font-size:clamp(.92rem,1.35vw,1.35rem);font-weight:600;">' +
        this.escapeHtml(c.dica_seguranca || "") +
        "</div></div>" +
        "</div></div>";
      container.appendChild(card);
      mediaElement = card;
    } else if (item.type === "calendario_eventos") {
      const card = document.createElement("div");
      card.className = "events-slide-card";
      card.innerHTML =
        '<div class="rooms-slide-header" style="border-bottom-color:rgba(245,158,11,0.45);">' +
        '<h2 class="rooms-slide-title"><i class="fas fa-calendar-alt"></i> CALENDÁRIO ACADÊMICO &amp; PRÓXIMOS EVENTOS</h2>' +
        '<span class="rooms-page-badge" style="color:#fcd34d;border-color:rgba(245,158,11,0.45);background:rgba(245,158,11,0.16);">CONTAGEM REGRESSIVA</span>' +
        "</div>" +
        '<div class="events-grid-board">' +
        (item.items || [])
          .map((ev) => {
            const dr = Number(ev.dias_restantes);
            const parts = String(ev.data_evento || "").split("-");
            const numTxt = dr === 0 ? "HOJE" : String(dr);
            const lblTxt =
              dr === 0 ? "É O DIA!" : dr === 1 ? "DIA (AMANHÃ)" : "DIAS";
            return (
              '<div class="event-board-item ' +
              (dr === 0 ? "is-today" : "") +
              '">' +
              '<div class="event-countdown-box"><div class="event-days-num">' +
              numTxt +
              '</div><div class="event-days-label">' +
              lblTxt +
              "</div></div>" +
              '<div class="event-info-col"><div class="event-meta-row"><span class="event-date-pill">' +
              (parts[2] || "") +
              "/" +
              (parts[1] || "") +
              "/" +
              (parts[0] || "") +
              '</span><span class="event-cat-pill">' +
              this.escapeHtml(ev.categoria || "Evento") +
              '</span></div><div class="event-title-text">' +
              this.escapeHtml(ev.titulo || "") +
              "</div>" +
              (ev.descricao
                ? '<div class="event-desc-text">' +
                  this.escapeHtml(ev.descricao) +
                  "</div>"
                : "") +
              "</div></div>"
            );
          })
          .join("") +
        "</div>";
      container.appendChild(card);
      mediaElement = card;
      } else if (item.type === "funcionario_destaque") {
        const d = item.destaque || {};
        const iniciais = this.escapeHtml(getIniciais(d.nome));
        const fotoSrc = d.foto
          ? (typeof this.getOptimizedImageUrl === "function"
              ? this.getOptimizedImageUrl("pessoas", d.foto)
              : this.getLocalUrl(d.foto_url || `uploads/pessoas/${encodeURIComponent(d.foto)}`))
          : "";
        const fotoRaw = d.foto
          ? this.getLocalUrl(d.foto_url || `uploads/pessoas/${encodeURIComponent(d.foto)}`)
          : "";
        const mediaHtml = d.foto
          ? `<img src="${fotoSrc}" alt="${this.escapeHtml(d.nome)}" onerror="if(!this.dataset.raw&&this.src.indexOf('image_optimizer.php')!==-1){this.dataset.raw=1;this.src='${fotoRaw}';}else{this.style.display='none';this.nextElementSibling.style.display='flex';}"><div class="people-photo-initials" style="display:none;">${iniciais}</div>`
          : `<div class="people-photo-initials">${iniciais}</div>`;

        const card = document.createElement("div");
        card.className = "spotlight-slide-card";
        card.innerHTML = `
          <div class="rooms-slide-header" style="border-bottom-color: rgba(245,158,11,0.45);">
            <h2 class="rooms-slide-title">
              <i class="fas fa-award"></i> FUNCIONÁRIO DESTAQUE • ${this.escapeHtml(d.categoria || "INOVAÇÃO")}
            </h2>
            ${d.periodo ? `<span class="rooms-page-badge" style="color:#fde68a;border-color:rgba(245,158,11,0.5);background:rgba(245,158,11,0.16);">${this.escapeHtml(String(d.periodo).toUpperCase())}</span>` : ""}
          </div>
          <div class="people-slide-grid">
            <div class="people-profile-col">
              <div class="people-photo-frame">${mediaHtml}</div>
              <div>
                <div class="people-name">${this.escapeHtml(d.nome || "")}</div>
                <div class="people-role-pill mt-2">${this.escapeHtml(d.cargo_setor || "Equipe SENAI")}</div>
              </div>
            </div>
            <div class="spotlight-details-col">
              <div class="spotlight-project-title"><i class="fas fa-lightbulb me-2"></i>${this.escapeHtml(d.titulo_inovacao || "")}</div>
              <div class="spotlight-box">
                <div class="spotlight-box-label"><i class="fas fa-tools me-2"></i>O QUE FOI FEITO</div>
                <div class="spotlight-box-text">${this.escapeHtml(d.o_que_foi_feito || "")}</div>
              </div>
              <div class="spotlight-box works">
                <div class="spotlight-box-label"><i class="fas fa-cogs me-2"></i>COMO FUNCIONA</div>
                <div class="spotlight-box-text">${this.escapeHtml(d.como_funciona || "")}</div>
              </div>
              ${d.impacto ? `<div class="spotlight-box impact"><div class="spotlight-box-label"><i class="fas fa-chart-line me-2"></i>IMPACTO / RESULTADO</div><div class="spotlight-box-text">${this.escapeHtml(d.impacto)}</div></div>` : ""}
            </div>
          </div>
        `;
        container.appendChild(card);
        mediaElement = card;
      } else if (item.type === "conheca_instrutor") {
        const c = item.colaborador || {};
        const iniciais = this.escapeHtml(getIniciais(c.nome));
        const fotoSrc = c.foto
          ? (typeof this.getOptimizedImageUrl === "function"
              ? this.getOptimizedImageUrl("pessoas", c.foto)
              : this.getLocalUrl(c.foto_url || `uploads/pessoas/${encodeURIComponent(c.foto)}`))
          : "";
        const fotoRaw = c.foto
          ? this.getLocalUrl(c.foto_url || `uploads/pessoas/${encodeURIComponent(c.foto)}`)
          : "";
        const mediaHtml = c.foto
          ? `<img src="${fotoSrc}" alt="${this.escapeHtml(c.nome)}" onerror="if(!this.dataset.raw&&this.src.indexOf('image_optimizer.php')!==-1){this.dataset.raw=1;this.src='${fotoRaw}';}else{this.style.display='none';this.nextElementSibling.style.display='flex';}"><div class="people-photo-initials" style="display:none;">${iniciais}</div>`
          : `<div class="people-photo-initials">${iniciais}</div>`;

        const facts = [
          c.aniversario ? { cls: "amber", icon: "fa-birthday-cake", lbl: "Aniversário", val: c.aniversario } : null,
          c.clube_coracao ? { cls: "green", icon: "fa-futbol", lbl: "Clube do Coração", val: c.clube_coracao } : null,
          c.tempo_senai ? { cls: "", icon: "fa-briefcase", lbl: "Tempo de SENAI", val: c.tempo_senai } : null,
          c.hobby ? { cls: "pink", icon: "fa-gamepad", lbl: "Hobby", val: c.hobby } : null,
          c.gostos ? { cls: "amber", icon: "fa-headphones", lbl: "Favoritos", val: c.gostos } : null,
          c.curiosidade ? { cls: "", icon: "fa-star", lbl: "Você sabia?", val: c.curiosidade } : null,
        ].filter(Boolean).slice(0, 6);

        const card = document.createElement("div");
        card.className = "know-slide-card";
        card.innerHTML = `
          <div class="rooms-slide-header" style="border-bottom-color: rgba(0,255,135,0.4);">
            <h2 class="rooms-slide-title">
              <i class="fas fa-id-card" style="color:#00ff87;"></i> CONHEÇA QUEM FAZ O SENAI
            </h2>
            <span class="rooms-page-badge" style="color:#6ee7b7;border-color:rgba(16,185,129,0.45);background:rgba(16,185,129,0.16);">NOSSA EQUIPE</span>
          </div>
          <div class="people-slide-grid">
            <div class="people-profile-col">
              <div class="people-photo-frame">${mediaHtml}</div>
              <div>
                <div class="people-name">${this.escapeHtml(c.nome || "")}</div>
                <div class="people-role-pill mt-2">${this.escapeHtml(c.cargo_area || "Instrutor SENAI")}</div>
                ${c.especialidade ? `<div class="people-spec-text mt-2"><i class="fas fa-wrench me-1"></i>${this.escapeHtml(c.especialidade)}</div>` : ""}
              </div>
            </div>
            <div class="know-facts-col">
              <div class="know-facts-grid">
                ${facts.map((f) => `
                  <div class="know-fact-card ${f.cls}">
                    <div class="know-fact-label"><i class="fas ${f.icon} me-1"></i> ${f.lbl}</div>
                    <div class="know-fact-val">${this.escapeHtml(f.val)}</div>
                  </div>`).join("")}
              </div>
              ${c.frase_alunos ? `<div class="know-quote-box"><i class="fas fa-quote-left me-2 text-warning"></i>${this.escapeHtml(c.frase_alunos)}</div>` : ""}
            </div>
          </div>
        `;
        container.appendChild(card);
        mediaElement = card;
      } else if (item.type === "projeto_alunos") {
        const pr = item.projeto || {};
        const fotoSrc = pr.foto
          ? (typeof this.getOptimizedImageUrl === "function"
              ? this.getOptimizedImageUrl("pessoas", pr.foto)
              : this.getLocalUrl(pr.foto_url || `uploads/pessoas/${encodeURIComponent(pr.foto)}`))
          : localFallback;
        const card = document.createElement("div");
        card.className = "student-project-slide";
        card.innerHTML = `
          <div class="rooms-slide-header" style="border-bottom-color: rgba(245,158,11,0.45);">
            <h2 class="rooms-slide-title">
              <i class="fas fa-graduation-cap"></i> PROJETO DE ALUNOS EM DESTAQUE
            </h2>
            <span class="rooms-page-badge" style="color:#fde68a;border-color:rgba(245,158,11,0.5);background:rgba(245,158,11,0.16);">${this.escapeHtml(pr.evento || "MUNDO SENAI")}</span>
          </div>
          <div class="people-slide-grid">
            <div class="project-photo-box">
              <img src="${fotoSrc}" alt="${this.escapeHtml(pr.titulo)}" onerror="this.src='${localFallback}';">
            </div>
            <div class="spotlight-details-col">
              <div class="spotlight-project-title"><i class="fas fa-rocket me-2"></i>${this.escapeHtml(pr.titulo || "")}</div>
              <div class="spotlight-box">
                <div class="spotlight-box-label"><i class="fas fa-book me-2"></i>CURSO / TURMA</div>
                <div class="spotlight-box-text">${this.escapeHtml(pr.curso_turma || "")}</div>
              </div>
              <div class="spotlight-box works">
                <div class="spotlight-box-label"><i class="fas fa-users me-2"></i>EQUIPE DESENVOLVEDORA</div>
                <div class="spotlight-box-text">${this.escapeHtml(pr.equipe || "")}</div>
              </div>
              <div class="spotlight-box impact">
                <div class="spotlight-box-label"><i class="fas fa-bullseye me-2"></i>PROBLEMA QUE RESOLVE</div>
                <div class="spotlight-box-text">${this.escapeHtml(pr.problema_resolve || "")}</div>
              </div>
            </div>
          </div>
        `;
        container.appendChild(card);
        mediaElement = card;
      } else if (item.type === "mural_vagas") {
        const card = document.createElement("div");
        card.className = "jobs-board-slide";
        card.innerHTML = `
          <div class="rooms-slide-header" style="border-bottom-color: rgba(0,161,228,0.45);">
            <h2 class="rooms-slide-title">
              <i class="fas fa-briefcase"></i> MURAL DE VAGAS &amp; ESTÁGIOS • PARCEIROS SENAI
            </h2>
            <span class="rooms-page-badge">PÁGINA ${item.page || 1}/${item.totalPages || 1}</span>
          </div>
          <div class="jobs-grid-board">
            ${(item.items || []).map((v) => `
              <div class="job-card-tv">
                <div>
                  <div class="job-top-row mb-1">
                    <span class="job-type-badge">${this.escapeHtml(v.tipo || "Estágio")}</span>
                    <span class="job-company-name"><i class="fas fa-building me-1"></i>${this.escapeHtml(v.empresa || "")}</span>
                  </div>
                  <div class="job-title-tv">${this.escapeHtml(v.titulo_vaga || "")}</div>
                </div>
                <div class="job-meta-tv">
                  <div><strong>Área:</strong> ${this.escapeHtml(v.curso_area || "")}</div>
                  ${v.requisitos ? `<div><strong>Requisitos:</strong> ${this.escapeHtml(v.requisitos)}</div>` : ""}
                </div>
                <div class="job-contact-box">
                  <i class="fas fa-paper-plane me-2"></i>${this.escapeHtml(v.contato || "")}
                </div>
              </div>`).join("")}
          </div>
        `;
        container.appendChild(card);
        mediaElement = card;
      } else if (item.type === "desafio_5s") {
        const card = document.createElement("div");
        card.className = "five-s-slide";
        card.innerHTML = `
          <div class="rooms-slide-header" style="border-bottom-color: rgba(16,185,129,0.45);">
            <h2 class="rooms-slide-title">
              <i class="fas fa-broom" style="color:#10b981;"></i> DESAFIO 5S DAS OFICINAS E LABORATÓRIOS
            </h2>
            <span class="rooms-page-badge" style="color:#6ee7b7;border-color:rgba(16,185,129,0.45);background:rgba(16,185,129,0.16);">ORGANIZAÇÃO &amp; QUALIDADE</span>
          </div>
          <div class="five-s-grid">
            ${(item.items || []).map((s, idx) => {
              const isGold = idx === 0 || String(s.selo || "").toLowerCase().includes("ouro");
              return `
                <div class="five-s-card ${isGold ? "is-gold" : ""}">
                  <div class="five-s-score-badge">
                    <div class="five-s-score-num">${s.pontuacao}</div>
                    <div class="five-s-score-lbl">PONTOS</div>
                  </div>
                  <div style="min-width:0;flex:1;">
                    <div class="d-flex flex-wrap gap-2 mb-1">
                      <span class="badge" style="background:${isGold ? "#f59e0b" : "#10b981"};color:#090d16;font-weight:900;">${this.escapeHtml(s.selo || "5S")}</span>
                      <span class="badge bg-dark text-info">${this.escapeHtml(s.semana_ref || "")}</span>
                    </div>
                    <div class="event-title-text">${this.escapeHtml(s.local_oficina || "")}</div>
                    ${s.observacao ? `<div class="event-desc-text">${this.escapeHtml(s.observacao)}</div>` : ""}
                  </div>
                </div>`;
            }).join("")}
          </div>
        `;
        container.appendChild(card);
        mediaElement = card;
      } else if (item.type === "palavra_tecnica") {
        const w = item.palavra || {};
        const card = document.createElement("div");
        card.className = "tech-word-slide";
        card.innerHTML = `
          <div class="tech-word-card-box">
            <div class="drops-badge-row mb-3">
              <span class="drops-main-tag"><i class="fas fa-book-open me-2"></i>Palavra Técnica do Dia</span>
              <span class="drops-category-tag">${this.escapeHtml(w.categoria || "Indústria")}</span>
            </div>
            <div class="tech-word-term">${this.escapeHtml(w.termo || "")}</div>
            <div class="tech-word-def">${this.escapeHtml(w.definicao || "")}</div>
            ${w.exemplo ? `<div class="tech-word-example"><i class="fas fa-wrench me-2 text-warning"></i><strong>Na prática:</strong> ${this.escapeHtml(w.exemplo)}</div>` : ""}
          </div>
        `;
        container.appendChild(card);
        mediaElement = card;
      } else if (item.type === "quiz_drop") {
      const letras = ["A", "B", "C"];
      const card = document.createElement("div");
      card.className = "quiz-slide-card";
      card.innerHTML =
        '<div class="quiz-header-row">' +
        '<div class="drops-badge-row" style="margin-bottom:0;">' +
        '<span class="drops-main-tag"><i class="fas fa-brain me-2"></i> Quiz Técnico do Dia</span>' +
        '<span class="drops-category-tag">' +
        this.escapeHtml(item.category || "SENAI") +
        "</span>" +
        "</div>" +
        '<span class="quiz-status-pill" data-quiz-pill>⏳ Pense na resposta...</span>' +
        "</div>" +
        '<h2 class="quiz-question-text">' +
        this.escapeHtml(item.question || "") +
        "</h2>" +
        '<div class="quiz-options-grid">' +
        (item.options || [])
          .slice(0, 3)
          .map((opt, idx) => {
            const isCorrect =
              String(opt).trim().toLowerCase() ===
              String(item.correct_option || "")
                .trim()
                .toLowerCase();
            return (
              '<div class="quiz-option-card ' +
              (isCorrect ? "is-correct" : "is-wrong") +
              '">' +
              '<span class="quiz-option-letter">' +
              letras[idx] +
              "</span>" +
              '<span class="quiz-option-label">' +
              this.escapeHtml(opt) +
              "</span></div>"
            );
          })
          .join("") +
        "</div>" +
        '<div class="quiz-explanation-box"><i class="fas fa-check-circle me-2"></i><strong>Explicação Técnica:</strong> ' +
        this.escapeHtml(item.explanation || "") +
        "</div>";
      container.appendChild(card);
      mediaElement = card;
    } else if (item.type === "news_drop") {
      const dropsCard = document.createElement("div");
      dropsCard.className =
        "drops-card " + (item.isInstagram ? "instagram-style" : "");

      const leftPane = document.createElement("div");
      const hasVideo = (item.isVideo || item.hasVideo) && this.allowVideo;
      const videoSrc = item.video ? this.getLocalUrl(item.video) : null;
      let imageSrc = item.image ? this.getLocalUrl(item.image) : localFallback;
      if (item.image && item.image.indexOf("wsrv.nl") !== -1) {
        imageSrc = item.image;
      }

      if (hasVideo && videoSrc) {
        leftPane.className = "drops-image-pane";
        leftPane.innerHTML =
          '<video class="drops-img" src="' +
          videoSrc +
          '" muted loop playsinline preload="metadata" referrerpolicy="no-referrer" onerror="this.style.display=\'none\'; this.nextElementSibling.style.display=\'block\';"></video>' +
          '<img src="' +
          imageSrc +
          '" alt="Notícia" decoding="async" class="drops-img fallback-image" style="display:none;" referrerpolicy="no-referrer" onerror="this.src=\'' +
          localFallback +
          "';\">" +
          '<div class="drops-image-overlay"></div>';
      } else {
        leftPane.className = "drops-image-pane";
        leftPane.innerHTML =
          '<img src="' +
          imageSrc +
          '" alt="Notícia" decoding="async" class="drops-img" referrerpolicy="no-referrer" onerror="this.src=\'' +
          localFallback +
          "';\">" +
          '<div class="drops-image-overlay"></div>';
      }

      const rightPane = document.createElement("div");
      rightPane.className = "drops-info-pane";
      const mainTagHtml = item.isInstagram
        ? '<span class="drops-main-tag drops-instagram-badge"><i class="fab fa-instagram me-1"></i> Instagram</span>'
        : '<span class="drops-main-tag"><i class="fas fa-bolt me-1"></i> Drops da Indústria</span>';

      rightPane.innerHTML =
        '<div class="drops-badge-row">' +
        mainTagHtml +
        '<span class="drops-category-tag">' +
        this.escapeHtml(item.category || "Geral") +
        "</span>" +
        "</div>" +
        '<h2 class="drops-headline">' +
        this.escapeHtml(item.title || "Notícia") +
        "</h2>" +
        '<p class="drops-summary">' +
        this.escapeHtml(
          item.summary || "Acesse o portal do SENAI para conferir os detalhes.",
        ) +
        "</p>" +
        '<div class="drops-source-row">' +
        '<span class="drops-source-badge">' +
        this.escapeHtml(item.source || "Portal") +
        "</span>" +
        '<span><i class="far fa-calendar-alt me-1"></i> ' +
        this.escapeHtml(item.pubDate || "Atualizado") +
        "</span>" +
        "</div>";

      dropsCard.appendChild(leftPane);
      dropsCard.appendChild(rightPane);
      container.appendChild(dropsCard);
      mediaElement = dropsCard;
    } else {
      if (item.type === "image") {
        const rawUrl = this.getLocalUrl(item.url || ("uploads/photos/" + encodeURIComponent(item.file)));
        mediaElement = document.createElement("img");
        mediaElement.decoding = "async";
        mediaElement.src = this.getOptimizedImageUrl("photos", item.file);
        mediaElement.alt = "Campaign " + index;
        mediaElement.style.width = "100%";
        mediaElement.style.height = "100%";
        mediaElement.style.objectFit = "contain";
        this.attachImageFallback(mediaElement, rawUrl, localFallback);
      } else {
        mediaElement = document.createElement("video");
        mediaElement.src = this.getLocalUrl(item.url || ("uploads/videos/" + encodeURIComponent(item.file)));
        mediaElement.preload = "metadata";
        mediaElement.style.width = "100%";
        mediaElement.style.height = "100%";
        mediaElement.style.objectFit = "contain";
        mediaElement.muted = true;
        mediaElement.playsInline = true;
        mediaElement.setAttribute("playsinline", "");
        mediaElement.setAttribute("webkit-playsinline", "");
      }
      container.appendChild(mediaElement);
    }

    return {
      container: container,
      element: mediaElement,
      type: item.type,
      hasVideo: Boolean((item.isVideo || item.hasVideo) && this.allowVideo),
      displayTime:
        item.type === "news_drop"
          ? 12 * 1000
          : (Number(item.display_time) || 5) * 1000,
    };
  }

  disposeSlideRecord(record) {
    if (!record) return;
    try {
      const videos = [];
      if (record.type === "video" && record.element) {
        videos.push(record.element);
      } else if (record.container && record.container.querySelectorAll) {
        const innerVideos = record.container.querySelectorAll("video");
        for (let i = 0; i < innerVideos.length; i++) {
          videos.push(innerVideos[i]);
        }
      }

      for (let i = 0; i < videos.length; i++) {
        const v = videos[i];
        try {
          v.pause();
          v.onended = null;
          v.onerror = null;
          v.onstalled = null;
          v.removeAttribute("src");
          if (typeof v.load === "function") v.load();
        } catch (e) {}
      }

      if (record.container && record.container.parentNode) {
        record.container.parentNode.removeChild(record.container);
      }
    } catch (e) {}
  }

  disposeAllSlides() {
    this.clearVideoWatchdog();
    if (this.activeSlideRecord) {
      this.disposeSlideRecord(this.activeSlideRecord);
      this.activeSlideRecord = null;
    }
    const displayArea = document.getElementById("display-area");
    if (displayArea) {
      displayArea.innerHTML = "";
    }
  }

  prefetchNextImage() {
    if (this.piLiteMode || this.compiledQueue.length <= 1) {
      this.prefetchImg = null;
      return;
    }
    const nextIdx = (this.currentIndex + 1) % this.compiledQueue.length;
    const nextItem = this.compiledQueue[nextIdx];
    if (!nextItem) return;

    let src = null;
    if (nextItem.type === "image" && nextItem.file) {
      src = this.getOptimizedImageUrl("photos", nextItem.file);
    } else if (nextItem.type === "mapa_salas_imagem" && nextItem.imageFile) {
      src = this.getOptimizedImageUrl("salas", nextItem.imageFile);
    }

    if (src) {
      this.prefetchImg = new Image();
      this.prefetchImg.decoding = "async";
      this.prefetchImg.src = src;
    } else {
      this.prefetchImg = null;
    }
  }

  async displayCurrentIndex() {
    this.cleanupCurrentTimer();
    this.clearVideoWatchdog();

    const item = this.compiledQueue[this.currentIndex];
    const displayArea = document.getElementById("display-area");
    if (!item || !displayArea) return;

    if (this.activeSlideRecord) {
      this.disposeSlideRecord(this.activeSlideRecord);
      this.activeSlideRecord = null;
    }

    const currentMedia = this.createSlideElement(item, this.currentIndex);
    this.activeSlideRecord = currentMedia;
    displayArea.appendChild(currentMedia.container);

    const activateSlide = () => {
      if (this.activeSlideRecord === currentMedia) {
        currentMedia.container.classList.add("active");
      }
    };
    if (typeof window.requestAnimationFrame === "function") {
      window.requestAnimationFrame(() => activateSlide());
    } else {
      setTimeout(activateSlide, 16);
    }

    this.prefetchNextImage();

    if (currentMedia.type !== "video") {
      this.updateProgressBar(currentMedia.displayTime);
      this.slideshowTimeout = setTimeout(
        () => this.advanceSlideshow(),
        currentMedia.displayTime,
      );

      if (currentMedia.type === "quiz_drop") {
        const card = currentMedia.element;
        const pill = card.querySelector("[data-quiz-pill]");
        this.quizRevealTimeout = setTimeout(() => {
          if (this.activeSlideRecord === currentMedia) {
            card.classList.add("quiz-revealed");
            if (pill) pill.textContent = "✅ Resposta Revelada!";
          }
        }, 8000);
      }

      if (currentMedia.type === "intervalo_turno") {
        const card = currentMedia.element;
        const timerEl = card.querySelector("[data-interval-countdown]");
        const pad = (n) => (n < 10 ? "0" + n : String(n));
        const updateTimer = () => {
          if (this.activeSlideRecord !== currentMedia) return;
          const active = this.getActiveIntervalWindow();
          if (!active || !timerEl) return;
          const m = Math.floor(active.remainingSeconds / 60);
          const s = active.remainingSeconds % 60;
          timerEl.textContent = pad(m) + ":" + pad(s);
        };
        updateTimer();
        this.intervalCountdownInterval = setInterval(updateTimer, 1000);
      }

      if (currentMedia.type === "news_drop" && currentMedia.hasVideo) {
        const video = currentMedia.element.querySelector("video");
        if (video) {
          try {
            video.currentTime = 0;
            video.loop = true;
            if (window.globalUserHasInteracted || this.tryUnmutedAutoplay) {
              video.muted = false;
            }
            await video.play();
          } catch (err) {
            if (this.activeSlideRecord === currentMedia) {
              video.muted = true;
              video.play().catch(() => {});
            }
          }
        }
      }
    } else {
      const video = currentMedia.element;
      if (video) {
        video.onerror = () => {
          this.clearVideoWatchdog();
          if (this.activeSlideRecord === currentMedia) this.advanceSlideshow();
        };
        video.onended = () => {
          this.clearVideoWatchdog();
          if (this.activeSlideRecord === currentMedia) this.advanceSlideshow();
        };

        this.setVideoWatchdog(video, currentMedia);

        try {
          video.currentTime = 0;
          if (window.globalUserHasInteracted || this.tryUnmutedAutoplay) {
            video.muted = false;
          }
          await video.play();
          if (this.activeSlideRecord !== currentMedia) return;
          if (
            !video.muted &&
            !window.globalUserHasInteracted &&
            !this.tryUnmutedAutoplay
          ) {
            video.muted = true;
          }
          this.updateProgressBarForVideo(video);
        } catch (err) {
          if (this.activeSlideRecord !== currentMedia) return;
          video.muted = true;
          video.play().catch(() => {
            this.clearVideoWatchdog();
            if (this.activeSlideRecord === currentMedia)
              this.advanceSlideshow();
          });
          this.updateProgressBarForVideo(video);
        }
      } else {
        this.updateProgressBar(5000);
        this.slideshowTimeout = setTimeout(() => this.advanceSlideshow(), 5000);
      }
    }
  }

  setVideoWatchdog(video, expectedRecord) {
    this.clearVideoWatchdog();
    let lastTime = -1;
    let stalledChecks = 0;

    this.videoWatchdogInterval = setInterval(() => {
      if (!video || this.activeSlideRecord !== expectedRecord) {
        this.clearVideoWatchdog();
        return;
      }

      if (video.error || video.ended) {
        this.clearVideoWatchdog();
        this.advanceSlideshow();
        return;
      }

      if (!video.paused && video.currentTime !== lastTime) {
        stalledChecks = 0;
        lastTime = video.currentTime;
      } else {
        stalledChecks++;
      }

      if (stalledChecks >= 15) {
        console.warn(
          "[MediaViewerPi] Vídeo travado/sem resposta, pulando slide.",
        );
        this.clearVideoWatchdog();
        this.advanceSlideshow();
      }
    }, 1000);
  }

  clearVideoWatchdog() {
    if (this.videoWatchdogInterval) {
      clearInterval(this.videoWatchdogInterval);
      this.videoWatchdogInterval = null;
    }
  }

  advanceSlideshow() {
    if (this.needsRebuild) {
      this.needsRebuild = false;
      this.compileSlideshowQueue();
      return;
    }
    if (this.compiledQueue.length === 0) return;

    if (
      this.compiledQueue.length === 1 &&
      this.activeSlideRecord &&
      this.activeSlideRecord.type !== "video"
    ) {
      this.cleanupCurrentTimer();
      this.updateProgressBar(this.activeSlideRecord.displayTime);
      this.slideshowTimeout = setTimeout(
        () => this.advanceSlideshow(),
        this.activeSlideRecord.displayTime,
      );
      return;
    }

    this.currentIndex = (this.currentIndex + 1) % this.compiledQueue.length;
    this.displayCurrentIndex();
  }

  updateProgressBar(duration) {
    const progressBar = document.getElementById("slide-progress-bar");
    if (!progressBar) return;

    if (this.piLiteMode) {
      progressBar.style.transition = "none";
      progressBar.style.transform = "scaleX(0)";
      progressBar.style.webkitTransform = "scaleX(0)";
      void progressBar.offsetHeight;
      progressBar.style.transition = "transform " + duration + "ms linear";
      progressBar.style.transform = "scaleX(1)";
      progressBar.style.webkitTransform = "scaleX(1)";
    } else {
      progressBar.style.transition = "none";
      progressBar.style.width = "0%";
      void progressBar.offsetHeight;
      progressBar.style.transition = "width " + duration + "ms linear";
      progressBar.style.width = "100%";
    }
  }

  updateProgressBarForVideo(video) {
    const progressBar = document.getElementById("slide-progress-bar");
    if (!progressBar) return;

    if (this.piLiteMode) {
      progressBar.style.transition = "none";
      progressBar.style.transform = "scaleX(0)";
      progressBar.style.webkitTransform = "scaleX(0)";
    } else {
      progressBar.style.transition = "none";
      progressBar.style.width = "0%";
    }

    let lastTick = 0;
    const onTimeUpdate = () => {
      const now = this.getMonotonicMs();
      if (now - lastTick < 450) return;
      lastTick = now;

      if (video.duration && isFinite(video.duration)) {
        const ratio = Math.min(
          1,
          Math.max(0, video.currentTime / video.duration),
        );
        if (this.piLiteMode) {
          progressBar.style.transition = "transform 0.45s linear";
          progressBar.style.transform = "scaleX(" + ratio.toFixed(3) + ")";
          progressBar.style.webkitTransform =
            "scaleX(" + ratio.toFixed(3) + ")";
        } else {
          progressBar.style.transition = "width 0.35s linear";
          progressBar.style.width = (ratio * 100).toFixed(1) + "%";
        }
      }
    };
    video.addEventListener("timeupdate", onTimeUpdate);
    this.currentVideoListener = { video: video, listener: onTimeUpdate };
  }

  cleanupVideoListener() {
    if (this.currentVideoListener) {
      try {
        this.currentVideoListener.video.removeEventListener(
          "timeupdate",
          this.currentVideoListener.listener,
        );
      } catch (e) {}
      this.currentVideoListener = null;
    }
  }

  setupGlobalInteractions() {
    const enableAudioOnly = () => {
      window.globalUserHasInteracted = true;
      const rec = this.activeSlideRecord;
      if (rec) {
        if (rec.type === "video" && rec.element) {
          rec.element.muted = false;
          if (rec.element.paused) rec.element.play().catch(() => {});
        } else if (rec.type === "news_drop" && rec.hasVideo && rec.element) {
          const v = rec.element.querySelector("video");
          if (v) {
            v.muted = false;
            if (v.paused) v.play().catch(() => {});
          }
        }
      }
    };
    const enableGlobalAudioAndFS = (e) => {
      enableAudioOnly();
      if (!e || e.isTrusted !== false) {
        this.tryEnterFullscreen(true);
      }
    };
    document.addEventListener("touchstart", enableAudioOnly, { passive: true });
    document.addEventListener("touchend", enableGlobalAudioAndFS, { passive: true });
    document.addEventListener("click", enableGlobalAudioAndFS);
    document.addEventListener("keydown", enableGlobalAudioAndFS);
  }

  tryEnterFullscreen(fromUserGesture = false) {
    try {
      const activeFS =
        document.fullscreenElement ||
        document.webkitFullscreenElement ||
        document.mozFullScreenElement ||
        document.msFullscreenElement;
      if (activeFS) return;

      const hasActivation =
        typeof navigator !== "undefined" &&
        navigator.userActivation &&
        typeof navigator.userActivation.isActive === "boolean"
          ? navigator.userActivation.isActive
          : fromUserGesture;

      if (!hasActivation) return;

      const docEl = document.documentElement;
      const requestFS =
        docEl.requestFullscreen ||
        docEl.webkitRequestFullscreen ||
        docEl.mozRequestFullScreen ||
        docEl.msRequestFullscreen;

      if (requestFS) {
        const res = requestFS.call(docEl);
        if (res && typeof res.catch === "function") {
          res.catch(() => {});
        }
      }
    } catch (_) {}
  }

  cleanupCurrentTimer() {
    if (this.slideshowTimeout) {
      clearTimeout(this.slideshowTimeout);
      this.slideshowTimeout = null;
    }
    if (this.quizRevealTimeout) {
      clearTimeout(this.quizRevealTimeout);
      this.quizRevealTimeout = null;
    }
    if (this.intervalCountdownInterval) {
      clearInterval(this.intervalCountdownInterval);
      this.intervalCountdownInterval = null;
    }
    this.cleanupVideoListener();
  }
}

document.addEventListener("DOMContentLoaded", () => {
  new MediaViewerPi();
});
