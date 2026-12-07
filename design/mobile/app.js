/* ==========================================================================
   CrabHub — Mobile UI prototype
   Vanilla JS: navigation, carapace map, scan flow, task proof, settings.
   ========================================================================== */

(() => {
  "use strict";

  const $ = (sel, root = document) => root.querySelector(sel);
  const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));

  const app = $("#app");
  const screenIds = new Set(
    $$(".screen").map((screen) => screen.id.replace("screen-", ""))
  );
  const secondaryScreens = new Set(["pengaturan", "system"]);
  const multiTabScreens = new Set(["beranda", "crabhouse", "scan", "pakan", "profil"]);

  const state = {
    current: "beranda",
    theme: "light",
    offline: false,
    pending: 3,
    rack: "all",
    search: "",
    sort: "code",
    historyRange: "today",
    activeTask: null,
    scanTarget: null,
    grade: "FI",
    photoTaken: false
  };

  const nowTime = () => {
    const d = new Date();
    return `${String(d.getHours()).padStart(2, "0")}.${String(d.getMinutes()).padStart(2, "0")}`;
  };

  const padCode = (n) => `AP-${String(n).padStart(4, "0")}`;

  /* ------------------------------------------------------------------------
     Toast
     ------------------------------------------------------------------------ */

  let toastTimer = null;
  const toast = (message, icon = "check") => {
    const el = $("#toast");
    if (!el) return;
    $("#toastText").textContent = message;
    const use = el.querySelector("use");
    if (use) use.setAttribute("href", `#i-${icon}`);
    el.classList.add("is-show");
    window.clearTimeout(toastTimer);
    toastTimer = window.setTimeout(() => el.classList.remove("is-show"), 3200);
  };

  /* ------------------------------------------------------------------------
     Apartment data
     ------------------------------------------------------------------------ */

  const statusMeta = {
    occupied: { label: "Terisi", pill: "pill--info", dot: "status-dot--occupied" },
    empty: { label: "Kosong", pill: "pill--neutral", dot: "status-dot--empty" },
    ready: { label: "Siap panen", pill: "pill--success", dot: "status-dot--ready" },
    alert: { label: "Perlu perhatian", pill: "pill--warn", dot: "status-dot--alert" }
  };

  const INITIAL_BOXES = 360;
  const RACK_SIZE = 90;
  let lastBoxNumber = 0; // nomor tidak dipakai ulang: label QR box terhapus mungkin sudah tercetak
  const QUARANTINE = "Karantina";
  const INITIAL_PRODUCTION = 324; // 360 box dikurangi 10% karantina
  const quarantineBoxes = () => Object.values(apts).filter((apt) => apt.rack === QUARANTINE);
  let productionBoxes = 0;

  const apts = {};
  const cells = {};
  const racks = {};
  const alertCodes = [251, 257, 269];

  const statusFor = (n) => {
    if (n > INITIAL_PRODUCTION) return n <= INITIAL_PRODUCTION + 2 ? "alert" : "empty"; // 2 kepiting sakit di karantina
    if (n % 30 === 0) return "empty";
    if (n >= 318 && n <= 323) return "ready";
    if (alertCodes.includes(n)) return "alert";
    return "occupied";
  };

  const weightFor = (n, status) => {
    if (status === "empty") return null;
    if (status === "ready") return 380 + (n % 35);
    if (status === "alert") return 88 + (n % 20);
    return 72 + ((n * 37) % 135);
  };

  const dayFor = (n, status) => {
    if (status === "empty") return 0;
    if (status === "ready") return 30;
    if (status === "alert") return 18;
    return 8 + (n % 21);
  };

  const rackFor = (id) => {
    if (racks[id]) return racks[id];
    const el = document.createElement("div");
    el.className = id === QUARANTINE ? "rack rack--karantina" : "rack";
    el.innerHTML = `<div class="rack__head"><b>${id === QUARANTINE ? "KARANTINA" : `RAK ${id}`}</b><span></span></div><div class="cells"></div>`;
    // Rak karantina selalu terakhir.
    $("#carapace").insertBefore(el, racks[QUARANTINE] ? racks[QUARANTINE].cells.parentElement : null);

    const chip = document.createElement("button");
    chip.className = "chip";
    chip.dataset.rack = id;
    chip.textContent = `Rak ${id}`;
    $("#rackFilter").insertBefore(chip, $(`#rackFilter [data-rack="${QUARANTINE}"]`));

    racks[id] = { cells: $(".cells", el), count: $(".rack__head span", el) };
    return racks[id];
  };

  const addBox = (status, quarantine) => {
    lastBoxNumber += 1;
    const n = lastBoxNumber;
    const code = padCode(n);
    const position = quarantine ? 0 : productionBoxes++;
    const rackId = quarantine ? QUARANTINE : String.fromCharCode(65 + Math.floor(position / RACK_SIZE));
    const rackNumber = Math.floor((position % RACK_SIZE) / 30) + 1;
    const rack = rackFor(rackId);
    const apt = {
      code,
      number: n,
      rack: rackId,
      rackLabel: quarantine ? `Rak ${QUARANTINE}` : `Rak ${rackId}-${String(rackNumber).padStart(2, "0")}`,
      status,
      weight: weightFor(n, status),
      day: dayFor(n, status),
      fed: status !== "empty"
    };

    if (code === "AP-0142") {
      apt.weight = 118;
      apt.day = 18;
    }

    apts[code] = apt;

    const cell = document.createElement("button");
    cell.type = "button";
    cell.className = `cell cell--${apt.status}`;
    cell.dataset.code = code;
    cell.title = `${code} · ${statusMeta[apt.status].label}`;
    cell.setAttribute("aria-label", `${code}, ${statusMeta[apt.status].label}`);
    cell.addEventListener("click", () => openApt(code));
    rack.cells.appendChild(cell);
    rack.count.textContent = `${rack.cells.children.length} box`;
    cells[code] = cell;
    return code;
  };

  const buildApartments = () => {
    for (let n = 1; n <= INITIAL_BOXES; n += 1) addBox(statusFor(n), n > INITIAL_PRODUCTION);
  };

  const moveCrab = () => {
    const from = apts[state.aptTarget];
    if (!from || from.status === "empty") return;
    const toQuarantine = from.rack !== QUARANTINE;
    const to = Object.values(apts).find(
      (apt) => apt.status === "empty" && (apt.rack === QUARANTINE) === toQuarantine
    );
    closeSheets();
    if (!to) {
      toast(toQuarantine ? "Rak Karantina penuh: tidak ada box kosong." : "Tidak ada box produksi yang kosong.", "alert");
      return;
    }
    Object.assign(to, {
      status: toQuarantine ? "alert" : from.day >= 30 ? "ready" : "occupied",
      weight: from.weight,
      day: from.day,
      fed: from.fed
    });
    Object.assign(from, { status: "empty", weight: null, day: 0, fed: false });
    updateCell(from.code);
    updateCell(to.code);
    updateOccupancyUI();
    renderApts();
    toast(`Kepiting dipindah dari ${from.code} ke ${to.code}.`, "check");
  };

  const featuredCodes = [
    "AP-0142", "AP-0143", "AP-0150", "AP-0120", "AP-0251", "AP-0320",
    "AP-0155", "AP-0160", "AP-0180", "AP-0322", "AP-0269", "AP-0119",
    "AP-0230", "AP-0240", "AP-0325", "AP-0105", "AP-0090", "AP-0300"
  ];

  const renderApts = () => {
    const grid = $("#aptGrid");
    if (!grid) return;

    const query = state.search.trim().toUpperCase();
    let list;

    if (query) {
      list = Object.values(apts).filter(
        (apt) => apt.code.includes(query) || apt.rackLabel.toUpperCase().includes(query)
      );
    } else {
      list = featuredCodes.map((code) => apts[code]).filter(Boolean);
    }

    if (state.rack !== "all") {
      list = list.filter((apt) => apt.rack === state.rack);
      if (!query && list.length < 8) {
        const extras = Object.values(apts).filter(
          (apt) => apt.rack === state.rack && !list.includes(apt)
        );
        list = list.concat(extras.slice(0, 12));
      }
    }

    if (state.sort === "weight") {
      list = list
        .slice()
        .sort((a, b) => (b.weight || 0) - (a.weight || 0));
    } else {
      list = list.slice().sort((a, b) => a.number - b.number);
    }

    list = list.slice(0, 18);

    grid.innerHTML = list
      .map((apt) => {
        const meta = statusMeta[apt.status];
        const weight = apt.weight ? `${apt.weight}<small> g</small>` : "—";
        const dayLabel = apt.status === "empty" ? "Siap tebar" : `Hari ${apt.day}`;
        return `
          <button class="apt-card apt-card--${apt.status}" data-apt="${apt.code}" aria-label="${apt.code}, ${meta.label}, ${apt.rackLabel}">
            <span class="apt-card__top">
              <span class="apt-card__code">${apt.code}</span>
              <span class="status-dot ${meta.dot}"></span>
            </span>
            <span class="apt-card__weight">${weight}</span>
            <span class="apt-card__meta">
              <span class="tag">${apt.rackLabel}</span>
              <span class="tag">${dayLabel}</span>
            </span>
          </button>`;
      })
      .join("");

    const count = $(".js-apt-count");
    if (count) count.textContent = `Menampilkan ${list.length} apartemen`;
  };

  const updateCell = (code) => {
    const apt = apts[code];
    const cell = cells[code];
    if (!apt || !cell) return;
    cell.className = `cell cell--${apt.status}`;
    cell.title = `${code} · ${statusMeta[apt.status].label}`;
    cell.setAttribute("aria-label", `${code}, ${statusMeta[apt.status].label}`);
  };

  const updateOccupancyUI = () => {
    const quarantine = quarantineBoxes();
    const all = Object.values(apts).filter((apt) => apt.rack !== QUARANTINE); // angka keterisian: produksi saja
    const alert = all.filter((apt) => apt.status === "alert").length;
    const empty = all.filter((apt) => apt.status === "empty").length;
    const ready = all.filter((apt) => apt.status === "ready").length;
    const occupied = all.length - empty - ready;
    const pct = Math.round((occupied / all.length) * 100);

    const total = all.length + quarantine.length;
    $$(".js-total").forEach((el) => { el.textContent = total; });
    $$(".js-production").forEach((el) => { el.textContent = all.length; });
    $$(".js-alert").forEach((el) => { el.textContent = alert; });
    $$(".js-karantina").forEach((el) => {
      el.textContent = `${quarantine.filter((apt) => apt.status !== "empty").length}/${quarantine.length}`;
    });
    $$(".js-occ-pct").forEach((el) => { el.textContent = `${pct}% penuh`; });
    $("#carapace").setAttribute("aria-label", `Peta ${total} apartemen dalam ${Object.keys(racks).length - 1} rak dan rak karantina`);
    $$(".js-occupied").forEach((el) => { el.textContent = occupied; });
    $$(".js-empty").forEach((el) => { el.textContent = empty; });
    $$(".js-ready").forEach((el) => { el.textContent = ready; });

    $$(".js-occ-bar").forEach((el) => { el.style.width = `${pct}%`; });
    $$(".js-occ-label").forEach((el) => {
      el.textContent = `${occupied} / ${all.length} terisi`;
    });

    const occBar = $(".occ-bar");
    if (occBar) {
      const occSeg = occBar.querySelector(".occ");
      const readySeg = occBar.querySelector(".ready");
      const emptySeg = occBar.querySelector(".empty");
      if (occSeg) occSeg.style.width = `${(occupied / all.length) * 100}%`;
      if (readySeg) readySeg.style.width = `${(ready / all.length) * 100}%`;
      if (emptySeg) emptySeg.style.width = `${(empty / all.length) * 100}%`;
    }
  };

  /* ------------------------------------------------------------------------
     Sheets & navigation
     ------------------------------------------------------------------------ */

  const openSheet = (id) => {
    closeSheets();
    const layer = document.getElementById(id);
    if (!layer) return;
    layer.classList.add("is-open");
    layer.setAttribute("aria-hidden", "false");
    app.classList.add("has-sheet");
    const focusable = layer.querySelector("button, input");
    if (focusable) window.setTimeout(() => focusable.focus({ preventScroll: true }), 80);
  };

  const closeSheets = () => {
    $$(".sheet-layer.is-open").forEach((layer) => {
      layer.classList.remove("is-open");
      layer.setAttribute("aria-hidden", "true");
    });
    app.classList.remove("has-sheet");
    state.activeTask = null;
  };

  const navStack = []; // layar yang dilewati, untuk tombol kembali

  const go = (id, isBack) => {
    if (!screenIds.has(id)) return;
    closeSheets();
    if (!isBack && id !== state.current) navStack.push(state.current);
    // Jejak hanya dibutuhkan sub-halaman.
    if (multiTabScreens.has(id)) navStack.length = 0; // tab utama tidak punya tombol kembali, jejak mulai lagi
    state.current = id;

    $$(".screen").forEach((screen) => {
      screen.classList.toggle("is-active", screen.id === `screen-${id}`);
    });

    $$(".tab").forEach((tab) => {
      tab.classList.toggle("is-active", tab.dataset.nav === id);
    });
    $$(".tab__scan").forEach((tab) => {
      tab.classList.toggle("is-active", id === "scan");
    });
    $$(".rail-btn").forEach((btn) => {
      btn.classList.toggle("is-active", btn.dataset.nav === id);
    });
    app.classList.toggle("is-secondary", secondaryScreens.has(id));
    app.dataset.screen = id;
    const frame = document.querySelector(".device-screen");
    if (frame) frame.dataset.screen = id;

    const screen = document.getElementById(`screen-${id}`);
    if (screen) screen.scrollTop = 0;

    try {
      if (window.location.hash !== `#${id}`) {
        window.history.replaceState(null, "", `#${id}`);
      }
    } catch (error) {
      /* file:// may restrict history in some browsers */
    }

    if (id === "crabhouse") {
      const search = $("#aptSearch");
      if (search) search.value = state.search;
      renderApts();
    }
    if (id === "riwayat") applyHistoryFilter();
    CH.charts.fit(); // grafik di layar tersembunyi belum punya ukuran
  };

  /* ------------------------------------------------------------------------
     Apartment detail sheet
     ------------------------------------------------------------------------ */

  const openApt = (code) => {
    const apt = apts[code];
    if (!apt) return;
    const meta = statusMeta[apt.status];

    $("#aptTitle").textContent = apt.code;
    $("#aptSub").textContent = `${apt.rackLabel} · Batch B-2026-01`;
    $("#aptCode").textContent = apt.code;
    $("#aptRack").textContent = `${apt.rackLabel} · siklus hari ke-${apt.day || 0}`;

    const status = $("#aptStatus");
    status.className = `pill ${meta.pill}`;
    status.textContent = meta.label;

    $("#aptWeight").textContent = apt.weight ? `${apt.weight} g` : "—";
    $("#aptDay").textContent = apt.status === "empty" ? "Belum mulai" : `${apt.day} / 30`;
    $("#aptFeed").textContent = apt.status === "empty" ? "—" : taskById("feed").log[apt.rack] ? "Sudah" : "Belum";
    $("#aptWater").textContent = apt.status === "empty" ? "—" : "2 hari lalu";

    const actions = $("#aptActions");
    if (actions) actions.classList.toggle("is-hidden", apt.status === "empty");
    state.aptTarget = code;
    $("#aptMoveLabel").textContent = apt.rack === QUARANTINE ? "Kembalikan ke rak" : "Pindah ke karantina";

    const hasWeight = apt.status !== "empty";
    $("#aptTrend").classList.toggle("is-hidden", !hasWeight);
    if (hasWeight) {
      $("#aptTrendRange").textContent = `Hari 0–${apt.day}`;
      $("#aptTrendChart").innerHTML = CH.charts.boxTrend(apt.code, apt.weight, apt.day);
    }

    openSheet("sheetApt");
    CH.charts.fit($("#sheetApt"));
  };

  /* ------------------------------------------------------------------------
     Scan flow
     ------------------------------------------------------------------------ */

  const resetScanSheet = () => {
    $("#scanForm").classList.remove("is-hidden");
    $("#scanSuccess").classList.remove("is-visible");
    $("#scanBlocked").classList.remove("is-visible");
    $("#scanError").classList.remove("is-visible");
    $("#scanInputs").classList.remove("is-hidden");
    $("#scanWeight").value = "";
    $("#scanSave").disabled = false;

    $$("#gradeChips .chip").forEach((chip) => {
      chip.classList.toggle("is-selected", chip.dataset.grade === "FI");
    });
    state.grade = "FI";
  };

  const openScanSheet = (code) => {
    const apt = apts[code];
    if (!apt) {
      toast("Kode apartemen tidak dikenali.", "alert");
      return;
    }
    if (apt.rack === QUARANTINE && apt.status === "empty") {
      toast("Box karantina hanya untuk kepiting sakit, bukan tebar bibit.", "alert");
      return;
    }

    state.scanTarget = code;
    state.photoTaken = false;
    resetScanSheet();

    $("#scanCode").textContent = apt.code;
    $("#scanRack").textContent = `${apt.rackLabel} · Batch B-2026-01`;

    const status = $("#scanStatus");
    const meta = statusMeta[apt.status];
    status.className = `pill ${meta.pill}`;
    status.textContent = meta.label;

    if (apt.status === "empty") {
      $("#scanSheetSub").textContent = "QR terverifikasi · box kosong siap diisi";
      $("#scanBlocked").classList.remove("is-visible");
      $("#scanInputs").classList.remove("is-hidden");
      $("#scanSave").disabled = false;
    } else {
      $("#scanSheetSub").textContent = "QR terverifikasi · penyimpanan ditolak";
      $("#scanBlocked").classList.add("is-visible");
      $("#scanInputs").classList.add("is-hidden");
      $("#scanSave").disabled = true;
    }

    openSheet("sheetScan");
    if (apt.status === "empty") {
      window.setTimeout(() => $("#scanWeight").focus({ preventScroll: true }), 420);
    }
  };

  const pickEmptyCode = () => {
    if (apts["AP-0120"] && apts["AP-0120"].status === "empty") return "AP-0120";
    const next = Object.values(apts).find((apt) => apt.status === "empty" && apt.rack !== QUARANTINE);
    return next ? next.code : "AP-0120";
  };

  const addHistoryEntry = (title, detail, kind) => {
    const timeline = $("#timeline");
    if (!timeline) return;
    const item = document.createElement("article");
    item.className = "tl-item tl-item--pending";
    item.dataset.day = "0";
    item.innerHTML = `
      <div class="tl-item__top">
        <div>
          <h3>${title}</h3>
          <p>${detail}</p>
        </div>
        <span class="tl-item__time">${nowTime()}</span>
      </div>
      <div class="tl-item__foot">
        <span class="pill pill--warn"><svg class="icon"><use href="#i-cloud-off"/></svg> Menunggu terkirim</span>
        <span class="pill pill--success"><svg class="icon"><use href="#i-check"/></svg> ${kind}</span>
      </div>`;
    timeline.prepend(item);
    applyHistoryFilter();
  };

  const saveScan = () => {
    const apt = apts[state.scanTarget];
    if (!apt) return;

    if (apt.status !== "empty") {
      $("#scanBlocked").classList.add("is-visible");
      $("#scanSave").disabled = true;
      toast("Apartemen sudah terisi. Pilih box kosong lain.", "alert");
      return;
    }

    const weight = Number($("#scanWeight").value);
    if (!Number.isFinite(weight) || weight < 20 || weight > 600) {
      $("#scanError").classList.add("is-visible");
      $("#scanWeight").focus({ preventScroll: true });
      return;
    }

    $("#scanError").classList.remove("is-visible");

    apt.status = "occupied";
    apt.weight = Math.round(weight);
    apt.day = 0;
    apt.fed = false;
    updateCell(apt.code);
    updateOccupancyUI();
    renderApts();

    state.pending += 1;
    updateSyncUI();

    $("#scanForm").classList.add("is-hidden");
    $("#scanSuccess").classList.add("is-visible");
    addHistoryEntry(`Tebar bibit · ${apt.code}`, `Bobot awal ${Math.round(weight)} g · ${apt.rackLabel} · QR dipindai`, "Siklus dimulai");
  };

  /* ------------------------------------------------------------------------
     Stok & pengambilan pakan
     ------------------------------------------------------------------------ */

  // shortcut: stok hanya di memori dan terpisah dari desktop; pindah ke server saat backend ada
  const feeds = [
    { id: "pelet", short: "Pelet", name: "Pelet Kepiting Premium", type: "Pelet", stock: 42, daily: 3.2, min: 15 },
    { id: "rucah", short: "Rucah", name: "Ikan Rucah Segar", type: "Segar", stock: 8.5, daily: 5, min: 10 },
    { id: "vitamin", short: "Vitamin", name: "Vitamin & Mineral Mix", type: "Suplemen", stock: 3.2, daily: 0.4, min: 1 },
    { id: "kerang", short: "Kerang", name: "Kerang Halus", type: "Segar", stock: 5, daily: 1.8, min: 5 }
  ];
  const feedTaken = [];
  const kg = (n) => String(Math.round(n * 100) / 100);

  const renderFeeds = () => {
    $("#pakanList").innerHTML = feeds.map((f) => {
      const low = f.stock <= f.min;
      const pct = Math.round(Math.min(100, (f.stock / (f.min * 3)) * 100));
      const label = f.stock === 0 ? "Habis" : low ? "Rendah" : "Aman";
      return `
        <article class="pakan-item${low ? " pakan-item--low" : ""}">
          <div class="pakan-item__top">
            <div class="pakan-item__info">
              <h3>${f.name.replace("&", "&amp;")}</h3>
              <p>${f.type}</p>
            </div>
            <span class="pill ${low ? "pill--danger" : "pill--success"}">${label}</span>
          </div>
          <div class="pakan-item__bar">
            <div class="progress"><span style="width:${pct}%"></span></div>
            <span class="pakan-item__pct${low ? " bad" : ""}">${pct}%</span>
            <button class="btn btn--soft btn--sm" data-action="take-feed" data-feed="${f.id}" aria-label="Ambil ${f.name.replace("&", "&amp;")}"${f.stock === 0 ? " disabled" : ""}>Ambil</button>
          </div>
          <div class="pakan-item__stats">
            <span>Stok <b>${kg(f.stock)} kg</b></span>
            <span>Pakai/hr <b>${kg(f.daily)} kg</b></span>
            <span>Sisa <b${low ? ' class="bad"' : ""}>${Math.floor(f.stock / f.daily)} hari</b></span>
          </div>
        </article>`;
    }).join("");

    $("#feedTakenList").innerHTML = feedTaken.length ? feedTaken.map((t) => `
      <article class="usage-item is-done">
        <span class="usage-item__icon"><svg class="icon"><use href="#i-check"/></svg></span>
        <div class="usage-item__body">
          <h3>${t.name.replace("&", "&amp;")} · ${kg(t.qty)} kg</h3>
          <p>${t.who} · ${t.time}</p>
        </div>
      </article>`).join("") : '<p class="list-empty">Belum ada pengambilan. Tekan Ambil pakan untuk memulai.</p>';

    const feedTask = taskById("feed");
    const racksNow = rackIds();
    $("#feedGivenList").innerHTML = racksNow.map((id) => {
      const entry = feedTask.log[id];
      return `
      <article class="usage-item${entry ? " is-done" : ""}">
        <span class="usage-item__icon${entry ? "" : " usage-item__icon--pending"}"><svg class="icon"><use href="#i-${entry ? "check" : "clock"}"/></svg></span>
        <div class="usage-item__body">
          <h3>${rackName(id)}</h3>
          <p>${!entry ? `Belum · ${filledInRack(id)} box terisi` : entry.feed ? `${kg(entry.qty)} kg ${entry.feed.short.toLowerCase()} · ${filledInRack(id)} box terisi` : "Tidak ada kepiting"}</p>
        </div>
      </article>`;
    }).join("");
    $$(".js-feed-given-count").forEach((el) => {
      el.textContent = `${racksNow.filter((id) => feedTask.log[id]).length}/${racksNow.length} rak`;
    });
    $$(".js-feed-given").forEach((el) => {
      el.textContent = kg(Object.values(feedTask.log).reduce((sum, e) => sum + e.qty, 0));
    });

    $$(".js-feed-taken-count").forEach((el) => { el.textContent = `${feedTaken.length} kali`; });
    $$(".js-feed-total").forEach((el) => { el.textContent = kg(feeds.reduce((sum, f) => sum + f.stock, 0)); });
    $$(".js-feed-low").forEach((el) => { el.textContent = feeds.filter((f) => f.stock <= f.min).length; });
  };

  // Menerima koma atau titik; 0 berarti tidak valid.
  const parseDecimal = (value) => {
    const raw = value.trim();
    return /^\d+([.,]\d{1,2})?$/.test(raw) ? Number(raw.replace(",", ".")) : 0;
  };
  const parseFeedQty = () => parseDecimal($("#feedQty").value);

  const updateFeedHint = () => {
    const feed = feeds.find((f) => f.id === state.feedTarget);
    const qty = parseFeedQty();
    const after = qty && qty <= feed.stock ? ` · sisa setelah diambil ${kg(feed.stock - qty)} kg` : "";
    $("#feedHint").textContent = `Stok ${feed.name} ${kg(feed.stock)} kg${after}.`;
  };

  const selectFeed = (id) => {
    state.feedTarget = id;
    $$("#feedChips .chip").forEach((chip) => {
      chip.classList.toggle("is-selected", chip.dataset.takeFeed === id);
    });
    updateFeedHint();
  };

  const openTakeFeed = (id) => {
    const first = feeds.find((f) => f.id === id) || feeds.find((f) => f.stock > 0);
    if (!first) {
      toast("Semua stok pakan habis. Hubungi owner untuk restok.", "alert");
      return;
    }
    $("#feedChips").innerHTML = feeds.map((f) =>
      `<button class="chip" data-take-feed="${f.id}"${f.stock === 0 ? " disabled" : ""}>${f.short}</button>`
    ).join("");
    $("#feedQty").value = "";
    $("#feedError").classList.remove("is-visible");
    selectFeed(first.id);
    openSheet("sheetTakeFeed");
  };

  const saveTakeFeed = () => {
    const feed = feeds.find((f) => f.id === state.feedTarget);
    const qty = parseFeedQty();
    if (qty <= 0 || qty > feed.stock) {
      $("#feedErrorText").textContent = qty > feed.stock
        ? `Stok ${feed.name} hanya ${kg(feed.stock)} kg.`
        : "Masukkan jumlah lebih dari 0, maksimal 2 angka desimal.";
      $("#feedError").classList.add("is-visible");
      $("#feedQty").focus({ preventScroll: true });
      return;
    }
    feed.stock = Math.round((feed.stock - qty) * 100) / 100;
    feedTaken.unshift({ name: feed.name, qty, time: nowTime(), who: CRAB_AUTH.current("mobile").name });
    renderFeeds();

    state.pending += 1;
    updateSyncUI();
    addHistoryEntry(`Ambil pakan · ${feed.name.replace("&", "&amp;")}`, `${kg(qty)} kg · sisa stok ${kg(feed.stock)} kg`, "Stok dipotong");
    closeSheets();
    const prepare = taskById("prepare");
    if (!prepare.doneAt) markTaskDone(prepare, `${feed.name} ${kg(qty)} kg diambil`);
    const stockNote = feed.stock === 0 ? `Stok ${feed.short} habis.`
      : feed.stock <= feed.min ? `Stok ${feed.short} rendah: ${kg(feed.stock)} kg.`
      : `Sisa ${feed.short} ${kg(feed.stock)} kg.`;
    toast(`${kg(qty)} kg diambil. ${stockNote}`, feed.stock <= feed.min ? "alert" : "check");
  };

  /* ------------------------------------------------------------------------
     Task proof flow
     ------------------------------------------------------------------------ */

  const resetPhotoSheet = () => {
    state.photoTaken = false;
    const zone = $("#photoZone");
    zone.classList.remove("is-taken");
    zone.innerHTML = `
      <span class="photo-zone__icon"><svg class="icon"><use href="#i-camera"/></svg></span>
      <p>Foto wajib sebelum tugas bisa ditandai selesai.</p>`;
    $("#photoTake").classList.remove("is-hidden");
    $("#photoComplete").disabled = true;
  };

  const openPhotoSheet = (task) => {
    $("#photoTaskName").textContent = task.title;
    resetPhotoSheet();
    openSheet("sheetPhoto");
    state.activeTask = task; // setelah openSheet, karena openSheet mengosongkan tugas aktif
  };

  const takePhoto = () => {
    state.photoTaken = true;
    const zone = $("#photoZone");
    zone.classList.add("is-taken");
    zone.innerHTML = `
      <span class="check-chip"><svg class="icon"><use href="#i-check"/></svg> Foto terlampir</span>
      <p>Box terlihat jelas · ${nowTime()} · tersimpan lokal</p>`;
    $("#photoTake").classList.add("is-hidden");
    $("#photoComplete").disabled = false;
    toast("Foto bukti siap · bisa diselesaikan", "camera");
  };

  const completeTask = () => {
    const task = state.activeTask;
    if (!task || !state.photoTaken) return;
    closeSheets();
    markTaskDone(task);
    toast(`${task.title} selesai.`, "check");
  };

  /* ------------------------------------------------------------------------
     Tugas SOP harian
     ------------------------------------------------------------------------ */

  // Daftar bersama untuk tim 1-2 orang. perRack = sub-tugas per rak (termasuk Karantina).
  const tasks = [
    { id: "filter", title: "Mengganti filter", group: "Pagi", icon: "filter", perRack: true, photo: true },
    { id: "cleaning", title: "Cleaning sisa pakan & drain", group: "Pagi", icon: "basket", tile: "sort", perRack: true, photo: true },
    { id: "mortality-pagi", title: "Cek mortality pagi", group: "Pagi", icon: "alert", kind: "mortality" },
    { id: "prepare", title: "Prepare pakan", group: "Pagi", icon: "feed", kind: "prepare" },
    { id: "feed", title: "Kasih pakan", group: "Pagi", icon: "feed", kind: "feed", perRack: true, photo: true },
    { id: "mortality-sore", title: "Cek mortality sore", group: "Sore", icon: "alert", kind: "mortality" },
    { id: "closing", title: "Closingan", group: "Akhir hari", icon: "shield", checklist: ["Rapikan area", "Kunci gudang", "Cek terakhir"] },
    { id: "water", title: "Cek air keseluruhan", group: "Minggu ini", icon: "droplet", tile: "water", kind: "water", perRack: true, weekly: true }
  ];
  tasks.forEach((t) => { t.done = new Set(); t.log = {}; });
  const taskById = (id) => tasks.find((t) => t.id === id);
  Object.assign(taskById("mortality-pagi"), { doneAt: "06.40", doneBy: "Nadia Rahman" }); // contoh: sudah dikerjakan pagi ini
  const esc = (v) => String(v).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));

  const rackIds = () => {
    const ids = Object.keys(racks).filter((id) => id !== QUARANTINE).sort();
    return racks[QUARANTINE] ? ids.concat(QUARANTINE) : ids;
  };
  const rackName = (id) => (id === QUARANTINE ? QUARANTINE : `Rak ${id}`);
  const subsOf = (t) => t.checklist || (t.perRack ? rackIds() : []);
  const subName = (t, id) => (t.checklist ? id : rackName(id));
  const filledInRack = (id) => Object.values(apts).filter((apt) => apt.rack === id && apt.status !== "empty").length;

  const renderTasks = () => {
    const finished = tasks.filter((t) => t.doneAt);
    const visible = state.showDoneTasks ? tasks : tasks.filter((t) => !t.doneAt);
    const doneToggle = finished.length
      ? `<button class="task-done-toggle" data-task-done-toggle aria-expanded="${!!state.showDoneTasks}">${state.showDoneTasks ? "Sembunyikan tugas selesai" : `Lihat ${finished.length} tugas selesai`}</button>`
      : "";
    $("#taskList").innerHTML = visible.map((t) => {
      const subs = subsOf(t);
      const doneSubs = subs.filter((id) => t.done.has(id)).length;
      const meta = t.doneAt
        ? `<span class="pill pill--success"><svg class="icon"><use href="#i-check"/></svg> Selesai ${t.doneAt}</span><span>${esc(t.doneBy)}</span>`
        : `${subs.length ? `<span>${doneSubs}/${subs.length} ${t.checklist ? "langkah" : "rak"}</span>` : ""}${t.weekly ? "<span>Mingguan</span>" : ""}${t.photo ? '<span class="pill pill--photo"><svg class="icon"><use href="#i-camera"/></svg> Foto wajib</span>' : ""}`;
      const isOpen = state.openTask === t.id;
      const chips = subs.length && !t.doneAt && isOpen
        ? `<div class="task__subs">${subs.map((id) => `<button class="task-sub${t.done.has(id) ? " is-done" : ""}" data-task-sub="${t.id}" data-sub="${esc(id)}" aria-pressed="${t.done.has(id)}">${esc(subName(t, id))}</button>`).join("")}</div>`
        : "";
      return `
        <article class="task${t.doneAt ? " is-done" : ""}" data-task-id="${t.id}">
          <span class="task__tile${t.doneAt ? " task__tile--done" : t.tile ? ` task__tile--${t.tile}` : ""}"><svg class="icon"><use href="#i-${t.icon}"/></svg></span>
          <div class="task__body"${subs.length && !t.doneAt ? ` data-task-open="${t.id}"` : ""}>
            <h3>${subs.length && !t.doneAt ? `<button class="task__open" aria-expanded="${isOpen}">${esc(t.title)}<svg class="icon${isOpen ? " is-open" : ""}"><use href="#i-chevron-left"/></svg></button>` : esc(t.title)}</h3>
            <div class="task__meta">${meta}</div>
            ${chips}
          </div>
          <button class="task__check" data-task-toggle="${t.id}" aria-label="${t.doneAt ? "Tugas selesai" : `Selesaikan ${esc(t.title)}`}">
            <svg class="icon"><use href="#i-check"/></svg>
          </button>
        </article>`;
    }).join("") + doneToggle;

    const daily = tasks.filter((t) => !t.weekly);
    $(".js-task-count").textContent = `${daily.filter((t) => t.doneAt).length} dari ${daily.length} selesai`;
  };

  const markTaskDone = (t, detail) => {
    t.doneAt = nowTime();
    t.doneBy = CRAB_AUTH.current("mobile").name;
    state.pending += 1;
    updateSyncUI();
    addHistoryEntry(esc(t.title), esc(detail || `${subsOf(t).length} ${t.checklist ? "langkah" : "rak"} selesai`), "Tugas selesai");
    renderTasks();
  };

  const finishIfComplete = (t) => {
    const subs = subsOf(t);
    if (t.doneAt || !subs.length || !subs.every((id) => t.done.has(id))) return;
    if (t.photo) {
      openPhotoSheet(t);
    } else {
      markTaskDone(t);
      toast(`${t.title} selesai.`, "check");
    }
  };

  const openForm = ({ eyebrow, title, body, saveLabel, onSave }) => {
    $("#formEyebrow").textContent = eyebrow;
    $("#formTitle").textContent = title;
    $("#formBody").innerHTML = body;
    $("#formSaveLabel").textContent = saveLabel || "Simpan";
    $("#formError").classList.remove("is-visible");
    state.formSave = onSave;
    openSheet("sheetForm");
  };

  const submitForm = (...args) => {
    const error = state.formSave(...args);
    if (error) {
      $("#formErrorText").textContent = error;
      $("#formError").classList.add("is-visible");
    }
  };

  const formChips = (group, items, selected) =>
    `<div class="chip-row" data-group="${group}">${items.map((i) =>
      `<button type="button" class="chip${i.value === selected ? " is-selected" : ""}" data-value="${esc(i.value)}">${esc(i.label)}</button>`).join("")}</div>`;
  const formChip = (group) => $(`#formBody [data-group="${group}"] .is-selected`).dataset.value;
  const formField = (label, id, suffix, placeholder) => `
    <div class="field">
      <label for="${id}">${label}</label>
      <div class="input-wrap">
        <input id="${id}" type="text" inputmode="decimal" autocomplete="off" placeholder="${placeholder || ""}" />
        ${suffix ? `<span class="suffix">${suffix}</span>` : ""}
      </div>
    </div>`;

  /* --- kasih pakan per rak --- */
  const openFeedForm = (t, rack) => {
    const filled = filledInRack(rack);
    openForm({
      eyebrow: t.title,
      title: rackName(rack),
      body: `
        <div class="field"><label>Jenis pakan</label>${formChips("feed", feeds.map((f) => ({ value: f.id, label: f.short })), feeds[0].id)}</div>
        ${formField("Total pakan rak ini", "formKg", "kg", "2,5")}
        <p class="form-hint">Dibagi rata ke ${filled} box terisi untuk perkiraan FCR dan biaya per box.</p>`,
      saveLabel: "Simpan pakan",
      onSave: () => {
        const qty = parseDecimal($("#formKg").value);
        if (qty <= 0) return "Masukkan jumlah lebih dari 0, maksimal 2 angka desimal.";
        t.log[rack] = { feed: feeds.find((f) => f.id === formChip("feed")), qty };
        t.done.add(rack);
        closeSheets();
        renderTasks();
        renderFeeds();
        finishIfComplete(t);
        return "";
      }
    });
  };

  /* --- cek air keseluruhan per rak (mingguan) --- */
  const openWaterForm = (t, rack) => {
    openForm({
      eyebrow: "Cek air mingguan",
      title: rackName(rack),
      body: `${formField("Suhu", "formTemp", "°C", "28,5")}${formField("Salinitas", "formSal", "ppt", "22")}${formField("Oksigen terlarut (DO)", "formDo", "mg/L", "5,2")}`,
      onSave: () => {
        const temp = parseDecimal($("#formTemp").value);
        const sal = parseDecimal($("#formSal").value);
        const dissolved = parseDecimal($("#formDo").value);
        if (!temp || !sal || !dissolved) return "Isi suhu, salinitas, dan DO dengan angka yang benar.";
        t.log[rack] = { temp, sal, dissolved };
        t.done.add(rack);
        closeSheets();
        const out = [
          temp < 26 || temp > 32 ? `suhu ${kg(temp)} °C` : "",
          sal < 15 || sal > 30 ? `salinitas ${kg(sal)} ppt` : "",
          dissolved < 4 ? `DO ${kg(dissolved)} mg/L` : ""
        ].filter(Boolean);
        if (out.length) showWaterAlert(`Air di luar batas · ${rackName(rack)}`, `${out.join(", ")}. Periksa aerasi dan sirkulasi air.`);
        renderTasks();
        finishIfComplete(t);
        if (out.length) toast(`Air ${rackName(rack)} di luar batas aman. Periksa aerasi.`, "alert");
        return "";
      }
    });
  };

  const showWaterAlert = (title, detail) => {
    $(".alert-card__body h3").textContent = title;
    $(".alert-card__body p").textContent = detail;
  };

  /* --- laporan masalah air: hanya bila sampling harian tidak normal --- */
  const openWaterReport = (rack) => {
    openForm({
      eyebrow: "Sampling harian tidak normal",
      title: "Laporkan masalah air",
      body: `
        <div class="field"><label>Lokasi</label>${formChips("rack", rackIds().map((id) => ({ value: id, label: rackName(id) })), rack || rackIds()[0])}</div>
        <div class="field"><label>Masalah</label>${formChips("issue", ["Suhu", "Salinitas", "DO rendah", "Lainnya"].map((v) => ({ value: v, label: v })), "DO rendah")}</div>
        <div class="field">
          <label for="formNote">Keterangan</label>
          <div class="input-wrap"><input id="formNote" type="text" autocomplete="off" maxlength="160" placeholder="Mis. DO 3,5 mg/L, kepiting lemas" /></div>
        </div>
        <p class="form-hint">Sampling yang normal tidak perlu dicatat. Laporan ini langsung diteruskan ke owner.</p>`,
      saveLabel: "Kirim laporan",
      onSave: () => {
        const note = $("#formNote").value.trim();
        if (!note) return "Tulis keterangan singkat supaya owner tahu kondisinya.";
        const where = rackName(formChip("rack"));
        const issue = formChip("issue");
        showWaterAlert(`${issue} · ${where}`, note);
        state.pending += 1;
        updateSyncUI();
        addHistoryEntry(esc(`Laporan air · ${where}`), esc(`${issue}: ${note}`), "Diteruskan ke owner");
        closeSheets();
        toast("Laporan air tersimpan, diteruskan ke owner.", "alert");
        return "";
      }
    });
  };

  /* --- cek mortality --- */
  const openMortalityForm = (t) => {
    openForm({
      eyebrow: t.group,
      title: t.title,
      body: `
        <button type="button" class="btn btn--secondary btn--block" id="formNone">Tidak ada kematian</button>
        <div class="field">
          <label for="formCodes">Kode box kepiting mati</label>
          <div class="input-wrap"><input id="formCodes" type="text" autocomplete="off" placeholder="AP-0142, AP-0143" /></div>
        </div>
        <p class="form-hint">Box yang dicatat kembali berstatus kosong dan masuk hitungan Survival Rate.</p>`,
      saveLabel: "Simpan kematian",
      onSave: (none) => {
        if (none) {
          closeSheets();
          markTaskDone(t, "Tidak ada kematian");
          toast(`${t.title} selesai.`, "check");
          return "";
        }
        const parts = $("#formCodes").value.split(/[\s,]+/).filter(Boolean);
        if (!parts.length) return "Tulis kode box, atau pilih Tidak ada kematian.";
        const codes = [...new Set(parts.map((raw) => {
          const match = raw.toUpperCase().match(/^(?:AP-?)?(\d{1,4})$/);
          return match ? padCode(Number(match[1])) : raw.toUpperCase();
        }))];
        const bad = codes.filter((code) => !apts[code] || apts[code].status === "empty");
        if (bad.length) return `Tidak ditemukan atau sudah kosong: ${bad.join(", ")}.`;
        codes.forEach((code) => {
          Object.assign(apts[code], { status: "empty", weight: null, day: 0, fed: false });
          updateCell(code);
        });
        updateOccupancyUI();
        renderApts();
        closeSheets();
        markTaskDone(t, `${codes.length} ekor mati · ${codes.join(", ")}`);
        toast(`${codes.length} kematian dicatat. Box kembali kosong.`, "alert");
        return "";
      }
    });
  };

  const onTaskCheck = (t) => {
    if (t.doneAt) {
      toast("Tugas ini sudah selesai.", "check");
    } else if (t.kind === "mortality") {
      openMortalityForm(t);
    } else if (t.kind === "prepare") {
      openTakeFeed();
    } else if (subsOf(t).every((id) => t.done.has(id))) {
      finishIfComplete(t);
    } else {
      state.openTask = t.id;
      renderTasks();
    }
  };

  const onTaskSub = (t, id) => {
    if (t.doneAt) return;
    if (t.kind === "water") return openWaterForm(t, id);
    if (t.kind === "feed") {
      if (filledInRack(id) > 0) return openFeedForm(t, id);
      t.log[id] = { feed: null, qty: 0 }; // rak tanpa kepiting tidak perlu input pakan
      t.done.add(id);
      renderFeeds();
    } else if (t.done.has(id)) {
      t.done.delete(id);
    } else {
      t.done.add(id);
    }
    renderTasks();
    finishIfComplete(t);
  };

  /* ------------------------------------------------------------------------
     Sync state
     ------------------------------------------------------------------------ */

  const updateSyncUI = () => {
    const text = state.offline
      ? `Offline · ${state.pending} menunggu`
      : state.pending > 0
        ? `${state.pending} entri menunggu · online`
        : "Tersinkron · baru saja";

    $$(".js-sync-text").forEach((el) => { el.textContent = text; });
    $$(".js-pending").forEach((el) => { el.textContent = String(state.pending); });

    $$(".js-sync-chip").forEach((chip) => {
      chip.classList.toggle("sync-chip--offline", state.offline);
      chip.classList.toggle("sync-chip--syncing", !state.offline && state.pending > 0);
    });

    const banner = $(".banner-offline span");
    if (banner) {
      banner.innerHTML = `<strong>Kamu sedang offline.</strong> ${state.pending} entri menunggu terkirim — kerja tetap jalan.`;
    }
  };

  const runSync = () => {
    if (state.offline) {
      toast(`Offline · ${state.pending} entri tetap aman di perangkat`, "cloud-off");
      return;
    }
    if (state.pending === 0) {
      toast("Semua data sudah tersinkron.", "check");
      return;
    }

    const count = state.pending;
    toast(`Mengirim ${count} entri…`, "sync");
    window.setTimeout(() => {
      state.pending = 0;
      updateSyncUI();
      toast(`Sinkron selesai · ${count} entri terkirim`, "check");
    }, 1200);
  };

  const setOffline = (on) => {
    state.offline = on;
    document.body.classList.toggle("is-offline", on);

    if (on) {
      if (state.pending === 0) state.pending = 3;
      updateSyncUI();
      toast("Mode offline aktif · kerja tetap jalan", "cloud-off");
      return;
    }

    updateSyncUI();
    const queued = state.pending;
    if (queued > 0) {
      toast(`Kembali online · mengirim ${queued} entri…`, "sync");
      window.setTimeout(() => {
        const count = state.pending;
        state.pending = 0;
        updateSyncUI();
        toast(`Antrean terkirim · ${count} entri`, "check");
      }, 1400);
    } else {
      toast("Kembali online.", "cloud");
    }
  };

  /* ------------------------------------------------------------------------
     Theme
     ------------------------------------------------------------------------ */

  const applyTheme = (dark) => {
    state.theme = dark ? "dark" : "light";
    document.documentElement.dataset.theme = state.theme;
    const toggle = $("[data-theme-toggle]");
    if (toggle) toggle.setAttribute("aria-checked", String(dark));
    const meta = document.querySelector('meta[name="theme-color"]');
    if (meta) meta.setAttribute("content", dark ? "#081712" : "#f4f5ef");
    try {
      localStorage.setItem("crabhub-theme", state.theme);
    } catch (error) {
      /* localStorage may be unavailable on file:// */
    }
  };

  /* ------------------------------------------------------------------------
     History
     ------------------------------------------------------------------------ */

  function applyHistoryFilter() {
    const range = state.historyRange;
    let visible = 0;

    $$("#timeline .tl-item").forEach((item) => {
      const day = Number(item.dataset.day || 0);
      const show = range === "today" ? day === 0 : range === "week" ? day <= 7 : true;
      item.classList.toggle("is-hidden", !show);
      if (show) visible += 1;
    });

    const count = $(".js-history-count");
    if (count) count.textContent = `${visible} entri`;
  }

  /* ------------------------------------------------------------------------
     Actions
     ------------------------------------------------------------------------ */

  const handleAction = (action, el) => {
    switch (action) {
      case "notif":
        openSheet("sheetNotif");
        break;
      case "mark-read":
        $$(".notif--unread").forEach((item) => item.classList.remove("notif--unread"));
        const dot = $("#notifDot");
        if (dot) dot.remove();
        toast("Semua notifikasi ditandai dibaca.", "check");
        break;
      case "sync":
        runSync();
        break;
      case "torch":
        const pressed = el.getAttribute("aria-pressed") === "true";
        el.setAttribute("aria-pressed", String(!pressed));
        toast(!pressed ? "Lampu kamera menyala." : "Lampu kamera mati.", "torch");
        break;
      case "feed": {
        const feedTask = taskById("feed");
        const rack = el.closest("#sheetApt") && apts[state.aptTarget] ? apts[state.aptTarget].rack : "" || subsOf(feedTask).find((id) => !feedTask.done.has(id));
        closeSheets();
        if (!rack || feedTask.done.has(rack)) toast("Pakan rak ini sudah dicatat hari ini.", "feed");
        else onTaskSub(feedTask, rack);
        break;
      }
      case "water": {
        const rack = el.closest("#sheetApt") && apts[state.aptTarget] ? apts[state.aptTarget].rack : "";
        closeSheets();
        openWaterReport(rack);
        break;
      }
      case "harvest":
        closeSheets();
        toast("6 box siap panen · tinjau CrabHouse.", "basket");
        break;
      case "review-water":
        go("crabhouse");
        toast("3 box Rak C-03 perlu dicek airnya.", "alert");
        break;
      case "sort-apt":
        state.sort = state.sort === "weight" ? "code" : "weight";
        renderApts();
        toast(
          state.sort === "weight" ? "Diurutkan dari bobot terbesar." : "Diurutkan berdasarkan kode.",
          "filter"
        );
        break;
      case "edit-profile":
        toast("Form edit profil dibuka.", "edit");
        break;
      case "download-offline":
      case "refresh-offline":
        toast(`Data offline diperbarui · ${Object.keys(apts).length} apartemen.`, "download");
        break;
      case "take-feed":
        openTakeFeed(el.dataset.feed);
        break;
      case "show-login":
        setLoginVisible(true);
        break;
      case "move-crab":
        moveCrab();
        break;
      case "help":
        toast("Bantuan dibuka · WhatsApp tim Muara Sari.", "help");
        break;
      case "logout":
        if (state.pending > 0) {
          toast(`Keluar ditahan · ${state.pending} entri belum tersinkron.`, "alert");
        } else {
          CRAB_AUTH.end("mobile");
          setLoginVisible(true);
        }
        break;
      default:
        break;
    }
  };

  /* ------------------------------------------------------------------------
     Event delegation
     ------------------------------------------------------------------------ */

  document.addEventListener("click", (event) => {
    if (event.target.closest("[data-back]")) {
      go(navStack.pop() || "beranda", true); // dibuka langsung lewat tautan: kembali ke Beranda
      return;
    }

    const nav = event.target.closest("[data-nav]");
    if (nav) {
      event.preventDefault();
      go(nav.dataset.nav);
      return;
    }

    const close = event.target.closest("[data-close-sheet]");
    if (close) {
      closeSheets();
      return;
    }

    const aptCard = event.target.closest("[data-apt]");
    if (aptCard) {
      openApt(aptCard.dataset.apt);
      return;
    }

    const toggle = event.target.closest("[data-toggle]");
    if (toggle) {
      const active = toggle.getAttribute("aria-checked") === "true";
      toggle.setAttribute("aria-checked", String(!active));
      if (toggle.hasAttribute("data-theme-toggle")) {
        applyTheme(!active);
      }
      if (toggle.hasAttribute("data-offline-toggle")) {
        setOffline(!active);
      }
      return;
    }

    const taskToggle = event.target.closest("[data-task-toggle]");
    if (taskToggle) {
      const task = taskById(taskToggle.dataset.taskToggle);
      if (task) onTaskCheck(task);
      return;
    }

    if (event.target.closest("[data-task-done-toggle]")) {
      state.showDoneTasks = !state.showDoneTasks;
      renderTasks();
      return;
    }

    const taskSub = event.target.closest("[data-task-sub]");
    if (taskSub) {
      onTaskSub(taskById(taskSub.dataset.taskSub), taskSub.dataset.sub);
      return;
    }

    const taskOpen = event.target.closest("[data-task-open]");
    if (taskOpen) {
      state.openTask = state.openTask === taskOpen.dataset.taskOpen ? null : taskOpen.dataset.taskOpen;
      renderTasks();
      return;
    }

    const formChipEl = event.target.closest("#formBody .chip");
    if (formChipEl) {
      $$(".chip", formChipEl.parentElement).forEach((chip) => {
        chip.classList.toggle("is-selected", chip === formChipEl);
      });
      return;
    }

    if (event.target.closest("#formNone")) {
      submitForm(true);
      return;
    }

    const rackChip = event.target.closest("[data-rack]");
    if (rackChip) {
      state.rack = rackChip.dataset.rack;
      $$("#rackFilter .chip").forEach((chip) => {
        chip.classList.toggle("is-selected", chip === rackChip);
      });
      renderApts();
      return;
    }

    const historyTab = event.target.closest("#historyFilter button");
    if (historyTab) {
      state.historyRange = historyTab.dataset.range;
      $$("#historyFilter button").forEach((btn) => {
        const selected = btn === historyTab;
        btn.classList.toggle("is-active", selected);
        btn.setAttribute("aria-selected", String(selected));
      });
      applyHistoryFilter();
      return;
    }

    const feedChip = event.target.closest("#feedChips .chip");
    if (feedChip) {
      if (!feedChip.disabled) selectFeed(feedChip.dataset.takeFeed);
      return;
    }

    const gradeChip = event.target.closest("#gradeChips .chip");
    if (gradeChip) {
      state.grade = gradeChip.dataset.grade;
      $$("#gradeChips .chip").forEach((chip) => {
        chip.classList.toggle("is-selected", chip === gradeChip);
      });
      return;
    }

    const actionEl = event.target.closest("[data-action]");
    if (actionEl) {
      handleAction(actionEl.dataset.action, actionEl);
    }
  });

  /* ------------------------------------------------------------------------
     Direct listeners
     ------------------------------------------------------------------------ */

  $("#scanZone").addEventListener("click", () => {
    if ($("#scanZone").classList.contains("is-scanning")) return;
    const zone = $("#scanZone");
    zone.classList.add("is-scanning");
    window.setTimeout(() => {
      zone.classList.remove("is-scanning");
      openScanSheet(pickEmptyCode());
    }, 950);
  });

  $("#manualCode").addEventListener("keydown", (event) => {
    if (event.key !== "Enter") return;
    event.preventDefault();
    const raw = event.target.value.trim().toUpperCase().replace(/\s+/g, "");
    const match = raw.match(/^(?:AP-?)?(\d{1,4})$/);
    const code = match ? padCode(Number(match[1])) : raw;
    if (!apts[code]) {
      toast("Kode tidak ditemukan. Contoh: AP-0120.", "alert");
      return;
    }
    openScanSheet(code);
  });

  $("#scanWeight").addEventListener("input", () => {
    $("#scanError").classList.remove("is-visible");
  });

  $("#scanSave").addEventListener("click", saveScan);

  $("#formSave").addEventListener("click", () => submitForm(false));
  $("#feedSave").addEventListener("click", saveTakeFeed);
  $("#feedQty").addEventListener("input", () => {
    $("#feedError").classList.remove("is-visible");
    updateFeedHint();
  });
  $("#feedQty").addEventListener("keydown", (event) => {
    if (event.key === "Enter") saveTakeFeed();
  });


  $("#photoTake").addEventListener("click", takePhoto);
  $("#photoComplete").addEventListener("click", completeTask);

  $("#aptSearch").addEventListener("input", (event) => {
    state.search = event.target.value;
    renderApts();
  });

  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape") closeSheets();
  });

  /* ------------------------------------------------------------------------
     Login & sesi
     ------------------------------------------------------------------------ */

  const applyUser = (user) => {
    $$(".js-user-first").forEach((el) => { el.textContent = user.first; });
    $$(".js-user-initials").forEach((el) => { el.textContent = user.initials; });
    $$(".js-user-name").forEach((el) => { el.textContent = user.name; });
    $$(".js-user-title").forEach((el) => { el.textContent = user.title; });
    $$(".js-user-role").forEach((el) => { el.textContent = user.roleLabel; });
    $$(".js-user-email").forEach((el) => { el.textContent = user.email; });
  };

  const setLoginVisible = (visible) => {
    closeSheets();
    $("#loginScreen").classList.toggle("is-hidden", !visible);
    $$(".screen, .tabbar").forEach((el) => { el.inert = visible; });
    if (visible) {
      $("#loginPassword").value = "";
      $("#loginError").classList.remove("is-visible");
      $("#loginScreen").scrollTop = 0;
    }
  };

  const setPasswordVisible = (on) => {
    const btn = $("#loginTogglePassword");
    $("#loginPassword").type = on ? "text" : "password";
    btn.setAttribute("aria-pressed", String(on));
    btn.setAttribute("aria-label", on ? "Sembunyikan kata sandi" : "Tampilkan kata sandi");
    $("use", btn).setAttribute("href", on ? "#i-eye-off" : "#i-eye");
  };

  const showLoginError = (message) => {
    $("#loginErrorText").textContent = message;
    $("#loginError").classList.add("is-visible");
  };

  const submitLogin = (event) => {
    event.preventDefault();
    const email = $("#loginEmail");
    const password = $("#loginPassword");
    const btn = $("#loginSubmit");
    if (btn.disabled) return;
    $("#loginError").classList.remove("is-visible");
    if (!/^\S+@\S+\.\S+$/.test(email.value.trim())) {
      showLoginError("Masukkan email yang valid.");
      email.focus({ preventScroll: true });
      return;
    }
    if (!password.value) {
      showLoginError("Masukkan kata sandi.");
      password.focus({ preventScroll: true });
      return;
    }
    btn.disabled = true;
    btn.textContent = "Memeriksa…";
    window.setTimeout(() => { // meniru jeda permintaan ke server
      btn.disabled = false;
      btn.textContent = "Masuk";
      const account = CRAB_AUTH.verify(email.value, password.value);
      password.value = "";
      setPasswordVisible(false);
      if (!account) {
        showLoginError("Email atau kata sandi salah.");
        password.focus({ preventScroll: true });
        return;
      }
      CRAB_AUTH.start("mobile", account);
      applyUser(account);
      setLoginVisible(false);
      go("beranda");
    }, 350);
  };

  $("#loginMap").innerHTML = Array.from({ length: 60 }, (_, i) =>
    `<i class="${i % 17 === 5 ? "e" : i % 23 === 7 ? "r" : i === 40 ? "a" : ""}"></i>`
  ).join("");
  $("#loginDemo").innerHTML = CRAB_AUTH.accounts.map((a) =>
    `<button type="button" class="chip" data-demo="${a.email}">${a.roleLabel}</button>`
  ).join("");
  $("#loginForm").addEventListener("submit", submitLogin);
  $("#loginTogglePassword").addEventListener("click", () => {
    setPasswordVisible($("#loginPassword").type === "password");
  });
  $("#loginForgot").addEventListener("click", () => {
    toast("Tautan atur ulang kata sandi dikirim (contoh).", "check");
  });
  $("#loginDemo").addEventListener("click", (event) => {
    const chip = event.target.closest("[data-demo]");
    if (!chip) return;
    $("#loginEmail").value = chip.dataset.demo;
    $("#loginPassword").value = CRAB_AUTH.demoPassword;
    $("#loginError").classList.remove("is-visible");
  });

  /* ------------------------------------------------------------------------
     Boot
     ------------------------------------------------------------------------ */

  const setClock = () => {
    $$(".js-clock").forEach((el) => { el.textContent = nowTime(); });
  };

  app.dataset.screen = "beranda";
  const deviceScreen = document.querySelector(".device-screen");
  if (deviceScreen) deviceScreen.dataset.screen = "beranda";
  $("#trendChart").innerHTML = CH.charts.line([
    { name: "Batch ini", points: CH.charts.daily(CRAB_TREND.weight.current) },
    { name: "Batch Desember", points: CH.charts.daily(CRAB_TREND.weight.previous), muted: true }
  ], {
    width: 340, height: 180, min: 0, max: 200, step: 50, xMax: CRAB_TREND.totalDays,
    xTicks: [0, 6, 12, 18, 24, 30], unit: " g",
    label: "Bobot rata-rata harian, 42 gram naik ke 118 gram pada hari ke-18, lebih tinggi dari batch Desember"
  });
  CH.charts.fit();
  buildApartments();
  renderFeeds();
  renderApts();
  updateOccupancyUI();
  updateSyncUI();
  renderTasks();
  applyHistoryFilter();
  setClock();
  window.setInterval(setClock, 30000);

  const sessionUser = CRAB_AUTH.current("mobile");
  if (sessionUser) applyUser(sessionUser);
  else setLoginVisible(true);

  const initialScreen = window.location.hash.replace("#", "");
  if (screenIds.has(initialScreen) && initialScreen !== "beranda") {
    go(initialScreen);
  }

  window.addEventListener("hashchange", () => {
    const id = window.location.hash.replace("#", "");
    if (screenIds.has(id)) go(id);
  });

  try {
    const stored = localStorage.getItem("crabhub-theme");
    if (stored === "dark") applyTheme(true);
  } catch (error) {
    /* no-op */
  }

  // Expose a tiny demo API for console tinkering.
  window.crabhub = { go, openApt, openScanSheet, setOffline, apts, state };
})();
