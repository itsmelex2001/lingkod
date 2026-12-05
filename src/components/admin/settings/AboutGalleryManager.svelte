<script>
  export let images = [];
  export let loading = false;
  export let uploading = false;
  export let onUpload = async () => {};
  export let onDelete = () => {};

  let fileInputEl = null;
  let previewDataUrl = '';
  let fileName = '';
  let caption = '';
  let errorMsg = '';
  let lightboxImg = null;

  const MAX_BYTES = 5 * 1024 * 1024;
  const ALLOWED_TYPES = new Set(['image/png', 'image/jpeg', 'image/webp']);

  function compressIfNeeded(file) {
    return new Promise((resolve, reject) => {
      const reader = new FileReader();
      reader.onerror = () => reject(new Error('Could not read the selected file.'));
      reader.onload = () => {
        const rawDataUrl = String(reader.result || '');
        if (file.size <= 250 * 1024) {
          resolve(rawDataUrl);
          return;
        }
        const img = new Image();
        img.onerror = () => resolve(rawDataUrl);
        img.onload = () => {
          const maxDim = 1280;
          let { width, height } = img;
          if (width > maxDim || height > maxDim) {
            const scale = maxDim / Math.max(width, height);
            width = Math.round(width * scale);
            height = Math.round(height * scale);
          }
          const canvas = document.createElement('canvas');
          canvas.width = width;
          canvas.height = height;
          const ctx = canvas.getContext('2d');
          ctx.drawImage(img, 0, 0, width, height);
          const outType = file.type === 'image/png' ? 'image/webp' : 'image/jpeg';
          const outUrl = canvas.toDataURL(outType, 0.82);
          resolve(outUrl.startsWith('data:image/') && outUrl.length < rawDataUrl.length ? outUrl : rawDataUrl);
        };
        img.src = rawDataUrl;
      };
      reader.readAsDataURL(file);
    });
  }

  async function handleFileChange(e) {
    errorMsg = '';
    const file = e.target?.files?.[0];
    if (!file) return;

    if (!ALLOWED_TYPES.has(file.type)) {
      errorMsg = 'Use PNG, JPG, or WEBP images only.';
      clearSelection();
      return;
    }
    if (file.size > MAX_BYTES) {
      errorMsg = 'Image must not exceed 5MB.';
      clearSelection();
      return;
    }

    try {
      previewDataUrl = await compressIfNeeded(file);
      fileName = file.name;
    } catch (err) {
      errorMsg = err?.message || 'Failed to read image.';
      clearSelection();
    }
  }

  function clearSelection() {
    previewDataUrl = '';
    fileName = '';
    caption = '';
    if (fileInputEl) fileInputEl.value = '';
  }

  async function handleSubmit() {
    if (!previewDataUrl || uploading) return;
    errorMsg = '';
    const payload = { image_data: previewDataUrl, caption: caption.trim() };
    clearSelection();
    try {
      await onUpload(payload);
    } catch (err) {
      errorMsg = err?.message || 'Failed to upload image.';
    }
  }

  function handleWindowKeydown(e) {
    if (e.key === 'Escape' && lightboxImg) {
      lightboxImg = null;
    }
  }

  function portal(node) {
    document.body.appendChild(node);
    return {
      destroy() {
        if (node.parentNode) node.parentNode.removeChild(node);
      },
    };
  }
</script>

<svelte:window on:keydown={handleWindowKeydown} />

