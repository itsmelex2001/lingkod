(function () {
  if (window.openAvatarCropModal) return;

  const STYLE_ID = 'lingkod-avatar-cropper-style';
  const CROP_DIAMETER = 240;
  const STAGE_SIZE = 280;

  function clamp(val, min, max) {
    return Math.min(max, Math.max(min, val));
  }

  function computeCropMetrics(imgW, imgH, zoom, offsetX, offsetY, cropDiameter) {
    const d = cropDiameter || CROP_DIAMETER;
    const minScale = d / Math.min(imgW, imgH);
    const scale = minScale * clamp(Number(zoom) || 1, 1, 3);
    const maxOffsetX = Math.max(0, (imgW * scale - d) / 2);
    const maxOffsetY = Math.max(0, (imgH * scale - d) / 2);
    const clampedX = clamp(Number(offsetX) || 0, -maxOffsetX, maxOffsetX);
    const clampedY = clamp(Number(offsetY) || 0, -maxOffsetY, maxOffsetY);
    const srcSize = d / scale;
    const srcX = clamp((imgW / 2) - ((d / 2) + clampedX) / scale, 0, Math.max(0, imgW - srcSize));
    const srcY = clamp((imgH / 2) - ((d / 2) + clampedY) / scale, 0, Math.max(0, imgH - srcSize));
    return { scale, minScale, maxOffsetX, maxOffsetY, offsetX: clampedX, offsetY: clampedY, srcX, srcY, srcSize };
  }

  function ensureStyles() {
    if (document.getElementById(STYLE_ID)) return;
    const style = document.createElement('style');
    style.id = STYLE_ID;
    style.textContent = `
      .avcrop-backdrop {
        position: fixed;
        inset: 0;
        z-index: 9999;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 16px;
        background: rgba(15, 23, 42, 0.72);
        backdrop-filter: blur(8px);
      }
      .avcrop-dialog {
        width: min(420px, 100%);
        background: #ffffff;
        border-radius: 18px;
        border: 1px solid rgba(15, 23, 42, 0.08);
        box-shadow: 0 25px 50px -12px rgba(15, 23, 42, 0.38);
        overflow: hidden;
        font-family: 'Inter', system-ui, -apple-system, sans-serif;
        animation: avcropIn 0.18s cubic-bezier(0.16, 1, 0.3, 1);
      }
      @keyframes avcropIn {
        from { opacity: 0; transform: translateY(8px) scale(0.97); }
        to { opacity: 1; transform: translateY(0) scale(1); }
      }
      .avcrop-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 14px 18px;
        border-bottom: 1px solid #e2e8f0;
      }
      .avcrop-head h3 {
        margin: 0;
        font-size: 0.98rem;
        font-weight: 700;
        color: #0f172a;
      }
      .avcrop-head p {
        margin: 2px 0 0;
        font-size: 0.76rem;
        color: #64748b;
      }
      .avcrop-close {
        width: 40px;
        height: 40px;
        border: 0;
        border-radius: 10px;
        background: transparent;
        color: #475569;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        flex-shrink: 0;
        transition: background-color 0.15s ease, color 0.15s ease;
      }
      .avcrop-close:hover {
        background: #f1f5f9;
        color: #0f172a;
      }
      .avcrop-close:focus-visible,
      .avcrop-btn:focus-visible,
      .avcrop-zoom-btn:focus-visible,
      .avcrop-slider:focus-visible,
      .avcrop-stage:focus-visible {
        outline: 2px solid #166534;
        outline-offset: 2px;
      }
      .avcrop-stage-wrap {
        padding: 20px 18px 16px;
        background: radial-gradient(circle at 50% 40%, #1e293b 0%, #0f172a 100%);
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 12px;
      }
      .avcrop-stage {
        position: relative;
        width: ${STAGE_SIZE}px;
        height: ${STAGE_SIZE}px;
        max-width: 100%;
        border-radius: 14px;
        overflow: hidden;
        background: #020617;
        cursor: grab;
        touch-action: none;
        user-select: none;
        -webkit-user-select: none;
      }
      .avcrop-stage.is-dragging {
        cursor: grabbing;
      }
      .avcrop-canvas {
        display: block;
        width: 100%;
        height: 100%;
      }
      .avcrop-hint {
        font-size: 0.74rem;
        color: #cbd5e1;
        text-align: center;
      }
      .avcrop-controls {
        padding: 14px 18px 8px;
        display: flex;
        align-items: center;
        gap: 10px;
        background: #ffffff;
      }
      .avcrop-zoom-btn {
        width: 34px;
        height: 34px;
        border-radius: 8px;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #334155;
        font-size: 1rem;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        flex-shrink: 0;
        transition: background-color 0.14s ease, border-color 0.14s ease;
      }
      .avcrop-zoom-btn:hover {
        background: #f8fafc;
        border-color: #94a3b8;
      }
      .avcrop-slider {
        flex: 1;
        accent-color: #166534;
        cursor: pointer;
        height: 6px;
      }
      .avcrop-zoom-val {
        min-width: 40px;
        text-align: right;
        font-size: 0.76rem;
        font-weight: 600;
        color: #475569;
        font-variant-numeric: tabular-nums;
      }
      .avcrop-foot {
        padding: 12px 18px 16px;
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 8px;
        background: #ffffff;
      }
      .avcrop-btn {
        min-height: 40px;
        padding: 0 16px;
        border-radius: 9px;
        font-family: inherit;
        font-size: 0.83rem;
        font-weight: 600;
        cursor: pointer;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #334155;
        transition: background-color 0.15s ease, border-color 0.15s ease;
      }
      .avcrop-btn:hover {
        background: #f8fafc;
      }
      .avcrop-btn.primary {
        background: #166534;
        border-color: #166534;
        color: #ffffff;
      }
      .avcrop-btn.primary:hover {
        background: #14532d;
      }
      .avcrop-btn:disabled {
        opacity: 0.55;
        cursor: wait;
      }
      @media (prefers-reduced-motion: reduce) {
        .avcrop-dialog { animation: none; }
      }
    `;
    document.head.appendChild(style);
  }

  function canvasToJpegBlob(canvas, quality) {
    return new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality));
  }

  function loadImageFromFile(file) {
    return new Promise((resolve, reject) => {
      const url = URL.createObjectURL(file);
      const img = new Image();
      img.onload = () => resolve({ img, url });
      img.onerror = () => {
        URL.revokeObjectURL(url);
        reject(new Error('Could not decode selected image.'));
      };
      img.src = url;
    });
  }

  window.__computeAvatarCropMetrics = computeCropMetrics;

  window.openAvatarCropModal = async function (file, opts) {
    const options = Object.assign({
      outputSize: 512,
      maxBytes: 500 * 1024,
      title: 'Crop Profile Photo'
    }, opts || {});

    ensureStyles();
    const { img, url } = await loadImageFromFile(file);
    const returnFocus = document.activeElement instanceof HTMLElement ? document.activeElement : null;

    return new Promise((resolve) => {
      let zoom = 1;
      let offsetX = 0;
      let offsetY = 0;
      let dragging = false;
      let dragStartX = 0;
      let dragStartY = 0;
      let originX = 0;
      let originY = 0;
      let settled = false;

      const backdrop = document.createElement('div');
      backdrop.className = 'avcrop-backdrop';
      backdrop.setAttribute('role', 'dialog');
      backdrop.setAttribute('aria-modal', 'true');
      backdrop.setAttribute('aria-labelledby', 'avcropTitle');

      backdrop.innerHTML = `
        <div class="avcrop-dialog">
          <div class="avcrop-head">
            <div>
              <h3 id="avcropTitle">${options.title}</h3>
              <p>Position your photo inside the circular frame.</p>
            </div>
            <button type="button" class="avcrop-close" data-avcrop-cancel aria-label="Cancel crop">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
            </button>
          </div>
          <div class="avcrop-stage-wrap">
            <div class="avcrop-stage" tabindex="0" aria-label="Profile photo crop area. Drag or use arrow keys to reposition.">
              <canvas class="avcrop-canvas" width="${STAGE_SIZE * 2}" height="${STAGE_SIZE * 2}"></canvas>
            </div>
            <div class="avcrop-hint">Drag to reposition &middot; Scroll or slide to zoom</div>
          </div>
          <div class="avcrop-controls">
            <button type="button" class="avcrop-zoom-btn" data-avcrop-zoom="-0.15" aria-label="Zoom out">&minus;</button>
            <input type="range" class="avcrop-slider" min="1" max="3" step="0.02" value="1" aria-label="Zoom level" />
            <button type="button" class="avcrop-zoom-btn" data-avcrop-zoom="0.15" aria-label="Zoom in">+</button>
            <span class="avcrop-zoom-val">100%</span>
          </div>
          <div class="avcrop-foot">
            <button type="button" class="avcrop-btn" data-avcrop-cancel>Cancel</button>
            <button type="button" class="avcrop-btn primary" data-avcrop-save>Save Photo</button>
          </div>
        </div>
      `;

      const stage = backdrop.querySelector('.avcrop-stage');
      const canvas = backdrop.querySelector('.avcrop-canvas');
      const ctx = canvas.getContext('2d');
      const slider = backdrop.querySelector('.avcrop-slider');
      const zoomValEl = backdrop.querySelector('.avcrop-zoom-val');
      const saveBtn = backdrop.querySelector('[data-avcrop-save]');

      function draw() {
        const dpr = 2;
        const m = computeCropMetrics(img.naturalWidth, img.naturalHeight, zoom, offsetX, offsetY, CROP_DIAMETER);
        offsetX = m.offsetX;
        offsetY = m.offsetY;

        ctx.save();
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        ctx.clearRect(0, 0, STAGE_SIZE, STAGE_SIZE);
        ctx.fillStyle = '#020617';
        ctx.fillRect(0, 0, STAGE_SIZE, STAGE_SIZE);

        const drawW = img.naturalWidth * m.scale;
        const drawH = img.naturalHeight * m.scale;
        const drawX = (STAGE_SIZE - drawW) / 2 + offsetX;
        const drawY = (STAGE_SIZE - drawH) / 2 + offsetY;
        ctx.drawImage(img, drawX, drawY, drawW, drawH);

        // Darkened circular vignette mask outside crop area
        ctx.fillStyle = 'rgba(2, 6, 23, 0.58)';
        ctx.beginPath();
        ctx.rect(0, 0, STAGE_SIZE, STAGE_SIZE);
        ctx.arc(STAGE_SIZE / 2, STAGE_SIZE / 2, CROP_DIAMETER / 2, 0, Math.PI * 2, true);
        ctx.fill('evenodd');

        // Crisp circular border ring
        ctx.strokeStyle = 'rgba(255, 255, 255, 0.92)';
        ctx.lineWidth = 2;
        ctx.beginPath();
        ctx.arc(STAGE_SIZE / 2, STAGE_SIZE / 2, CROP_DIAMETER / 2, 0, Math.PI * 2);
        ctx.stroke();
        ctx.restore();

        slider.value = String(zoom);
        zoomValEl.textContent = `${Math.round(zoom * 100)}%`;
      }

      function cleanup(result) {
        if (settled) return;
        settled = true;
        document.removeEventListener('keydown', onKeyDown, true);
        backdrop.remove();
        URL.revokeObjectURL(url);
        if (returnFocus && returnFocus.isConnected) {
          returnFocus.focus();
        }
        resolve(result);
      }

      function onKeyDown(ev) {
        if (ev.key === 'Escape') {
          ev.preventDefault();
          ev.stopPropagation();
          cleanup(null);
          return;
        }
        if (document.activeElement === stage) {
          const step = 10;
          if (ev.key === 'ArrowLeft') { ev.preventDefault(); offsetX -= step; draw(); }
          else if (ev.key === 'ArrowRight') { ev.preventDefault(); offsetX += step; draw(); }
          else if (ev.key === 'ArrowUp') { ev.preventDefault(); offsetY -= step; draw(); }
          else if (ev.key === 'ArrowDown') { ev.preventDefault(); offsetY += step; draw(); }
        }
      }

      stage.addEventListener('pointerdown', (ev) => {
        dragging = true;
        dragStartX = ev.clientX;
        dragStartY = ev.clientY;
        originX = offsetX;
        originY = offsetY;
        stage.classList.add('is-dragging');
        if (typeof stage.setPointerCapture === 'function') {
          try { stage.setPointerCapture(ev.pointerId); } catch (_) {}
        }
      });

      stage.addEventListener('pointermove', (ev) => {
        if (!dragging) return;
        const rect = stage.getBoundingClientRect();
        const ratio = rect.width ? (STAGE_SIZE / rect.width) : 1;
        offsetX = originX + (ev.clientX - dragStartX) * ratio;
        offsetY = originY + (ev.clientY - dragStartY) * ratio;
        draw();
      });

      const stopDrag = () => {
        if (!dragging) return;
        dragging = false;
        stage.classList.remove('is-dragging');
      };
      stage.addEventListener('pointerup', stopDrag);
      stage.addEventListener('pointercancel', stopDrag);

      stage.addEventListener('wheel', (ev) => {
        ev.preventDefault();
        const delta = ev.deltaY > 0 ? -0.1 : 0.1;
        zoom = clamp(Math.round((zoom + delta) * 100) / 100, 1, 3);
        draw();
      }, { passive: false });

      slider.addEventListener('input', () => {
        zoom = clamp(parseFloat(slider.value) || 1, 1, 3);
        draw();
      });

      backdrop.querySelectorAll('[data-avcrop-zoom]').forEach((btn) => {
        btn.addEventListener('click', () => {
          const delta = parseFloat(btn.getAttribute('data-avcrop-zoom')) || 0;
          zoom = clamp(Math.round((zoom + delta) * 100) / 100, 1, 3);
          draw();
        });
      });

      backdrop.querySelectorAll('[data-avcrop-cancel]').forEach((btn) => {
        btn.addEventListener('click', () => cleanup(null));
      });

      backdrop.addEventListener('click', (ev) => {
        if (ev.target === backdrop) cleanup(null);
      });

      saveBtn.addEventListener('click', async () => {
        if (typeof window.setButtonLoading === 'function') {
          window.setButtonLoading(saveBtn, true, 'Saving...');
        } else {
          saveBtn.disabled = true;
          saveBtn.textContent = 'Saving...';
        }
        try {
          const m = computeCropMetrics(img.naturalWidth, img.naturalHeight, zoom, offsetX, offsetY, CROP_DIAMETER);
          const out = document.createElement('canvas');
          out.width = options.outputSize;
          out.height = options.outputSize;
          const outCtx = out.getContext('2d');
          outCtx.fillStyle = '#ffffff';
          outCtx.fillRect(0, 0, out.width, out.height);
          outCtx.drawImage(img, m.srcX, m.srcY, m.srcSize, m.srcSize, 0, 0, out.width, out.height);

          let quality = 0.88;
          let blob = await canvasToJpegBlob(out, quality);
          while (blob && options.maxBytes && blob.size > options.maxBytes && quality > 0.45) {
            quality = Math.round((quality - 0.08) * 100) / 100;
            blob = await canvasToJpegBlob(out, quality);
          }
          cleanup(blob);
        } catch (_) {
          cleanup(null);
        }
      });

      document.body.appendChild(backdrop);
      document.addEventListener('keydown', onKeyDown, true);
      draw();
      saveBtn.focus();
    });
  };
})();
