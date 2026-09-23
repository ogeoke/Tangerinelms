const demoModal = document.getElementById('demoModal');
const demoVideo = document.getElementById('demoVideo');

if (demoModal && demoVideo) {
    demoModal.addEventListener('show.bs.modal', () => {
        demoVideo.src = demoVideo.dataset.src;
    });

    demoModal.addEventListener('hidden.bs.modal', () => {
        demoVideo.src = '';
    });
}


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
    const pricingCards = document.querySelectorAll('.pricing-card');
    const courseLibraryToggle = document.getElementById('courseLibraryToggle');
    const courseLibraryPrice = Number(window.courseLibrary?.price) || 0;
    const courseLibraryInfo = document.querySelector('.course-library-info');

    if (courseLibraryInfo) {
        new bootstrap.Popover(courseLibraryInfo);
    }

    let currentBilling = 'monthly';
    let currentCurrency = window.isNigeria ? 'NGN' : 'USD';
    const exchangeRate = Number(window.exchangeRate) || 1;

    function formatPrice(amount, currency) {
        return new Intl.NumberFormat(
            currency === 'NGN' ? 'en-NG' : 'en-US',
            {
                style: 'currency',
                currency: currency,
                minimumFractionDigits: 0,
                maximumFractionDigits: 0
            }
        ).format(Math.round(amount));
    }
    
    function generateDisabledRanges() {
        pricingCards.forEach(card => {
            const rangeMenu = card.querySelector('.user-range-menu');
            if (!rangeMenu) return;
            rangeMenu.querySelectorAll('.generated-range-item').forEach(el => el.remove());
            const items = [...rangeMenu.querySelectorAll('.user-range-item')];
            if (!items.length) return;
            
            const maxUsers = Math.max(0, ...items.map(i => parseInt(i.dataset.maxUsers, 10) || 0));
            if (maxUsers >= 1000) return;

            let currentMin = maxUsers + 1;
            let html = '';
            while (currentMin <= 1000) {
                const step = currentMin <= 200 ? 50 : 100;
                const currentMax = Math.min(currentMin + step - 1, 1000);

                html += `
                    <li class="generated-range-item">
                        <span class="dropdown-item disabled text-muted small py-2 px-3 opacity-50 pe-none" style="cursor: not-allowed; user-select: none; background-color: transparent;">
                            ${currentMin} - ${currentMax} users
                        </span>
                    </li>`;
                currentMin = currentMax + 1;
            }
            rangeMenu.insertAdjacentHTML('beforeend', html);
        });
    }

    function updatePrices() {
        const rate = currentCurrency === 'USD' ? 1 : exchangeRate;
        pricingCards.forEach(card => {
            if (card.classList.contains('enterprise-card') || card.classList.contains('hidden-price')) {
                return;
            }

            const userRangeValue = card.querySelector('.user-range-value');
            let monthly = parseFloat(card.dataset.monthly);
            if (userRangeValue && userRangeValue.value !== '') {
                monthly = parseFloat(userRangeValue.value);
            }
            if (courseLibraryToggle && courseLibraryToggle.checked) {
                monthly += courseLibraryPrice;
            }
            const discount = parseFloat(card.dataset.discount || 0);
            const priceAmountEl = card.querySelector('.price-amount');
            const annualEl = card.querySelector('.price-annual');
            const priceTypeEl = card.querySelector('.price-type');
            const billingPeriod = card.querySelector('.billing-period');

            let displayedMonthly;
            let annualPrice;

            if (currentBilling === 'monthly') {
                displayedMonthly = monthly;
                annualPrice = monthly * 12;
                billingPeriod.textContent = 'Billed monthly';

                priceAmountEl.className = 'fs-2 fw-bold text-primary price-amount';
                annualEl.className = 'text-muted small price-annual';
            } else {
                annualPrice = monthly * 12 * (1 - discount / 100);
                displayedMonthly = annualPrice / 12;
                billingPeriod.textContent = 'Billed yearly';

                priceAmountEl.className = 'text-muted small price-amount';
                annualEl.className = 'fs-2 fw-bold text-primary price-annual';
            }

            displayedMonthly *= rate;
            annualPrice *= rate;

            priceAmountEl.textContent =
                formatPrice(displayedMonthly, currentCurrency);

            annualEl.textContent =
                formatPrice(annualPrice, currentCurrency) + '/yr';

            priceTypeEl.textContent = '/month';
        });
    }

    toggleButtons.forEach(btn => {
        btn.addEventListener('click', () => {
            toggleButtons.forEach(b =>
                b.classList.remove('active', 'text-white', 'bg-white')
            );
            btn.classList.add('active', 'text-white', 'bg-white');
            currentBilling = btn.dataset.billing;
            updatePrices();
        });
    });
    if (courseLibraryToggle) {
        courseLibraryToggle.addEventListener('change', () => {
            updatePrices();
        });
    }

    pricingCards.forEach(card => {
        const rangeMenu = card.querySelector('.user-range-menu');
        const labelEl = card.querySelector('.selected-range-label');
        const hiddenInput = card.querySelector('.user-range-value');

        if (rangeMenu) {
            rangeMenu.addEventListener('click', (e) => {
                const item = e.target.closest('.user-range-item');
                if (!item) return;

                e.preventDefault();
                rangeMenu.querySelectorAll('.user-range-item').forEach(el => el.classList.remove('active', 'bg-primary'));
                item.classList.add('active', 'bg-primary');

                if (labelEl) labelEl.textContent = item.textContent.trim();
                if (hiddenInput) hiddenInput.value = item.dataset.value;

                updatePrices();
            });
        }
    });
    generateDisabledRanges();
    updatePrices();

});

