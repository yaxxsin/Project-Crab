# CrabHub — Mobile Prototype

Interactive mobile UI prototype for **CrabHub**, built from [`../prd.md`](../prd.md).
It is a self-contained HTML/CSS/JS artifact: no build step, no dependencies, no framework.

The prototype covers the field-worker / farm-manager flow from **Fase 2** of the PRD:
daily tasks, QR scan → weigh → stock, water checks, photo proof, history, profile,
settings, and offline-first sync.

---

## Run it

```bash
cd design
python3 -m http.server 8123
```

Open <http://127.0.0.1:8123/mobile/>.

Token warna/font ada di `../shared/tokens.css`. Gunakan server lokal (bukan `file://`) agar CSS relatif dan
`localStorage` (theme preference) behaves consistently.

Responsive: **HP** (≤560px) memakai bottom tab bar; **tablet/desktop** (≥561px) memakai
sidebar ikon di kiri, konten dua kolom (≥768px), dan bottom sheet menjadi dialog di tengah.
Dicek di 360, 390, 820, dan 1280px (terang & gelap). Dashboard owner untuk desktop belum dibuat.

---

## Files

| File | Contents |
| --- | --- |
| `index.html` | All screens, bottom sheets, SVG icon sprite, tab bar, device frame |
| `styles.css` | Design tokens, light/dark themes, components, responsive layout |
| `app.js` | Navigation, apartment dataset, scan flow, tasks, sync, settings |

No generated assets. Fonts are loaded from Google Fonts:
**Bricolage Grotesque** (display), **Plus Jakarta Sans** (body),
**JetBrains Mono** (codes, timestamps, counters).

---

## Screens

Primary screens keep the floating tab bar. Secondary screens hide it.

| # | Screen | Route | Purpose |
| --- | --- | --- | --- |
| 01 | **Beranda** | `#beranda` | Greeting, active batch, carapace map, alert, KPI cards, today's tasks |
| 02 | **CrabHouse** | `#crabhouse` | Occupancy summary, search/filter/sort, apartment cards |
| 03 | **Scan QR** | `#scan` | Camera viewfinder, torch/weigh actions, manual code, 4-step stocking flow |
| 04 | **Riwayat** | `#riwayat` | Activity timeline with sync and review status filters |
| 05 | **Profil** | `#profil` | Identity card, offline data, stats, account menu |
| 06 | **Pengaturan** | `#pengaturan` | Account, operational thresholds, notifications, sync, appearance |
| 07 | **Panduan desain** | `#system` | Living style guide: color, type, spacing, components |

### Bottom sheets

- **Detail apartemen** — weight trend, feed/water status, actions
- **Hasil pindai** — scan result, weight input, grade, save
- **Sukses tebar** — confirmation and next step
- **Foto bukti** — camera/upload proof, required before completing a task
- **Notifikasi** — reminder list with mark-all-read, plus notifications panel

---

## Navigation model

- Five-tab bar: **Beranda · CrabHouse · Scan (center FAB) · Riwayat · Profil**
- The Scan tab is a raised center action, not a regular tab.
- `Pengaturan` and `Panduan desain` are secondary screens: tab bar hides,
  a back button returns to the previous context.
- Deep links work via the URL hash (`#scan`, `#crabhouse`, …).
- On desktop, the left rail mirrors all seven screens for quick review.
- Sheets close on scrim click, close button, or `Escape`.

---

## Design system

### Color tokens

| Token | Light | Role |
| --- | --- | --- |
| `--primary` | `#0E4D3C` | Mangrove green — brand, primary actions |
| `--tide` | `#7CD0BC` | Tide — occupancy, positive data |
| `--accent` | `#E2603C` | Shell orange — scan action, attention |
| `--bg` | `#F4F5EF` | Sand — app background |
| `--surface` | `#FFFFFF` | Cards and sheets |
| `--text` | `#0C211A` | Ink |
| `--amber` | `#C98A16` | Pending / needs checking |
| `--danger` | `#BE4531` | Out-of-range water, destructive |

Dark theme redefines the same tokens under `[data-theme="dark"]`, so components
never hard-code a palette. Accent and status colors brighten for contrast on dark
surfaces; the mangrove hero keeps its identity in both themes.

### Typography

