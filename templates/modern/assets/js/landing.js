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
    function formatPrice(amount) {
        return amount.toLocaleString(undefined, {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    toggleButtons.forEach(btn => {
        btn.addEventListener('click', () => {
            const billing = btn.dataset.billing;

            // Update toggle button states
            toggleButtons.forEach(b => b.classList.remove('active', 'text-white', 'bg-white'));
            btn.classList.add('active', 'text-white', 'bg-white');

            document.querySelectorAll('.pricing-card').forEach(card => {
                if (card.classList.contains('enterprise-card') || card.classList.contains('hidden-price')) return;

                const priceAmountEl = card.querySelector('.price-amount');
                const priceTypeEl = card.querySelector('.price-type');
                const annualEl = card.querySelector('.price-annual');
                const billingPeriod = card.querySelector('.billing-period');
                const monthlyPrice = parseFloat(card.dataset.monthly);
                const annualDiscount = parseFloat(card.dataset.discount || 0);
                const currencyIcon = card.dataset.currency;

                if (billing === 'monthly') {
                    priceAmountEl.textContent = `${currencyIcon}${formatPrice(monthlyPrice)}`;
                    annualEl.textContent = `${currencyIcon}${formatPrice(monthlyPrice * 12)}/yr`;
                    priceTypeEl.textContent = '/month';
                    billingPeriod.textContent = 'Billed monthly';
                } else {
                    const annualPrice = monthlyPrice * 12 * (1 - (annualDiscount / 100));
                    const monthlyEquivalent = annualPrice / 12;

                    priceAmountEl.textContent = `${currencyIcon}${formatPrice(monthlyEquivalent)}`;
                    annualEl.textContent = `${currencyIcon}${formatPrice(annualPrice)}/yr`;
                    priceTypeEl.textContent = '/month';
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
                });

            } else {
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
