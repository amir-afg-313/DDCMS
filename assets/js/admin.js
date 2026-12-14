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
    
    const counter =
    document.getElementById("recipientCounter");


// Collapse or expand recipient

function setRecipientCollapsed(card, collapsed) {

    card.classList.toggle(
        "recipient-collapsed",
        collapsed
    );

    const toggle =
        card.querySelector(".toggle-recipient");

    toggle.setAttribute(
        "aria-expanded",
        String(!collapsed)
    );

    toggle.title = collapsed
        ? "معلومات ښکاره کړئ"
        : "معلومات راټول کړئ";
}


// Update recipient heading

function updateRecipientSummary(card) {

    const organization =
        card.querySelector(
            'select[name$="[organization_id]"]'
        );

    const receipt =
        card.querySelector(
            'input[name$="[receipt_no]"]'
        );

    const summary =
        card.querySelector(".recipient-summary");

    const title =
        card.querySelector(".recipient-title");

    const index = Array.from(
        container.children
    ).indexOf(card) + 1;

    title.textContent = organization.value
        ? organization.options[
            organization.selectedIndex
          ].text
        : "ترلاسه کوونکې اداره " + index;

    summary.textContent = receipt.value.trim()
        ? "د رسید ګڼه: " + receipt.value.trim()
        : "د ادارې معلومات داخل کړئ";
}

   function updateNumbers() {

    const cards =
        container.querySelectorAll(".recipient-card");

    cards.forEach(card => {

        updateRecipientSummary(card);

        card.querySelector(".remove-recipient")
            .disabled = cards.length === 1;

    });

    if (counter) {

        counter.textContent =
            cards.length + " ادارې";
    }

    addButton.disabled =
        cards.length >= maxRecipients;
}


    function addRecipient(shouldScroll = true) {

        if (container.children.length >= maxRecipients) {

            alert("د ادارو شمېر له ټاکلي حد څخه زیات دی.");

            return;
        }

        const key = nextKey++;

        const fragment =
            template.content.cloneNode(true);

        const card =
            fragment.querySelector(".recipient-card");
           // Collapse previous recipient cards

container.querySelectorAll(".recipient-card")
    .forEach(existingCard => {

        setRecipientCollapsed(
            existingCard,
            true
        );

    }); 

        card.querySelectorAll("[name]").forEach(field => {

            field.name =
                field.name.replace("__KEY__", key);

        });

    // Expand and collapse button

card.querySelector(".toggle-recipient")
    .addEventListener("click", function () {

        const collapsed =
            card.classList.contains(
                "recipient-collapsed"
            );

        setRecipientCollapsed(
            card,
            !collapsed
        );

    });


// Update heading when organization changes

card.querySelector(
    'select[name$="[organization_id]"]'
).addEventListener("change", function () {

    updateRecipientSummary(card);

});


// Update receipt number in heading

card.querySelector(
    'input[name$="[receipt_no]"]'
).addEventListener("input", function () {

    updateRecipientSummary(card);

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

setRecipientCollapsed(card, false);

updateNumbers();

if (shouldScroll) {

    const reduceMotion = window.matchMedia(
        "(prefers-reduced-motion: reduce)"
    ).matches;

    requestAnimationFrame(() => {

        card.scrollIntoView({

            behavior: reduceMotion
                ? "instant"
                : "smooth",

            block: "start"

        });

        const organization = card.querySelector(
            'select[name$="[organization_id]"]'
        );

        organization.focus({
            preventScroll: true
        });

    });
}
    }

  addButton.addEventListener("click", function () {

    addRecipient(true);

});

// Create first recipient without scrolling

addRecipient(false);
container.addEventListener("invalid", function (event) {

    const card = event.target.closest(
        ".recipient-card"
    );

    if (card) {

        setRecipientCollapsed(card, false);

    }

}, true);

});