<div class="space-y-6">
  <section class="rounded-xl border border-gray-200 bg-white p-6">
    <div class="mb-4">
      <h2 class="text-[15px] font-semibold tracking-normal text-slate-900">About Us Carousel Images</h2>
      <p class="mt-0.5 text-xs font-normal text-slate-500">
        Add photos for the homepage About Us scrolling gallery. Newly added images appear first in the marquee.
      </p>
    </div>

    <div class="rounded-xl border border-dashed border-gray-300 bg-gray-50/70 p-4">
      <div class="flex flex-col gap-4 sm:flex-row sm:items-center">
        <div class="flex h-24 w-24 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-gray-200 bg-white">
          {#if previewDataUrl}
            <img src={previewDataUrl} alt="Upload preview" class="h-full w-full object-cover" />
          {:else}
            <svg class="h-8 w-8 text-gray-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
              <rect x="3" y="3" width="18" height="18" rx="2" />
              <circle cx="8.5" cy="8.5" r="1.5" />
              <path d="m21 15-5-5L5 21" />
            </svg>
          {/if}
        </div>

        <div class="flex-1 space-y-3">
          <div class="flex flex-wrap items-center gap-2.5">
            <input
              bind:this={fileInputEl}
              type="file"
              accept="image/png,image/jpeg,image/webp"
              class="hidden"
              on:change={handleFileChange}
            />
            <button
              type="button"
              disabled={uploading}
              on:click={() => fileInputEl?.click()}
              class="cursor-pointer rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm font-semibold text-gray-700 transition hover:bg-gray-50 disabled:opacity-50"
            >
              {previewDataUrl ? 'Change Image' : 'Choose Image'}
            </button>
            {#if fileName}
              <span class="truncate text-xs text-gray-500 max-w-[220px]" title={fileName}>{fileName}</span>
            {:else}
              <span class="text-xs text-gray-500">PNG, JPG, or WEBP (max 5MB)</span>
            {/if}
          </div>

          <div class="flex flex-col gap-2 sm:flex-row">
            <input
              type="text"
              bind:value={caption}
              maxlength="140"
              placeholder="Optional caption (shown when clicked)"
              class="flex-1 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 placeholder:text-gray-400 focus:border-[#166534] focus:outline-none focus:ring-2 focus:ring-[#166534]/20"
            />
            <div class="flex items-center gap-2">
              {#if previewDataUrl}
                <button
                  type="button"
                  disabled={uploading}
                  on:click={clearSelection}
                  class="cursor-pointer rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm font-semibold text-gray-600 transition hover:bg-gray-50 disabled:opacity-50"
                >
                  Clear
                </button>
              {/if}
              <button
                type="button"
                disabled={!previewDataUrl || uploading}
                on:click={handleSubmit}
                class="inline-flex cursor-pointer items-center justify-center gap-2 rounded-lg bg-[#166534] px-4 py-2 text-sm font-semibold text-white transition hover:bg-[#14532d] disabled:cursor-not-allowed disabled:opacity-50"
              >
                {#if uploading}
                  <svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2.5" class="opacity-25" />
                    <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" />
                  </svg>
                  <span>Uploading...</span>
                {:else}
                  <span>Add to Gallery</span>
                {/if}
              </button>
            </div>
          </div>

          {#if errorMsg}
            <p class="text-xs font-medium text-red-600" role="alert">{errorMsg}</p>
          {/if}
        </div>
      </div>
    </div>
  </section>

  <section class="rounded-xl border border-gray-200 bg-white p-6">
    <div class="mb-4 flex items-center justify-between">
      <h3 class="text-sm font-semibold text-gray-900">
        Active Gallery Images <span class="ml-1 font-normal text-gray-500">({images.length})</span>
      </h3>
      <span class="text-xs text-gray-500">Click any image to preview</span>
    </div>

    {#if loading}
      <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 md:grid-cols-4">
        {#each [1, 2, 3, 4] as _}
          <div class="aspect-square animate-pulse rounded-xl bg-gray-100"></div>
        {/each}
      </div>
    {:else if images.length === 0}
      <p class="py-8 text-center text-sm text-gray-500">No gallery images yet.</p>
    {:else}
      <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 md:grid-cols-4">
        {#each images as img (img.id)}
          <div class="group relative flex flex-col overflow-hidden rounded-xl border border-gray-200 bg-gray-50">
            <button
              type="button"
              on:click={() => (lightboxImg = img)}
              class="relative aspect-square w-full cursor-pointer overflow-hidden bg-gray-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#166534]"
              aria-label={`View ${img.caption || 'gallery image'}`}
            >
              <img
                src={img.url}
                alt={img.caption || 'About Us gallery image'}
                loading="lazy"
                class="h-full w-full object-cover transition-transform duration-200 group-hover:scale-105"
              />
              <span
                class="absolute left-2 top-2 rounded-full px-2 py-0.5 text-[10px] font-semibold {img.is_pending
                  ? 'bg-amber-600 text-white'
                  : img.is_default
                    ? 'bg-black/60 text-white'
                    : 'bg-[#166534] text-white'}"
              >
                {img.is_pending ? 'Saving...' : img.is_default ? 'Default' : 'Uploaded'}
              </span>
            </button>
            <div class="flex items-center justify-between gap-2 border-t border-gray-200 bg-white px-2.5 py-2">
              <span class="truncate text-xs text-gray-600" title={img.caption || 'About Us photo'}>
                {img.caption || 'About Us photo'}
              </span>
              <button
                type="button"
                disabled={images.length <= 1 || img.is_pending}
                on:click={() => onDelete(img)}
                title={img.is_pending ? 'Saving image...' : images.length <= 1 ? 'Keep at least one image' : 'Remove image'}
                aria-label="Remove image"
                class="shrink-0 cursor-pointer rounded-md p-1 text-gray-400 transition hover:bg-red-50 hover:text-red-600 disabled:cursor-not-allowed disabled:opacity-40"
              >
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                  <polyline points="3 6 5 6 21 6" />
                  <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6" />
                  <path d="M10 11v6" />
                  <path d="M14 11v6" />
                </svg>
              </button>
            </div>
          </div>
        {/each}
      </div>
    {/if}
  </section>
</div>

{#if lightboxImg}
  <div
    use:portal
    class="about-gallery-lightbox"
    role="dialog"
    aria-modal="true"
    aria-label="Image preview"
    tabindex="-1"
    on:click={(e) => {
      if (e.target === e.currentTarget) lightboxImg = null;
    }}
    on:keydown={(e) => {
      if (e.key === 'Escape') lightboxImg = null;
    }}
  >
    <div class="about-gallery-lightbox-stage">
      <button
        type="button"
        on:click={() => (lightboxImg = null)}
        aria-label="Close preview"
        class="about-gallery-lightbox-close"
      >
        &times;
      </button>
      <img
        src={lightboxImg.url}
        alt={lightboxImg.caption || 'About Us preview'}
        class="about-gallery-lightbox-img"
      />
      {#if lightboxImg.caption}
        <p class="about-gallery-lightbox-caption">{lightboxImg.caption}</p>
      {/if}
    </div>
  </div>
{/if}

<style>
  .about-gallery-lightbox {
    position: fixed;
    inset: 0;
    width: 100vw;
    height: 100vh;
    height: 100dvh;
    z-index: 99999;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 24px;
    background: rgba(15, 23, 42, 0.72);
    -webkit-backdrop-filter: blur(8px);
    backdrop-filter: blur(8px);
  }

  .about-gallery-lightbox-stage {
    position: relative;
    display: flex;
    flex-direction: column;
    align-items: center;
    max-width: min(92vw, 960px);
    max-height: 90vh;
  }

  .about-gallery-lightbox-close {
    position: absolute;
    top: -42px;
    right: 0;
    width: 34px;
    height: 34px;
    border: 0;
    border-radius: 9999px;
    background: rgba(255, 255, 255, 0.18);
    color: #ffffff;
    font-size: 22px;
    line-height: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: background-color 0.15s ease;
  }

  .about-gallery-lightbox-close:hover {
    background: rgba(255, 255, 255, 0.32);
  }

  .about-gallery-lightbox-img {
    max-width: 100%;
    max-height: 80vh;
    border-radius: 14px;
    object-fit: contain;
    box-shadow: 0 24px 60px rgba(0, 0, 0, 0.45);
  }

  .about-gallery-lightbox-caption {
    margin-top: 12px;
    text-align: center;
    font-size: 0.9rem;
    color: rgba(255, 255, 255, 0.92);
  }
</style>
