<?php
$aboutGalleryImages = [];
try {
    if (!isset($pdo) && file_exists(__DIR__ . '/api/config/db.php')) {
        require_once __DIR__ . '/api/config/db.php';
    }
    if (file_exists(__DIR__ . '/api/config/settings_helper.php')) {
        require_once __DIR__ . '/api/config/settings_helper.php';
        $aboutGalleryImages = getAboutGalleryImages($pdo ?? null);
    }
} catch (Throwable $ignoreAbout) {}

if (empty($aboutGalleryImages)) {
    $aboutGalleryImages = [
        ['id' => 'default-1', 'url' => '/sdn/public/assets/aboutpage_img',  'caption' => 'MMWGH Leadership & Community Address'],
        ['id' => 'default-2', 'url' => '/sdn/public/assets/aboutpage_img1', 'caption' => 'Hospital Officials & Guests'],
        ['id' => 'default-3', 'url' => '/sdn/public/assets/aboutpage_img2', 'caption' => 'MMWGH Awards & Recognition'],
        ['id' => 'default-4', 'url' => '/sdn/public/assets/aboutpage_img3', 'caption' => 'MMWGH Staff & Recognition Ceremony'],
        ['id' => 'default-5', 'url' => '/sdn/public/assets/aboutpage_img4', 'caption' => 'Hospital Activity Highlights'],
    ];
}

// Ensure at least 5 tiles per half-track so marquee stays wider than viewport
$aboutHalfTrack = [];
$aboutCount = count($aboutGalleryImages);
$repeatFactor = max(1, (int)ceil(5 / max(1, $aboutCount)));
for ($r = 0; $r < $repeatFactor; $r++) {
    foreach ($aboutGalleryImages as $idx => $imgItem) {
        $aboutHalfTrack[] = ['idx' => $idx, 'url' => $imgItem['url'], 'caption' => $imgItem['caption'] ?? ''];
    }
}
$aboutScrollSeconds = max(24, count($aboutHalfTrack) * 7);
?>
<!-- Inline About Section -->
<div id="about-new" style="display: block; width: 100%; scroll-margin-top: 86px;">
<section class="about-section-inline">
  <div class="container-inline-about">
    <h2 class="about-heading-inline" data-aos="fade-up">
      <img src="/sdn/public/assets/about_us_brush.png?v=<?= time() ?>" alt="About Us" class="about-brush-inline max-md:h-[38px] max-md:max-w-[168px] max-md:object-contain" />
    </h2>
  </div>
  
  <!-- Infinite Carousel Container (Full Width) -->
  <div class="carousel-wrapper-inline" data-aos="fade-up" data-aos-delay="100">
    <div class="fade-left-inline"></div>
    <div class="fade-right-inline"></div>
      
      <div class="carousel-track-inline" id="aboutCarouselTrack" style="--about-duration: <?= (int)$aboutScrollSeconds ?>s;">
        <?php for ($loop = 0; $loop < 2; $loop++): ?>
          <?php foreach ($aboutHalfTrack as $tile):
            $tileUrl = htmlspecialchars((string)$tile['url'], ENT_QUOTES, 'UTF-8');
            $tileCap = htmlspecialchars((string)$tile['caption'], ENT_QUOTES, 'UTF-8');
            $tileAlt = $tileCap !== '' ? $tileCap : 'About Us';
          ?>
          <div class="carousel-item-inline" role="button" tabindex="0" data-about-index="<?= (int)$tile['idx'] ?>" aria-label="View image: <?= $tileAlt ?>">
            <img src="<?= $tileUrl ?>" alt="<?= $tileAlt ?>" loading="lazy" />
            <div class="image-overlay-inline"></div>
            <span class="about-zoom-hint" aria-hidden="true">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16.65" y2="16.65"/><line x1="11" y1="8" x2="11" y2="14"/><line x1="8" y1="11" x2="14" y2="11"/></svg>
            </span>
          </div>
          <?php endforeach; ?>
        <?php endfor; ?>
      </div>
    </div>

  <!-- Lightbox Viewer for About Us Images -->
  <div id="aboutLightbox" class="about-lightbox" role="dialog" aria-modal="true" aria-label="About Us image viewer" hidden>
    <button type="button" class="about-lb-close" id="aboutLbClose" aria-label="Close image viewer">&times;</button>
    <button type="button" class="about-lb-nav about-lb-prev" id="aboutLbPrev" aria-label="Previous image">&#8249;</button>
    <div class="about-lb-stage">
      <img id="aboutLbImg" src="" alt="" />
      <div class="about-lb-meta">
        <span id="aboutLbCaption"></span>
        <span id="aboutLbCounter"></span>
      </div>
    </div>
    <button type="button" class="about-lb-nav about-lb-next" id="aboutLbNext" aria-label="Next image">&#8250;</button>
  </div>

  <div class="container-inline-about">
    <!-- Description Text -->
    <div class="about-description-inline" data-aos="fade-up" data-aos-delay="150" data-aos-offset="0">
      <p data-i18n="about_body">
        The Mariveles Mental Wellness and General Hospital (MMWGH) serves as a Department of Health hospital, catering to the mental health needs of Northern and Central Luzon. Currently operating under a Level 1 license (LTO No. 03-0171-24-H1-1), with 18 beds, MMWGH also offers essential add-on services including a 500-bed custodial psychiatric care unit, type-1 ambulance service, secondary clinical laboratory, HIV-testing laboratory, and pharmacy.
      </p>
    </div>
  </div>
