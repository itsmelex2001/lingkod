<script>
  import { onMount } from 'svelte';

  const fallbackImages = [
    { url: '/sdn/public/assets/aboutpage_img', caption: 'MMWGH Leadership & Community Address' },
    { url: '/sdn/public/assets/aboutpage_img1', caption: 'Hospital Officials & Guests' },
    { url: '/sdn/public/assets/aboutpage_img2', caption: 'MMWGH Awards & Recognition' },
    { url: '/sdn/public/assets/aboutpage_img3', caption: 'MMWGH Staff & Recognition Ceremony' },
    { url: '/sdn/public/assets/aboutpage_img4', caption: 'Hospital Activity Highlights' },
  ];

  let images = fallbackImages;
  let hovered = false;
  let lightboxIdx = null;

  $: halfTrack = (() => {
    const list = images.length ? images : fallbackImages;
    const repeat = Math.max(1, Math.ceil(5 / list.length));
    const out = [];
    for (let r = 0; r < repeat; r++) {
      list.forEach((img, idx) => out.push({ ...img, idx }));
    }
    return out;
  })();

  $: carouselImages = [...halfTrack, ...halfTrack];
  $: durationSec = Math.max(24, halfTrack.length * 7);
  $: activeImg = lightboxIdx !== null ? images[lightboxIdx] : null;

  onMount(async () => {
    try {
      const res = await fetch('/sdn/api/admin-settings-router.php?route=%2Fpublic%2Fabout-images');
      const json = await res.json();
      if (json?.success && Array.isArray(json.data) && json.data.length) {
        images = json.data;
      }
    } catch (_) {}
  });

  function openLightbox(idx) {
    lightboxIdx = ((idx % images.length) + images.length) % images.length;
  }

  function closeLightbox() {
    lightboxIdx = null;
  }

  function stepLightbox(delta) {
    if (lightboxIdx === null || images.length < 2) return;
    lightboxIdx = (lightboxIdx + delta + images.length) % images.length;
  }

  function onKeydown(e) {
    if (lightboxIdx === null) return;
    if (e.key === 'Escape') closeLightbox();
    else if (e.key === 'ArrowLeft') stepLightbox(-1);
    else if (e.key === 'ArrowRight') stepLightbox(1);
  }
</script>

<svelte:window on:keydown={onKeydown} />

