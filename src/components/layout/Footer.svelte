<script>
  import Container from './Container.svelte';
</script>

<footer class="premium-footer">
  <div class="container">
    <div class="footer-grid">
      <div class="footer-col brand-col">
        <h4>MMWGH LINKOD</h4>
        <p>A Localized Network and Knowledge-base for<br>Online Service Delivery</p>
        <p class="tagline">Dedicated to your health, driven by excellence.</p>
      </div>
      
      <div class="footer-col">
        <h4>Quick Links</h4>
        <ul class="footer-links">
          <li><a href="#about">About Us</a></li>
          <li><a href="#services">Services</a></li>
          <li><a href="#location">Location</a></li>
          <li><a href="/sdn/pages/schedules.php?from=home">Schedules</a></li>
          <li><a href="/sdn/pages/department-select.php" class="highlight-link">Book Appointment</a></li>
        </ul>
      </div>
      
      <div class="footer-col">
        <h4>Contact Information</h4>
        <div class="contact-info">
          <p>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1 1 15 0Z" /></svg>
            <span>Mariveles, Bataan<br>Central Luzon, Philippines</span>
          </p>
          <p style="align-items: center;">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75" /></svg>
            <span>info@mmwgh.gov.ph</span>
          </p>
        </div>
      </div>
    </div>
    
    <div class="footer-divider"></div>
    <div class="footer-bottom">
      <p>&copy; 2026 Service Delivery Network (LINGKOD). All Rights Reserved.</p>
    </div>
  </div>
</footer>

<style>
  .premium-footer {
    background-color: #0c3915;
    color: #e2e8f0;
    padding: 4rem 2rem 2rem 2rem;
    font-family: 'Inter', sans-serif;
  }

  .container {
    max-width: 1200px;
    margin: 0 auto;
  }

  .footer-grid {
    display: grid;
    grid-template-columns: 2.2fr 1fr 1.5fr;
    gap: 4rem;
    margin-bottom: 2.5rem;
  }

  @media (max-width: 900px) {
    .footer-grid {
      grid-template-columns: 1fr;
      gap: 3rem;
    }
  }

  h4 {
    font-family: 'Montserrat', sans-serif;
    font-size: 1.6rem;
    color: #ffffff;
    margin-bottom: 1.5rem;
    font-weight: 800;
  }

  .brand-col p {
    color: #e2ece6;
    line-height: 1.5;
    margin-bottom: 1.5rem;
    font-size: 0.9rem;
    font-weight: 500;
  }

  .brand-col .tagline {
    color: #8bc34a;
    font-weight: 500;
    font-style: italic;
  }

  .footer-links {
    list-style: none;
    padding: 0;
    margin: 0;
  }

  .footer-links li {
    margin-bottom: 0.8rem;
  }

  .footer-links a {
    color: #e2ece6;
    text-decoration: none;
    transition: all 0.2s ease;
    display: inline-block;
    font-size: 0.9rem;
    font-weight: 500;
  }

  .footer-links a:hover {
    color: #8bc34a;
    transform: translateX(5px);
  }

  .highlight-link {
    color: #8bc34a !important;
    font-weight: 600 !important;
  }

  .contact-info p {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    margin-bottom: 1.2rem;
    color: #e2ece6;
    line-height: 1.4;
    font-size: 0.9rem;
    font-weight: 500;
  }

  .contact-info svg {
    width: 20px;
    height: 20px;
    color: #ffffff;
    flex-shrink: 0;
    margin-top: 2px;
  }
  
  .footer-divider {
    border-top: 1px solid #1e4d34;
    width: 85%;
    margin: 0 auto;
    opacity: 0.6;
  }

  .footer-bottom {
    padding-top: 1.5rem;
    text-align: center;
  }

  .footer-bottom p {
    color: #cbd5e1;
    font-size: 0.8rem;
    margin: 0;
    font-weight: 500;
  }
</style>
