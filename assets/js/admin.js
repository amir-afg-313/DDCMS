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
document.addEventListener("DOMContentLoaded", function () {

    const container =
        document.getElementById("recipientsContainer");

    const template =
        document.getElementById("recipientTemplate");

    const addButton =
        document.getElementById("addRecipient");

    if (!container || !template || !addButton) return;

    let nextKey = 0;

    const maxRecipients = 20;


    function updateNumbers() {

        const cards =
            container.querySelectorAll(".recipient-card");

        cards.forEach((card, index) => {

            card.querySelector(".recipient-title")
                .textContent = "ترلاسه کوونکې اداره " + (index + 1);

            card.querySelector(".remove-recipient")
                .disabled = cards.length === 1;

        });

        addButton.disabled =
            cards.length >= maxRecipients;
    }


    function addRecipient() {

        if (container.children.length >= maxRecipients) {

            alert("د ادارو شمېر له ټاکلي حد څخه زیات دی.");

            return;
        }

        const key = nextKey++;

        const fragment =
            template.content.cloneNode(true);

        const card =
            fragment.querySelector(".recipient-card");

        card.querySelectorAll("[name]").forEach(field => {

            field.name =
                field.name.replace("__KEY__", key);

        });


        // Remove recipient

        card.querySelector(".remove-recipient")
            .addEventListener("click", function () {

                if (container.children.length > 1) {

                    card.remove();

                    updateNumbers();
                }
            });


        // Image preview

        const imageInput =
            card.querySelector(".recipient-image");

        const imagePreview =
            card.querySelector(".image-preview");

        imageInput.addEventListener("change", function () {

            imagePreview.innerHTML = "";

            const file = this.files[0];

            if (!file) return;

            if (
                !["image/jpeg", "image/png"].includes(file.type) ||
                file.size > 10 * 1024 * 1024
            ) {
                alert("د عکس ډول یا حجم ناسم دی.");

                this.value = "";

                return;
            }

            const item = document.createElement("div");

            item.className = "preview-item";

            const img = document.createElement("img");

            const url = URL.createObjectURL(file);

            img.src = url;

            img.onload = img.onerror = function () {

                URL.revokeObjectURL(url);
            };

            item.appendChild(img);

            imagePreview.appendChild(item);
        });


        // PDF preview

        const pdfInput =
            card.querySelector(".recipient-pdf");

        const pdfPreview =
            card.querySelector(".pdf-preview");

        pdfInput.addEventListener("change", function () {

            pdfPreview.innerHTML = "";

            const file = this.files[0];

            if (!file) return;

            if (
                (
                    file.type !== "application/pdf" &&
                    !file.name.toLowerCase().endsWith(".pdf")
                ) ||
                file.size > 50 * 1024 * 1024
            ) {
                alert("د PDF ډول یا حجم ناسم دی.");

                this.value = "";

                return;
            }

            const item = document.createElement("div");

            item.className = "pdf-preview-item";

            const icon = document.createElement("span");

            icon.className = "pdf-icon";

            icon.textContent = "PDF";

            const info = document.createElement("div");

            info.className = "pdf-info";

            const name = document.createElement("strong");

            name.textContent = file.name;

            const size = document.createElement("small");

            size.textContent =
                (file.size / 1024 / 1024).toFixed(2) + " MB";

            info.append(name, size);

            item.append(icon, info);

            pdfPreview.appendChild(item);
        });

        container.appendChild(fragment);

        updateNumbers();
    }

    addButton.addEventListener("click", addRecipient);

    addRecipient();

});