<section id="about" class="about-section">
  <div class="container">
    <h2 class="about-heading" data-aos="fade-up">About Us</h2>

    <div class="carousel-wrapper" data-aos="fade-up" data-aos-delay="100">
      <div class="fade-left"></div>
      <div class="fade-right"></div>

      <div
        class="carousel-track"
        class:is-paused={hovered || lightboxIdx !== null}
        style="--about-duration: {durationSec}s;"
      >
        {#each carouselImages as img, i}
          <button
            type="button"
            class="carousel-item"
            on:mouseenter={() => (hovered = true)}
            on:mouseleave={() => (hovered = false)}
            on:click={() => openLightbox(img.idx)}
            aria-label="View image: {img.caption || `About Us ${i + 1}`}"
          >
            <img src={img.url} alt={img.caption || `About Us ${i + 1}`} loading="lazy" />
          </button>
        {/each}
      </div>
    </div>

    <div class="about-description" data-aos="fade-up" data-aos-delay="200">
      <p>
        The Mariveles Mental Wellness and General Hospital (MMWGH) serves as a Department of Health hospital, catering to the mental health needs of Northern and Central Luzon. Currently operating under a Level 1 license (LTO No. 03-0171-24-H1-1), with 18 beds, MMWGH also offers essential add-on services including a 500-bed custodial psychiatric care unit, type-1 ambulance service, secondary clinical laboratory, HIV-testing laboratory, and pharmacy.
      </p>
    </div>
  </div>
</section>

{#if activeImg}
  <div
    class="about-lightbox"
    role="dialog"
    aria-modal="true"
    aria-label="About Us image viewer"
    tabindex="-1"
    on:click={(e) => {
      if (e.target === e.currentTarget) closeLightbox();
    }}
    on:keydown={(e) => {
      if (e.key === 'Escape') closeLightbox();
    }}
  >
    <button type="button" class="lb-close" on:click={closeLightbox} aria-label="Close image viewer">&times;</button>
    {#if images.length > 1}
      <button type="button" class="lb-nav lb-prev" on:click={() => stepLightbox(-1)} aria-label="Previous image">&#8249;</button>
      <button type="button" class="lb-nav lb-next" on:click={() => stepLightbox(1)} aria-label="Next image">&#8250;</button>
    {/if}
    <div class="lb-stage">
      <img src={activeImg.url} alt={activeImg.caption || 'About Us'} />
      {#if activeImg.caption}
        <p class="lb-caption">{activeImg.caption}</p>
      {/if}
    </div>
  </div>
{/if}

<style>
  .about-section {
    padding: 8rem 2rem 10rem;
    background-color: #041006;
    color: white;
    overflow: hidden;
  }

  .container {
    max-width: 1400px;
    margin: 0 auto;
    display: flex;
    flex-direction: column;
    align-items: center;
  }

  .about-heading {
    font-family: 'Kaushan Script', cursive;
    color: #ffffff;
    font-size: 4.5rem;
    margin-bottom: 4rem;
    font-weight: 400;
    text-align: center;
  }

  .carousel-wrapper {
    position: relative;
    width: 100vw;
    left: 50%;
    right: 50%;
    margin-left: -50vw;
    margin-right: -50vw;
    overflow: hidden;
    padding: 1rem 0;
    margin-bottom: 5rem;
  }

  .fade-left, .fade-right {
    position: absolute;
    top: 0;
    bottom: 0;
    width: 15vw;
    z-index: 2;
    pointer-events: none;
  }
  .fade-left {
    left: 0;
    background: linear-gradient(to right, #041006 10%, rgba(4, 16, 6, 0) 100%);
  }
  .fade-right {
    right: 0;
    background: linear-gradient(to left, #041006 10%, rgba(4, 16, 6, 0) 100%);
  }

  .carousel-track {
    display: flex;
    gap: 2rem;
    width: max-content;
    animation: scroll-left var(--about-duration, 35s) linear infinite;
  }

  .carousel-track.is-paused,
  .carousel-track:has(.carousel-item:hover) {
    animation-play-state: paused;
  }

  @keyframes scroll-left {
    0% { transform: translateX(0); }
    100% { transform: translateX(calc(-50% - 1rem)); }
  }

  .carousel-item {
    flex: 0 0 auto;
    width: 320px;
    height: 320px;
    padding: 0;
    border: 0;
    border-radius: 16px;
    overflow: hidden;
    box-shadow: 0 10px 25px rgba(0, 0, 0, 0.5);
    background-color: #f0fdf4;
    cursor: pointer;
    transition: transform 0.25s ease;
  }

  .carousel-item:hover {
    transform: scale(1.03);
  }

  .carousel-item img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
  }

  .about-description {
    max-width: 900px;
    text-align: center;
  }

  .about-description p {
    font-family: 'Inter', sans-serif;
    color: #e2e8f0;
    font-size: 0.95rem;
    line-height: 1.8;
    font-style: italic;
    font-weight: 300;
  }

  .about-lightbox {
    position: fixed;
    inset: 0;
    z-index: 9999;
    background: rgba(2, 12, 4, 0.88);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 1.5rem;
  }

  .lb-stage {
    max-width: min(92vw, 960px);
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.75rem;
  }

  .lb-stage img {
    max-width: 100%;
    max-height: 80vh;
    border-radius: 14px;
    object-fit: contain;
  }

  .lb-caption {
    color: #e2e8f0;
    font-size: 0.9rem;
    text-align: center;
  }

  .lb-close, .lb-nav {
    position: fixed;
    border: 0;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.16);
    color: #fff;
    width: 42px;
    height: 42px;
    font-size: 1.75rem;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
  }

  .lb-close { top: 1.25rem; right: 1.25rem; }
  .lb-nav { top: 50%; transform: translateY(-50%); }
  .lb-prev { left: 1.25rem; }
  .lb-next { right: 1.25rem; }

  @media (max-width: 768px) {
    .about-heading { font-size: 3.5rem; margin-bottom: 3rem; }
    .carousel-item { width: 250px; height: 250px; }
    .about-description p { font-size: 0.85rem; padding: 0 1rem; }
  }
</style>
