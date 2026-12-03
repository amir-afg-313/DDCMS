const menuToggle = document.getElementById("menuToggle");
const sidebar = document.getElementById("sidebar");

if (menuToggle && sidebar) {
    menuToggle.addEventListener("click", () => {
        sidebar.classList.toggle("open");
    });
}

document.addEventListener("click", (event) => {
    if (
        sidebar &&
        menuToggle &&
        window.innerWidth <= 768 &&
        !sidebar.contains(event.target) &&
        !menuToggle.contains(event.target)
    ) {
        sidebar.classList.remove("open");
    }
});

document.addEventListener("DOMContentLoaded", function () {

    const alert = document.querySelector(".alert-success");

    if (alert) {

        setTimeout(function () {

            alert.style.transition = "opacity 0.5s";
            alert.style.opacity = "0";

            setTimeout(function () {

                alert.remove();

            }, 500);

        }, 5000);
    }
});