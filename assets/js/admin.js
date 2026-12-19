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

        card.querySelector(".remove-recipient").disabled =
    cards.length === 1 ||
    card.dataset.existing === "1";
    if (card.dataset.existing === "1") {

    return;
}

    });

    if (counter) {

        counter.textContent =
            cards.length + " ادارې";
    }

    addButton.disabled =
        cards.length >= maxRecipients;
}


function renderExistingAttachments(card, files) {

    files.forEach(file => {

        const isImage = [
            "image/jpeg",
            "image/png"
        ].includes(file.mime_type);

        const isPdf =
            file.mime_type === "application/pdf";

        if (!isImage && !isPdf) return;

        const container = card.querySelector(
            isImage
                ? ".existing-recipient-image"
                : ".existing-recipient-pdf"
        );

        if (!container) return;

        const fileId = Number(file.id);

        if (
            !Number.isSafeInteger(fileId) ||
            fileId < 1
        ) return;

        const url =
            "attachment.php?id=" + fileId;

        const box = document.createElement("div");

        box.className = "edit-existing-file";

        if (isImage) {

            const image = document.createElement("img");

            image.src = url;
            image.alt = "موجود عکس";
            image.loading = "lazy";

            box.appendChild(image);

        } else {

            const icon = document.createElement("span");

            icon.className = "edit-pdf-icon";

            icon.textContent = "PDF";

            box.appendChild(icon);
        }

        const info = document.createElement("div");

        info.className = "edit-file-info";

        const name = document.createElement("strong");

        name.textContent = file.file_name;

        const status = document.createElement("small");

        status.textContent = "موجود فایل";

        const link = document.createElement("a");

        link.href = url;
        link.target = "_blank";
        link.rel = "noopener noreferrer";
        link.textContent = "فایل وګورئ";

        info.append(name, status, link);

        box.appendChild(info);

        container.appendChild(box);
    });
}
   function addRecipient(
    shouldScroll = true,
    existing = null
) {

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
    if (existing) {

    card.dataset.existing = "1";

    const recordId = card.querySelector(
        ".recipient-record-id"
    );

    const organization = card.querySelector(
        'select[name$="[organization_id]"]'
    );

    const receipt = card.querySelector(
        'input[name$="[receipt_no]"]'
    );

    const recipientName = card.querySelector(
        'input[name$="[recipient_name]"]'
    );

    if (recordId) {

        recordId.value = existing.id;
    }

    organization.value =
        existing.organization_id ?? "";

    receipt.value =
        existing.receipt_no ?? "";

    recipientName.value =
        existing.recipient_name ?? "";

    // Preserve existing organization identity.

    if (organization.value !== "") {

        const hidden = document.createElement("input");

        hidden.type = "hidden";
        hidden.name = organization.name;
        hidden.value = organization.value;

        card.appendChild(hidden);

        organization.disabled = true;
    }

    renderExistingAttachments(
        card,
        existing.attachments || []
    );
}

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

const existingData = document.getElementById(
    "existingRecipientsData"
);

if (existingData) {

    try {

        const recipients = JSON.parse(
            existingData.textContent
        );

        if (recipients.length > 0) {

            recipients.forEach(recipient => {

                addRecipient(false, recipient);

            });

        } else {

            addRecipient(false);
        }

    } catch (error) {

        console.error(
            "Could not load existing recipients.",
            error
        );

        addButton.disabled = true;

        const submitButtons =
            container.closest("form")
                .querySelectorAll('[type="submit"]');

        submitButtons.forEach(button => {
            button.disabled = true;
        });

        alert("د پخوانیو ادارو معلومات ترلاسه نه شول.");
    }

} else {

    // Normal create page

    addRecipient(false);
}
container.addEventListener("invalid", function (event) {

    const card = event.target.closest(
        ".recipient-card"
    );

    if (card) {

        setRecipientCollapsed(card, false);

    }

}, true);

});

/* =====================================
   ARCHIVE AND RESTORE CONFIRMATION
===================================== */

document.addEventListener("DOMContentLoaded", () => {

    const dialog = document.getElementById(
        "archiveConfirmDialog"
    );

    if (!dialog) return;

    const title = document.getElementById(
        "archiveDialogTitle"
    );

    const message = document.getElementById(
        "archiveDialogMessage"
    );

    const documentName = document.getElementById(
        "archiveDialogDocument"
    );

    const note = document.getElementById(
        "archiveDialogNote"
    );

    const icon = document.getElementById(
        "archiveModalIcon"
    );

    const confirmButton = document.getElementById(
        "archiveConfirmButton"
    );

    const cancelButton = document.getElementById(
        "archiveCancelButton"
    );

    let selectedForm = null;

    document.addEventListener("submit", event => {

        const form = event.target;

        if (!form.matches(
            ".archive-action-form"
        )) return;

        event.preventDefault();

        const isRestore =
            form.dataset.confirmAction === "restore";

        const subject =
            form.dataset.document || "";

        // Fallback for older browsers

        if (typeof dialog.showModal !== "function") {

            if (window.confirm(
                isRestore
                    ? "مکتوب بېرته فعال کړئ؟"
                    : "مکتوب ارشیف کړئ؟"
            )) {

                HTMLFormElement.prototype.submit.call(form);
            }

            return;
        }

        selectedForm = form;

        title.textContent = isRestore
            ? "مکتوب بېرته راګرځول"
            : "مکتوب ارشیف کول";

        message.textContent = isRestore
            ? "ایا غواړئ دغه مکتوب بېرته فعال کړئ؟"
            : "ایا ډاډه یاست چې دغه مکتوب ارشیف کړئ؟";

        documentName.textContent = subject;

        note.textContent = isRestore
            ? "مکتوب به بېرته په فعال لېست کې ښکاره شي."
            : "معلومات او اړوند فایلونه به حذف نه شي.";

        icon.textContent = isRestore
            ? "↶"
            : "📁";

        confirmButton.textContent = isRestore
            ? "بېرته راګرځول"
            : "ارشیف کول";

        dialog.classList.toggle(
            "restore-mode",
            isRestore
        );

        confirmButton.disabled = false;

        dialog.showModal();

    });

    cancelButton.addEventListener("click", () => {

        dialog.close();

    });

    dialog.addEventListener("close", () => {

        selectedForm = null;

    });

    confirmButton.addEventListener("click", () => {

        if (!selectedForm) return;

        confirmButton.disabled = true;

        confirmButton.textContent =
            "مهرباني وکړئ انتظار وکړئ...";

        HTMLFormElement.prototype.submit.call(
            selectedForm
        );

    });

});

