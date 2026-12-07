<!-- Inline Location Section -->
<section id="location-new" class="sitemap-section-inline" style="scroll-margin-top: 86px;" data-aos="fade-up" data-aos-duration="1200">

  <!-- Load Leaflet (deferred so external CDN never blocks initial render) -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css" media="print" onload="this.media='all'" />
  <noscript><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css" /></noscript>
  <script defer src="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js"></script>

  <div class="sitemap-container-inline">
    <!-- Top Centered SITE MAP Heading (Matching Image 1) -->
    <div class="sitemap-header-inline">
      <h2 class="sitemap-title-inline" aria-label="SITE MAP">
        <span class="sitemap-letter-inline">S</span>
        <span class="sitemap-pin-icon-inline" aria-hidden="true">
          <svg viewBox="0 0 56 60" fill="none" xmlns="http://www.w3.org/2000/svg">
            <!-- Perspective Map Base -->
            <path d="M11 45L4 57H52L45 45H11Z" fill="#1d630b"/>
            <!-- White Map Grid Lines on Base -->
            <path d="M7.5 51H48.5" stroke="#ffffff" stroke-width="1.6"/>
            <path d="M4 57H52" stroke="#1d630b" stroke-width="1"/>
            <path d="M6 54.5H50" stroke="#ffffff" stroke-width="1.4"/>
            <path d="M23 45L19 57" stroke="#ffffff" stroke-width="1.8"/>
            <!-- White Outline around Pin Tip to separate from Map Base -->
            <path d="M28 4C19.7157 4 13 10.7157 13 19C13 29.5 28 46 28 46C28 46 43 29.5 43 19C43 10.7157 36.2843 4 28 4Z" fill="#1d630b" stroke="#ffffff" stroke-width="2"/>
            <!-- Inner White Circle of Pin -->
            <circle cx="28" cy="18.5" r="6" fill="#ffffff"/>
          </svg>
        </span>
        <span class="sitemap-letter-inline">TE MAP</span>
      </h2>
    </div>

    <!-- Two-Column Layout (Left: Search/Filters/Directory, Right: Map Card) -->
    <div class="sitemap-grid-inline">
      
      <!-- Left Column -->
      <div class="sitemap-left-col-inline">
        <!-- Search Bar -->
        <div class="sitemap-controls-inline">
          <input
            type="search"
            id="inline-search"
            placeholder="Search"
            autocomplete="off"
            data-no-retain="1"
            readonly
            onfocus="this.removeAttribute('readonly')"
            data-i18n-ph="map_search"
            class="sitemap-search-input-inline"
          />

          <!-- Filter Pills -->
          <div class="sitemap-pills-row-inline">
            <button id="btn-show-all" class="sitemap-pill-btn sitemap-pill-inactive" data-i18n="map_all">All</button>
            <button id="btn-show-visited" class="sitemap-pill-btn sitemap-pill-active" data-i18n="map_visited">Most Visited</button>
          </div>
        </div>

        <!-- Directory List (Scrollable) -->
        <div class="sitemap-directory-box-inline overflow-y-auto">
          <ul id="inline-directory-list" class="divide-y divide-gray-100 text-sm">
            <li class="p-4 text-center text-gray-400">Loading directory...</li>
          </ul>
        </div>
      </div>

      <!-- Right Column: Clean Map Frame -->
      <div id="sitemap-right-col" class="sitemap-right-col-inline">
        <div id="sitemap-card-frame" class="sitemap-card-frame-inline" title="Click to expand map">
          <!-- Left Column inside Expanded Modal: Scrollable Building Directory -->
          <aside id="modal-directory-sidebar" class="sitemap-modal-dir-sidebar bg-white border-b md:border-b-0 md:border-r border-slate-200 flex-col shrink-0" aria-label="Building Directory">
            <div class="sitemap-modal-dir-header px-3.5 py-3 border-b border-slate-200 bg-white">
              <div class="flex items-center justify-between gap-2 mb-2">
                <h3 class="text-sm font-semibold text-slate-900 tracking-tight m-0">Building Directory</h3>
                <span id="modal-dir-count" class="text-[11px] font-medium text-slate-500">0</span>
              </div>
              <input
                type="search"
                id="modal-dir-search"
                placeholder="Search building or dept..."
                autocomplete="off"
                data-no-retain="1"
                readonly
                onfocus="this.removeAttribute('readonly')"
                class="sitemap-modal-dir-search w-full h-8 px-2.5 text-xs text-slate-800 bg-[#f8fafc] border border-slate-200 rounded-md focus:outline-none focus:border-[#15803d] focus:bg-white"
              />
            </div>
            <div id="modal-directory-scroll" class="sitemap-modal-dir-list overflow-y-auto flex-1">
              <ul id="modal-directory-list" class="m-0 p-1.5 list-none">
                <li class="px-3 py-4 text-center text-xs text-slate-400">Loading directory...</li>
              </ul>
            </div>
          </aside>

          <!-- Right Column: Interactive Map Canvas -->
          <div class="sitemap-canvas-wrapper-inline flex-1 relative bg-[#f8fafc] overflow-hidden">
            <!-- Close Button (Visible only when Map Modal is Open) -->
            <button
              type="button"
              id="btn-close-sitemap-modal"
              class="sitemap-modal-close-btn"
              aria-label="Close expanded map"
              title="Close map"
            >&times;</button>

            <!-- Fixed Compass Icon on Top-Left of Map Box (clear of upper-right route card & close button) -->
            <div class="sitemap-fixed-compass-inline" aria-hidden="true">
              <img src="/sdn/public/assets/map_compass.png?v=<?= @filemtime(__DIR__ . '/public/assets/map_compass.png') ?: '1' ?>" alt="Map Compass" loading="lazy" decoding="async" />
            </div>

            <!-- Upper-Right Floating Walking Route Info Panel (visible only when a building is selected) -->
            <div id="map-nav-hud" class="sitemap-route-hud absolute top-4 right-4 md:right-16 bg-white border border-slate-200 rounded-lg p-3 shadow-sm pointer-events-auto w-64" style="z-index: 550; display: none;" role="region" aria-label="Selected building walking route">
              <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                  <div class="text-[10px] font-semibold uppercase tracking-wider text-[#15803d]">Walking Route</div>
                  <h4 id="nav-destination-title" class="font-semibold text-slate-900 text-[13px] leading-snug mt-0.5 break-words">Destination</h4>
                  <div class="text-xs text-slate-600 mt-1 flex items-center gap-1.5 flex-wrap">
                    <span class="font-medium text-slate-800" id="nav-dist">0 meters</span>
                    <span class="text-slate-300" aria-hidden="true">&middot;</span>
                    <span class="font-semibold text-[#15803d]" id="nav-time">1 min walk</span>
                  </div>
                </div>
                <button type="button" id="btn-clear-route" class="text-slate-400 hover:text-slate-700 hover:bg-slate-100 p-1 rounded border border-transparent hover:border-slate-200 transition-colors shrink-0" title="Hide route card" aria-label="Hide route card">
                  <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
              </div>

              <!-- Compact Start Point Selector & Fit Action -->
              <div class="nav-hud-footer mt-2.5 pt-2 border-t border-slate-200 flex items-center justify-between gap-2 text-[11px]">
                <div class="flex items-center gap-1 text-slate-500 min-w-0">
                  <span class="text-slate-400 shrink-0">From:</span>
                  <select id="select-route-start" class="min-w-0 max-w-[8.75rem] bg-[#f8fafc] border border-slate-200 rounded px-1.5 py-0.5 text-slate-700 font-medium text-[11px] focus:outline-none focus:border-[#15803d] cursor-pointer">
                    <option value="you_are_here">You Are Here</option>
                    <option value="gate">Main Entrance (Gate 2)</option>
                  </select>
                </div>
                <button type="button" id="btn-fit-route" class="shrink-0 whitespace-nowrap text-[11px] text-[#15803d] font-semibold hover:underline cursor-pointer">Fit Route</button>
              </div>
            </div>

            <!-- Compact Reopen Pill (shown in upper-right when route card is hidden while route stays drawn) -->
            <button type="button" id="btn-reopen-route" class="sitemap-reopen-route-btn absolute top-4 right-4 md:right-16 bg-white border border-slate-200 rounded-md px-2.5 py-1.5 shadow-sm text-xs font-semibold text-[#15803d] hover:bg-[#f8fafc] transition-colors cursor-pointer pointer-events-auto items-center gap-1.5" style="z-index: 550; display: none;" aria-label="Show walking route details">
              <span id="reopen-route-label" class="max-w-[180px] truncate">Show Route</span>
            </button>

            <!-- Leaflet Map Container -->
            <div id="inline-map-container" class="absolute inset-0" style="z-index: 1;"></div>
          </div>
        </div>
      </div>

    </div>
  </div>