</section>

<!-- Vision & Mission & Quality Policy Section -->
<section class="vision-mission-section">
  <div class="vm-container">
    <div class="vm-card" data-aos="fade-up">
      <h3 class="vm-title">
        <img src="/sdn/public/assets/vision_brush.png?v=<?= time() ?>" alt="Vision" class="vm-brush-inline" />
      </h3>
      <p class="vm-text" data-i18n="vision_body">Mariveles Mental Wellness and General Hospital is the premier client-oriented DOH hospital, providing safe. efficient, and quality services.</p>
      <div class="vm-line"></div>
    </div>
    <div class="vm-card" data-aos="fade-up" data-aos-delay="100">
      <h3 class="vm-title">
        <img src="/sdn/public/assets/mission_brush.png?v=<?= time() ?>" alt="Mission" class="vm-brush-inline" />
      </h3>
      <p class="vm-text" data-i18n="mission_body">We are committed to delivering compassionate, safe, and high-quality healthcare in every encounter by preserving dignity, strengthening hope, and promoting holistic well-being for a healthier and more resilient community.</p>
      <div class="vm-line"></div>
    </div>
  </div>

  <div class="qp-container">
    <div class="vm-card qp-card" data-aos="fade-up" data-aos-delay="150">
      <h3 class="vm-title">
        <img src="/sdn/public/assets/quality_policy_brush.png?v=<?= time() ?>" alt="Quality Policy" class="vm-brush-inline" />
      </h3>
      <div class="qp-text-group">
        <p class="vm-text" data-i18n="quality_1">The Mariveles Mental Wellness and General Hospital is committed to provide affordable quality mental and medical health care with Fairness, Accountability, and Continuous improvement. We shall ensure compliance with statutory and regulatory requirements. We pledge to continually improve our Quality Management System to exceed our client's satisfaction.</p>
        <p class="vm-text" data-i18n="quality_2">We shall ensure compliance with statutory and regulatory requirements. We pledge to continually improve our Quality Management System to exceed our client's satisfaction.</p>
        <p class="vm-text" data-i18n="quality_3">We pledge to continually improve our Quality Management System to exceed our client's satisfaction.</p>
      </div>
      <div class="vm-line"></div>
    </div>
  </div>
</section>
</div>

