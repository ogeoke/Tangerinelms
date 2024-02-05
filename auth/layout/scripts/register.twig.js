function registerUser(event) {
  // Prevent the default form submission
  event.preventDefault();

  //Declare variables
  var form = document.getElementById("regform");
  var submitButton = document.getElementById("regbtn");
  var loadingDiv = document.getElementById("loader-div");
  let errordiv = document.getElementById("errordiv");
  errordiv.innerHTML = "";

  // Display loading div and hide submit button
  loadingDiv.classList.remove("hide");
  submitButton.classList.add("hide");

  // Get form data using FormData
  var formData = new FormData(form);
  formData.append("action", "registerUser");
  formData.append("fromAjax", true);

  // Make the AJAX call using fetch
  fetch("./index.php", {
    credentials: "include",
    method: "POST",
    body: formData,
  })
    .then((response) => response.json())
    .then((data) => {
      // Handle the response data (success or error)
      //console.log(data);
      //console.log(resp);
      var message = data.message;
      var success = data.success;
      var errorMsgs = data.errors ? data.errors : [];
      if (!success && errorMsgs.length > 0) {
        var errorData = `<div class="alert alert-danger small p-1" role="alert">
            <ul>`;
        errorMsgs.forEach((error) => {
          errorData += `<li class="mb-1 p-1">${error}</li>`;
        });
        errorData += `</ul></div>`;
        errordiv.innerHTML = errorData;
      }
      var successMessage =
        '<span style="color: #980B80; font-weight: bold;">' +
        message +
        "</span><br> Please Check your email for a verification link to verify your account";
      swalAlert
        .fire({
          icon: getResponse(success),
          html: success ? successMessage : message,
          showCancelButton: false,
        })
        .then((result) => {
          if (success) {
            location.href = "../";
          }
        });
      var content_container = document.getElementById("content-container");
      content_container.scroll(top);

      // Hide loading div and display submit button
      loadingDiv.classList.add("hide");
      submitButton.classList.remove("hide");
    })
    .catch((error) => {
      //console.error('Error:', error);
      swalAlert.fire({
        icon: "error",
        html: error,
        showCancelButton: false,
      });
      // Hide loading div and display submit button
      loadingDiv.classList.add("hide");
      submitButton.classList.remove("hide");
    });

  // Return false to prevent the form from submitting directly
  return false;
}
