// hero section animation
document.addEventListener("DOMContentLoaded", () => {
  const heroSections = [
    {
      title: "Welcome to PremiumTrust LMS!",
      desc: "Empower your career with our curated courses designed to enhance your banking expertise and professional skills.",
      imgSrc: "./templates/standard/custom/images/premiumtrust/authPage/hero-1.png",
    },
    {
      title: "Stay Ahead with Our Accredited Courses",
      desc: "Explore certified programs, ensuring your qualifications are industry-approved and future-ready.",
      imgSrc: "./templates/standard/custom/images/premiumtrust/authPage/hero-2.png",
    },
    {
      title: "Unlock Leadership Potential",
      desc: "Advance your career with our Leadership Development programs, tailored for the next generation of banking leaders.",
      imgSrc: "./templates/standard/custom/images/premiumtrust/authPage/hero-3.png",
    },
    {
      title: "Inspire Your Growth with Expert Guidance",
      desc: "Shape your career with insights from experts, guiding you towards professional excellence and growth.",
      imgSrc: "./templates/standard/custom/images/premiumtrust/authPage/hero-4.png",
    },
  ];

  let currentSection = 1;
  const authPageHero = document.getElementById("auth-page__main-hero");
  const authPageHeroText = document.getElementById("auth-page__main-texts");

if(authPageHero){
  const showNextHeroSection = () => {
    authPageHero.setAttribute("src", heroSections[currentSection].imgSrc);
    authPageHeroText.innerHTML = `
      <h1>${heroSections[currentSection].title}</h1>
      <p>${heroSections[currentSection].desc}</p>
    `;

    // Fade in effect
    authPageHeroText.classList.remove("fade-in");
    authPageHero.classList.remove("fade-in");
    void authPageHero.offsetWidth; // Trigger reflow to restart the animation
    void authPageHeroText.offsetWidth;
    authPageHeroText.classList.add("fade-in");
    authPageHero.classList.add("fade-in");

    currentSection += 1;
    if (currentSection === heroSections.length) currentSection = 0;
  };

  setInterval(showNextHeroSection, 6000);
}

});