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
  const caretIcon = document.getElementById("caret-icon");

  if (userPanelCareerStats.hasAttribute("hidden")) {
    userPanelCareerStats.removeAttribute("hidden");
    caretIcon.classList.remove("fa-caret-right");
    caretIcon.classList.add("fa-caret-down");
  } else {
    userPanelCareerStats.setAttribute("hidden", true);
    caretIcon.classList.remove("fa-caret-down");
    caretIcon.classList.add("fa-caret-right");
  }
}

function setDialogLoadingMsg(dlg) {
  var i,
    el = document.createElement("DIV"),
    butts = dlg.getButtons();
  el.innerHTML =
    '<div id="dialog_loading_msg_' +
    dlg.id +
    '" class="dialog_loading_msg">' +
    "<span>Loading...</span></div>";
  dlg.footer.appendChild(el);
  for (i = 0; i < butts.length; i++) butts[i].set("disabled", true);
}

function unsetDialogLoadingMsg(dlg) {
  var i,
    el = YAHOO.util.Dom.get("dialog_loading_msg_" + dlg.id),
    butts = dlg.getButtons();
  if (el) el.parentNode.removeChild(el);
  if (butts) for (i = 0; i < butts.length; i++) butts[i].set("disabled", false);
}

//  Footer News animation
document.addEventListener("DOMContentLoaded", () => {
  const newsFeed = JSON.parse(
    document.getElementById("login_footer").dataset.externalPages
  );
  const newsDom = document.getElementById("login_news-item");
  let currentNewsIndex = 0;
  let iteration = 0;

  const showNextNews = async () => {
    return new Promise((resolve) => {
      newsDom.setAttribute("class", "flip-in");
      newsDom.innerHTML = `
        ${newsFeed[currentNewsIndex].title}...<a style="color: var(--color-secondary)" href="${newsFeed[currentNewsIndex].link}">Read more</a>
      `;

      let timeoutms = 7000;
      setTimeout(() => {
        newsDom.setAttribute("class", "flip-out");
        resolve();
      }, timeoutms);
    });
  };

  const runNewsLoop = async () => {
    while (true) {
      if (currentNewsIndex === newsFeed.length) currentNewsIndex = 0;

      await showNextNews();
      await new Promise((resolve) => setTimeout(resolve, 2000));

      currentNewsIndex++;
      iteration++;
    }
  };

  // Start the news loop
  runNewsLoop();
});