</section>

<!-- Pop-up Map Modal Backdrop (teleported directly under document.body to cover and blur navbar) -->
<div id="sitemap-modal-backdrop" class="sitemap-modal-backdrop-inline z-[99999]" style="z-index: 99999;" aria-hidden="true">
  <div id="sitemap-modal-holder" class="sitemap-modal-holder-inline flex flex-col min-h-0"></div>
</div>

<style>
  .sitemap-section-inline {
    width: 100%;
    min-height: calc(100vh - 76px);
    height: calc(100vh - 76px);
    background-color: #ffffff;
    padding: 1.5rem 2rem 2rem;
    display: flex;
    flex-direction: column;
    justify-content: center;
    box-sizing: border-box;
    overflow: hidden;
  }

  .sitemap-container-inline {
    width: 100%;
    max-width: 1120px;
    margin: 0 auto;
    display: flex;
    flex-direction: column;
    height: 100%;
    max-height: 640px;
  }

  /* Centered SITE MAP Header */
  .sitemap-header-inline {
    display: flex;
    justify-content: center;
    align-items: center;
    margin-bottom: 1.35rem;
    flex-shrink: 0;
  }

  .sitemap-title-inline {
    display: inline-flex;
    align-items: center;
    font-family: 'Outfit', 'Inter', sans-serif;
    font-weight: 800;
    font-size: clamp(1.85rem, 2.8vw, 2.3rem);
    color: #000000;
    letter-spacing: 0.5px;
    line-height: 1;
    margin: 0;
  }

  .sitemap-pin-icon-inline {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 40px;
    height: 44px;
    margin: 0 -2px -5px -2px;
  }

  .sitemap-pin-icon-inline svg {
    width: 100%;
    height: 100%;
    display: block;
  }

  /* Two-Column Grid */
  .sitemap-grid-inline {
    display: grid;
    grid-template-columns: 1fr 1.05fr;
    gap: 3rem;
    align-items: stretch;
    flex: 1;
    min-height: 0;
  }

  /* Left Column */
  .sitemap-left-col-inline {
    display: flex;
    flex-direction: column;
    height: 100%;
    min-height: 0;
  }

  .sitemap-controls-inline {
    flex-shrink: 0;
    margin-bottom: 0.65rem;
  }

  .sitemap-search-input-inline {
    width: 100%;
    height: 36px;
    padding: 0 1.25rem;
    border-radius: 9999px;
    border: 1px solid #9ca3af;
    background-color: #ffffff;
    font-family: 'Inter', sans-serif;
    font-size: 0.82rem;
    color: #1f2937;
    outline: none;
    transition: border-color 0.2s, box-shadow 0.2s;
    margin-bottom: 0.75rem;
  }

  .sitemap-search-input-inline::placeholder {
    color: #9ca3af;
    font-weight: 500;
  }

  .sitemap-search-input-inline:focus {
    border-color: #1d630b;
    box-shadow: 0 0 0 3px rgba(29, 99, 11, 0.1);
  }

  .sitemap-pills-row-inline {
    display: flex;
    align-items: center;
    gap: 0.85rem;
    margin-bottom: 0.35rem;
  }

  .sitemap-pill-btn {
    border-radius: 9999px;
    padding: 0.4rem 1.6rem;
    font-family: 'Inter', sans-serif;
    font-size: 0.75rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.2s ease;
    border: none;
    min-width: 82px;
    text-align: center;
  }

  .sitemap-pill-active {
    background-color: #1d630b;
    color: #ffffff;
    box-shadow: 0 6px 16px rgba(29, 99, 11, 0.28);
  }

  .sitemap-pill-inactive {
    background-color: #f9f4f4;
    color: #8c8c8c;
    box-shadow: none;
  }

  .sitemap-pill-inactive:hover {
    background-color: #f1e9e9;
    color: #4b5563;
  }

  .sitemap-directory-box-inline {
    flex: 1;
    min-height: 0;
    background-color: #ffffff;
    border-radius: 14px;
    padding: 0.25rem;
  }

  /* Right Column: Map Box / Container */
  .sitemap-right-col-inline {
    width: 100%;
    height: 100%;
    min-height: 0;
    display: flex;
  }

  .sitemap-card-frame-inline {
    position: relative;
    background-color: #ffffff;
    border-radius: 22px;
    padding: 12px;
    box-shadow: 0 12px 38px rgba(0, 0, 0, 0.14);
    width: 100%;
    height: 100%;
    display: flex;
    flex-direction: column;
    box-sizing: border-box;
    cursor: pointer;
    transition: transform 0.25s ease, box-shadow 0.25s ease;
  }

  .sitemap-right-col-inline .sitemap-card-frame-inline:hover {
    transform: translateY(-3px);
    box-shadow: 0 16px 42px rgba(0, 0, 0, 0.18);
  }

  /* Close Button inside Expanded Map Modal */
  .sitemap-modal-close-btn {
    position: absolute;
    top: 16px;
    right: 16px;
    width: 36px;
    height: 36px;
    border-radius: 8px;
    border: 1px solid #e2e8f0;
    background: #ffffff;
    color: #334155;
    font-size: 1.35rem;
    line-height: 1;
    display: none;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    z-index: 650;
    transition: background-color 0.15s ease, color 0.15s ease, border-color 0.15s ease;
  }

  .sitemap-modal-close-btn:hover {
    background: #f8fafc;
    border-color: #cbd5e1;
    color: #0f172a;
  }

  /* Modal-only Building Directory Sidebar (hidden in inline preview, shown inside modal) */
  .sitemap-modal-dir-sidebar {
    display: none;
  }

  /* Pop-up Map Modal Backdrop (mounted directly under document.body above navbar) */
  body.sitemap-modal-lock {
    overflow: hidden !important;
  }

  body.sitemap-modal-lock #navbar,
  body.sitemap-modal-lock #main-content {
    pointer-events: none;
    user-select: none;
  }

  .sitemap-modal-backdrop-inline {
    position: fixed;
    inset: 0;
    width: 100vw;
    height: 100vh;
    height: 100dvh;
    z-index: 99999;
    background-color: rgba(15, 23, 42, 0.52);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 2rem 1.5rem;
    box-sizing: border-box;
    opacity: 0;
    visibility: hidden;
    pointer-events: none;
    transition: opacity 0.2s ease, visibility 0.2s ease;
  }

  .sitemap-modal-backdrop-inline.open {
    opacity: 1;
    visibility: visible;
    pointer-events: auto;
  }

  .sitemap-modal-holder-inline {
    width: min(94vw, 1140px);
    height: 70vh;
    min-height: min(500px, calc(100vh - 4rem));
    max-height: min(800px, calc(100vh - 4rem));
    display: flex;
    flex-direction: column;
    transform: translateY(8px);
    transition: transform 0.2s ease;
  }

  .sitemap-modal-backdrop-inline.open .sitemap-modal-holder-inline {
    transform: translateY(0);
  }

  .sitemap-modal-holder-inline .sitemap-card-frame-inline {
    cursor: default;
    padding: 0;
    border-radius: 12px;
    border: 1px solid #e2e8f0;
    background-color: #ffffff;
    box-shadow: 0 4px 16px rgba(15, 23, 42, 0.12);
    height: 100%;
    max-height: 100%;
    min-height: 0;
    overflow: hidden;
    display: flex;
    flex-direction: row;
  }

  .sitemap-modal-holder-inline .sitemap-modal-dir-sidebar {
    display: flex;
    width: 18rem;
    min-width: 18rem;
    height: 100%;
    min-height: 0;
    background-color: #ffffff;
    border-right: 1px solid #e2e8f0;
  }

  .sitemap-modal-dir-item-btn {
    width: 100%;
    text-align: left;
    display: flex;
    align-items: center;
    gap: 0.55rem;
    padding: 0.5rem 0.625rem;
    border-radius: 6px;
    border: 1px solid transparent;
    background: transparent;
    color: #1e293b;
    font-size: 0.8rem;
    line-height: 1.3;
    cursor: pointer;
    transition: background-color 0.12s ease, border-color 0.12s ease, color 0.12s ease;
  }

  .sitemap-modal-dir-item-btn:hover {
    background-color: #f8fafc;
    border-color: #e2e8f0;
  }

  .sitemap-modal-dir-item-btn.is-active {
    background-color: #f0fdf4;
    border-color: #bbf7d0;
    color: #15803d;
    font-weight: 600;
  }

  .sitemap-modal-dir-num {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 1.6rem;
    height: 1.5rem;
    padding: 0 0.3rem;
    border-radius: 4px;
    background-color: #f8fafc;
    border: 1px solid #e2e8f0;
    color: #475569;
    font-size: 0.7rem;
    font-weight: 700;
    flex-shrink: 0;
  }

  .sitemap-modal-dir-item-btn.is-active .sitemap-modal-dir-num {
    background-color: #15803d;
    border-color: #15803d;
    color: #ffffff;
  }

  .sitemap-modal-holder-inline .sitemap-canvas-wrapper-inline {
    flex: 1 1 auto;
    height: 100%;
    min-height: 0;
    min-width: 0;
    border-radius: 0;
    background-color: #f8fafc;
  }

  .sitemap-modal-holder-inline .sitemap-modal-close-btn {
    display: flex;
  }

  /* Upper-Right Floating Walking Route Info Panel (flat institutional white card) */
  #map-nav-hud {
    top: 16px;
    right: 16px;
    left: auto;
    width: 16rem;
    max-width: calc(100% - 92px);
    background-color: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.06);
  }

  .sitemap-modal-holder-inline #map-nav-hud {
    top: 16px;
    right: 64px;
    left: auto;
    width: 16rem;
    max-width: calc(100% - 140px);
  }

  #btn-reopen-route {
    top: 16px;
    right: 16px;
    left: auto;
    max-width: calc(100% - 92px);
  }

  .sitemap-modal-holder-inline #btn-reopen-route {
    top: 16px;
    right: 64px;
    left: auto;
    max-width: calc(100% - 140px);
  }

  /* Bottom-right Leaflet zoom stack: flat institutional style, clear of upper-right route card & top-left compass */
  #inline-map-container .leaflet-bottom.leaflet-right {
    bottom: 14px;
    right: 14px;
    z-index: 520;
  }

  #inline-map-container .leaflet-bottom.leaflet-right .leaflet-control-zoom {
    margin: 0;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    overflow: hidden;
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.06);
  }

  #inline-map-container .leaflet-control-zoom a {
    width: 34px;
    height: 34px;
    line-height: 34px;
    font-size: 17px;
    font-weight: 600;
    color: #1e293b;
    background-color: #ffffff;
    border-bottom-color: #e2e8f0;
  }

  #inline-map-container .leaflet-control-zoom a:hover {
    background-color: #f8fafc;
    color: #15803d;
  }

  /* Responsive Mobile Modal (< 768px): Horizontal scrollable building pill bar above map */
  @media (max-width: 767px) {
    .sitemap-modal-backdrop-inline {
      padding: 0.75rem;
      align-items: stretch;
    }

    .sitemap-modal-holder-inline {
      width: 100%;
      height: 100%;
      min-height: 0;
      max-height: none;
    }

    .sitemap-modal-holder-inline .sitemap-card-frame-inline {
      flex-direction: column;
      border-radius: 10px;
    }

    .sitemap-modal-holder-inline .sitemap-modal-dir-sidebar {
      width: 100%;
      min-width: 0;
      height: auto;
      max-height: 122px;
      border-right: none;
      border-bottom: 1px solid #e2e8f0;
    }

    .sitemap-modal-holder-inline .sitemap-modal-dir-header {
      padding: 0.5rem 0.75rem 0.45rem;
      border-bottom: none;
    }

    .sitemap-modal-holder-inline .sitemap-modal-dir-header > div {
      margin-bottom: 0.35rem;
    }

    .sitemap-modal-holder-inline .sitemap-modal-dir-list {
      overflow-x: auto;
      overflow-y: hidden;
      -webkit-overflow-scrolling: touch;
    }

    .sitemap-modal-holder-inline #modal-directory-list {
      display: flex;
      flex-direction: row;
      align-items: center;
      gap: 0.4rem;
      padding: 0 0.75rem 0.55rem;
      width: max-content;
    }

    .sitemap-modal-holder-inline #modal-directory-list li {
      flex-shrink: 0;
    }

    .sitemap-modal-holder-inline .sitemap-modal-dir-item-btn {
      width: auto;
      white-space: nowrap;
      padding: 0.32rem 0.6rem;
      border: 1px solid #e2e8f0;
      background-color: #f8fafc;
      font-size: 0.75rem;
    }

    .sitemap-modal-holder-inline .sitemap-modal-close-btn {
      top: 10px;
      right: 10px;
      width: 32px;
      height: 32px;
      font-size: 1.2rem;
    }

    .sitemap-card-frame-inline .sitemap-fixed-compass-inline,
    .sitemap-modal-holder-inline .sitemap-fixed-compass-inline {
      top: 10px;
      left: 10px;
      right: auto;
      width: 44px;
      height: 44px;
    }

    #map-nav-hud {
      top: 10px;
      right: 10px;
      width: 215px;
      max-width: calc(100% - 68px);
      padding: 0.55rem 0.65rem;
    }

    .sitemap-modal-holder-inline #map-nav-hud {
      top: 10px;
      right: 50px;
      width: 215px;
      max-width: calc(100% - 108px);
      padding: 0.55rem 0.65rem;
    }

    #btn-reopen-route {
      top: 10px;
      right: 10px;
      max-width: calc(100% - 68px);
    }

    .sitemap-modal-holder-inline #btn-reopen-route {
      top: 10px;
      right: 50px;
      max-width: calc(100% - 108px);
    }

    #inline-map-container .leaflet-bottom.leaflet-right {
      bottom: 10px;
      right: 10px;
    }
  }

  .sitemap-canvas-wrapper-inline {
    position: relative;
    flex: 1;
    width: 100%;
    height: 100%;
    border-radius: 10px;
    overflow: hidden;
    background-color: #f8fafc;
  }

  /* Fixed Compass on Top-Left of Map Box (clear of upper-right route card & close button) */
  .sitemap-fixed-compass-inline {
    position: absolute;
    top: 14px;
    left: 14px;
    width: 60px;
    height: 60px;
    z-index: 450;
    pointer-events: none;
    user-select: none;
    display: flex;
    align-items: center;
    justify-content: center;
  }

  .sitemap-fixed-compass-inline img {
    width: 100%;
    height: 100%;
    object-fit: contain;
    display: block;
  }

  /* Make Leaflet background match the soft sage green in Image 1 */
  #inline-map-container.leaflet-container {
    background-color: #ebf2ed !important;
  }

  /* Sidebar Scrollbar */
  #location-new .overflow-y-auto::-webkit-scrollbar { width: 6px; }
  #location-new .overflow-y-auto::-webkit-scrollbar-track { background: transparent; }
  #location-new .overflow-y-auto::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }
  #location-new .overflow-y-auto::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
  
  /* Leaflet tweaks */
  .leaflet-popup-content-wrapper { border-radius: 8px; box-shadow: 0 4px 15px rgba(0,0,0,0.12); }
  .leaflet-popup-content h3 { font-weight: 700; font-size: 0.95rem; color: #166534; margin: 0 0 2px 0; }
  .leaflet-popup-content p { margin: 0; color: #4b5563; font-size: 0.78rem; }

  /* Google Maps Animated Dash Flow */
  @keyframes routeDashFlow {
    from { stroke-dashoffset: 24; }
    to { stroke-dashoffset: 0; }
  }
  .leaflet-interactive.route-flow-line {
    animation: routeDashFlow 1.2s linear infinite;
  }

  /* Pulse Beacon for "You Are Here" Start Point */
  .you-are-here-marker {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 32px;
  }
  .you-are-here-dot {
    width: 14px;
    height: 14px;
    background-color: #2563eb;
    border: 2.5px solid #ffffff;
    border-radius: 50%;
    box-shadow: 0 2px 6px rgba(0, 0, 0, 0.4);
    z-index: 2;
  }
  .you-are-here-pulse {
    position: absolute;
    width: 32px;
    height: 32px;
    border-radius: 50%;
    background-color: rgba(37, 99, 235, 0.45);
    animation: beaconPulse 2s ease-out infinite;
    z-index: 1;
    pointer-events: none;
  }
  @keyframes beaconPulse {
    0% { transform: scale(0.4); opacity: 1; }
    70% { transform: scale(1.35); opacity: 0; }
    100% { transform: scale(1.35); opacity: 0; }
  }

  /* Destination Teardrop Pin */
  .dest-pin-marker {
    display: flex;
    flex-direction: column;
    align-items: center;
    animation: pinDrop 0.35s cubic-bezier(0.34, 1.56, 0.64, 1) both;
  }
  @keyframes pinDrop {
    0% { transform: translateY(-14px) scale(0.7); opacity: 0; }
    100% { transform: translateY(0) scale(1); opacity: 1; }
  }

  /* Active Sidebar Item */
  .active-dir-item {
    background-color: #f0fdf4 !important;
    border-left-color: #16a34a !important;
  }

  @media (max-width: 900px) {
    .sitemap-section-inline {
      height: auto;
      min-height: auto;
      padding: 2.5rem 1.25rem 3.5rem;
    }
    .sitemap-container-inline {
      max-height: none;
    }
    .sitemap-grid-inline {
      grid-template-columns: 1fr;
      gap: 2rem;
    }
    .sitemap-left-col-inline {
      height: 360px;
    }
    .sitemap-card-frame-inline {
      height: 480px;
    }
  }
</style>

<script>
  document.addEventListener('DOMContentLoaded', () => {
    const initialModalBackdrop = document.getElementById('sitemap-modal-backdrop');
    if (initialModalBackdrop && initialModalBackdrop.parentElement !== document.body) {
      document.body.appendChild(initialModalBackdrop);
    }

    ensureLeafletLoaded();

    function ensureLeafletLoaded() {
        const checkLeaflet = setInterval(() => {
          if (window.L) {
            clearInterval(checkLeaflet);
            initInlineMap();
          }
        }, 100);
    }

    function initInlineMap() {
      const imageBounds = [[0, 0], [1000, 700]];
      const paddedMaxBounds = [[-250, -250], [1250, 950]];
      
      const map = L.map('inline-map-container', {
          crs: L.CRS.Simple,
          attributionControl: false,
          zoomControl: false,
          scrollWheelZoom: true,
          zoomSnap: 0.05,
          zoomDelta: 0.25,
          minZoom: -2.5,
          maxBounds: paddedMaxBounds,
          maxBoundsViscosity: 0.9,
          maxZoom: 3
      });

      L.control.zoom({ position: 'bottomright' }).addTo(map);

      const mapImage = L.imageOverlay('/sdn/public/assets/MMWGH-site-map-clean.png?v=<?= @filemtime(__DIR__ . '/public/assets/MMWGH-site-map-clean.png') ?: '1' ?>', imageBounds).addTo(map);
      
      mapImage.on('error', function() {
          console.warn("MMWGH-site-map-clean.png not found, falling back to MMWGH-site-map.png.");
          L.imageOverlay('/sdn/public/assets/MMWGH-site-map.png', imageBounds).addTo(map);
      });

      function getBaseFitZoom() {
          return map.getBoundsZoom(imageBounds, false, L.point(16, 16));
      }

      function isZoomedIn() {
          return map.getZoom() > getBaseFitZoom() + 0.05;
      }

      function fitWholeSiteMap(animate = false) {
          map.invalidateSize();
          map.setMinZoom(-2.5);
          map.fitBounds(imageBounds, { padding: [8, 8], animate: animate });
          map.setMinZoom(getBaseFitZoom() - 0.15);
      }

      // Fit the entire site map inside the box on load, resize, and when scrolled into view
      fitWholeSiteMap(false);
      setTimeout(() => {
          if (!isZoomedIn()) {
              fitWholeSiteMap(false);
          }
      }, 150);
      setTimeout(() => {
          if (!isZoomedIn()) {
              fitWholeSiteMap(false);
          }
      }, 500);
      window.addEventListener('resize', () => {
          if (isZoomedIn()) {
              map.invalidateSize({ pan: false });
          } else {
              fitWholeSiteMap(false);
          }
      });

      const locSection = document.getElementById('location-new');
      if (locSection && 'IntersectionObserver' in window) {
          const io = new IntersectionObserver((entries) => {
              entries.forEach(entry => {
                  if (entry.isIntersecting && !activeDestinationId && !isZoomedIn()) {
                      setTimeout(() => {
                          if (!isZoomedIn()) fitWholeSiteMap(false);
                      }, 50);
                  }
              });
          }, { threshold: 0.2 });
          io.observe(locSection);
      }

      let markers = [];
      let locationsData = [];
      let currentFilter = 'ALL';
      let activeDestinationId = null;
      let currentStartPointKey = 'you_are_here';
      let currentRouteLayers = [];
      let currentStartMarker = null;
      let currentDestMarker = null;
      const mostVisitedIds = [16, 24, 37, 5, 1, 14, 25]; // Hardcoded top visited IDs

      // --- HOSPITAL WALKWAY NAVIGATION GRAPH (STRICTLY ON OUTDOOR PATHWAYS & ROADS) ---
      const nodes = {
          // Entrance / South Main Road (strictly on road)
          'gate':           { y: 102, x: 205 },
          'road_entry':     { y: 155, x: 205 },
          'canteen_spur':   { y: 160, x: 220 },
          'main_road_east': { y: 140, x: 370 },
          'main_road_west': { y: 155, x: 155 },

          // South Plaza / You Are Here Hub
          'plaza_south':    { y: 240, x: 205 },
          'plaza_east':     { y: 240, x: 280 },
          'you_are_here':   { y: 320, x: 200 },
          'yah_east':       { y: 320, x: 240 },
          'yah_west':       { y: 320, x: 140 },

          // Central Walkway Promenade (Bypasses Bldg 40, Bldg 3, Bldg 4, Bldg 5, Bldg 32, Bldg 6)
          'corridor_s1':    { y: 380, x: 240 }, // east of Bldg 40, west of Bldg 3/4
          'corridor_s2':    { y: 450, x: 250 }, // south of Covered Court 32, west of Bldg 5
          'corridor_cross': { y: 495, x: 275 }, // south of Covered Court, open breezeway junction
          'corridor_mid':   { y: 570, x: 275 }, // between Covered Court 32 and CCU 6
          'corridor_ot':    { y: 660, x: 275 }, // between OT 34 and CCU 6
          'corridor_n1':    { y: 735, x: 275 }, // north of CCU 6 and OT 34

          // East Breezeway (between Bldg 5 and Bldg 6, connecting to East Road)
          'breeze_mid':     { y: 495, x: 375 }, // open outdoor area between Bldg 5, 24 and 6
          'breeze_east':    { y: 495, x: 475 }, // connects to east road

          // West Road System (along western boundary past 28, 29-A, 30, 41, 31, 36, 35)
          'west_opu':       { y: 235, x: 155 }, // near OPU 28
          'west_1':         { y: 320, x: 140 }, // junction near You Are Here
          'west_2':         { y: 422, x: 140 }, // near Lazareto 30 / Malasakit 41
          'west_3':         { y: 476, x: 140 }, // near Chapel 31
          'west_cross':     { y: 495, x: 155 }, // crossway to central corridor
          'west_4':         { y: 580, x: 155 }, // between Bldg 36 and Covered Court 32
          'west_5':         { y: 660, x: 155 }, // west of OT 34
          'west_6':         { y: 702, x: 175 }, // east of Isolation 33 / Male Dorm 35
          'west_7':         { y: 735, x: 175 }, // east of Male Dorm 35
          'west_north':     { y: 830, x: 180 }, // east of Power House 17
          'west_top':       { y: 900, x: 180 }, // approaches Linen & Laundry 15

          // East Road System (past General Hospital 16, Lab 18, NDU 19, MMU 21, HOPS 24, COA 25, Dorm 26)
          'east_entry':     { y: 200, x: 425 }, // entrance to General Hospital / Radiology
          'east_1':         { y: 240, x: 445 }, // between Radiology 2 and Gen Hospital 16
          'east_2':         { y: 280, x: 475 }, // in front of Lab 18
          'east_3':         { y: 335, x: 460 }, // in front of NDU 19 / Dorm 20
          'east_4':         { y: 375, x: 460 }, // in front of MMU 21
          'east_5':         { y: 415, x: 455 }, // in front of Warehouse 22 / MRF 23
          'east_6':         { y: 450, x: 455 }, // in front of HOPS 24 / COA 25
          'east_crossway':  { y: 535, x: 475 }, // in front of Male Dorm 26
          'east_stp':       { y: 585, x: 475 }, // STP 27
          'east_pav_entry': { y: 620, x: 475 }, // entrance to Male Ward 7
          'east_pav_mid':   { y: 685, x: 475 }, // near Obs Unit 9 / Nurse Station 8
          'east_pav_upper': { y: 735, x: 475 }, // near Female Ward 10
          'east_pav_top':   { y: 780, x: 475 }, // near Old Infirmary 12

          // Northern Campus Loop & Facilities (Bldgs 11, 13, 14, 38, 15)
          'north_junc_1':   { y: 765, x: 260 }, // north junction connecting central, west and pavilions
          'north_junc_2':   { y: 815, x: 260 }, // past Old CCU 11 & Cadaver 13
          'north_tb_dots':  { y: 870, x: 235 }, // in front of TB-Dots 14
          'north_waste':    { y: 910, x: 255 }, // road in front of Waste Autoclave 38
          'north_top_road': { y: 930, x: 255 }, // road above Bldg 38
          'north_end':      { y: 952, x: 215 }  // Linen and Laundry 15
      };

      // Building closest walkway connection mapping
      const bldgAttach = {
          1:  'gate',           // Guard House Gate 2
          2:  'east_1',         // Radiology Complex
          3:  'yah_east',       // EFMU Building
          4:  'corridor_s1',    // HIMU
          5:  'corridor_s2',    // Finance Management
          6:  'corridor_mid',   // Custodial Care Unit (west main entrance on promenade)
          7:  'east_pav_entry', // Male Ward Pavilion
          8:  'east_pav_mid',   // Nurse Station
          9:  'east_pav_mid',   // Observation Unit
          10: 'east_pav_upper', // Female Ward Pavilion
          11: 'north_junc_1',   // Old CCU
          12: 'east_pav_top',   // Old Infirmary Unit
          13: 'north_junc_2',   // Cadaver Holding Area
          14: 'north_tb_dots',  // TB-Dots
          15: 'north_end',      // Linen and Laundry
          16: 'east_entry',     // General Hospital
          17: 'west_north',     // Power House
          18: 'east_2',         // Laboratory Complex
          19: 'east_3',         // Nutrition and Dietetics (NDU)
          20: 'east_3',         // Staff Dormitory
          21: 'east_4',         // Procurement and Materials (MMU)
          22: 'east_5',         // Warehouse
          23: 'east_5',         // Material Recovery Facility
          24: 'breeze_mid',     // HOPS
          25: 'east_6',         // COA Building
          26: 'east_crossway',  // Male Dorm
          27: 'east_stp',       // Sewerage Treatment Plant
          28: 'west_opu',       // OPU Building
          30: 'west_2',         // Lazareto Treatment Hub
          31: 'west_3',         // Chapel
          32: 'corridor_mid',   // Covered Court
          33: 'west_6',         // Isolation Building-1
          34: 'corridor_ot',    // Occupational Therapy Building
          35: 'west_7',         // Male Dorm A&B
          36: 'west_4',         // Isolation Building-2 (Bayanihan Bldg)
          37: 'canteen_spur',   // Canteen (PACD)
          38: 'north_waste',    // Integrated Medical Waste Autoclave Machine House
          39: 'corridor_ot',    // Nurse Station (Male Ward)
          40: 'corridor_s1',    // Medical Ward
          41: 'west_2'          // Malasakit Center Building
      };

      const edges = [
          // South / Entrance
          ['gate', 'road_entry'],
          ['road_entry', 'main_road_east'],
          ['road_entry', 'main_road_west'],
          ['road_entry', 'plaza_south'],
          ['road_entry', 'canteen_spur'],

          // South Plaza & Connections
          ['plaza_south', 'road_entry'],
          ['plaza_south', 'you_are_here'],
          ['plaza_south', 'yah_east'],

          // Main Road East & East Entry
          ['main_road_east', 'east_entry'],
          ['east_entry', 'east_1'],
          ['east_1', 'east_2'],
          ['east_2', 'east_3'],
          ['east_3', 'east_4'],
          ['east_4', 'east_5'],
          ['east_5', 'east_6'],
          ['east_6', 'breeze_east'],
          ['breeze_east', 'east_crossway'],
          ['east_crossway', 'east_stp'],
          ['east_crossway', 'east_pav_entry'],
          ['east_pav_entry', 'east_pav_mid'],
          ['east_pav_mid', 'east_pav_upper'],
          ['east_pav_upper', 'east_pav_top'],

          // Breezeway between Central and East Road
          ['breeze_east', 'breeze_mid'],
          ['breeze_mid', 'corridor_cross'],

          // West Road
          ['main_road_west', 'west_opu'],
          ['west_opu', 'west_1'],
          ['west_1', 'west_2'],
          ['west_2', 'west_3'],
          ['west_3', 'west_cross'],
          ['west_cross', 'west_4'],
          ['west_4', 'west_5'],
          ['west_5', 'west_6'],
          ['west_6', 'west_7'],
          ['west_7', 'west_north'],
          ['west_north', 'west_top'],
          ['west_top', 'north_end'],

          // West Road <-> Central Connections
          ['west_1', 'you_are_here'],
          ['west_cross', 'corridor_s2'],
          ['west_7', 'corridor_n1'],

          // South Plaza <-> You Are Here <-> Central Corridor
          ['you_are_here', 'yah_east'],
          ['yah_east', 'corridor_s1'],
          ['corridor_s1', 'corridor_s2'],
          ['corridor_s2', 'corridor_cross'],
          ['corridor_cross', 'corridor_mid'],
          ['corridor_mid', 'corridor_ot'],
          ['corridor_ot', 'corridor_n1'],

          // North Campus Network
          ['corridor_n1', 'north_junc_1'],
          ['north_junc_1', 'north_junc_2'],
          ['north_junc_2', 'north_tb_dots'],
          ['north_tb_dots', 'north_waste'],
          ['north_waste', 'north_top_road'],
          ['north_top_road', 'north_end']
      ];

      // Build graph adjacency list
      const adj = {};
      Object.keys(nodes).forEach(k => adj[k] = []);
      edges.forEach(([u, v]) => {
          const p1 = nodes[u];
          const p2 = nodes[v];
          const weight = Math.hypot(p1.x - p2.x, p1.y - p2.y);
          adj[u].push({ node: v, weight });
          adj[v].push({ node: u, weight });
      });

      // Dijkstra shortest path
      function dijkstra(start, target) {
          const dist = {};
          const prev = {};
          const q = new Set(Object.keys(nodes));
          Object.keys(nodes).forEach(k => dist[k] = Infinity);
          dist[start] = 0;

          while (q.size > 0) {
              let minNode = null;
              let minDist = Infinity;
              q.forEach(n => {
                  if (dist[n] < minDist) {
                      minDist = dist[n];
                      minNode = n;
                  }
              });
              if (!minNode || minNode === target) break;
              q.delete(minNode);

              adj[minNode].forEach(neighbor => {
                  if (!q.has(neighbor.node)) return;
                  const alt = dist[minNode] + neighbor.weight;
                  if (alt < dist[neighbor.node]) {
                      dist[neighbor.node] = alt;
                      prev[neighbor.node] = minNode;
                  }
              });
          }

          const path = [];
          let curr = target;
          while (curr) {
              path.unshift(curr);
              curr = prev[curr];
          }
          return path;
      }

      // --- CLEAR PREVIOUS ROUTE LAYERS ---
      function clearRouteLayers() {
          currentRouteLayers.forEach(l => map.removeLayer(l));
          currentRouteLayers = [];
          if (currentStartMarker) {
              map.removeLayer(currentStartMarker);
              currentStartMarker = null;
          }
          if (currentDestMarker) {
              map.removeLayer(currentDestMarker);
              currentDestMarker = null;
          }
      }

      // --- DRAW GOOGLE MAPS STYLE DIRECTIONAL ROUTE ---
      function drawRouteTo(loc) {
          if (!loc) return;
          activeDestinationId = loc.id;
          clearRouteLayers();

          const startKey = currentStartPointKey;
          const targetNode = bldgAttach[loc.id] || 'corridor_cross';
          const pathKeys = dijkstra(startKey, targetNode);

          const latLngs = [];
          pathKeys.forEach(k => {
              latLngs.push([nodes[k].y, nodes[k].x]);
          });
          // Connect to the exact building location
          latLngs.push([loc.y_coordinate, loc.x_coordinate]);

          // Calculate estimated distance and walking time
          let totalUnits = 0;
          for (let i = 0; i < latLngs.length - 1; i++) {
              totalUnits += Math.hypot(latLngs[i+1][1] - latLngs[i][1], latLngs[i+1][0] - latLngs[i][0]);
          }
          const meters = Math.round(totalUnits * 0.65);
          const minutes = Math.max(1, Math.round(meters / 65));

          // 1. Shadow / Outer Border
          const routeShadow = L.polyline(latLngs, {
              color: '#1e3a8a',
              weight: 8,
              opacity: 0.35,
              lineCap: 'round',
              lineJoin: 'round'
          }).addTo(map);

          // 2. Primary Google Maps Blue Route Line
          const routeMain = L.polyline(latLngs, {
              color: '#2563eb',
              weight: 5,
              opacity: 0.95,
              lineCap: 'round',
              lineJoin: 'round'
          }).addTo(map);

          // 3. Animated Forward-Flowing Dashes
          const routeFlow = L.polyline(latLngs, {
              color: '#dbeafe',
              weight: 2.2,
              opacity: 0.95,
              dashArray: '6, 12',
              className: 'route-flow-line'
          }).addTo(map);

          currentRouteLayers = [routeShadow, routeMain, routeFlow];

          // 4. Start Marker ("You Are Here" pulsing beacon)
          const startPos = nodes[startKey];
          currentStartMarker = L.marker([startPos.y, startPos.x], {
              icon: L.divIcon({
                  className: 'custom-start-marker',
                  html: `
                    <div class="you-are-here-marker" title="Starting point: ${startKey === 'gate' ? 'Gate 2 Entrance' : 'You Are Here'}">
                      <div class="you-are-here-pulse"></div>
                      <div class="you-are-here-dot"></div>
                    </div>
                  `,
                  iconSize: [32, 32],
                  iconAnchor: [16, 16]
              }),
              zIndexOffset: 1000
          }).addTo(map);

          // 5. Destination Pin
          const pinLabel = `${loc.id > 99 ? '' : loc.id + ' - '}${loc.name.length > 22 ? loc.name.substring(0, 20) + '...' : loc.name}`;
          currentDestMarker = L.marker([loc.y_coordinate, loc.x_coordinate], {
              icon: L.divIcon({
                  className: 'custom-dest-pin',
                  html: `
                    <div class="dest-pin-marker">
                      <div style="background:#15803d; color:#ffffff; font-size:11px; font-weight:700; padding:3px 8px; border-radius:6px; white-space:nowrap; border:1.5px solid #ffffff; display:flex; align-items:center;">
                        <span>${escapeHtml(pinLabel)}</span>
                      </div>
                      <div style="width:0; height:0; border-left:5px solid transparent; border-right:5px solid transparent; border-top:6px solid #15803d; margin-top:-1px;"></div>
                    </div>
                  `,
                  iconSize: [148, 34],
                  iconAnchor: [74, 34]
              }),
              zIndexOffset: 1100
          }).addTo(map);

          // 6. Update Upper-Right Floating Route Info Panel
          const hud = document.getElementById('map-nav-hud');
          const reopenBtn = document.getElementById('btn-reopen-route');
          const reopenLabel = document.getElementById('reopen-route-label');
          const destTitle = `${loc.id > 99 ? '' : loc.id + ' - '}${loc.name}`;
          document.getElementById('nav-destination-title').textContent = destTitle;
          document.getElementById('nav-dist').textContent = `${meters} meters`;
          document.getElementById('nav-time').textContent = `${minutes} ${minutes === 1 ? 'min' : 'mins'} walk`;
          if (reopenLabel) reopenLabel.textContent = `${destTitle} · ${minutes} ${minutes === 1 ? 'min' : 'mins'}`;
          if (reopenBtn) reopenBtn.style.display = 'none';
          hud.style.display = 'block';

          // 7. Highlight in Sidebars (inline + modal directory)
          highlightSidebarItem(loc.id);

          // 8. Preserve current zoom when zoomed in and pan smoothly to center the clicked building; otherwise keep full map view
          if (isZoomedIn()) {
              map.panTo([loc.y_coordinate, loc.x_coordinate], {
                  animate: true,
                  duration: 0.45,
                  easeLinearity: 0.25
              });
          } else {
              fitWholeSiteMap(true);
          }
      }

      function clearRoute() {
          clearRouteLayers();
          activeDestinationId = null;
          document.getElementById('map-nav-hud').style.display = 'none';
          const reopenBtn = document.getElementById('btn-reopen-route');
          if (reopenBtn) reopenBtn.style.display = 'none';
          document.querySelectorAll('#inline-directory-list li').forEach(el => {
              el.classList.remove('active-dir-item');
          });
          document.querySelectorAll('#modal-directory-list .sitemap-modal-dir-item-btn').forEach(el => {
              el.classList.remove('is-active');
              el.setAttribute('aria-pressed', 'false');
          });
          fitWholeSiteMap(true);
      }

      function highlightSidebarItem(id) {
          document.querySelectorAll('#inline-directory-list li').forEach(el => {
              const match = parseInt(el.dataset.locId, 10) === id;
              el.classList.toggle('active-dir-item', match);
              if (match && !isSitemapModalOpen) {
                  el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
              }
          });
          document.querySelectorAll('#modal-directory-list .sitemap-modal-dir-item-btn').forEach(el => {
              const match = parseInt(el.dataset.locId, 10) === id;
              el.classList.toggle('is-active', match);
              el.setAttribute('aria-pressed', match ? 'true' : 'false');
              if (match && isSitemapModalOpen) {
                  el.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'nearest' });
              }
          });
      }

      // HUD Button Events: X hides the route card while retaining the drawn walking route on the map
      document.getElementById('btn-clear-route').addEventListener('click', (e) => {
          e.stopPropagation();
          document.getElementById('map-nav-hud').style.display = 'none';
          const reopenBtn = document.getElementById('btn-reopen-route');
          if (reopenBtn && activeDestinationId) reopenBtn.style.display = 'inline-flex';
      });
      document.getElementById('btn-reopen-route')?.addEventListener('click', (e) => {
          e.stopPropagation();
          const reopenBtn = document.getElementById('btn-reopen-route');
          if (reopenBtn) reopenBtn.style.display = 'none';
          if (activeDestinationId) {
              document.getElementById('map-nav-hud').style.display = 'block';
          }
      });
      document.getElementById('btn-fit-route').addEventListener('click', () => {
          if (currentRouteLayers.length > 1) {
              map.fitBounds(currentRouteLayers[1].getBounds(), { padding: [60, 60], maxZoom: 0.65, animate: true, duration: 0.6 });
          }
      });
      document.getElementById('select-route-start').addEventListener('change', (e) => {
          currentStartPointKey = e.target.value;
          if (activeDestinationId) {
              const loc = locationsData.find(l => l.id === activeDestinationId);
              if (loc) drawRouteTo(loc);
          }
      });

      // --- FETCH LOCATIONS ---
      async function fetchLocations() {
          try {
              const response = await fetch('/sdn/api/locations.php');
              const json = await response.json();
              if (json.success && json.data) {
                  locationsData = json.data;
                  renderSidebar(locationsData);
                  renderModalDirectory(locationsData);
                  plotMarkers(locationsData);
              }
          } catch (error) {
              console.error("Map data error:", error);
          }
      }

      function plotMarkers(data) {
          markers.forEach(m => map.removeLayer(m.marker));
          markers = [];
          data.forEach(loc => {
              const latLng = [loc.y_coordinate, loc.x_coordinate];
              const customIcon = L.divIcon({
                  className: 'custom-number-marker',
                  html: `<div style="background-color: transparent; width: 28px; height: 28px; border-radius: 50%; cursor: pointer;" title="${loc.name} (Click for directions)"></div>`,
                  iconSize: [28, 28],
                  iconAnchor: [14, 14]
              });

              const marker = L.marker(latLng, { icon: customIcon, draggable: false }).addTo(map);
              
              marker.on('click', () => {
                  drawRouteTo(loc);
              });

              markers.push({ id: loc.id, marker: marker, latLng: latLng });
          });
      }

      function escapeHtml(value) {
          return String(value ?? '').replace(/[&<>"']/g, (ch) => ({
              '&': '&amp;',
              '<': '&lt;',
              '>': '&gt;',
              '"': '&quot;',
              "'": '&#39;'
          }[ch]));
      }

      function renderSidebar(data) {
          const listEl = document.getElementById('inline-directory-list');
          if (!listEl) return;
          listEl.innerHTML = '';

          if (data.length === 0) {
              listEl.innerHTML = '<li class="p-4 text-center text-sm text-gray-400">No locations found.</li>';
              return;
          }
          
          data.forEach(loc => {
              const li = document.createElement('li');
              li.dataset.locId = loc.id;
              li.className = 'p-3 hover:bg-green-50 cursor-pointer transition-colors border-l-4 border-transparent hover:border-green-600 flex items-center justify-between gap-2';
              if (activeDestinationId === loc.id) {
                  li.classList.add('active-dir-item');
              }
              const idLabel = loc.id > 99 ? '•' : loc.id;
              const safeName = escapeHtml(loc.name);
              li.innerHTML = `
                  <div class="flex items-center gap-2.5 overflow-hidden">
                      <div class="bg-gray-100 text-green-800 font-bold rounded-full w-7 h-7 flex items-center justify-center shrink-0 text-xs shadow-sm">${idLabel}</div>
                      <div class="truncate">
                          <h4 class="font-bold text-gray-800 text-[13px] leading-tight truncate">${safeName}</h4>
                          <span class="text-[11px] text-gray-400">Click for directions</span>
                      </div>
                  </div>
                  <div class="text-blue-600 text-xs shrink-0 flex items-center gap-0.5 font-semibold opacity-70 hover:opacity-100">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                  </div>`;
              li.addEventListener('click', () => {
                  drawRouteTo(loc);
              });
              listEl.appendChild(li);
          });
      }

      function renderModalDirectory(data) {
          const listEl = document.getElementById('modal-directory-list');
          const countEl = document.getElementById('modal-dir-count');
          if (!listEl) return;
          listEl.innerHTML = '';
          if (countEl) countEl.textContent = String(data.length);

          if (data.length === 0) {
              listEl.innerHTML = '<li class="px-3 py-4 text-center text-xs text-slate-400">No buildings found.</li>';
              return;
          }

          data.forEach(loc => {
              const li = document.createElement('li');
              const btn = document.createElement('button');
              btn.type = 'button';
              btn.dataset.locId = loc.id;
              btn.className = 'sitemap-modal-dir-item-btn';
              const isActive = activeDestinationId === loc.id;
              if (isActive) btn.classList.add('is-active');
              btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');

              const idLabel = loc.id > 99 ? '•' : String(loc.id);
              const safeName = escapeHtml(loc.name);
              btn.innerHTML = `
                  <span class="sitemap-modal-dir-num">${idLabel}</span>
                  <span class="truncate">${safeName}</span>
              `;
              btn.addEventListener('click', (e) => {
                  e.stopPropagation();
                  drawRouteTo(loc);
              });
              li.appendChild(btn);
              listEl.appendChild(li);
          });
      }

      document.getElementById('modal-dir-search')?.addEventListener('input', (e) => {
          const q = (e.target.value || '').toLowerCase().trim();
          const filtered = locationsData.filter(loc =>
              String(loc.id).includes(q)
              || loc.name.toLowerCase().includes(q)
              || (loc.description && loc.description.toLowerCase().includes(q))
          );
          renderModalDirectory(filtered);
      });

      function applyDirectoryFilter(term) {
          const query = (term || '').toLowerCase();
          let filtered = locationsData.filter(loc =>
              loc.name.toLowerCase().includes(query) || (loc.description && loc.description.toLowerCase().includes(query))
          );
          if (currentFilter === 'VISITED') {
              filtered = filtered.filter(loc => mostVisitedIds.includes(loc.id));
          }
          renderSidebar(filtered);
      }

      function paintFilterPills() {
          const allActive = currentFilter !== 'VISITED';
          const allBtn = document.getElementById('btn-show-all');
          const visitedBtn = document.getElementById('btn-show-visited');
          if (allBtn) allBtn.className = 'sitemap-pill-btn ' + (allActive ? 'sitemap-pill-active' : 'sitemap-pill-inactive');
          if (visitedBtn) visitedBtn.className = 'sitemap-pill-btn ' + (!allActive ? 'sitemap-pill-active' : 'sitemap-pill-inactive');
      }

      function setDirectoryFilter(mode) {
          currentFilter = mode;
          paintFilterPills();
          const inlineSearch = document.getElementById('inline-search');
          applyDirectoryFilter(inlineSearch ? inlineSearch.value : '');
      }

      document.getElementById('inline-search').addEventListener('input', (e) => {
          applyDirectoryFilter(e.target.value);
      });

      document.getElementById('btn-show-all').addEventListener('click', () => setDirectoryFilter('ALL'));
      document.getElementById('btn-show-visited').addEventListener('click', () => setDirectoryFilter('VISITED'));

      // --- CLICKABLE MAP POP-UP MODAL (Mounted directly under document.body above Navbar) ---
      let isSitemapModalOpen = false;
      let prevBodyOverflow = '';
      const rightCol = document.getElementById('sitemap-right-col');
      const cardFrame = document.getElementById('sitemap-card-frame');
      const modalBackdrop = document.getElementById('sitemap-modal-backdrop');
      const modalHolder = document.getElementById('sitemap-modal-holder');
      const closeModalBtn = document.getElementById('btn-close-sitemap-modal');

      function preventPageScrollOnSitemapModal(e) {
          if (!isSitemapModalOpen) return;
          // Allow map zoom/pan and modal directory scrolling; block background page scroll
          if (e.target && e.target.closest && e.target.closest('#inline-map-container, #modal-directory-sidebar')) {
              return;
          }
          e.preventDefault();
      }

      function openSitemapModal() {
          if (isSitemapModalOpen) return;
          isSitemapModalOpen = true;
          if (modalBackdrop.parentElement !== document.body) {
              document.body.appendChild(modalBackdrop);
          }
          modalHolder.appendChild(cardFrame);
          cardFrame.removeAttribute('title');
          prevBodyOverflow = document.body.style.overflow;
          document.body.style.overflow = 'hidden';
          modalBackdrop.classList.add('open');
          modalBackdrop.setAttribute('aria-hidden', 'false');
          document.body.classList.add('sitemap-modal-lock');
          window.addEventListener('wheel', preventPageScrollOnSitemapModal, { passive: false });
          window.addEventListener('touchmove', preventPageScrollOnSitemapModal, { passive: false });
          setTimeout(() => {
              fitWholeSiteMap(false);
          }, 60);
          setTimeout(() => {
              if (!isZoomedIn()) {
                  fitWholeSiteMap(false);
              }
          }, 320);
      }

      function closeSitemapModal(e) {
          if (e) e.stopPropagation();
          if (!isSitemapModalOpen) return;
          isSitemapModalOpen = false;
          modalBackdrop.classList.remove('open');
          modalBackdrop.setAttribute('aria-hidden', 'true');
          rightCol.appendChild(cardFrame);
          cardFrame.setAttribute('title', 'Click to expand map');
          document.body.classList.remove('sitemap-modal-lock');
          document.body.style.overflow = prevBodyOverflow;
          window.removeEventListener('wheel', preventPageScrollOnSitemapModal);
          window.removeEventListener('touchmove', preventPageScrollOnSitemapModal);
          setTimeout(() => {
              fitWholeSiteMap(false);
          }, 60);
      }

      cardFrame.addEventListener('click', (e) => {
          if (isSitemapModalOpen) return;
          // Don't trigger modal open if clicking HUD clear/fit buttons, zoom controls, directory, or pins while zoomed in
          if (e.target && e.target.closest && e.target.closest('#map-nav-hud, #btn-reopen-route, #modal-directory-sidebar, .leaflet-control-zoom, #btn-close-sitemap-modal')) {
              return;
          }
          if (isZoomedIn() && e.target && e.target.closest && e.target.closest('.custom-number-marker')) {
              return;
          }
          openSitemapModal();
      });

      closeModalBtn.addEventListener('click', closeSitemapModal);

      modalBackdrop.addEventListener('click', (e) => {
          if (!isSitemapModalOpen) return;
          if (e.target === modalBackdrop) closeSitemapModal(e);
      });

      document.addEventListener('keydown', (e) => {
          if (!isSitemapModalOpen) return;
          if (e.key === 'Escape') {
              closeSitemapModal(e);
              return;
          }
          if (e.target && e.target.closest && e.target.closest('#map-nav-hud, #modal-directory-sidebar')) return;
          if (['ArrowUp', 'ArrowDown', 'PageUp', 'PageDown', 'Home', 'End', ' '].includes(e.key)) {
              e.preventDefault();
          }
      });

      fetchLocations();
    }
  });
</script>