| Role | Font | Usage |
| --- | --- | --- |
| Display | Bricolage Grotesque 700 | Screen titles, weights, big numbers |
| Body | Plus Jakarta Sans 400–700 | Labels, copy, buttons |
| Mono | JetBrains Mono 500 | Apartment codes, timestamps, counters |

Type scale is fluid at the screen level; body copy sits at 13–15 px, labels at
10–12 px with generous letter spacing for field legibility.

### Spacing, radius, elevation

- 4 pt grid: `4 · 8 · 12 · 16 · 24`
- Radii: cards `18 / 22 / 26`, controls `13 / 14 / 999`
- Touch targets: minimum `44 px`
- Two shadows only: `--shadow-card` (resting) and `--shadow-float` (sheets, FAB)

### Signature element — carapace map

The dashboard's 4 × 90 cell grid is the product's visual anchor: each cell is one
apartment, colored by state (terisi, kosong, siap panen, perlu dicek). It doubles
as navigation — tapping a rack or cell opens the relevant apartment context.

---

## Interactions

- **Scan flow** — tap the viewfinder (or press `Enter` in the manual field) to
  simulate a scan. Enter a weight, pick a grade, save. The apartment flips from
  *Kosong* to *Terisi*, occupancy counters and the carapace map update, and a
  success sheet confirms the 30-day cycle start.
- **Manual code** — try `AP-0119`, `AP-0120`, `AP-0338`, `AP-0257`.
- **Apartment detail** — open from any card or map cell; shows weight trend and
  feed/water state.
- **Task completion** — completing a task that requires proof opens the photo
  sheet; the checkbox stays disabled until a photo is taken.
- **Offline mode** — toggle it in Pengaturan. New entries are queued locally,
  counts update, and *Sinkronkan* drains the queue with status feedback.
- **History filters** — Hari ini / 7 hari / Semua.
- **Theme** — light/dark toggle in Pengaturan, persisted in `localStorage`
  (`crabhub-theme`).
- **Toast** — feedback appears at the bottom normally, and at the top while a
  sheet is open so it never covers sheet actions.

### Demo hooks

`app.js` exposes a small console API:

```js
crabhub.go('crabhouse')          // navigate
crabhub.openApt('AP-0142')       // open apartment sheet
crabhub.openScanSheet('AP-0120') // open scan result sheet
crabhub.setOffline(true)         // toggle offline mode
crabhub.apts                     // apartment dataset
crabhub.state                    // current app state
```

---

## PRD feature mapping

| PRD feature | Prototype surface |
| --- | --- |
| 5. Tugas Harian | Beranda task list, checkboxes, timestamps, photo gate |
| 6. Input Tebar Bibit | Scan QR → weigh → save → success sheet; Riwayat entry |
| 7. Catat Kualitas Air | Water-check task, thresholds in Pengaturan, alert card, Riwayat entry |
| 8. Foto Bukti Kerja | Photo sheet with required proof and camera state |
| 9. Pakan & Pertumbuhan | Feed tasks, weight trend, survival rate, FCR/SR summary card |
| 10. Mode Offline & Sinkronisasi | Offline toggle, pending counter, per-entry status chips, sync action |
| 1–4, 11 (web/owner) | Intentionally out of scope — this artifact is the Fase 2 mobile app |

Domain copy follows the PRD: *batch*, *apartemen crab*, *rak*, *tebar bibit*,
*masa pembesaran 30 hari*, *siap panen*, *FCR/SR*, *di luar ambang*.

---

## Persona & demo data

- **Nadia Rahman** — Manajer Tambak, Muara Sari, Tarakan, Kalimantan Utara
- **Batch B-2026-01** — 360 apartments across 4 racks (90 each)
- **Default state** — 342 terisi, 12 kosong, 6 siap panen, 3 perlu dicek
- **Demo day** — cycle day 18 of 30

The dataset lives in `app.js`; rack, code, weight, and day values are generated
from a small seed list plus deterministic helpers.

---

## Notes and limits

- This is a **UI prototype**, not the production Expo app. Camera, GPS, and
  network calls are simulated; state resets on reload except the theme.
- Data mutations are per browser session (no backend).
- Layout is tuned for 390 × 844; wider phones and the desktop frame are
  supported, but tablet-specific layouts are out of scope.
- Reduced-motion preferences are respected for non-essential animation.