const scrollBtn = document.getElementById("scrollToTopBtn");

window.addEventListener("scroll", () => {
    if (window.scrollY > 300) {
        scrollBtn.style.display = "block";
    } else {
        scrollBtn.style.display = "none";
    }
});

// Scroll to section if URL contains a hash on load
window.addEventListener('load', () => {
    if (window.location.hash) {
        const target = document.querySelector(window.location.hash);
        if (target) {
            setTimeout(() => {
                window.scrollTo({
                    top: target.offsetTop - 80,
                    behavior: 'smooth'
                });
                navLinks.forEach(link => {
                    link.classList.remove('active');
                    if (link.getAttribute('href') === window.location.hash) {
                        link.classList.add('active');
                    }
                });
            }, 100);
        }
    }
});

scrollBtn.addEventListener("click", () => {
    window.scrollTo({
        top: 0,
        behavior: "smooth"
    });
});

function resetHcaptcha() {
    if (typeof hcaptcha !== 'undefined') {
        hcaptcha.reset();
    }
}

$('#demoform').on('submit', function (e) {
    e.preventDefault();

    if (!this.checkValidity()) {
        this.reportValidity();
        return;
    }

    Swal.fire({
        title: 'Submitting your request...',
        html: '<p class="fs-4">Please wait while we process your demo request.</p>',
        allowOutsideClick: false,
        allowEscapeKey: false,
        didOpen: () => {
            Swal.showLoading();
        }
    });

    $.ajax({
        url: 'index.php?r=adm/homepage/request_demo',
        type: 'POST',
        data: $(this).serialize(),
        success: function (response) {
            if (response.success) {
                Swal.fire({
                    title: 'Request Submitted!',
                    html: `
                        <p>Your demo request has been submitted successfully.</p>
                        <p class="mt-2">We’ll contact you shortly with the details.</p>
                    `,
                    icon: 'success',
                    customClass: {
                        confirmButton: 'forma-button'
                    },
                    buttonsStyling: false
                }).then(() => {
                    $('#demoform')[0].reset();
                    resetHcaptcha();
                });

            } else {
                resetHcaptcha();
                Swal.fire({
                    title: 'Error',
                    text: response.message || 'Something went wrong.',
                    icon: 'error',
                    customClass: {
                        confirmButton: 'forma-button'
                    },
                    buttonsStyling: false
                });
            }
        },
        error: function () {
            resetHcaptcha();
            Swal.close();
            Swal.fire({
                title: 'Request Failed',
                text: 'Please try again later.',
                icon: 'error',
                customClass: {
                    confirmButton: 'forma-button'
                },
                buttonsStyling: false
            });
        }
    });
});
