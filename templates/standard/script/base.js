function showAlertBox(text, parentdiv = "") {
  var alertdiv = document.body;
  if (parentdiv !== "") {
    alertdiv = document.getElementById(parentdiv);
  }

  if (alertdiv) {
    // Create the feedback container
    var feedbackContainer = document.createElement("div");
    feedbackContainer.id = "container-feedback";
    feedbackContainer.className = "container-feedback";
    feedbackContainer.innerHTML =
      '<span class="ico-sprite fd_info"><span>Details</span></span>' + text;

    // Append the feedback container to the alertdiv
    alertdiv.appendChild(feedbackContainer);

    // Add onclick event to container-feedback after creation
    feedbackContainer.addEventListener("click", function () {
      this.style.transition = "opacity 0.5s";
      this.style.opacity = 0;
      setTimeout(() => {
        this.remove();
      }, 500);
    });
  }
}

function showUserPanelCareerStats() {
  const userPanelCareerStats = document.getElementById(
    "user-panel__career-statlist"
  );
  userPanelCareerStats.hasAttribute("hidden")
    ? userPanelCareerStats.removeAttribute("hidden")
    : userPanelCareerStats.setAttribute("hidden", true);
}
