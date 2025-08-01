const demoModal = document.getElementById('demoModal');
const demoVideo = document.getElementById('demoVideo');

demoModal.addEventListener('show.bs.modal', () => {
    demoVideo.src = demoVideo.dataset.src;
});

demoModal.addEventListener('hidden.bs.modal', () => {
    demoVideo.src = '';
});

const sections = document.querySelectorAll('section[id]');
const navLinks = document.querySelectorAll('#landing-header nav a[href^="#"]');

function setActiveLink() {
    let scrollY = window.pageYOffset + 100;

    sections.forEach(section => {
    const sectionTop = section.offsetTop;
    const sectionHeight = section.offsetHeight;

    if (scrollY >= sectionTop && scrollY < sectionTop + sectionHeight) {
        const id = section.getAttribute('id');
        navLinks.forEach(link => {
        link.classList.remove('active');
        if (link.getAttribute('href') === `#${id}`) {
            link.classList.add('active');
        }
        });
    }
    });
}

// Scroll to section without adding # to URL
navLinks.forEach(link => {
    link.addEventListener('click', function (e) {
    e.preventDefault();
    const target = document.querySelector(this.getAttribute('href'));
    if (target) {
        window.scrollTo({
        top: target.offsetTop - 80,
        behavior: 'smooth'
        });
    }
    });
});

window.addEventListener('scroll', setActiveLink);
window.addEventListener('load', setActiveLink);

document.addEventListener('DOMContentLoaded', () => {
    const toggleButtons = document.querySelectorAll('#billingToggle button');
    const discountRate = 0.20;

    toggleButtons.forEach(btn => {
    btn.addEventListener('click', () => {
        const billing = btn.dataset.billing;

        // Update toggle button states
        toggleButtons.forEach(b => b.classList.remove('active', 'text-white', 'bg-white'));
        btn.classList.add('active', 'text-white', 'bg-white');

        const discountRate = 0.2;

        document.querySelectorAll('.pricing-card').forEach(card => {
            if (card.classList.contains('enterprise-card')) return;
            if (card.classList.contains('hidden-price')) return;

            const priceAmountEl = card.querySelector('.price-amount');
            const annualEl = card.querySelector('.price-annual');
            const billingPeriod = card.querySelector('.billing-period');
            const monthlyPrice = parseFloat(card.dataset.monthly);

            if (billing === 'monthly') {
                priceAmountEl.textContent = `$${monthlyPrice.toLocaleString()}`;
                annualEl.textContent = `$${(monthlyPrice * 12).toLocaleString()}/yr`;
                billingPeriod.textContent = 'Billed monthly';
            } else {
                const annual = monthlyPrice * 12;
                const discountedAnnual = Math.round(annual * (1 - discountRate));
                priceAmountEl.textContent = `$${Math.round(discountedAnnual / 12).toLocaleString()}`;
                annualEl.textContent = `$${discountedAnnual.toLocaleString()}/yr`;
                billingPeriod.textContent = 'Billed yearly';
            }
        });

    });
    });
});

  const scrollBtn = document.getElementById("scrollToTopBtn");

  window.addEventListener("scroll", () => {
    if (window.scrollY > 300) {
      scrollBtn.style.display = "block";
    } else {
      scrollBtn.style.display = "none";
    }
  });

  scrollBtn.addEventListener("click", () => {
    window.scrollTo({
      top: 0,
      behavior: "smooth"
    });
  });
