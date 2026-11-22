// Welcome message
alert("Welcome to Smart Community Health Camp Monitoring System!");

// Display welcome message when website loads
document.addEventListener("DOMContentLoaded", function () {

    console.log("Smart Community Health Camp Monitoring System loaded successfully.");

    // Smooth scrolling
    document.querySelectorAll('a[href^="#"]').forEach(function (link) {

        link.addEventListener("click", function (event) {

            const target = document.querySelector(this.getAttribute("href"));

            if (target) {
                event.preventDefault();

                target.scrollIntoView({
                    behavior: "smooth"
                });
            }

        });

    });

    // Navigation active effect
    const navigationLinks = document.querySelectorAll("nav a");

    navigationLinks.forEach(function (link) {

        link.addEventListener("click", function () {

            navigationLinks.forEach(function (item) {
                item.classList.remove("active");
            });

            this.classList.add("active");

        });

    });

    // Welcome text
    const welcomeText = document.querySelector(".welcome-message");

    if (welcomeText) {
        welcomeText.textContent =
            "Welcome to Smart Community Health Camp Monitoring System!";
    }

    // Form validation
    const forms = document.querySelectorAll("form");

    forms.forEach(function (form) {

        form.addEventListener("submit", function (event) {

            const requiredFields = form.querySelectorAll("[required]");

            let valid = true;

            requiredFields.forEach(function (field) {

                if (!field.value.trim()) {
                    valid = false;
                    field.style.border = "2px solid red";
                } else {
                    field.style.border = "";
                }

            });

            if (!valid) {
                alert("Please fill in all required fields.");
                event.preventDefault();
            }

        });

    });

    // Button click effect
    const buttons = document.querySelectorAll("button");

    buttons.forEach(function (button) {

        button.addEventListener("click", function () {

            button.style.transform = "scale(0.97)";

            setTimeout(function () {
                button.style.transform = "scale(1)";
            }, 150);

        });

    });

});