<style>
  .about-section-inline {
    min-height: calc(100vh - 76px);
    padding: 2.5rem 2rem 3rem;
    background: radial-gradient(ellipse at 50% 45%, #155608 0%, #0d4204 55%, #093502 100%);
    color: white;
    overflow: hidden;
    width: 100%;
    display: flex;
    flex-direction: column;
    justify-content: center;
    box-sizing: border-box;
  }
  
  .container-inline-about { 
    max-width: 1400px; 
    margin: 0 auto; 
    padding: 0 2rem;
  }
  
  .about-heading-inline { 
    margin: 0 0 1.75rem 0 !important; 
    text-align: center;
    display: flex;
    justify-content: center;
    align-items: center;
  }

  .about-brush-inline {
    height: clamp(82px, 8.5vw, 105px);
    width: auto;
    object-fit: contain;
    display: inline-block;
    user-select: none;
    pointer-events: none;
  }
  
  .carousel-wrapper-inline {
    position: relative;
    width: 100%;
    max-width: 1240px;
    margin: 0 auto 1.75rem;
    overflow: hidden;
    padding: 1.25rem 0;
    -webkit-mask-image: linear-gradient(
      to right,
      transparent 0%,
      rgba(0, 0, 0, 0.06) 5%,
      rgba(0, 0, 0, 0.25) 12%,
      rgba(0, 0, 0, 0.6) 20%,
      rgba(0, 0, 0, 0.9) 27%,
      #000000 33%,
      #000000 67%,
      rgba(0, 0, 0, 0.9) 73%,
      rgba(0, 0, 0, 0.6) 80%,
      rgba(0, 0, 0, 0.25) 88%,
      rgba(0, 0, 0, 0.06) 95%,
      transparent 100%
    );
    mask-image: linear-gradient(
      to right,
      transparent 0%,
      rgba(0, 0, 0, 0.06) 5%,
      rgba(0, 0, 0, 0.25) 12%,
      rgba(0, 0, 0, 0.6) 20%,
      rgba(0, 0, 0, 0.9) 27%,
      #000000 33%,
      #000000 67%,
      rgba(0, 0, 0, 0.9) 73%,
      rgba(0, 0, 0, 0.6) 80%,
      rgba(0, 0, 0, 0.25) 88%,
      rgba(0, 0, 0, 0.06) 95%,
      transparent 100%
    );
  }
  
  .fade-left-inline, .fade-right-inline {
    position: absolute;
    top: 0;
    bottom: 0;
    width: 30%;
    z-index: 2;
    pointer-events: none;
  }
  .fade-left-inline {
    left: 0;
    background: radial-gradient(
      ellipse 100% 70% at 0% 50%,
      rgba(4, 26, 1, 0.68) 0%,
      rgba(6, 36, 2, 0.35) 50%,
      rgba(9, 48, 3, 0) 100%
    );
  }
  .fade-right-inline {
    right: 0;
    background: radial-gradient(
      ellipse 100% 70% at 100% 50%,
      rgba(4, 26, 1, 0.68) 0%,
      rgba(6, 36, 2, 0.35) 50%,
      rgba(9, 48, 3, 0) 100%
    );
  }
  
  .carousel-track-inline {
    display: flex;
    gap: 1.5rem;
    width: max-content;
    animation: scroll-left-inline var(--about-duration, 35s) linear infinite;
    will-change: transform;
  }

  .carousel-track-inline.is-paused,
  .carousel-track-inline:has(.carousel-item-inline:hover) {
    animation-play-state: paused;
  }
  
  @keyframes scroll-left-inline {
    0% { transform: translateX(0); }
    100% { transform: translateX(calc(-50% - 0.75rem)); }
  }
  
  .carousel-item-inline {
    flex: 0 0 auto;
    width: clamp(210px, 28vh, 260px);
    height: clamp(210px, 28vh, 260px);
    border-radius: 14px;
    overflow: hidden;
    box-shadow: 0 10px 25px rgba(0,0,0,0.35);
    background-color: #f0fdf4;
    position: relative;
    cursor: pointer;
    transition: transform 0.25s ease, box-shadow 0.25s ease;
  }

  .carousel-item-inline:hover,
  .carousel-item-inline:focus-visible {
    transform: scale(1.03);
    box-shadow: 0 14px 32px rgba(0,0,0,0.55);
    outline: 2px solid rgba(187, 247, 208, 0.85);
    outline-offset: 2px;
  }
  
  .carousel-item-inline img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
    transition: transform 0.3s ease;
  }

  .carousel-item-inline:hover img {
    transform: scale(1.05);
  }

  .about-zoom-hint {
    position: absolute;
    right: 10px;
    bottom: 10px;
    z-index: 2;
    width: 32px;
    height: 32px;
    border-radius: 999px;
    background: rgba(4, 26, 1, 0.72);
    color: #fff;
    display: flex;
    align-items: center;
    justify-content: center;
    opacity: 0;
    transform: scale(0.9);
    transition: opacity 0.2s ease, transform 0.2s ease;
    pointer-events: none;
  }

  .carousel-item-inline:hover .about-zoom-hint,
  .carousel-item-inline:focus-visible .about-zoom-hint {
    opacity: 1;
    transform: scale(1);
  }

  .about-lightbox {
    position: fixed;
    inset: 0;
    z-index: 9999;
    background: rgba(2, 12, 4, 0.88);
    backdrop-filter: blur(6px);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 1.5rem;
  }

  .about-lightbox[hidden] {
    display: none !important;
  }

  .about-lb-stage {
    max-width: min(92vw, 960px);
    max-height: 88vh;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.75rem;
  }

  .about-lb-stage img {
    max-width: 100%;
    max-height: 78vh;
    border-radius: 14px;
    object-fit: contain;
    box-shadow: 0 20px 50px rgba(0, 0, 0, 0.6);
    background: #041006;
  }

  .about-lb-meta {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.75rem;
    color: #e2e8f0;
    font-family: 'Inter', sans-serif;
    font-size: 0.9rem;
    text-align: center;
  }

  #aboutLbCounter {
    color: #86efac;
    font-size: 0.8rem;
    font-weight: 600;
  }

  .about-lb-close,
  .about-lb-nav {
    position: fixed;
    border: 0;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.14);
    color: #ffffff;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: background 0.18s ease, transform 0.18s ease;
  }

  .about-lb-close:hover,
  .about-lb-nav:hover {
    background: rgba(255, 255, 255, 0.28);
  }

  .about-lb-close {
    top: 1.25rem;
    right: 1.25rem;
    width: 42px;
    height: 42px;
    font-size: 1.75rem;
    line-height: 1;
  }

  .about-lb-nav {
    top: 50%;
    transform: translateY(-50%);
    width: 44px;
    height: 44px;
    font-size: 2rem;
    line-height: 1;
  }

  .about-lb-prev { left: 1.25rem; }
  .about-lb-next { right: 1.25rem; }

  @media (max-width: 640px) {
    .about-lb-prev { left: 0.5rem; }
    .about-lb-next { right: 0.5rem; }
  }
  
  /* Subtle green vignette overlay */
  .image-overlay-inline {
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background-color: rgba(11, 61, 2, 0.12);
    box-shadow: inset 0 0 24px rgba(9, 53, 2, 0.35);
    pointer-events: none;
    z-index: 1;
  }
  
  .about-description-inline {
    max-width: 820px;
    margin: 0 auto;
    text-align: center;
  }
  
  .about-description-inline p {
    font-family: 'Inter', sans-serif;
    color: #e2e8f0;
    font-size: 0.9rem;
    line-height: 1.75;
    font-style: italic;
    font-weight: 300;
  }

  /* Vision, Mission & Quality Policy Styles */
  .vision-mission-section {
    padding: 5.5rem 2rem 6.5rem;
    background: linear-gradient(to bottom, #98e698 0%, #d4f7d4 22%, #ffffff 45%, #ffffff 100%);
    width: 100%;
  }

  .vm-container {
    max-width: 920px;
    margin: 0 auto;
    display: flex;
    gap: 2.5rem;
    justify-content: center;
    align-items: stretch;
  }

  .qp-container {
    max-width: 820px;
    margin: 2.5rem auto 0;
    display: flex;
    justify-content: center;
  }

  .vm-card {
    background-color: #ffffff;
    border-radius: 22px;
    padding: 2.25rem 2.5rem 0;
    flex: 1;
    max-width: 440px;
    box-shadow: 0 12px 35px rgba(0, 0, 0, 0.09);
    display: flex;
    flex-direction: column;
    align-items: center;
    position: relative;
    overflow: hidden;
  }

  .vm-card.qp-card {
    max-width: 820px;
    width: 100%;
    padding: 2.5rem 3.5rem 0;
  }

  .vm-title {
    margin: 0 0 1.25rem 0 !important;
    text-align: center;
    display: flex;
    justify-content: center;
    align-items: center;
  }

  .vm-brush-inline {
    height: clamp(70px, 7.2vw, 86px);
    width: auto;
    object-fit: contain;
    display: inline-block;
    user-select: none;
    pointer-events: none;
  }

  .vm-text {
    font-family: 'Inter', sans-serif;
    font-size: 0.85rem;
    line-height: 1.65;
    color: #334155;
    font-style: italic;
    font-weight: 400;
    margin-bottom: 2rem;
    flex-grow: 1;
    text-align: left;
    width: 100%;
  }

  .qp-text-group {
    width: 100%;
    margin-bottom: 1.5rem;
  }

  .qp-text-group .vm-text {
    margin-bottom: 1rem;
    flex-grow: 0;
  }

  .vm-line {
    width: 130px;
    height: 3.5px;
    background-color: #14530e;
    border-radius: 2px;
    margin-top: auto;
  }

  @media (max-width: 768px) {
    .about-heading-inline { margin-bottom: 0.35rem !important; }
    .about-brush-inline { height: 38px; max-width: 168px; }
    .carousel-item-inline { width: 104px; height: 104px; }
    .about-description-inline p { font-size: 0.8125rem; line-height: 1.45; padding: 0; }
    
    .vision-mission-section {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 0.75rem;
    }
    .vm-container,
    .qp-container {
      display: contents;
    }
    .vm-card.qp-card {
      grid-column: span 2;
    }
    .vm-card,
    .vm-card.qp-card {
      width: auto;
      max-width: none;
      min-width: 0;
      padding: 0.75rem 0.6rem 0;
    }
    .vm-text,
    .qp-text-group .vm-text {
      overflow-wrap: break-word;
      word-break: break-word;
      text-align: left;
    }
  }
</style>

<script>
(function () {
  const images = <?= json_encode(array_values(array_map(static fn($i) => [
      'url'     => (string)($i['url'] ?? ''),
      'caption' => (string)($i['caption'] ?? ''),
  ], $aboutGalleryImages)), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;

  const track = document.getElementById('aboutCarouselTrack');
  const lightbox = document.getElementById('aboutLightbox');
  const lbImg = document.getElementById('aboutLbImg');
  const lbCaption = document.getElementById('aboutLbCaption');
  const lbCounter = document.getElementById('aboutLbCounter');
  const lbClose = document.getElementById('aboutLbClose');
  const lbPrev = document.getElementById('aboutLbPrev');
  const lbNext = document.getElementById('aboutLbNext');
  if (!track || !lightbox || !images.length) return;

  let activeIdx = 0;
  let isHoveringItem = false;
  let isLightboxOpen = false;

  const syncPaused = () => {
    track.classList.toggle('is-paused', isHoveringItem || isLightboxOpen);
  };

  const renderLightbox = () => {
    const item = images[activeIdx];
    if (!item) return;
    lbImg.src = item.url;
    lbImg.alt = item.caption || 'About Us';
    lbCaption.textContent = item.caption || '';
    lbCounter.textContent = images.length > 1 ? `${activeIdx + 1} / ${images.length}` : '';
    const showNav = images.length > 1;
    lbPrev.style.display = showNav ? 'flex' : 'none';
    lbNext.style.display = showNav ? 'flex' : 'none';
  };

  const openLightbox = (idx) => {
    activeIdx = ((idx % images.length) + images.length) % images.length;
    isLightboxOpen = true;
    syncPaused();
    renderLightbox();
    lightbox.hidden = false;
    document.body.style.overflow = 'hidden';
    lbClose?.focus();
  };

  const closeLightbox = () => {
    if (!isLightboxOpen) return;
    isLightboxOpen = false;
    lightbox.hidden = true;
    document.body.style.overflow = '';
    syncPaused();
  };

  track.querySelectorAll('.carousel-item-inline').forEach((item) => {
    item.addEventListener('mouseenter', () => {
      isHoveringItem = true;
      syncPaused();
    });
    item.addEventListener('mouseleave', () => {
      isHoveringItem = false;
      syncPaused();
    });
    item.addEventListener('click', () => {
      openLightbox(Number(item.dataset.aboutIndex) || 0);
    });
    item.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        openLightbox(Number(item.dataset.aboutIndex) || 0);
      }
    });
  });

  lbClose?.addEventListener('click', closeLightbox);
  lbPrev?.addEventListener('click', () => {
    activeIdx = (activeIdx - 1 + images.length) % images.length;
    renderLightbox();
  });
  lbNext?.addEventListener('click', () => {
    activeIdx = (activeIdx + 1) % images.length;
    renderLightbox();
  });
  lightbox.addEventListener('click', (e) => {
    if (e.target === lightbox) closeLightbox();
  });
  document.addEventListener('keydown', (e) => {
    if (!isLightboxOpen) return;
    if (e.key === 'Escape') closeLightbox();
    else if (e.key === 'ArrowLeft' && images.length > 1) {
      activeIdx = (activeIdx - 1 + images.length) % images.length;
      renderLightbox();
    } else if (e.key === 'ArrowRight' && images.length > 1) {
      activeIdx = (activeIdx + 1) % images.length;
      renderLightbox();
    }
  });
})();
</script>
